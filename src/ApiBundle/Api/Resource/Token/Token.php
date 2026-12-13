<?php

namespace ApiBundle\Api\Resource\Token;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use ApiBundle\Api\Util\AssetHelper;
use AppBundle\Common\AppVersionLimitToolkit;
use Biz\AI\Constant\AICompanionAssistantConfig;
use Biz\AI\Util\AgentToken;
use Biz\Common\CommonException;
use Biz\System\Service\LogService;
use Biz\User\Service\UserService;
use Codeages\Biz\Pay\Service\AccountService;

class Token extends AbstractResource
{
    const MOBILE_MODULE = 'mobile';

    const TOKEN_TYPE = 'mobile_login';

    public function add(ApiRequest $request)
    {
        $type = $request->request->get('type');
        $client = $request->request->get('client', '');
        $user = $this->getCurrentUser()->toArray();

        $this->checkAppVersionLimit($request);

        $expiredTime = time() + 3600 * 24 * 30;
        $token = $this->getUserService()->makeToken(self::TOKEN_TYPE, $user['id'], $expiredTime, ['client' => $client]);
        $refreshToken = $this->getUserService()->makeToken('refreshToken', $user['id'], time() + 3600 * 24 * 180, ['client' => $client]);

        $this->appendUser($user);
        $this->getUserService()->markLoginInfo($type);

        if ('app' == $client) {
            $this->getBatchNotificationService()->checkoutBatchNotification($user['id']);
            $this->deleteInvalidToken($user['id'], $token, $refreshToken);
        }
        $agentToken = (new AgentToken())->make();
        if (!empty($agentToken)) {
            $user['aiAgentToken'] = $agentToken;
            $user = array_merge($user, $this->getAssistantIdentity());
        }

        return [
            'token' => $token,
            'tokenExpire' => $expiredTime,
            'refreshToken' => $refreshToken,
            'user' => $user,
        ];
    }

    public function remove(ApiRequest $request, $token)
    {
        $user = $this->getCurrentUser()->toArray();

        $device = $this->getPushDeviceService()->getPushDeviceByUserId($user['id']);
        if (!empty($device)) {
            $device = $this->getPushDeviceService()->updatePushDevice($device['id'], ['userId' => 0]);
            $this->getPushDeviceService()->getPushSdk()->setDeviceActive($device['regId'], 0);
        }

        $this->getLogService()->info(self::MOBILE_MODULE, 'user_logout', '用户退出', ['userToken' => $user]);

        $this->getUserService()->deleteToken(self::TOKEN_TYPE, $user['loginToken']);

        return ['success' => true];
    }

    private function appendUser(&$user)
    {
        $profile = $this->getUserService()->getUserProfile($user['id']);
        $user = array_merge($profile, $user);

        if ($this->isPluginInstalled('vip')) {
            $vip = $this->service('VipPlugin:Vip:VipService')->getMemberByUserId($user['id']);
            if ($vip) {
                $level = $this->service('VipPlugin:Vip:LevelService')->getLevel($vip['levelId']);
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

        $storageSetting = $this->getSettingService()->get('storage');
        if (isset($storageSetting['video_fingerprint_content'])) {
            $fingerPrint = $this->getWebExtension()->getFingerprint();
            $user['fingerPrintSetting']['video_fingerprint_content'] = substr($fingerPrint, strpos($fingerPrint, '>') + 1, strrpos($fingerPrint, '<') - strlen($fingerPrint));
        }

        $user['havePayPassword'] = $this->getAccountService()->isPayPasswordSetted($user['id']) ? 1 : -1;

        return $user;
    }

    private function getAssistantIdentity()
    {
        $setting = $this->getSettingService()->get(AICompanionAssistantConfig::SETTING_NAME, []);
        $path = AICompanionAssistantConfig::DEFAULT_AVATAR_PATH;
        if (!empty($setting['assistantAvatar'])) {
            global $kernel;
            $webRoot = realpath($kernel->getRootDir().'/../web');
            if ($webRoot && is_file($webRoot.'/'.$setting['assistantAvatar'])) {
                $path = $setting['assistantAvatar'];
            }
        }

        return [
            'assistantName' => AICompanionAssistantConfig::getName($setting),
            'assistantAvatar' => AssetHelper::uriForPath('/'.ltrim($path, '/')),
        ];
    }

    protected function deleteInvalidToken($userId, $token, $refreshToken)
    {
        $delTokens = $this->getTokenService()->findTokensByUserIdAndType($userId, self::TOKEN_TYPE);
        $delRefreshTokens = $this->getTokenService()->findTokensByUserIdAndType($userId, 'refreshToken');
        $delTokens = array_merge($delTokens, $delRefreshTokens);
        foreach ($delTokens as $delToken) {
            if ($delToken['token'] != $token && $delToken['token'] != $refreshToken) {
                $this->getTokenService()->destoryToken($delToken['token']);
            }
        }
    }

    private function checkAppVersionLimit(ApiRequest $request)
    {
        $userAgent = empty($request->headers) ? '' : $request->headers->get('User-Agent');
        if (AppVersionLimitToolkit::shouldLimit($userAgent)) {
            throw CommonException::APP_VERSION_TOO_LOW();
        }
    }

    protected function getBatchNotificationService()
    {
        return $this->service('User:BatchNotificationService');
    }

    protected function getTokenService()
    {
        return $this->service('User:TokenService');
    }

    /**
     * @return \Biz\PushDevice\Service\Impl\PushDeviceServiceImpl
     */
    protected function getPushDeviceService()
    {
        return $this->service('PushDevice:PushDeviceService');
    }

    /**
     * @return LogService
     */
    private function getLogService()
    {
        return $this->service('System:LogService');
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
}
