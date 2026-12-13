<?php

namespace ApiBundle\Api\Resource\SmsCenter;

use ApiBundle\Api\Annotation\ApiConf;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\Common\BizSms;
use Biz\Common\CommonException;
use Biz\SmsDefence\Service\SmsDefenceService;
use Biz\System\SettingException;
use Symfony\Component\HttpFoundation\JsonResponse;

class SmsCenter extends AbstractResource
{
    private $smsType = [
        'register' => BizSms::SMS_BIND_TYPE,
        'smsBind' => BizSms::SMS_BIND_TYPE,
    ];

    /**
     * @ApiConf(isRequiredAuth=false)
     */
    public function add(ApiRequest $request)
    {
        if (!($request->getHttpRequest()->isXmlHttpRequest())) {
            $mobileSetting = $this->getSettingService()->get('mobile', []);
            $wap = $this->getSettingService()->get('wap', []);

            $referer = $request->headers->get('referer', '');
            if ($referer && (strpos($referer, 'MiniProgram') !== false)) {
                $mp = $this->getSettingService()->get('wechat_app', []);
                if (!$mp || empty($mp['enabled'])) {
                    throw SettingException::MP_CLIENT_CLOSED();
                }
            } else if (0 == $mobileSetting['enabled'] && 'sail' != $wap['template']) {
                throw SettingException::APP_CLIENT_CLOSED();
            }
        }

        $type = $request->request->get('type');
        if (!$type || !($mobile = $request->request->get('mobile'))) {
            throw CommonException::ERROR_PARAMETER_MISSING();
        }
        $smsType = $this->convertType($type);

        $visit = [
            'scene' => $smsType,
            'fingerprint' => $request->getHttpRequest()->get('encryptedPoint'),
            'userAgent' => $request->getHttpRequest()->headers->get('user-agent'),
            'ip' => $request->getHttpRequest()->getClientIp(),
            'mobile' => $request->getHttpRequest()->get('mobile') ?: $request->getHttpRequest()->get('to'),
        ];

        $visit = $this->getSmsDefenceService()->checkVisit($visit, ['checkFingerprint' => $request->getHttpRequest()->isXmlHttpRequest()]);
        if ($visit['isDenied'] == '1') {
            return new JsonResponse(['ACK' => 'ok', 'allowance' => 0]);
        }

        return $this->$type($request, $smsType, $mobile, $visit['id']);
    }

    protected function register(ApiRequest $request, $type, $mobile, $visitId)
    {
        $auth = $this->getSettingService()->get('auth', []);
        if (!(isset($auth['register_mode']) && in_array($auth['register_mode'], ['mobile', 'email_or_mobile']))) {
            throw SettingException::FORBIDDEN_MOBILE_REGISTER();
        }

        try {
            $unique = $request->request->get('unique', 1);
            $smsToken = $this->getBizSms()->send($type, $mobile, ['visitId' => $visitId], $unique);
            $this->getSmsDefenceService()->markSendStatus($visitId, 'SENT');
        } catch (\Exception $e) {
            $this->getSmsDefenceService()->markSendStatus($visitId, 'FAILED', substr($e->getMessage(), 0, 200));
            throw $e;
        }

        $this->getUserService()->updateSmsRegisterCaptchaStatus($request->getHttpRequest()->getClientIp());

        return [
            'smsToken' => $smsToken['token'],
        ];
    }

    protected function smsBind(ApiRequest $request, $type, $mobile, $visitId)
    {
        try {
            $unique = $request->request->get('unique', 1);
            $smsToken = $this->getBizSms()->send($type, $mobile, ['visitId' => $visitId], $unique);
            $this->getSmsDefenceService()->markSendStatus($visitId, 'SENT');
        } catch (\Exception $e) {
            $this->getSmsDefenceService()->markSendStatus($visitId, 'FAILED', substr($e->getMessage(), 0, 200));
            throw $e;
        }

        $this->getUserService()->getSmsCommonCaptchaStatus($request->getHttpRequest()->getClientIp(), true);

        return [
            'smsToken' => $smsToken['token'],
        ];
    }

    private function convertType($type)
    {
        if (!array_key_exists($type, $this->smsType)) {
            throw CommonException::ERROR_PARAMETER();
        }

        return $this->smsType[$type];
    }

    /**
     * @return BizSms
     */
    private function getBizSms()
    {
        return $this->biz['biz_sms'];
    }

    private function getUserService()
    {
        return $this->biz->service('User:UserService');
    }

    /**
     * @return SmsDefenceService
     */
    protected function getSmsDefenceService()
    {
        return $this->biz->service('SmsDefence:SmsDefenceService');
    }
}
