<?php

namespace ApiBundle\Api\Resource\Login;

use ApiBundle\Api\Annotation\ApiConf;
use ApiBundle\Api\Annotation\ResponseFilter;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\AppVersionLimitToolkit;
use AppBundle\Common\DeviceToolkit;
use AppBundle\Common\MathToolkit;
use AppBundle\Common\PasswordGenerateToolkit;
use AppBundle\Common\TimeMachine;
use Biz\Common\BizSms;
use Biz\Common\CommonException;
use Biz\Distributor\Util\DistributorCookieToolkit;
use Biz\Sms\SmsException;
use Biz\Sms\SmsScenes;
use Biz\Sms\SmsType;
use Biz\System\Service\LogService;
use Biz\System\Service\SettingService;
use Biz\System\SettingException;
use Biz\User\CurrentUser;
use Biz\User\Service\AuthService;
use Biz\User\Service\BatchNotificationService;
use Biz\User\Service\TokenService;
use Biz\User\Service\UserService;
use Biz\User\UserException;
use Codeages\Biz\Framework\Event\Event;
use Codeages\Biz\Pay\Service\AccountService;
use Topxia\MobileBundleV2\Controller\MobileBaseController;
use VipPlugin\Biz\Vip\Service\LevelService;
use VipPlugin\Biz\Vip\Service\VipService;

class Login extends AbstractResource
{
    private $supportLoginTypes = [
        'sms', 'token',
    ];

    private $supportClients = [
        'app', 'miniProgram', 'h5',
    ];

    /**
     * @ApiConf(isRequiredAuth=false)
     * @ResponseFilter(class="ApiBundle\Api\Resource\Token\TokenFilter", mode="public")
     */
    public function add(ApiRequest $request)
    {
        $loginType = $request->request->get('loginType', '');

        if (!in_array($loginType, $this->supportLoginTypes)) {
            throw CommonException::NOTFOUND_METHOD();
        }

        $this->checkAppVersionLimit($request);

        $method = "loginBy${loginType}";

        return $this->$method($request);
    }

    public function loginByToken(ApiRequest $request)
    {
        $mobile = $this->getSettingService()->get('mobile', []);
        if (empty($mobile['enabled'])) {
            throw SettingException::APP_CLIENT_CLOSED();
        }

        $requestToken = $this->getTokenService()->verifyToken(MobileBaseController::TOKEN_TYPE, $request->request->get('token'));
        if (empty($requestToken) || MobileBaseController::TOKEN_TYPE != $requestToken['type']) {
            throw UserException::NOTFOUND_TOKEN();
        }

        $user = $this->getUserService()->getUser($requestToken['userId']);
        if (empty($user)) {
            throw UserException::NOTFOUND_USER();
        }

        if ($user['locked']) {
            throw UserException::LOCKED_USER();
        }

        $client = $this->getClient($request->request->get('client', 'app'), $request->headers->get('User-Agent'));
        $user['currentIp'] = $request->getHttpRequest()->getClientIp();
        $this->appendUser($user);

        $token = $this->getLoginToken($user['id'], ['client' => $request->request->get('client', 'app')]);

        $this->afterLogin($user, $token, $client);

        $this->getLogService()->info('mobile', 'user_login', "{$user['nickname']}使用二维码登录", ['requestToken' => $requestToken, 'token' => $token, 'user' => $user]);

        return [
            'token' => $token,
            'user' => $user,
        ];
    }

