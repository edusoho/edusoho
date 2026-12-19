<?php

namespace Topxia\Api\Util;

use AppBundle\Common\RemoteImage;
use AppBundle\Common\SafeHttpClient;
use Biz\Content\Service\FileService;
use Biz\System\Service\SettingService;
use Biz\User\Service\AuthService;
use Biz\User\Service\UserService;
use Symfony\Component\HttpFoundation\File\File;
use Topxia\Service\Common\ServiceKernel;

class UserUtil
{
    public function generateUser($type, $token, $oauthUser, $setData)
    {
        $registration = [];

        $randString = base_convert(sha1(uniqid(mt_rand(), true)), 16, 36);
        $oauthUser['name'] = preg_replace('/[^\x{4e00}-\x{9fa5}a-zA-z0-9_.]+/u', '', $oauthUser['name']);
        $oauthUser['name'] = str_replace(['-'], ['_'], $oauthUser['name']);

        if (empty($oauthUser['name'])) {
            $oauthUser['name'] = "{$type}".substr($randString, 9, 3);
        }

        $nameLength = mb_strlen($oauthUser['name'], 'utf-8');
        if ($nameLength > 10) {
            $oauthUser['name'] = mb_substr($oauthUser['name'], 0, 11, 'utf-8');
        }

        if (!empty($setData['nickname']) && !empty($setData['email'])) {
            $registration['nickname'] = $setData['nickname'];
            $registration['email'] = $setData['email'];
        } else {
            $nicknames = [];
            if (mb_strlen($oauthUser['name'], 'utf-8') < 4) {
                $oauthUser['name'] .= substr($randString, 0, 3);
            }
            $nicknames[] = $oauthUser['name'];
            $nicknames[] = mb_substr($oauthUser['name'], 0, 8, 'utf-8').substr($randString, 0, 3);
            $nicknames[] = mb_substr($oauthUser['name'], 0, 8, 'utf-8').substr($randString, 3, 3);
            $nicknames[] = mb_substr($oauthUser['name'], 0, 8, 'utf-8').substr($randString, 6, 3);

            foreach ($nicknames as $name) {
                if ($this->getUserService()->isNicknameAvaliable($name)) {
                    $registration['nickname'] = $name;
                    break;
                }
            }

            if (empty($registration['nickname'])) {
                return null;
            }

            $registration['email'] = 'u_'.substr($randString, 0, 12).'@edusoho.net';
        }
        $registration['password'] = substr(base_convert(sha1(uniqid(mt_rand(), true)), 16, 36), 0, 8);
        $registration['token'] = $token;
        $registration['createdIp'] = $oauthUser['createdIp'];
        $registration['type'] = $type;
        $registration['authid'] = $oauthUser['id'];

        if ('email_or_mobile' == $this->getSettingService()->get('auth.register_mode', 'email')) {
            $registration['emailOrMobile'] = $registration['email'];
            unset($registration['email']);
        }

        $user = $this->getAuthService()->register($registration, $type);

        return $user;
    }

    public function fillUserAttr($userId, $userInfo)
    {
        $user = $this->getUserService()->getUser($userId);
        if (!empty($userInfo['avatar'])) {
            $images = new RemoteImage(new SafeHttpClient());
            try {
                $original = $images->download($userInfo['avatar'], 10, false);
            } catch (\Exception $e) {
                return $user;
            }

            $fields = [];
            try {
                foreach (['large', 'medium', 'small'] as $type) {
                    $path = $original.'.'.$type.'.'.pathinfo($original, PATHINFO_EXTENSION);
                    try {
                        if (!copy($original, $path)) {
                            throw new \RuntimeException('Avatar copy failed');
                        }
                        $file = $this->getFileService()->uploadFile('user', new File($path));
                        $fields[] = ['type' => $type, 'id' => $file['id']];
                    } finally {
                        if (is_file($path)) {
                            @unlink($path);
                        }
                    }
                }
            } finally {
                @unlink($original);
            }
            $user = $this->getUserService()->changeAvatar($userId, $fields);
        }

        return $user;
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return ServiceKernel::instance()->createService('System:SettingService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return ServiceKernel::instance()->createService('User:UserService');
    }

    /**
     * @return AuthService
     */
    protected function getAuthService()
    {
        return ServiceKernel::instance()->createService('User:AuthService');
    }

    /**
     * @return FileService
     */
    protected function getFileService()
    {
        return ServiceKernel::instance()->createService('Content:FileService');
    }
}
