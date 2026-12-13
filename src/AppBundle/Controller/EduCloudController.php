<?php

namespace AppBundle\Controller;

use AppBundle\Common\SmsToolkit;
use Biz\CloudPlatform\CloudAPIFactory;
use Biz\Sms\SmsException;
use Biz\SmsDefence\Service\SmsDefenceService;
use Biz\System\Service\LogService;
use Biz\System\Service\SettingService;
use Biz\System\SettingException;
use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use Biz\User\UserException;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Encoder\MessageDigestPasswordEncoder;
use Topxia\Service\Common\ServiceKernel;

class EduCloudController extends BaseController
{
    public function smsSendAction(Request $request)
    {
        $smsType = $request->request->get('sms_type');

        return $this->createJsonResponse($this->sendSms($request, $smsType));
    }

    public function smsSendRegistrationAction(Request $request)
    {
        $smsType = 'sms_registration';
        $status = $this->getUserService()->getSmsRegisterCaptchaStatus($request->getClientIp());
        if ('captchaRequired' == $status) {
            $captchaNum = $request->request->get('captcha_num');
            if (empty($captchaNum)) {
                return $this->createJsonResponse(['ACK' => 'captchaRequired']);
            } elseif (!$this->validateDragCaptcha($request)) {
                return $this->createJsonResponse(['error' => '验证码错误']);
            }
        } elseif ('smsUnsendable' == $status) {
            return $this->createJsonResponse(['error' => '无法发送短信']);
        }

        $visit = $this->getSmsDefenceService()->checkVisit([
            'scene' => $smsType,
            'mobile' => $request->get('to'),
            'ip' => $request->getClientIp(),
            'userAgent' => $request->headers->get('user-agent'),
            'fingerprint' => $request->get('encryptedPoint'),
            'checkFingerprint' => !$this->getBiz()['performance_testing.enabled'],
        ]);

        if ($visit['isDenied'] == '1') {
            return $this->createJsonResponse(['error' => '短信发送被限制']);
        }

        $result = $this->sendSms($request, $smsType, $visit);

        if (!empty($result['ACK']) && 'ok' == $result['ACK']) {
            $this->getUserService()->updateSmsRegisterCaptchaStatus($request->getClientIp());
        }

        return $this->createJsonResponse($result);
    }

    public function smsSendCheckCaptchaAction(Request $request)
    {
        $smsType = $request->request->get('sms_type');

        $status = $this->getUserService()->getSmsCommonCaptchaStatus($request->getClientIp());
        if ('captchaRequired' == $status) {
            $captchaNum = $request->request->get('captcha_num');
            if (empty($captchaNum)) {
                return $this->createJsonResponse(['ACK' => 'captchaRequired']);
            } elseif (!$this->validateDragCaptcha($request)) {
                return $this->createJsonResponse(['error' => '验证码错误']);
            }
        }

        $visit = [
            'scene' => $smsType,
            'fingerprint' => $request->get('encryptedPoint'),
            'userAgent' => $request->headers->get('user-agent'),
            'ip' => $request->getClientIp(),
            'mobile' => $request->get('mobile') ?: $request->get('to'),
        ];
        $visit = $this->getSmsDefenceService()->checkVisit($visit);
        if ($visit['isDenied'] == '1') {
            return $this->createJsonResponse(['error' => '短信发送被限制']);
        }

        $result = $this->sendSms($request, $smsType, $visit);

        if (!empty($result['ACK']) && 'ok' == $result['ACK']) {
            $this->getUserService()->getSmsCommonCaptchaStatus($request->getClientIp(), true);
        }

        return $this->createJsonResponse($result);
    }