    public function loginBySms(ApiRequest $request)
    {
        $fields = $request->request->all();

        if (!ArrayToolkit::requireds($fields, ['mobile', 'smsToken', 'smsCode', 'client'])) {
            throw CommonException::ERROR_PARAMETER();
        }

        $client = $this->getClient($fields['client'], $request->headers->get('User-Agent'));
        $clientIp = $request->getHttpRequest()->getClientIp();
        $mobile = $fields['mobile'];

        // 检查短信验证码
        $status = $this->getBizSms()->check(BizSms::SMS_LOGIN, $mobile, $fields['smsToken'], $fields['smsCode']);
        if (BizSms::STATUS_SUCCESS != $status) {
            throw SmsException::FORBIDDEN_SMS_CODE_INVALID();
        }

        // 按手机号获取用户，没有就注册
        $user = $this->getUserService()->getUserByVerifiedMobile($mobile);
        if (empty($user)) {
            if (!$request->request->get('allowNotExistMobile', 1)) {
                throw UserException::MOBILE_NOT_FOUND();
            }
            $this->checkMobileRegisterSetting();
            $user = $this->createUser($clientIp, $client, $mobile, $request);
            $this->sendRegisterSms($mobile, $user['id'], $user['nickname'], $user['realPassword']);
        }

        if ($user['locked']) {
            throw UserException::LOCKED_USER();
        }

        $user['currentIp'] = $clientIp;
        $this->appendUser($user);

        $token = $this->getLoginToken($user['id'], [
                'sms_code' => $fields['smsCode'],
                'sms_token' => $fields['smsToken'],
                'client' => $client,
                'mobile' => $mobile,
            ]
        );

        $this->afterLogin($user, $token, $client);

        $this->getLogService()->info('sms', 'sms_login', "用户{$user['nickname']}通过短信快捷登录登录成功", ['userId' => $user['id']]);

        return [
            'token' => $token,
            'user' => $user,
        ];
    }

    private function createUser($clientIp, $client, $mobile, $request)
    {
        $nickname = substr(MathToolkit::uniqid(), 8, 16);
        while (!$this->getUserService()->isNicknameAvaliable($nickname)) {
            $nickname = MathToolkit::uniqid();
        }
        $password = PasswordGenerateToolkit::create('high');

        $newUser = [
            'mobile' => $mobile,
            'emailOrMobile' => $mobile,
            'nickname' => $nickname,
            'password' => $password,
            'registeredWay' => $client,
            'createdIp' => $clientIp,
        ];

        if ($this->isPluginInstalled('Drp')) {
            $newUser = DistributorCookieToolkit::setCookieTokenToFields($request->getHttpRequest(), $newUser, DistributorCookieToolkit::USER);
        }

        $user = $this->getAuthService()->register($newUser);
        $user['realPassword'] = $password;
        $user['loginTime'] = time();

        $this->getLogService()->info('sms', 'sms_login', "用户{$user['nickname']}通过短信快捷登录注册成功", ['userId' => $user['id']]);

        return $user;
    }

    private function sendRegisterSms($mobile, $userId, $nickname, $password)
    {
        $site = $this->getSettingService()->get('site', []);

        $templateParams = [
            'url' => $site['url'],
            'password' => $password,
        ];

        $smsParams = [
            'mobiles' => $mobile,
            'templateId' => SmsType::IMPORT_USER,
            'templateParams' => $templateParams,
            'tag' => SmsScenes::USER_REGISTER_SUCCESS,
        ];

        try {
            $this->getSDKSmsService()->sendToOne($smsParams);
            $this->getLogService()->info('sms', 'send_initial_password', "管理员给用户 {$nickname}($userId) 发送账号信息短信");
        } catch (\Exception $e) {
            $this->getLogService()->error('sms', 'send_initial_password', "管理员给用户 {$nickname}({$userId}) 发送账号信息短信失败：".$e->getMessage());
            throw $e;
        }
    }

    private function appendUser(&$user)
    {
        $profile = $this->getUserService()->getUserProfile($user['id']);
        $user = array_merge($profile, $user);

        if ($this->isPluginInstalled('vip')) {
            $vip = $this->getVipService()->getMemberByUserId($user['id']);
            $level = $this->getLevelService()->getLevel($vip['levelId']);
            if ($vip) {
                $user['vip'] = [
                    'levelId' => $vip['levelId'],
                    'vipName' => $level['name'],
                    'deadline' => date('c', $vip['deadline']),
                    'seq' => $level['seq'],
                ];
            } else {
                $user['vip'] = null;
            }
        }
        $user['following'] = $this->getUserService()->findUserFollowingCount($user['id']);
        $user['follower'] = $this->getUserService()->findUserFollowerCount($user['id']);
        $user['havePayPassword'] = $this->getAccountService()->isPayPasswordSetted($user['id']) ? 1 : -1;
    }

