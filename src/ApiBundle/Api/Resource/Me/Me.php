<?php

namespace ApiBundle\Api\Resource\Me;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use ApiBundle\Api\Util\AssetHelper;
use Biz\AI\Constant\AICompanionAssistantConfig;
use Biz\AI\Util\AgentToken;
use Codeages\Biz\Pay\Service\AccountService;

class Me extends AbstractResource
{
    public function get(ApiRequest $request)
    {
        $user = $this->getUserService()->getUser($this->getCurrentUser()->getId());
        $this->appendUser($user);

        return $user;
    }

    public function update(ApiRequest $request)
    {
        $user = $this->getUserService()->getUser($this->getCurrentUser()->getId());
        $fields = $request->request->all();
        if (isset($fields['avatarId'])) {
            $user = $this->getUserService()->changeAvatarByFileId($user['id'], $fields['avatarId']);
        }
        $this->getUserService()->updateUserProfile($user['id'], $fields, false);
        $this->appendUser($user);

        return $user;
    }

    protected function appendUser(&$user)
    {
        $profile = $this->getUserService()->getUserProfile($user['id']);
        $user = array_merge($profile, $user);

        if ($this->isPluginInstalled('vip')) {
            $vip = $this->service('VipPlugin:Vip:VipService')->getMemberByUserId($user['id']);
            $level = $this->service('VipPlugin:Vip:LevelService')->getLevel($vip['levelId']);
            if ($vip) {
                $user['vip'] = [
                    'levelId' => $vip['levelId'],
                    'vipName' => $level['name'],
                    'deadline' => date('c', $vip['deadline']),
                    'seq' => $level['seq'],
                    'icon' => empty($level['icon']) ? AssetHelper::uriForPath('/assets/v2/img/vip/vip_icon_bronze.png') : AssetHelper::uriForPath($level['icon']),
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

        $agentToken = (new AgentToken())->make();
        if (!empty($agentToken)) {
            $user['aiAgentToken'] = $agentToken;
            $user = array_merge($user, $this->getAssistantIdentity());
        }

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

    protected function getUserService()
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
