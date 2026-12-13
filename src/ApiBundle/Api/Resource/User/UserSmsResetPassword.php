<?php

namespace ApiBundle\Api\Resource\User;

use ApiBundle\Api\Annotation\ApiConf;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use AppBundle\Common\ArrayToolkit;
use Biz\SmsDefence\Service\SmsDefenceService;
use Biz\Common\BizSms;
use Biz\Common\CommonException;
use Biz\User\Service\UserService;
use Biz\User\UserException;

class UserSmsResetPassword extends AbstractResource
{
    /**
     * @ApiConf(isRequiredAuth=false)
     */
    public function add(ApiRequest $request, $mobile)
    {
        if (!($request->getHttpRequest()->isXmlHttpRequest())) {
            $mobileSetting = $this->getSettingService()->get('mobile', []);
            $wap = $this->getSettingService()->get('wap', []);
            if (0 == $mobileSetting['enabled'] && 'sail' != $wap['template']) {
                return null;
            }
        }

        if (!$this->getUserService()->getUserByVerifiedMobile($mobile)) {
            throw UserException::MOBILE_NOT_FOUND();
        }

        $token = $request->request->get('dragCaptchaToken', '');
        $this->getDragCaptcha()->check($token);
        $visit = [
            'scene' => BizSms::SMS_FORGET_PASSWORD,
            'fingerprint' => $request->getHttpRequest()->get('encryptedPoint'),
            'userAgent' => $request->getHttpRequest()->headers->get('user-agent'),
            'ip' => $request->getHttpRequest()->getClientIp(),
            'mobile' => $mobile,
        ];
        $visit = $this->getSmsDefenceService()->checkVisit($visit, ['checkFingerprint' => $request->getHttpRequest()->isXmlHttpRequest()]);
        if ($visit['isDenied'] == '1') {
            return [
                'smsToken' => 'fakeToken',
            ];
        }

        try {
            $smsToken = $this->getBizSms()->send(BizSms::SMS_FORGET_PASSWORD, $mobile, ['visitId' => $visit['id']]);
            $this->getSmsDefenceService()->markSendStatus($visit['id'], 'SENT');
        } catch (\Exception $e) {
            $this->getSmsDefenceService()->markSendStatus($visit['id'], 'FAILED', substr($e->getMessage(), 0, 200));
            throw $e;
        }

        return [
            'smsToken' => $smsToken['token'],
        ];
    }

    /**
     * @ApiConf(isRequiredAuth=false)
     */
    public function get(ApiRequest $request, $mobile, $code)
    {
        $fields = $request->query->all();
        if (!ArrayToolkit::requireds($fields, [
            'smsToken',
        ])) {
            throw CommonException::ERROR_PARAMETER_MISSING();
        }

        return $this->getBizSms()->check(BizSms::SMS_FORGET_PASSWORD, $mobile, $fields['smsToken'], $code);
    }

    /**
     * @return BizSms
     */
    private function getBizSms()
    {
        return $this->biz['biz_sms'];
    }

    public function getDragCaptcha()
    {
        return $this->biz['biz_drag_captcha'];
    }

    /**
     * @return UserService
     */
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