    public function smsCheckAction(Request $request, $type)
    {
        $testing = $this->getBiz()['performance_testing.enabled'];
        if ($testing) {
            return $this->createJsonResponse([
                'success' => true,
                'message' => 'json_response.verification_code_correct.message',
            ]);
        }

        $targetSession = $request->getSession()->get($type);
        $targetMobile = $targetSession['to'] ? $targetSession['to'] : '';
        $postSmsCode = $request->query->get('value', '');

        $ratelimiterResult = SmsToolkit::smsCheckRatelimiter($request, $type, $postSmsCode);
        if ($ratelimiterResult && false === $ratelimiterResult['success']) {
            return $this->createJsonResponse($ratelimiterResult);
        }

        if ('' === (string) $postSmsCode || '' === (string) $targetSession['sms_code']) {
            $response = ['success' => false, 'message' => 'json_response.verification_code_error.message'];
        }

        $mobile = $request->query->get('mobile', '');

        if ('' != $mobile && !empty($targetSession['to']) && $mobile != $targetSession['to']) {
            return $this->createJsonResponse(['success' => false, 'message' => 'json_response.verification_code_not_match.message']);
        }

        $response = [
            'success' => false,
            'message' => 'json_response.verification_code_error.message',
        ];

        if ($targetSession['sms_code'] == $request->query->get('value')) {
            $response['success'] = true;
            $response['message'] = 'json_response.verification_code_correct.message';
            if (!empty($targetSession['sms_visit_id'])) {
                $this->getSmsDefenceService()->markUsed($targetSession['sms_visit_id']);
            }
        }

        return $this->createJsonResponse($response);
    }

    public function cloudCallBackAction(Request $request)
    {
        $settings = $this->getSettingService()->get('storage', []);

        $data = $request->request->all();
        $webAccessKey = empty($settings['cloud_access_key']) ? '' : $settings['cloud_access_key'];

        if (!empty($data['accessKey']) && $data['accessKey'] == $webAccessKey && !empty($data['action'])) {
            $setting['message'] = empty($data['reason']) ? '' : $data['reason'];

            $setting['status'] = $data['action'];

            $this->getSettingService()->set('cloud_sms', $setting);

            return $this->createJsonResponse(['status' => 'ok']);
        }

        return $this->createJsonResponse(['error' => 'accessKey error!']);
    }

    public function searchCallBackAction(Request $request)
    {
        $originSign = rawurldecode($request->query->get('sign'));

        $searchSetting = $this->getSettingService()->get('cloud_search');

        $siteSetting = $this->getSettingService()->get('site');
        $siteSetting['url'] = rtrim($siteSetting['url']);
        $siteSetting['url'] = rtrim($siteSetting['url'], '/');

        $url = $siteSetting['url'];
        $url .= $this->generateUrl('edu_cloud_search_callback');
        $api = CloudAPIFactory::create('root');
        $sign = $this->getSignEncoder()->encodePassword($url, $api->getAccessKey());

        if ($originSign != $sign) {
            return $this->createJsonResponse(['error' => 'sign不正确']);
        }

        $searchSetting['search_enabled'] = 1;
        $searchSetting['status'] = 'ok';

        $this->getSettingService()->set('cloud_search', $searchSetting);

        return $this->createJsonResponse(true);
    }

    protected function generateSmsCode($length = 6)
    {
        $code = rand(0, 9);

        for ($i = 1; $i < $length; ++$i) {
            $code = $code.rand(0, 9);
        }

        return $code;
    }

    protected function checkPhoneNum($num)
    {
        return preg_match("/^1\d{10}$/", $num);
    }

    protected function checkLastTime($smsLastTime, $currentTime, $allowedTime = 120)
    {
        if (!((0 == strlen($smsLastTime)) || (($currentTime - $smsLastTime) > $allowedTime))) {
            return false;
        }

        return true;
    }

    protected function checkSmsType($smsType, CurrentUser $user)
    {
        if (!in_array($smsType, ['sms_bind', 'sms_user_pay', 'sms_registration', 'sms_forget_password', 'sms_forget_pay_password', 'system_remind', 'sms_secondary_verification'])) {
            $this->createNewException(SmsException::ERROR_SMS_TYPE());
        }

        if ((!$user->isLogin()) && (in_array($smsType, ['sms_bind', 'sms_user_pay', 'sms_forget_pay_password']))) {
            $this->createNewException(UserException::UN_LOGIN());
        }

        if ('on' != $this->setting("cloud_sms.{$smsType}") && !$this->getUserService()->isMobileRegisterMode()) {
            $this->createNewException(SettingException::FORBIDDEN_MOBILE_REGISTER());
        }
    }