    private function getLoginToken($userId, $data = [])
    {
        $token = $this->getTokenService()->makeToken(MobileBaseController::TOKEN_TYPE, [
            'times' => 0,
            'duration' => TimeMachine::ONE_MONTH,
            'userId' => $userId,
            'data' => $data,
        ]);

        return $token['token'];
    }

    private function getClient($client, $userAgent)
    {
        if (!in_array($client, $this->supportClients)) {
            throw CommonException::ERROR_PARAMETER();
        }

        return 'app' == $client ? DeviceToolkit::getMobileDeviceType($userAgent) : $client;
    }

    private function checkAppVersionLimit(ApiRequest $request)
    {
        $userAgent = empty($request->headers) ? '' : $request->headers->get('User-Agent');
        if (AppVersionLimitToolkit::shouldLimit($userAgent)) {
            throw CommonException::APP_VERSION_TOO_LOW();
        }
    }

    private function checkMobileRegisterSetting()
    {
        if (!$this->getUserService()->isMobileRegisterMode()) {
            throw SettingException::FORBIDDEN_MOBILE_REGISTER();
        }
    }

    private function afterLogin($user, $newToken, $client)
    {
        // 记录登录时间
        $this->setCurrentUser($user);
        $this->getUserService()->markLoginInfo($client);

        // 登录后获取通知
        $this->getBatchNotificationService()->checkoutBatchNotification($user['id']);

        // 积分插件：在登录后加积分
        $this->getDispatcher()->dispatch('user.login', new Event($user));

        // 同一时间只有一个设备在线的要求
        $this->deleteTokens($user, $newToken);
    }

    private function deleteTokens($user, $newToken)
    {
        $delTokens = $this->getTokenService()->findTokensByUserIdAndType($user['id'], MobileBaseController::TOKEN_TYPE);
        if (empty($delTokens)) {
            return;
        }

        foreach ($delTokens as $delToken) {
            if ($delToken['token'] != $newToken) {
                $this->getTokenService()->destoryToken($delToken['token']);
            }
        }
    }

    private function setCurrentUser($user)
    {
        $currentUser = new CurrentUser();
        $currentUser = $currentUser->fromArray($user);
        $biz = $this->getBiz();
        $biz['user'] = $currentUser;
    }

    /**
     * @return LevelService
     */
    private function getLevelService()
    {
        return $this->service('VipPlugin:Vip:LevelService');
    }

    /**
     * @return VipService
     */
    private function getVipService()
    {
        return $this->service('VipPlugin:Vip:VipService');
    }

    /**
     * @return BatchNotificationService
     */
    private function getBatchNotificationService()
    {
        return $this->service('User:BatchNotificationService');
    }

    /**
     * @return LogService
     */
    private function getLogService()
    {
        return $this->service('System:LogService');
    }

    /**
     * @return TokenService
     */
    private function getTokenService()
    {
        return $this->service('User:TokenService');
    }

    /**
     * @return AuthService
     */
    private function getAuthService()
    {
        return $this->service('User:AuthService');
    }

    /**
     * @return UserService
     */
    private function getUserService()
    {
        return $this->service('User:UserService');
    }

    /**
     * @return AccountService
     */
    private function getAccountService()
    {
        return $this->service('Pay:AccountService');
    }

    protected function getSDKSmsService()
    {
        return $this->biz['ESCloudSdk.sms'];
    }

    private function getBizSms()
    {
        $biz = $this->getBiz();

        return $biz['biz_sms'];
    }

    private function getDispatcher()
    {
        $biz = $this->getBiz();

        return $biz['dispatcher'];
    }
}