    protected function generateDescription($smsType)
    {
        $description = '';
        switch ($smsType) {
            case 'sms_bind':
                $description = '手机绑定';
                break;
            case 'sms_registration':
                $description = '用户注册';
                break;
            case 'sms_forget_password':
                $description = '登录密码重置';
                break;
            case 'sms_user_pay':
                $description = '网站余额支付';
                break;
            case 'sms_forget_pay_password':
                $description = '支付密码重置';
                break;
            case 'system_remind':
                $description = '直播公开课';
                break;
            case 'sms_secondary_verification':
                $description = '系统二次验证';
                break;
            default:
                $description = '';
                break;
        }

        return $description;
    }

    protected function checkErrorMsg($user, $currentTime, $smsType, Request $request)
    {
        $errorMsg = '';
        $to = $request->get('to');
        $this->checkSmsType($smsType, $user);
        if ('1' != $this->setting('cloud_sms.sms_enabled')) {
            $errorMsg = '短信服务未开启，请联系网校管理员';

            return $errorMsg;
        }

        if (!in_array($smsType, ['sms_registration', 'sms_user_pay', 'system_remind', 'sms_bind', 'sms_forget_pay_password', 'sms_forget_password'])) {
            if ($this->validateCaptcha($request)) {
                return '验证码错误';
            }
        }

        $targetSession = $request->getSession()->get($smsType);
        $smsLastTime = $targetSession['sms_last_time'];
        $allowedTime = 120;

        if (!$this->checkLastTime($smsLastTime, $currentTime, $allowedTime)) {
            $errorMsg = '您的操作过于频繁，请在119s后申请发送验证码';

            return $errorMsg;
        }

        if (in_array($smsType, ['sms_bind', 'sms_registration'])) {
            if ('sms_bind' == $smsType) {
                $description = '手机绑定';
            } else {
                $description = '用户注册';
            }

            $hasVerifiedMobile = (isset($user['verifiedMobile']) && (strlen($user['verifiedMobile']) > 0));

            if ($hasVerifiedMobile && ($to == $user['verifiedMobile'])) {
                $errorMsg = '您已经绑定了该手机号码';

                return $errorMsg;
            }

            if (!$this->getUserService()->isMobileUnique($to)) {
                $errorMsg = '该手机号码已被其他用户绑定';

                return $errorMsg;
            }
        }

        if ('sms_forget_password' == $smsType) {
            $description = '登录密码重置';
            $targetUser = $this->getUserService()->getUserByVerifiedMobile($to);

            if (empty($targetUser)) {
                $errorMsg = '用户不存在';

                return $errorMsg;
            }

            if ((!isset($targetUser['verifiedMobile']) || (0 == strlen($targetUser['verifiedMobile'])))) {
                $errorMsg = '用户没有被绑定的手机号';

                return $errorMsg;
            }

            if ($targetUser['verifiedMobile'] != $to) {
                $errorMsg = '手机与用户名不匹配';

                return $errorMsg;
            }
        }

        if (in_array($smsType, ['sms_user_pay', 'sms_forget_pay_password'])) {
            if ('sms_user_pay' == $smsType) {
                $description = '网站余额支付';
            } else {
                $description = '支付密码重置';
            }

            if ((!isset($user['verifiedMobile']) || (0 == strlen($user['verifiedMobile'])))) {
                $errorMsg = '用户没有被绑定的手机号';

                return $errorMsg;

                //                return $this->createJsonResponse(array('error' => '用户没有被绑定的手机号'));
            }

            if ($user['verifiedMobile'] != $request->request->get('to')) {
                $errorMsg = '您输入的手机号，不是已绑定的手机';

                return $errorMsg;
            }
        }

        if (!$this->checkPhoneNum($to)) {
            $errorMsg = sprintf('手机号错误:%s', $to);

            return $errorMsg;
        }

        return $errorMsg;
    }

    /**
     * @return LogService
     */
    protected function getLogService()
    {
        return $this->getBiz()->service('System:LogService');
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->getBiz()->service('System:SettingService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->getBiz()->service('User:UserService');
    }

    protected function getSignEncoder()
    {
        return new MessageDigestPasswordEncoder('sha256');
    }

    private function sendSms(Request $request, $smsType, $visit = null)
    {
        $currentUser = $this->getCurrentUser();
        $currentTime = time();
        $to = $request->get('to');

        $errorMsg = $this->checkErrorMsg($currentUser, $currentTime, $smsType, $request);

        if (!empty($errorMsg)) {
            return ['error' => $errorMsg];
        }

        $description = $this->generateDescription($smsType);
        $smsCode = $this->generateSmsCode();
        $smsTypeOld = $smsType;
        if ('sms_secondary_verification' == $smsType) {
            $smsType = 'sms_forget_password';
        }
        try {
            $api = CloudAPIFactory::create('leaf');
            $sendParams = [
                'mobile' => $to,
                'category' => $smsType,
                'sendStyle' => 'templateId',
                'description' => $description,
                'verify' => $smsCode,
            ];

            if ($this->getBiz()['performance_testing.enabled']) {
                $result = ['ok' => true];
            } else {
                $result = $api->post("/sms/{$api->getAccessKey()}/sendVerify", $sendParams);
                $this->getLogger()->info("发送短信", $sendParams);
            }
        } catch (\Exception $e) {
            $message = $e->getMessage();
            if ($visit) {
                $this->getSmsDefenceService()->markSendStatus($visit['id'], 'FAILED', $message);
            }
            $this->getLogger()->info("短信发送失败: ".$message);
            return ['error' => sprintf('发送失败, %s', $message)];
        }
        if (isset($result['error'])) {
            if ($visit) {
                $this->getSmsDefenceService()->markSendStatus($visit['id'], 'FAILED', $result['error']);
            }
            $this->getLogger()->info("短信发送失败: ".$result['error']);
            return ['error' => sprintf('发送失败, %s', $result['error'])];
        }
        if ('sms_secondary_verification' == $smsTypeOld) {
            $smsType = 'sms_secondary_verification';
        }

        if ($visit) {
            $this->getSmsDefenceService()->markSendStatus($visit['id'], 'SENT');
        }

        $request->getSession()->set($smsType, [
            'to' => $to,
            'sms_code' => $smsCode,
            'sms_last_time' => $currentTime,
            'sms_visit_id' => empty($visit['id']) ? null : $visit['id'],
        ]);

        return ['ACK' => 'ok', 'allowance' => 0];
    }

    private function validateDragCaptcha(Request $request)
    {
        $biz = $this->getBiz();
        $bizDragCaptcha = $biz['biz_drag_captcha'];
        $captcha = $request->request->get('captcha_num', '');

        try {
            $bizDragCaptcha->check($captcha);
            return true;
        } catch (\Exception $e) {
            if ($this->getBiz()['performance_testing.enabled']) {
                return true;
            }
            return false;
        }
    }

    private function validateCaptcha(Request $request)
    {
        $captchaNum = strtolower($request->request->get('captcha_num'));

        return !empty($captchaNum) && $request->getSession()->get('captcha_code') == $captchaNum;
    }

    /**
     * @return SmsDefenceService
     */
    protected function getSmsDefenceService()
    {
        return $this->createService('SmsDefence:SmsDefenceService');
    }

    protected function getLogger(): Logger
    {
        $logger = new Logger('SMS');
        $logger->pushHandler(new StreamHandler(ServiceKernel::instance()->getParameter('kernel.logs_dir').'/sms.log', Logger::DEBUG));
        return $logger;
    }
}
