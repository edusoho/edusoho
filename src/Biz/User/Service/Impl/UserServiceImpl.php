<?php

namespace Biz\User\Service\Impl;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\FileToolkit;
use AppBundle\Common\SimpleValidator;
use AppBundle\Common\StringToolkit;
use AppBundle\Common\TimeMachine;
use AppBundle\Component\OAuthClient\OAuthClientFactory;
use AppBundle\Integration\TokenRevocationNotifier;
use Biz\BaseService;
use Biz\Card\Service\CardService;
use Biz\Common\CommonException;
use Biz\Content\FileException;
use Biz\Content\Service\FileService;
use Biz\Coupon\Dao\CouponDao;
use Biz\Coupon\Service\CouponService;
use Biz\Org\OrgException;
use Biz\Org\Service\OrgService;
use Biz\Role\Service\RoleService;
use Biz\System\Service\IpBlacklistService;
use Biz\System\Service\LogService;
use Biz\System\Service\SettingService;
use Biz\System\SettingException;
use Biz\User\Dao\FriendDao;
use Biz\User\Dao\TokenDao;
use Biz\User\Dao\UserApprovalDao;
use Biz\User\Dao\UserBindDao;
use Biz\User\Dao\UserDao;
use Biz\User\Dao\UserFortuneLogDao;
use Biz\User\Dao\UserPayAgreementDao;
use Biz\User\Dao\UserProfileDao;
use Biz\User\Dao\UserSecureQuestionDao;
use Biz\User\Service\AuthService;
use Biz\User\Service\BlacklistService;
use Biz\User\Service\InviteRecordService;
use Biz\User\Service\NotificationService;
use Biz\User\Service\TokenService;
use Biz\User\Service\UserService;
use Biz\User\Support\PasswordValidator;
use Biz\User\Support\RoleHelper;
use Biz\User\UserException;
use Codeages\Biz\Framework\Event\Event;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Encoder\MessageDigestPasswordEncoder;
use Topxia\Service\Common\ServiceKernel;

class UserServiceImpl extends BaseService implements UserService
{
    public function getUser($id, $lock = false)
    {
        $user = $this->getUserDao()->get($id, ['lock' => $lock]);

        return !$user ? null : UserSerialize::unserialize($user);
    }

    public function updateUser($id, array $fields)
    {
        return $this->getUserDao()->update($id, $fields);
    }

    public function getUserAndProfile($id)
    {
        $user = $this->getUserDao()->get($id);

        if (!empty($user)) {
            $profile = $this->getProfileDao()->get($id);
            $user = array_merge($user, $profile);
        }

        return $user;
    }

    public function countUsers(array $conditions)
    {
        $conditions = $this->prepareUserSearchConditions($conditions);

        if (isset($conditions['nickname'])) {
            $conditions['nickname'] = strtoupper($conditions['nickname']);
        }

        return $this->getUserDao()->count($conditions);
    }

    public function searchUsers(array $conditions, array $orderBy, $start, $limit, $columns = [])
    {
        $conditions = $this->prepareUserSearchConditions($conditions);

        if (isset($conditions['nickname'])) {
            $conditions['nickname'] = strtoupper($conditions['nickname']);
        }

        $users = $this->getUserDao()->search($conditions, $orderBy, $start, $limit, $columns);

        return UserSerialize::unserializes($users);
    }

    private function prepareUserSearchConditions(array $conditions)
    {
        if (!empty($conditions['keyword']) && !empty($conditions['keywordType']) && 'truename' == $conditions['keywordType']) {
            $conditions['truename'] = $conditions['keyword'];
            unset($conditions['keywordType'], $conditions['keyword']);
        }

        if (empty($conditions['truename'])) {
            return $conditions;
        }

        $truenameUserIds = $this->findUserIdsByProfileTruename($conditions['truename']);
        unset($conditions['truename']);

        if (isset($conditions['userIds'])) {
            $conditions['userIds'] = array_values(array_intersect($conditions['userIds'], $truenameUserIds));
        } else {
            $conditions['userIds'] = $truenameUserIds;
        }

        if (empty($conditions['userIds'])) {
            $conditions['userIds'] = [-1];
        }

        return $conditions;
    }

    public function changeRawPassword($id, $rawPassword)
    {
        if (empty($rawPassword)) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $this->getUserDao()->update($id, $rawPassword);

        $this->refreshLoginSecurityFields($user['id'], $this->getCurrentUser()->currentIp);

        return true;
    }

    public function updateUserForDestroyedAccount($userId, $destroyedId)
    {
        $user = $this->getUser($userId);
        $userFields = [
            'nickname' => '注销ID_'.$destroyedId,
            'email' => $this->generateEmail($user),
            'emailVerified' => 0,
            'verifiedMobile' => '',
            'smallAvatar' => '',
            'mediumAvatar' => '',
            'largeAvatar' => '',
            'destroyed' => 1,
        ];

        $userProfile = [
            'idcard' => '',
            'mobile' => '',
        ];
        $this->getProfileDao()->update($userId, $userProfile);
        $this->changeUserRoles($userId, ['ROLE_USER']);

        return $this->getUserDao()->update($userId, $userFields);
    }

    public function deleteUserBindByUserId($userId)
    {
        return $this->getUserBindDao()->deleteByToId($userId);
    }

    public function searchUserProfileCount(array $conditions)
    {
        return $this->getProfileDao()->count($conditions);
    }

    public function searchApprovalsCount(array $conditions)
    {
        $conditions = $this->_prepareApprovalConditions($conditions);

        return $this->getUserApprovalDao()->count($conditions);
    }

    public function searchTokenCount($conditions)
    {
        return $this->getUserTokenDao()->count($conditions);
    }

    public function findUserLikeNickname($nickname)
    {
        return $this->getUserDao()->findUserLikeNickname($nickname);
    }

    public function hideUserNickname($user)
    {
        if (empty($user)) {
            return;
        }
        // 判断用户名长度并进行处理
        if (2 == mb_strlen($user['nickname'], 'UTF-8')) {
            // 如果用户名是两个字，显示第一个字并用 '*' 代替第二个字
            $user['nickname'] = mb_substr($user['nickname'], 0, 1).'*';
        } elseif (mb_strlen($user['nickname'], 'UTF-8') > 2) {
            // 如果用户名超过两个字，显示第一个字和最后一个字，中间字用 '*' 替代
            $firstChar = mb_substr($user['nickname'], 0, 1);
            $lastChar = mb_substr($user['nickname'], -1, 1);
            $user['nickname'] = $firstChar.str_repeat('*', mb_strlen($user['nickname'], 'UTF-8') - 2).$lastChar;
        }

        return $user;
    }

    public function findUserFollowing($userId, $start, $limit)
    {
        $friends = $this->getFriendDao()->searchByFromId($userId, $start, $limit);
        $ids = ArrayToolkit::column($friends, 'toId');

        return $this->findUsersByIds($ids);
    }

    public function findAllUserFollowing($userId)
    {
        $friends = $this->getFriendDao()->findFollowingsByFromId($userId);
        $ids = ArrayToolkit::column($friends, 'toId');

        return $this->findUsersByIds($ids);
    }

    public function findUserFollowingCount($userId)
    {
        return $this->getFriendDao()->count(['fromId' => $userId]);
    }

    public function findUserFollowers($userId, $start, $limit)
    {
        $friends = $this->getFriendDao()->searchByToId($userId, $start, $limit);
        $ids = ArrayToolkit::column($friends, 'fromId');

        return $this->findUsersByIds($ids);
    }

    public function findUserFollowerCount($userId)
    {
        return $this->getFriendDao()->count(['toId' => $userId]);
    }

    public function findAllUserFollower($userId)
    {
        $friends = $this->getFriendDao()->findFollowersByToId($userId);
        $ids = ArrayToolkit::column($friends, 'fromId');

        return $this->findUsersByIds($ids);
    }

    public function findFriendCount($userId)
    {
        $friends = $this->getFriendDao()->search(
            ['fromId' => $userId, 'pair' => 1],
            null,
            0,
            PHP_INT_MAX
        );
        $ids = ArrayToolkit::column($friends, 'toId');
        if (empty($ids)) {
            return 0;
        }

        return $this->getUserDao()->count(['userIds' => $ids, 'destroyed' => 0]);
    }

    public function getSimpleUser($id)
    {
        $user = $this->getUser($id);

        $simple = [];

        $simple['id'] = $user['id'];
        $simple['nickname'] = $user['nickname'];
        $simple['title'] = $user['title'];
        $simple['avatar'] = $this->getFileService()->parseFileUri($user['smallAvatar']);

        return $simple;
    }

    public function countUsersByLessThanCreatedTime($endTime)
    {
        return $this->getUserDao()->countByLessThanCreatedTime($endTime);
    }

    public function getUserProfile($id)
    {
        return $this->getProfileDao()->get($id);
    }

    public function getUserByNickname($nickname)
    {
        $user = $this->getUserDao()->getByNickname($nickname);

        return !$user ? null : UserSerialize::unserialize($user);
    }

    public function getUnDstroyedUserByNickname($nickname)
    {
        $user = $this->getUserDao()->getUnDestroyedUserByNickname($nickname);

        return !$user ? null : UserSerialize::unserialize($user);
    }

    public function getUnDstroyedUserByNickNameOrVerifiedMobile($value)
    {
        $user = $this->getUserDao()->getUnDstroyedUserByNickNameOrVerifiedMobile($value);

        return !$user ? null : UserSerialize::unserialize($user);
    }

    public function getUserByLoginField($keyword, $isFilterDestroyed = false)
    {
        if (SimpleValidator::email($keyword)) {
            $user = $this->getUserDao()->getByEmail($keyword);
        } elseif (SimpleValidator::mobile($keyword)) {
            $user = $this->getUserDao()->getByVerifiedMobile($keyword);
        } else {
            $user = $this->getUserDao()->getByNickname($keyword);
        }

        if (isset($user['type']) && 'system' == $user['type']) {
            return null;
        }

        if ($isFilterDestroyed && 1 == $user['destroyed']) {
            return null;
        }

        return !$user ? null : UserSerialize::unserialize($user);
    }

    public function getUserByLoginTypeAndField($loginType, $loginValue)
    {
        switch ($loginType) {
            case 'email':
                $user = $this->getUserDao()->getByEmail($loginValue);
                break;
            case 'mobile':
                $user = $this->getUserDao()->getByVerifiedMobile($loginValue);
                break;
            case 'username':
                $user = $this->getUserDao()->getByNickname($loginValue);
                break;
            default:
                throw $this->createInvalidArgumentException('Identify Type Invalid');
        }

        if ((isset($user['type']) && 'system' == $user['type']) || (!empty($user['locked']))) {
            return null;
        }

        return !$user ? null : UserSerialize::unserialize($user);
    }

    public function getUserByVerifiedMobile($mobile)
    {
        if (empty($mobile)) {
            return null;
        }
        $user = $this->getUserDao()->getByVerifiedMobile($mobile);

        return !$user ? null : UserSerialize::unserialize($user);
    }

    public function countUsersByMobileNotEmpty()
    {
        return $this->getUserDao()->countByMobileNotEmpty();
    }

    public function countUserHasMobile($needVerified = false)
    {
        if ($needVerified) {
            $count = $this->countUsers([
                'locked' => 0,
                'hasVerifiedMobile' => true,
            ]);
        } else {
            $count = $this->countUsersByMobileNotEmpty();
        }

        return $count;
    }

    public function findUsersHasMobile($start, $limit, $needVerified = false)
    {
        $conditions = [
            'locked' => 0,
        ];
        $orderBy = ['createdTime' => 'ASC'];
        if ($needVerified) {
            $conditions['hasVerifiedMobile'] = true;
            $users = $this->searchUsers($conditions, $orderBy, $start, $limit);
        } else {
            $users = $this->getUserDao()->findUnlockedUsersWithMobile($start, $limit);
        }

        return $users;
    }

    public function getUserByEmail($email)
    {
        if (empty($email)) {
            return null;
        }

        $user = $this->getUserDao()->getByEmail($email);

        return !$user ? null : UserSerialize::unserialize($user);
    }

    public function getUserByScrmUuid($scrmUuid)
    {
        if (empty($scrmUuid)) {
            return null;
        }
        $user = $this->getUserDao()->getByScrmUuid($scrmUuid);

        return !$user ? null : UserSerialize::unserialize($user);
    }

    public function findUsersByIds(array $ids)
    {
        $users = UserSerialize::unserializes(
            $this->getUserDao()->findByIds($ids)
        );

        return ArrayToolkit::index($users, 'id');
    }

    public function findUnDestroyedUsersByIds($ids)
    {
        $users = UserSerialize::unserializes(
            $this->getUserDao()->findUnDestroyedUsersByIds($ids)
        );

        return ArrayToolkit::index($users, 'id');
    }

    public function findUserProfilesByIds(array $ids)
    {
        $userProfiles = $this->getProfileDao()->findByIds($ids);

        return ArrayToolkit::index($userProfiles, 'id');
    }

    public function findUpdateUserProfilesByIds(array $ids)
    {
        return $this->getProfileDao()->findByIds($ids);
    }

    public function searchUserProfiles(array $conditions, array $orderBy, $start, $limit, $columns = [])
    {
        $profiles = $this->getProfileDao()->search($conditions, $orderBy, $start, $limit, $columns);

        return $profiles;
    }

    public function searchApprovals(array $conditions, array $orderBy, $start, $limit)
    {
        $conditions = $this->_prepareApprovalConditions($conditions);
        $approvals = $this->getUserApprovalDao()->search($conditions, $orderBy, $start, $limit);

        return $approvals;
    }

    public function setEmailVerified($userId)
    {
        $this->getUserDao()->update($userId, ['emailVerified' => 1]);
        $user = $this->getUser($userId);
        $this->dispatchEvent('email.verify', new Event($user));
    }

    public function changeNickname($userId, $nickname)
    {
        $user = $this->getUser($userId);

        if (empty($user)) {
            $user = $this->getUserByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        if (!SimpleValidator::nickname($nickname)) {
            $this->createNewException(UserException::NICKNAME_INVALID());
        }

        $existUser = $this->getUserDao()->getByNickname($nickname);

        if ($existUser && $existUser['id'] != $userId) {
            $this->createNewException(UserException::NICKNAME_EXISTED());
        }

        $updatedUser = $this->getUserDao()->update($userId, ['nickname' => $nickname]);
        $this->dispatchEvent('user.change_nickname', new Event($updatedUser, ['oldNickname' => $user['nickname']]));
    }

    public function changeUserOrg($userId, $orgCode)
    {
        $user = $this->getUser($userId);
        if (empty($user) || ($user['orgCode'] == $orgCode)) {
            return [];
        }

        if (empty($orgCode)) {
            $fields = ['orgCode' => '1.', 'orgId' => 1];
        } else {
            $org = $this->getOrgService()->getOrgByOrgCode($orgCode);
            if (empty($org)) {
                $this->createNewException(OrgException::NOTFOUND_ORG());
            }
            $fields = ['orgCode' => $org['orgCode'], 'orgId' => $org['id']];
        }

        $user = $this->getUserDao()->update($userId, $fields);

        return $user;
    }

    public function batchUpdateOrg($userIds, $orgCode)
    {
        if (!is_array($userIds)) {
            $userIds = [$userIds];
        }
        $fields = $this->fillOrgId(['orgCode' => $orgCode]);

        foreach ($userIds as $userId) {
            $this->getUserDao()->update($userId, $fields);
        }
    }

    public function changeEmail($userId, $email)
    {
        if (!SimpleValidator::email($email)) {
            $this->createNewException(UserException::EMAIL_INVALID());
        }

        $user = $this->getUserDao()->getByEmail($email);

        if ($user && $user['id'] != $userId) {
            $this->createNewException(UserException::EMAIL_EXISTED());
        }

        $updatedUser = $this->getUserDao()->update($userId, ['email' => $email]);
        $this->dispatchEvent('user.change_email', new Event($updatedUser));

        return $updatedUser;
    }

    public function changeAvatar($userId, $data)
    {
        $user = $this->getUser($userId);

        if (empty($user)) {
            $user = $this->getUserByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $fileIds = ArrayToolkit::column($data, 'id');
        $files = $this->getFileService()->getFilesByIds($fileIds);

        if (empty($files)) {
            $this->createNewException(FileException::FILE_NOT_FOUND());
        }

        $files = ArrayToolkit::index($files, 'id');
        $fileIds = ArrayToolkit::index($data, 'type');

        $fields = [
            'smallAvatar' => $files[$fileIds['small']['id']]['uri'],
            'mediumAvatar' => $files[$fileIds['medium']['id']]['uri'],
            'largeAvatar' => $files[$fileIds['large']['id']]['uri'],
        ];

        $oldAvatars = [
            'smallAvatar' => $user['smallAvatar'] ? $user['smallAvatar'] : null,
            'mediumAvatar' => $user['mediumAvatar'] ? $user['mediumAvatar'] : null,
            'largeAvatar' => $user['largeAvatar'] ? $user['largeAvatar'] : null,
        ];

        $oldAvatarFiles = $this->getFileService()->findFilesByUris(array_values($oldAvatars));

        foreach ($oldAvatarFiles as $oldAvatarFile) {
            if ($this->canManageAvatarFile($userId, $oldAvatarFile)) {
                $this->getFileService()->deleteFileByUri($oldAvatarFile['uri']);
            }
        }

        $user = $this->getUserDao()->update($userId, $fields);
        $this->dispatchEvent('user.change_avatar', new Event($user));

        return UserSerialize::unserialize($user);
    }

    public function changeAssistantQrCode($userId, $data)
    {
        $user = $this->getUser($userId);

        if (empty($user)) {
            $user = $this->getUserByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $fileIds = ArrayToolkit::column($data, 'id');
        $files = $this->getFileService()->getFilesByIds($fileIds);

        if (empty($files)) {
            $this->createNewException(FileException::FILE_NOT_FOUND());
        }

        $files = ArrayToolkit::index($files, 'id');
        $fileIds = ArrayToolkit::index($data, 'type');

        $fields = [
            'weChatQrCode' => $files[$fileIds['large']['id']]['uri'],
        ];

        $oldQrCodes = [
            'weChatQrCode' => $user['weChatQrCode'] ? $user['weChatQrCode'] : null,
        ];

        $oldQrCodeFiles = $this->getFileService()->findFilesByUris(array_values($oldQrCodes));

        foreach ($oldQrCodeFiles as $oldQrCodeFile) {
            if ($this->canManageAvatarFile($userId, $oldQrCodeFile)) {
                $this->getFileService()->deleteFileByUri($oldQrCodeFile['uri']);
            }
        }

        $user = $this->getUserDao()->update($userId, $fields);
        $this->dispatchEvent('user.change_avatar', new Event($user));

        return UserSerialize::unserialize($user);
    }

    public function changeAvatarByFileId($userId, $fileId)
    {
        if (empty($fileId)) {
            $this->createNewException(FileException::FILE_NOT_FOUND());
        }
        list($pictureUrl, $naturalSize, $scaledSize) = $this->getFileService()->getImgFileMetaInfo($fileId, 270, 270);

        $options = $this->createImgCropOptions($naturalSize, $scaledSize);
        $record = $this->getFileService()->getFile($fileId);
        if (empty($record)) {
            $this->createNewException(FileException::FILE_NOT_FOUND());
        }
        $parsed = $this->getFileService()->parseFileUri($record['uri']);

        $filePaths = FileToolKit::cropImages($parsed['fullpath'], $options);

        $fields = [];
        foreach ($filePaths as $key => $filePath) {
            $file = $this->getFileService()->uploadFile('user', new File($filePath));
            $fields[] = [
                'type' => $key,
                'id' => $file['id'],
            ];
        }

        if (isset($options['deleteOriginFile']) && 0 == $options['deleteOriginFile']) {
            $fields[] = [
                'type' => 'origin',
                'id' => $record['id'],
            ];
        } else {
            $this->getFileService()->deleteFileByUri($record['uri']);
        }

        if (empty($fields)) {
            $this->createNewException(FileException::FILE_HANDLE_ERROR());
        }

        return $this->changeAvatar($userId, $fields);
    }

    private function createImgCropOptions($naturalSize, $scaledSize)
    {
        $options = [];

        $options['x'] = 0;
        $options['y'] = 0;
        $options['x2'] = $scaledSize->getWidth();
        $options['y2'] = $scaledSize->getHeight();
        $options['w'] = $naturalSize->getWidth();
        $options['h'] = $naturalSize->getHeight();

        $options['imgs'] = [];
        $options['imgs']['large'] = [200, 200];
        $options['imgs']['medium'] = [120, 120];
        $options['imgs']['small'] = [48, 48];
        $options['width'] = $naturalSize->getWidth();
        $options['height'] = $naturalSize->getHeight();

        return $options;
    }

    public function updateUserUpdatedTime($id)
    {
        return $this->getUserDao()->update($id, []);
    }

    public function setUserScrmUuid($userId, $scrmUuid)
    {
        return $this->getUserDao()->update($userId, ['scrmUuid' => $scrmUuid]);
    }

    public function setUserScrmStaffId($userId, $scrmStaffId)
    {
        return $this->getUserDao()->update($userId, ['scrmStaffId' => $scrmStaffId]);
    }

    public function changeAvatarFromImgUrl($userId, $imgUrl, $options = [])
    {
        $filePath = $this->getKernel()->getParameter('topxia.upload.public_directory').'/tmp/'.$userId.'_'.time().'.jpg';

        $mock = isset($options['mock']) ? $options['mock'] : false;
        $filePath = FileToolkit::downloadImg($imgUrl, $filePath, $mock);

        $file = new File($filePath);

        $groupCode = 'tmp';
        $imgs = [
            'large' => ['200', '200'],
            'medium' => ['120', '120'],
            'small' => ['48', '48'],
        ];
        $options = array_merge($options, [
            'x' => '0',
            'y' => '0',
            'x2' => '200',
            'y2' => '200',
            'w' => '200',
            'h' => '200',
            'width' => '200',
            'height' => '200',
            'imgs' => $imgs,
        ]);

        if (empty($options['group'])) {
            $options['group'] = 'default';
        }

        $record = $this->getFileService()->addFile($groupCode, $file);
        $parsed = $this->getFileService()->parseFileUri($record['uri']);
        $filePaths = FileToolkit::cropImages($parsed['fullpath'], $options);

        $fields = [];

        foreach ($filePaths as $key => $value) {
            $file = $this->getFileService()->addFile($options['group'], new File($value));
            $fields[] = [
                'type' => $key,
                'id' => $file['id'],
            ];
        }

        if (isset($options['deleteOriginFile']) && 0 == $options['deleteOriginFile']) {
            $fields[] = [
                'type' => 'origin',
                'id' => $record['id'],
            ];
        } else {
            $this->getFileService()->deleteFileByUri($record['uri']);
        }

        return $this->changeAvatar($userId, $fields);
    }

    public function isNicknameAvaliable($nickname)
    {
        if (empty($nickname)) {
            return false;
        }

        $user = $this->getUserDao()->getByNickname($nickname);

        return empty($user) ? true : false;
    }

    public function isEmailAvaliable($email)
    {
        if (empty($email)) {
            return false;
        }

        $user = $this->getUserDao()->getByEmail($email);

        return empty($user) ? true : false;
    }

    public function isMobileAvaliable($mobile)
    {
        if (empty($mobile)) {
            return false;
        }

        $user = $this->getUserDao()->getByVerifiedMobile($mobile);

        return empty($user) ? true : false;
    }

    public function changePassword($id, $password)
    {
        $user = $this->getUser($id) ?: $this->getUserByUUID($id);
        if (empty($user)) {
            $this->createNewException(UserException::NOTFOUND_USER());
        }

        if (empty($password)) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $needStrongPassword = RoleHelper::isStaff($user['roles']);
        if ($needStrongPassword) {
            if (!PasswordValidator::validateStrong($password)) {
                $this->createNewException(UserException::STAFF_PASSWORD_REQUIRE_STRONG());
            }
        } else {
            if (!PasswordValidator::validate($password)) {
                $this->createNewException(UserException::PASSWORD_INVALID());
            }
        }

        $salt = base_convert(sha1(uniqid(mt_rand(), true)), 16, 36);

        $fields = [
            'salt' => $salt,
            'password' => $this->getPasswordEncoder()->encodePassword($password, $salt),
            'passwordUpgraded' => PasswordValidator::getLevel($password),
        ];

        $updatePass = $this->getUserDao()->update($id, $fields);

        $this->refreshLoginSecurityFields($user['id'], $this->getCurrentUser()->currentIp);

        $this->dispatchEvent('user.change_password', new Event($updatePass));

        return true;
    }

    public function changePayPassword($userId, $newPayPassword)
    {
        if (empty($newPayPassword)) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $user = $this->getUser($userId);

        if (empty($user)) {
            $user = $this->getUserByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $payPasswordSalt = base_convert(sha1(uniqid(mt_rand(), true)), 16, 36);

        $fields = [
            'payPasswordSalt' => $payPasswordSalt,
            'payPassword' => $this->getPasswordEncoder()->encodePassword($newPayPassword, $payPasswordSalt),
        ];

        $this->getUserDao()->update($userId, $fields);

        return true;
    }

    public function isMobileUnique($mobile)
    {
        $count = $this->countUsers(['wholeVerifiedMobile' => $mobile]);

        if ($count > 0) {
            return false;
        }

        return true;
    }

    public function changeMobile($id, $mobile)
    {
        if (empty($mobile)) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $user = $this->getUser($id) ?: $this->getUserByUUID($id);

        if (empty($user)) {
            $this->createNewException(UserException::NOTFOUND_USER());
        }

        $userGetByMobile = $this->getUserDao()->getByVerifiedMobile($mobile);
        if ($userGetByMobile && $userGetByMobile['id'] !== $user['id']) {
            $this->createNewException(UserException::MOBILE_EXISTED());
        }

        $fields = [
            'verifiedMobile' => $mobile,
        ];

        $this->getUserDao()->update($id, $fields);
        $this->updateUserProfile($id, [
            'mobile' => $mobile,
        ]);

        $this->dispatchEvent('user.change_mobile', new Event($user));

        return true;
    }

    public function verifyInSaltOut($in, $salt, $out)
    {
        return $out == $this->getPasswordEncoder()->encodePassword($in, $salt);
    }

    public function verifyPassword($id, $password)
    {
        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        return $this->verifyInSaltOut($password, $user['salt'], $user['password']);
    }

    public function verifyPayPassword($id, $payPassword)
    {
        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        return $this->verifyInSaltOut($payPassword, $user['payPasswordSalt'], $user['payPassword']);
    }

    public function parseRegistration($registration)
    {
        $mode = $this->getRegisterMode();

        if ('email_or_mobile' == $mode) {
            if (!empty($registration['emailOrMobile'])) {
                if (SimpleValidator::email($registration['emailOrMobile'])) {
                    $registration['email'] = $registration['emailOrMobile'];
                    $registration['type'] = isset($registration['type']) ? $registration['type'] : 'web_email';
                } elseif (SimpleValidator::mobile($registration['emailOrMobile'])) {
                    $registration['mobile'] = $registration['emailOrMobile'];
                    $registration['verifiedMobile'] = $registration['emailOrMobile'];
                    $registration['type'] = isset($registration['type']) ? $registration['type'] : 'web_mobile';
                } else {
                    $this->createNewException(UserException::MOBILE_OR_EMAIL_INVALID());
                }
            } else {
                $this->createNewException(UserException::MOBILE_OR_EMAIL_INVALID());
            }
        } elseif ('mobile' == $mode) {
            if (!empty($registration['mobile'])) {
                if (SimpleValidator::mobile($registration['mobile'])) {
                    $registration['verifiedMobile'] = $registration['mobile'];
                    $registration['type'] = isset($registration['type']) ? $registration['type'] : 'web_mobile';
                } else {
                    $this->createNewException(UserException::MOBILE_INVALID());
                }
            } else {
                $this->createNewException(UserException::MOBILE_INVALID());
            }
        } else {
            $registration['type'] = isset($registration['type']) ? $registration['type'] : 'web_email';

            return $registration;
        }

        return $registration;
    }

    public function isMobileRegisterMode()
    {
        $authSetting = $this->getSettingService()->get('auth');
        if (isset($authSetting['register_enabled']) && 'closed' === $authSetting['register_enabled']) {
            return false;
        }

        return !empty($authSetting['register_mode']) && (('email_or_mobile' == $authSetting['register_mode']) || ('mobile' == $authSetting['register_mode']));
    }

    /**
     * email, email_or_mobile, mobile, null.
     */
    private function getRegisterMode()
    {
        $authSetting = $this->getSettingService()->get('auth');

        if (isset($authSetting['register_mode'])) {
            return $authSetting['register_mode'];
        } else {
            return null;
        }
    }

    protected function getRandomChar()
    {
        return base_convert(sha1(uniqid(mt_rand(), true)), 16, 36);
    }

    protected function validateNickname($nickname)
    {
        if (!SimpleValidator::nickname($nickname)) {
            $this->createNewException(UserException::NICKNAME_INVALID());
        }
    }

    public function initSystemUsers()
    {
        $users = [
            [
                'type' => 'system',
                'roles' => ['ROLE_USER', 'ROLE_SUPER_ADMIN'],
            ],
        ];
        foreach ($users as $user) {
            $existsUser = $this->getUserDao()->getUserByType($user['type']);

            if (!empty($existsUser)) {
                continue;
            }

            $user['nickname'] = $this->generateNickname($user).'(系统用户)';
            $user['emailVerified'] = 1;
            $user['orgId'] = 1;
            $user['orgCode'] = '1.';
            $user['password'] = $this->getRandomChar();
            $user['email'] = $this->generateEmail($user);
            $user['salt'] = base_convert(sha1(uniqid(mt_rand(), true)), 16, 36);
            $user['password'] = $this->getPasswordEncoder()->encodePassword($user['password'], $user['salt']);
            $user = UserSerialize::unserialize(
                $this->getUserDao()->create(UserSerialize::serialize($user))
            );

            $profile = [];
            $profile['id'] = $user['id'];
            $this->getProfileDao()->create($profile);
        }
    }

    public function getUserByType($type)
    {
        return $this->getUserDao()->getUserByType($type);
    }

    public function findUserByType($type)
    {
        return $this->getUserDao()->findUserByType($type);
    }

    public function getUserByUUID($uuid)
    {
        return $this->getUserDao()->getByUUID($uuid);
    }

    /**
     * @registration type属性使用了原先的 $type 参数, 不填，则为default （原先的接口参数为 $registration, $type)
     *
     * @param $registerTypes 数组，可以是多个类型的组合
     *   类型范围  email, mobile, binder(第三方登录)
     */
    public function register($registration, $registerTypes = ['email'])
    {
        $register = $this->biz['user.register']->createRegister($registerTypes);

        list($user, $inviteUser) = $register->register($registration);

        if (!empty($inviteUser)) {
            $this->dispatchEvent(
                'user.register',
                new Event(['userId' => $user['id'], 'inviteUserId' => $inviteUser['id']])
            );
        }

        $this->dispatchEvent('user.registered', new Event($user));

        return $user;
    }

    public function generateNickname($registration, $maxLoop = 100)
    {
        $rawNickname = isset($registration['nickname']) ? $registration['nickname'] : '';
        if (!empty($rawNickname)) {
            $rawNickname = preg_replace('/[^\x{4e00}-\x{9fa5}a-zA-z0-9_.]+/u', '', $rawNickname);
            $rawNickname = str_replace(['-'], ['_'], $rawNickname);

            if (!SimpleValidator::nickname($rawNickname)) {
                $rawNickname = '';
            }
            if ($this->isNicknameAvaliable($rawNickname)) {
                return $rawNickname;
            }
        }

        if (empty($rawNickname)) {
            $rawNickname = 'user';
        }
        $rawLen = (strlen($rawNickname) + mb_strlen($rawNickname, 'utf-8')) / 2;
        if ($rawLen > 12) {
            $rawNickname = substr($rawNickname, 0, -6);
        }
        for ($i = 0; $i < $maxLoop; ++$i) {
            $nickname = $rawNickname.substr($this->getRandomChar(), 0, 6);

            if ($this->isNicknameAvaliable($nickname)) {
                break;
            }
        }

        return $nickname;
    }

    public function generateEmail($registration, $maxLoop = 100)
    {
        for ($i = 0; $i < $maxLoop; ++$i) {
            $registration['email'] = 'user_'.substr($this->getRandomChar(), 0, 9).'@edusoho.net';

            if ($this->isEmailAvaliable($registration['email'])) {
                break;
            }
        }

        return $registration['email'];
    }

    public function importUpdateEmail($users)
    {
        $this->beginTransaction();
        try {
            for ($i = 0, $iMax = count($users); $i < $iMax; ++$i) {
                $member = $this->getUserDao()->getByEmail($users[$i]['email']);
                $member = UserSerialize::unserialize($member);
                $this->changePassword($member['id'], trim($users[$i]['password']));
                $this->updateUserProfile($member['id'], $users[$i]);
            }

            $this->commit();
        } catch (\Exception $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function updateUserProfile($id, $fields, $strict = true)
    {
        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $fields = ArrayToolkit::filter($fields, [
            'truename' => '',
            'gender' => 'secret',
            'iam' => '',
            'idcard' => '',
            'birthday' => null,
            'city' => '',
            'mobile' => '',
            'qq' => '',
            'school' => '',
            'class' => '',
            'company' => '',
            'job' => '',
            'signature' => '',
            'title' => '',
            'about' => '',
            'weibo' => '',
            'weixin' => '',
            'site' => '',
            'isWeiboPublic' => '',
            'isWeixinPublic' => '',
            'isQQPublic' => '',
            'intField1' => null,
            'intField2' => null,
            'intField3' => null,
            'intField4' => null,
            'intField5' => null,
            'dateField1' => null,
            'dateField2' => null,
            'dateField3' => null,
            'dateField4' => null,
            'dateField5' => null,
            'floatField1' => null,
            'floatField2' => null,
            'floatField3' => null,
            'floatField4' => null,
            'floatField5' => null,
            'textField1' => '',
            'textField2' => '',
            'textField3' => '',
            'textField4' => '',
            'textField5' => '',
            'textField6' => '',
            'textField7' => '',
            'textField8' => '',
            'textField9' => '',
            'textField10' => '',
            'varcharField1' => '',
            'varcharField2' => '',
            'varcharField3' => '',
            'varcharField4' => '',
            'varcharField5' => '',
            'varcharField6' => '',
            'varcharField7' => '',
            'varcharField8' => '',
            'varcharField9' => '',
            'varcharField10' => '',
            'selectField1' => '',
            'selectField2' => '',
            'selectField3' => '',
            'selectField4' => '',
            'selectField5' => '',
        ]);
        if (empty($fields)) {
            return $this->getProfileDao()->get($id);
        }
        if (isset($fields['title'])) {
            $fields['title'] = $this->pregReplace($fields['title']);
            $this->getUserDao()->update($id, ['title' => $fields['title']]);
            $this->dispatchEvent('user.update', new Event(['user' => $user, 'fields' => $fields]));
        }

        unset($fields['title']);
        if (!empty($fields['truename'])) {
            $fields['truename'] = $this->pregReplace($fields['truename']);
        }

        if (!empty($fields['company'])) {
            $fields['company'] = $this->pregReplace($fields['company']);
        }

        if (!empty($fields['signature'])) {
            $fields['signature'] = $this->pregReplace($fields['signature']);
        }

        if (!empty($fields['job'])) {
            $fields['job'] = $this->pregReplace($fields['job']);
        }

        if (!empty($fields['gender']) && !in_array($fields['gender'], ['male', 'female', 'secret'])) {
            $this->createNewException(UserException::GENDER_INVALID());
        }

        if (!empty($fields['birthday']) && !SimpleValidator::date($fields['birthday'])) {
            $this->createNewException(UserException::BIRTHDAY_INVALID());
        }

        if (!empty($fields['mobile']) && !SimpleValidator::mobile($fields['mobile'])) {
            $this->createNewException(UserException::MOBILE_INVALID());
        }

        if (!empty($fields['qq']) && !SimpleValidator::qq($fields['qq'])) {
            $this->createNewException(UserException::QQ_INVALID());
        }

        if (!empty($fields['weixin']) && !SimpleValidator::weixin($fields['weixin'])) {
            $this->createNewException(UserException::WEIXIN_INVALID());
        }

        if (!empty($fields['about'])) {
            $fields['about'] = $this->purifyHtml($fields['about'], $this->biz['user']->isAdmin());
        }

        if (!empty($fields['site']) && !SimpleValidator::site($fields['site'])) {
            $this->createNewException(UserException::SITE_INVALID());
        }
        if (!empty($fields['weibo']) && !SimpleValidator::site($fields['weibo'])) {
            $this->createNewException(UserException::WEIBO_INVALID());
        }
        if (!empty($fields['blog']) && !SimpleValidator::site($fields['blog'])) {
            $this->createNewException(UserException::BLOG_INVALID());
        }
        $fields = $this->filterCustomField($fields);
        $fields = $this->filterField($fields);
        $fields['isWeiboPublic'] = empty($fields['isWeiboPublic']) ? 0 : 1;
        $fields['isWeixinPublic'] = empty($fields['isWeixinPublic']) ? 0 : 1;
        $fields['isQQPublic'] = empty($fields['isQQPublic']) ? 0 : 1;

        if ($strict) {
            $fields = array_filter($fields, function ($value) {
                return 0 === $value || !empty($value);
            });
        }

        $userProfile = $this->getProfileDao()->update($id, $fields);
        $this->dispatchEvent('profile.update', new Event(['user' => $user, 'fields' => $fields]));

        return $userProfile;
    }

    public function changeUserRoles($id, array $roles)
    {
        if (empty($roles)) {
            $this->createNewException(UserException::ROLES_INVALID());
        }

        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        if (!in_array('ROLE_USER', $roles)) {
            $this->createNewException(UserException::ROLES_INVALID());
        }
        $currentUser = $this->getCurrentUser();
        $currentUserRoles = $currentUser['roles'];

        $hiddenRoles = [];
        if (!in_array('ROLE_SUPER_ADMIN', $currentUser['roles'])) {
            $userRoles = $user['roles'];
            $hiddenRoles = array_diff($userRoles, $currentUserRoles);
        }

        $allowedRoles = array_merge($currentUserRoles, ArrayToolkit::column($this->getRoleService()->searchRoles(['createdUserId' => $currentUser['id']], 'created', 0, 9999), 'code'));
        $notAllowedRoles = array_diff($roles, $allowedRoles);

        if (!empty($notAllowedRoles) && !in_array('ROLE_SUPER_ADMIN', $currentUser['roles'], true)) {
            $this->createNewException(UserException::ROLES_INVALID());
        }

        $roles = array_merge($roles, $hiddenRoles);

        try {
            $this->beginTransaction();
            $user = $this->getUserDao()->update($id, ['roles' => $roles]);
            if (RoleHelper::isStudent($roles)) {
                $this->getStudentAssociationService()->deleteByStaffId($id);
            } else {
                $this->getStudentAssociationService()->deleteByStudentId($id);
            }
            $this->commit();
        } catch (\Exception $e) {
            $this->rollback();
            throw $e;
        }

        return UserSerialize::unserialize($user);
    }

    public function makeToken($type, $userId = null, $expiredTime = null, $data = '', $args = [])
    {
        if ('mobile_login' == $type) {
            $expiredTime = time() + TimeMachine::ONE_MONTH * 6;
        }
        $token = [];
        $token['type'] = $type;
        $token['userId'] = $userId ? (int) $userId : 0;
        $token['token'] = base_convert(sha1(uniqid(mt_rand(), true)), 16, 36);
        $token['data'] = $data;
        $token['times'] = empty($args['times']) ? 0 : (int) ($args['times']);
        $token['expiredTime'] = $expiredTime ? (int) $expiredTime : 0;
        $token['createdTime'] = time();
        $token = $this->getUserTokenDao()->create($token);

        return $token['token'];
    }

    public function getUserToken($token)
    {
        return $this->getUserTokenDao()->getByToken($token);
    }

    public function refreshToken($token, $refreshToken, $expiredTime = null)
    {
        $userToken = $this->getUserTokenDao()->getByToken($refreshToken);

        if ($userToken['expiredTime'] < time()) {
            return [];
        }
        $userToken = $this->getUserTokenDao()->getByToken($token);
        $previousToken = $userToken['token'];
        $previousType = isset($userToken['type']) ? $userToken['type'] : '';
        $userToken['token'] = base_convert(sha1(uniqid(mt_rand(), true)), 16, 36);
        $userToken['expiredTime'] = $expiredTime ? (int) $expiredTime : 0;

        $this->getUserTokenDao()->update($userToken['id'], [
            'token' => $userToken['token'],
            'expiredTime' => $userToken['expiredTime'],
        ]);
        if ('mobile_login' === $previousType && $previousToken !== $userToken['token']) {
            (new \AppBundle\Integration\TokenRevocationNotifier())->notify($previousToken);
        }

        return $userToken;
    }

    public function getToken($type, $token)
    {
        $token = $this->getUserTokenDao()->getByToken($token);

        if (empty($token) || $token['type'] != $type) {
            return null;
        }

        if ($token['expiredTime'] > 0 && $token['expiredTime'] < time()) {
            return null;
        }

        return $token;
    }

    public function countTokens($conditions)
    {
        return $this->getUserTokenDao()->count($conditions);
    }

    public function deleteToken($type, $token)
    {
        $token = $this->getUserTokenDao()->getByToken($token);

        if (empty($token) || $token['type'] != $type) {
            return false;
        }

        $this->getUserTokenDao()->delete($token['id']);
        if ('mobile_login' === $type) {
            (new TokenRevocationNotifier())->notify($token['token']);
        }

        return true;
    }

    public function findBindsByUserId($userId)
    {
        $user = $this->getUserDao()->get($userId);

        if (empty($user)) {
            $user = $this->getUserDao()->getByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        return $this->getUserBindDao()->findByToId($userId);
    }

    protected function typeInOAuthClient($type)
    {
        $types = array_keys(OAuthClientFactory::clients());
        $types = array_merge($types, ['marketing', 'wechat_app', 'weixin']);

        return in_array($type, $types);
    }

    public function unBindUserByTypeAndToId($type, $toId)
    {
        $user = $this->getUserDao()->get($toId) ?: $this->getUserDao()->getByUUID($toId);

        if (empty($user)) {
            $this->createNewException(UserException::NOTFOUND_USER());
        }

        if (!$this->isValidOAuthClient($type)) {
            $this->createNewException(UserException::CLIENT_TYPE_INVALID());
        }

        $bind = $this->getUserBindByTypeAndUserId($type, $toId);
        if ($bind) {
            $convertedType = $this->convertOAuthType($type);
            $this->getUserBindDao()->deleteByTypeAndToId($convertedType, $toId);
            $currentUser = $this->getCurrentUser();
            $this->dispatchEvent('user.unbind', new Event($user, ['bind' => $bind, 'bindType' => $type, 'convertedType' => $convertedType]));
            $this->getLogService()->info('user', 'unbind', sprintf('用户名%s解绑成功，操作用户为%s', $user['nickname'], $currentUser['nickname']));
        }

        return $bind;
    }

    public function getUserBindByTypeAndFromId($type, $fromId)
    {
        $type = $this->convertOAuthType($type);

        return $this->getUserBindDao()->getByTypeAndFromId($type, $fromId);
    }

    public function findUserBindByTypeAndFromIds($type, $fromIds)
    {
        $type = $this->convertOAuthType($type);

        return $this->getUserBindDao()->findByTypeAndFromIds($type, $fromIds);
    }

    public function findUserBindByTypeAndToIds($type, $toIds)
    {
        $type = $this->convertOAuthType($type);

        return $this->getUserBindDao()->findByTypeAndToIds($type, $toIds);
    }

    public function getUserBindByToken($token)
    {
        return $this->getUserBindDao()->getByToken($token);
    }

    public function getUserBindByTypeAndUserId($type, $toId)
    {
        $user = $this->getUserDao()->get($toId);

        if (empty($user)) {
            $user = $this->getUserDao()->getByUUID($toId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        if (!$this->isValidOAuthClient($type)) {
            $this->createNewException(UserException::CLIENT_TYPE_INVALID());
        }

        $type = $this->convertOAuthType($type);

        return $this->getUserBindDao()->getByToIdAndType($type, $toId);
    }

    public function findUserBindByTypeAndUserId($type, $toId)
    {
        $user = $this->getUserDao()->get($toId);

        if (empty($user)) {
            $user = $this->getUserDao()->getByUUID($toId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $type = $this->convertOAuthType($type);

        return $this->getUserBindDao()->findByToIdAndType($type, $toId);
    }

    public function bindUser($type, $fromId, $toId, $token)
    {
        $user = $this->getUserDao()->get($toId);

        if (empty($user)) {
            $user = $this->getUserDao()->getByUUID($toId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        if (!$this->isValidOAuthClient($type)) {
            $this->createNewException(UserException::CLIENT_TYPE_INVALID());
        }

        $convertedType = $this->convertOAuthType($type);

        $bind = $this->getUserBindDao()->create([
            'type' => $convertedType,
            'fromId' => $fromId,
            'toId' => $toId,
            'token' => empty($token['token']) ? '' : $token['token'],
            'createdTime' => time(),
            'expiredTime' => empty($token['expiredTime']) ? 0 : $token['expiredTime'],
        ]);

        $this->dispatchEvent('user.bind', new Event($user, ['bind' => $bind, 'bindType' => $type, 'convertedType' => $convertedType, 'token' => $token]));
    }

    public function markLoginInfo($type = null)
    {
        $user = $this->getCurrentUser();

        if (empty($user)) {
            return;
        }
        $this->getUserDao()->update($user['id'], [
            'loginIp' => $user['currentIp'],
            'loginTime' => time(),
        ]);
        //if user type is system,we do not record user login log
        if ('system' == $user['type']) {
            return false;
        }

        $this->refreshLoginSecurityFields($user['id'], $this->getCurrentUser()->currentIp);

        if (in_array($type, ['weixinweb', 'qq', 'weibo', 'app', 'h5', 'miniProgram'])) {
            $this->getLogService()->info('mobile', 'login_success', "通过{$type}登录");
        } else {
            $this->getLogService()->info('user', 'login_success', '登录成功');
        }
    }

    public function markLoginFailed($userId, $ip)
    {
        $user = $userId ? $this->getUser($userId) : null;

        $setting = $this->getSettingService()->get('login_bind', []);

        $default = [
            'temporary_lock_enabled' => 0,
            'temporary_lock_allowed_times' => 5,
            'temporary_lock_minutes' => 20,
        ];
        $setting = array_merge($default, $setting);

        $fields = [];

        if ($user && $setting['temporary_lock_enabled']) {
            if (time() > $user['lastPasswordFailTime'] + $setting['temporary_lock_minutes'] * 60) {
                $fields['consecutivePasswordErrorTimes'] = 1;
            } else {
                $fields['consecutivePasswordErrorTimes'] = $user['consecutivePasswordErrorTimes'] + 1;
            }

            if ($fields['consecutivePasswordErrorTimes'] >= $setting['temporary_lock_allowed_times']) {
                $fields['lockDeadline'] = time() + $setting['temporary_lock_minutes'] * 60;
            }

            $fields['lastPasswordFailTime'] = time();

            $user = $this->getUserDao()->update($user['id'], $fields);
        }

        if ($user) {
            $log = sprintf('用户(%s)，', $user['nickname']).($user['consecutivePasswordErrorTimes'] ? sprintf('连续第%u次登录失败', $user['consecutivePasswordErrorTimes']) : '登录失败');
        } else {
            $log = sprintf('用户(IP: %s)，', $ip).($user['consecutivePasswordErrorTimes'] ? sprintf('连续第%u次登录失败', $user['consecutivePasswordErrorTimes']) : '登录失败');
        }

        $this->getLogService()->info('user', 'login_fail', $log);

        $ipFailedCount = $this->getIpBlacklistService()->increaseIpFailedCount($ip);

        return [
            'failedCount' => $user['consecutivePasswordErrorTimes'],
            'leftFailedCount' => $setting['temporary_lock_allowed_times'] - $user['consecutivePasswordErrorTimes'],
            'ipFaildCount' => $ipFailedCount,
        ];
    }

    public function refreshLoginSecurityFields($userId, $ip)
    {
        $fields = [
            'lockDeadline' => 0,
            'consecutivePasswordErrorTimes' => 0,
            'lastPasswordFailTime' => 0,
        ];

        $this->getUserDao()->update($userId, $fields);
        $this->getIpBlacklistService()->clearFailedIp($ip);
    }

    public function checkLoginForbidden($userId, $ip)
    {
        $user = $userId ? $this->getUser($userId) : null;

        $setting = $this->getSettingService()->get('login_bind', []);

        $default = [
            'temporary_lock_enabled' => 0,
            'temporary_lock_allowed_times' => 5,
            'ip_temporary_lock_allowed_times' => 20,
            'temporary_lock_minutes' => 20,
        ];
        $setting = array_merge($default, $setting);

        if (empty($setting['temporary_lock_enabled'])) {
            return ['status' => 'ok'];
        }

        $ipFailedCount = $this->getIpBlacklistService()->getIpFailedCount($ip);

        if ($ipFailedCount >= $setting['ip_temporary_lock_allowed_times']) {
            return ['status' => 'error', 'code' => 'max_ip_failed_limit'];
        }

        if ($user && $setting['temporary_lock_enabled'] && ($user['lockDeadline'] > time())) {
            return ['status' => 'error', 'code' => 'max_failed_limit'];
        }

        if ($user && $setting['temporary_lock_enabled'] && ($user['consecutivePasswordErrorTimes'] >= $setting['temporary_lock_allowed_times']) && ($user['lockDeadline'] > time())) {
            return ['status' => 'error', 'code' => 'max_failed_limit'];
        }

        return ['status' => 'ok'];
    }

    public function lockUser($id)
    {
        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }
        $currentUser = $this->getCurrentUser();
        if ($id === $currentUser['id']) {
            $this->createNewException(UserException::LOCK_SELF_DENIED());
        }
        if (in_array('ROLE_SUPER_ADMIN', $user['roles']) && !in_array('ROLE_SUPER_ADMIN', $currentUser['roles'])) {
            $this->createNewException(UserException::LOCK_DENIED());
        }
        $this->getUserDao()->update($user['id'], ['locked' => 1]);
        $this->dispatchEvent('user.lock', new Event($user));

        return true;
    }

    public function unlockUser($id)
    {
        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $this->getUserDao()->update($user['id'], ['locked' => 0]);

        $this->dispatchEvent('user.unlock', new Event($user));

        return true;
    }

    public function deleteUser($id)
    {
        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        try {
            $this->beginTransaction();
            //更新用户信息
            $userFields = [
                'nickname' => '删除用户_'.$id,
                'email' => $this->generateEmail($user),
                'emailVerified' => 0,
                'verifiedMobile' => '',
                'smallAvatar' => '',
                'mediumAvatar' => '',
                'largeAvatar' => '',
                'destroyed' => 1,
            ];

            $userProfile = [
                'idcard' => '',
                'mobile' => '',
            ];
            $this->getProfileDao()->update($id, $userProfile);
            $this->changeUserRoles($id, ['ROLE_USER']);

            $user = $this->getUserDao()->update($id, $userFields);

            //清除用户绑定信息
            $this->deleteUserBindByUserId($id);

            //清除用户登录token
            $this->getTokenService()->destroyTokensByUserId($id);

            //清除用户课程问题/话题数据
            $this->getCourseThreadService()->deleteThreadsByUserId($id);

            //清除用户班级问题/话题数据
            $this->getThreadService()->deleteThreadsByUserId($id);

            //清除用户小组问题/话题数据
            $this->getGroupService()->deleteGroupsByUserId($id);
            $this->getGroupThreadService()->deleteThreadsByUserId($id);
            $this->getGroupThreadService()->deleteThreadPostsByUserId($id);

            //清除用户课程笔记数据
            $this->getNoteService()->deleteNotesByUserId($id);

            //清除用户课程/班级评价数据
            $this->getReviewService()->deleteReviewsByUserId($id);

            $this->getStudentAssociationService()->deleteByStudentId($id);
            $this->getStudentAssociationService()->deleteByStaffId($id);

            $this->dispatchEvent('user.delete', $user);

            $this->commit();
        } catch (\Exception $e) {
            $this->getLogger()->error($e->getMessage());
            $this->rollback();
            throw $e;
        }
    }

    public function promoteUser($id, $number)
    {
        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $user = $this->getUserDao()->update($user['id'], ['promoted' => 1, 'promotedSeq' => $number, 'promotedTime' => time()]);
        $this->getLogService()->info('user', 'recommend', "推荐用户{$user['nickname']}(#{$user['id']})");

        return $user;
    }

    public function cancelPromoteUser($id)
    {
        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $user = $this->getUserDao()->update($user['id'], ['promoted' => 0, 'promotedSeq' => 0, 'promotedTime' => 0]);

        $this->getLogService()->info('user', 'cancel_recommend', sprintf('取消推荐用户%s(#%u)', $user['nickname'], $user['id']));

        return $user;
    }

    public function findLatestPromotedTeacher($start, $limit)
    {
        return $this->searchUsers(['roles' => '|ROLE_TEACHER|', 'promoted' => 1], ['promotedTime' => 'DESC'], $start, $limit);
    }

    public function waveUserCounter($userId, $name, $number)
    {
        if (!ctype_digit((string) $number)) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $this->getUserDao()->waveCounterById($userId, $name, $number);
    }

    public function waveUsersCounter($userIds, $name, $number)
    {
        if (!ctype_digit((string) $number)) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $this->getUserDao()->waveCounterByIds($userIds, $name, $number);
    }

    public function clearUserCounter($userId, $name)
    {
        $this->getUserDao()->deleteCounterById($userId, $name);
    }

    public function filterFollowingIds($userId, array $followingIds)
    {
        if (empty($followingIds)) {
            return [];
        }

        $friends = $this->getFriendDao()->findByFromIdAndToIds($userId, $followingIds);

        return ArrayToolkit::column($friends, 'toId');
    }

    public function searchUserFollowings($userId, $start, $limit)
    {
        $friends = $this->getFriendDao()->searchByFromId($userId, $start, $limit);
        $ids = ArrayToolkit::column($friends, 'toId');

        return $this->findUsersByIds($ids);
    }

    public function findUserFollowings($userId)
    {
        $friends = $this->getFriendDao()->findFollowingsByFromId($userId);
        $ids = ArrayToolkit::column($friends, 'toId');

        return $this->findUsersByIds($ids);
    }

    public function countUserFollowings($userId)
    {
        return $this->getFriendDao()->count(['fromId' => $userId]);
    }

    public function searchUserFollowers($userId, $start, $limit)
    {
        $friends = $this->getFriendDao()->searchByToId($userId, $start, $limit);
        $ids = ArrayToolkit::column($friends, 'fromId');

        return $this->findUsersByIds($ids);
    }

    public function findAllUserFollowers($userId)
    {
        $friends = $this->getFriendDao()->findFollowersByToId($userId);
        $ids = ArrayToolkit::column($friends, 'fromId');

        return $this->findUsersByIds($ids);
    }

    public function countUserFollowers($userId)
    {
        return $this->getFriendDao()->count(['toId' => $userId]);
    }

    public function findFriends($userId, $start, $limit)
    {
        $friends = $this->getFriendDao()->search(
            ['fromId' => $userId, 'pair' => 1],
            null,
            $start,
            $limit
        );
        $ids = ArrayToolkit::column($friends, 'toId');

        return $this->findUnDestroyedUsersByIds($ids);
    }

    public function countFriends($userId)
    {
        return $this->getFriendDao()->count(['fromId' => $userId]);
    }

    public function follow($fromId, $toId)
    {
        $fromUser = $this->getUser($fromId);
        $toUser = $this->getUser($toId);

        if (empty($fromUser)) {
            $fromUser = $this->getUserByUUID($fromId);
            if (empty($fromUser)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        if (empty($toUser)) {
            $toUser = $this->getUserByUUID($toId);
            if (empty($toUser)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        if ($fromId == $toId) {
            $this->createNewException(UserException::FOLLOW_SELF());
        }

        $blacklist = $this->getBlacklistService()->getBlacklistByUserIdAndBlackId($toId, $fromId);

        if (!empty($blacklist)) {
            $this->createNewException(UserException::FOLLOW_BLACK());
        }

        $friend = $this->getFriendDao()->getByFromIdAndToId($fromId, $toId);

        if (!empty($friend)) {
            $this->createNewException(UserException::DUPLICATE_FOLLOW());
        }

        $isFollowed = $this->isFollowed($toId, $fromId);
        $pair = $isFollowed ? 1 : 0;
        $friend = $this->getFriendDao()->create([
            'fromId' => $fromId,
            'toId' => $toId,
            'createdTime' => time(),
            'pair' => $pair,
        ]);
        $this->getFriendDao()->updateByFromIdAndToId($fromId, $toId, ['pair' => $pair]);

        if ($isFollowed) {
            $this->getFriendDao()->updateByFromIdAndToId($toId, $fromId, ['pair' => $pair]);
        }

        $this->dispatchEvent('user.follow', new Event($friend));

        return $friend;
    }

    public function unFollow($fromId, $toId)
    {
        $fromUser = $this->getUser($fromId);
        $toUser = $this->getUser($toId);

        if (empty($fromUser)) {
            $fromUser = $this->getUserByUUID($fromId);
            if (empty($fromUser)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        if (empty($toUser)) {
            $toUser = $this->getUserByUUID($toId);
            if (empty($toUser)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $friend = $this->getFriendDao()->getByFromIdAndToId($fromId, $toId);

        if (empty($friend)) {
            $this->createNewException(UserException::UNFOLLOW_ERROR());
        }

        $result = $this->getFriendDao()->delete($friend['id']);
        $isFollowed = $this->isFollowed($toId, $fromId);

        if ($isFollowed) {
            $this->getFriendDao()->updateByFromIdAndToId($toId, $fromId, ['pair' => 0]);
        }

        $this->dispatchEvent('user.unfollow', new Event($friend));

        return $result;
    }

    public function hasAdminRoles($userId)
    {
        $user = $this->getUser($userId);

        $roles = $this->getRoleService()->findRolesByCodes($user['roles']);

        foreach ($roles as $role) {
            if (in_array('admin', $role['data'], true)) {
                return true;
            }

            if (in_array('admin_v2', $role['data_v2'], true)) {
                return true;
            }
        }

        return false;
    }

    public function isFollowed($fromId, $toId)
    {
        $fromUser = $this->getUser($fromId);
        $toUser = $this->getUser($toId);

        if (empty($fromUser)) {
            $fromUser = $this->getUserByUUID($fromId);
            if (empty($fromUser)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        if (empty($toUser)) {
            $toUser = $this->getUserByUUID($toId);
            if (empty($toUser)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $friend = $this->getFriendDao()->getByFromIdAndToId($fromId, $toId);

        if (empty($friend)) {
            return false;
        } else {
            return true;
        }
    }

    public function getLastestApprovalByUserIdAndStatus($userId, $status)
    {
        return $this->getUserApprovalDao()->getLastestByUserIdAndStatus($userId, $status);
    }

    public function findUserApprovalsByUserIds($userIds)
    {
        return $this->getUserApprovalDao()->findByUserIds($userIds);
    }

    public function applyUserApproval($userId, $approval, UploadedFile $faceImg, UploadedFile $backImg, $directory)
    {
        $user = $this->getUser($userId);

        if (empty($user)) {
            $user = $this->getUserByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $faceImgPath = 'userFaceImg'.$userId.time().'.'.$faceImg->getClientOriginalExtension();
        $backImgPath = 'userbackImg'.$userId.time().'.'.$backImg->getClientOriginalExtension();
        $faceImg = $faceImg->move($directory, $faceImgPath);
        $backImg = $backImg->move($directory, $backImgPath);

        $approval['userId'] = $user['id'];
        // Keep paths independent from the installation directory. The kernel root is
        // the app/ directory, so data/private_files/... is stable after migration.
        $approval['faceImg'] = $this->getApprovalImageRelativePath($faceImg->getPathname());
        $approval['backImg'] = $this->getApprovalImageRelativePath($backImg->getPathname());
        $approval['status'] = 'approving';
        $approval['createdTime'] = time();

        $this->getUserDao()->update($userId, [
            'approvalStatus' => 'approving',
            'approvalTime' => time(),
        ]);

        $this->getUserApprovalDao()->create($approval);

        return true;
    }

    protected function getApprovalImageRelativePath($path)
    {
        $rootDir = rtrim(ServiceKernel::instance()->getParameter('kernel.root_dir'), DIRECTORY_SEPARATOR);
        $rootPrefix = $rootDir.DIRECTORY_SEPARATOR;

        if (0 === strpos($path, $rootPrefix)) {
            return substr($path, strlen($rootPrefix));
        }

        return $path;
    }

    public function passApproval($userId, $note = null)
    {
        $user = $this->getUser($userId);

        if (empty($user)) {
            $user = $this->getUserByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $this->getUserDao()->update($user['id'], [
            'approvalStatus' => 'approved',
            'approvalTime' => time(),
        ]);

        $lastestApproval = $this->getUserApprovalDao()->getLastestByUserIdAndStatus($user['id'], 'approving');

        $this->getProfileDao()->update(
            $userId,
            [
                'truename' => $lastestApproval['truename'],
                'idcard' => $lastestApproval['idcard'],
            ]
        );

        $currentUser = $this->getCurrentUser();
        $this->getUserApprovalDao()->update(
            $lastestApproval['id'],
            [
                'userId' => $user['id'],
                'note' => $note,
                'status' => 'approved',
                'operatorId' => $currentUser['id'],
            ]
        );

        $this->getLogService()->info('user', 'approved', sprintf('用户%s实名认证成功，操作人:%s !', $user['nickname'], $currentUser['nickname']));

        $message = [
            'note' => $note ? $note : '',
            'type' => 'through',
        ];
        $this->getNotificationService()->notify($user['id'], 'truename-authenticate', $message);

        return true;
    }

    public function rejectApproval($userId, $note = null)
    {
        $user = $this->getUserDao()->get($userId);

        if (empty($user)) {
            $user = $this->getUserDao()->getByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $this->getUserDao()->update($user['id'], [
            'approvalStatus' => 'approve_fail',
            'approvalTime' => time(),
        ]);

        $lastestApproval = $this->getUserApprovalDao()->getLastestByUserIdAndStatus($user['id'], 'approving');
        $currentUser = $this->getCurrentUser();
        $this->getUserApprovalDao()->update(
            $lastestApproval['id'],
            [
                'userId' => $user['id'],
                'note' => $note,
                'status' => 'approve_fail',
                'operatorId' => $currentUser['id'],
            ]
        );

        $this->getLogService()->info('user', 'approval_fail', sprintf('用户%s实名认证失败，操作人:%s !', $user['nickname'], $currentUser['nickname']));
        $message = [
            'note' => $note ? $note : '',
            'type' => 'reject',
        ];
        $this->getNotificationService()->notify($user['id'], 'truename-authenticate', $message);

        return true;
    }

    public function dropFieldData($fieldName)
    {
        $this->getProfileDao()->dropFieldData($fieldName);
    }

    public function rememberLoginSessionId($id, $sessionId)
    {
        $user = $this->getUser($id);

        if (empty($user)) {
            $user = $this->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        return $this->getUserDao()->update($id, [
            'loginSessionId' => $sessionId,
        ]);
    }

    public function analysisRegisterDataByTime($startTime, $endTime)
    {
        return $this->getUserDao()->analysisRegisterDataByTime($startTime, $endTime);
    }

    public function parseAts($text)
    {
        preg_match_all('/@([\x{4e00}-\x{9fa5}\w]{2,16})/u', $text, $matches);

        $users = $this->getUserDao()->findByNicknames(array_unique($matches[1]));

        if (empty($users)) {
            return [];
        }

        $ats = [];

        foreach ($users as $user) {
            $ats[$user['nickname']] = $user['id'];
        }

        return $ats;
    }

    public function getUserByInviteCode($inviteCode)
    {
        return $this->getUserDao()->getByInviteCode($inviteCode);
    }

    public function findUserIdsByInviteCode($inviteCode)
    {
        $inviteUser = $this->getUserDao()->getByInviteCode($inviteCode);
        $record = $this->getInviteRecordService()->findRecordsByInviteUserId($inviteUser['id']);
        $userIds = ArrayToolkit::column($record, 'invitedUserId');

        return $userIds;
    }

    public function createInviteCode($userId)
    {
        $inviteCode = StringToolkit::createRandomString(5);
        $inviteCode = strtoupper($inviteCode);
        $code = [
            'inviteCode' => $inviteCode,
        ];

        return $this->getUserDao()->update($userId, $code);
    }

    public function findUnlockedUserMobilesByUserIds($userIds)
    {
        if (empty($userIds)) {
            return [];
        }

        $conditions = [
            'locked' => 0,
            'userIds' => $userIds,
        ];

        $conditions['hasVerifiedMobile'] = true;
        $count = $this->countUsers($conditions);
        $users = $this->searchUsers($conditions, ['createdTime' => 'ASC'], 0, $count);
        $mobiles = ArrayToolkit::column($users, 'verifiedMobile');

        return $mobiles;
    }

    public function updateUserLocale($id, $locale)
    {
        $this->getUserDao()->update($id, ['locale' => $locale]);
    }

    public function getUserPayAgreement($id)
    {
        return $this->getUserPayAgreementDao()->get($id);
    }

    public function getUserPayAgreementByUserIdAndBankAuth($userId, $bankAuth)
    {
        return $this->getUserPayAgreementDao()->getByUserIdAndBankAuth($userId, $bankAuth);
    }

    public function getUserPayAgreementByUserId($userId)
    {
        return $this->getUserPayAgreementDao()->getByUserId($userId);
    }

    public function createUserPayAgreement($field)
    {
        $field = ArrayToolkit::parts($field, ['userId', 'type', 'bankName', 'bankNumber', 'userAuth', 'bankAuth', 'bankId', 'createdTime']);

        return $this->getUserPayAgreementDao()->create($field);
    }

    public function updateUserPayAgreementByUserIdAndBankAuth($userId, $bankAuth, $fields)
    {
        return $this->getUserPayAgreementDao()->updateByUserIdAndBankAuth($userId, $bankAuth, $fields);
    }

    public function findUserPayAgreementsByUserId($userId)
    {
        return $this->getUserPayAgreementDao()->findByUserId($userId);
    }

    public function deleteUserPayAgreements($id)
    {
        return $this->getUserPayAgreementDao()->delete($id);
    }

    public function getUserIdsByKeyword($keyword)
    {
        if (empty($keyword)) {
            return [-1];
        }

        $userIds = $this->findUserIdsByProfileTruename($keyword);

        if (SimpleValidator::email($keyword)) {
            $user = $this->getUserByEmail($keyword);

            $userIds[] = $user ? $user['id'] : null;

            return $this->filterUserIds($userIds);
        }

        if (SimpleValidator::mobile($keyword)) {
            $mobileVerifiedUser = $this->getUserByVerifiedMobile($keyword);
            $profileUsers = $this->searchUserProfiles(
                ['tel' => $keyword],
                ['id' => 'DESC'],
                0,
                PHP_INT_MAX
            );
            $mobileNameUser = $this->getUserByNickname($keyword);

            $userIds = array_merge($userIds, $profileUsers ? ArrayToolkit::column($profileUsers, 'id') : []);
            $userIds[] = $mobileVerifiedUser ? $mobileVerifiedUser['id'] : null;
            $userIds[] = $mobileNameUser ? $mobileNameUser['id'] : null;

            return $this->filterUserIds($userIds);
        }

        $users = $this->searchUsers(
            ['nickname' => $keyword],
            ['id' => 'DESC'],
            0,
            $this->countUsers(['nickname' => $keyword]),
            ['id']
        );
        $userIds = array_merge($userIds, ArrayToolkit::column($users, 'id'));

        return $this->filterUserIds($userIds);
    }

    public function findUserIdsByProfileTruename($truename)
    {
        if (empty($truename)) {
            return [];
        }

        $profiles = $this->searchUserProfiles(
            ['truename' => $truename],
            ['id' => 'DESC'],
            0,
            PHP_INT_MAX,
            ['id']
        );

        return ArrayToolkit::column($profiles, 'id');
    }

    private function filterUserIds(array $userIds)
    {
        $userIds = array_values(array_unique(array_filter($userIds)));

        return $userIds ?: [-1];
    }

    public function updateUserNewMessageNum($id, $num)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin()) {
            return;
        }
        $newMessageNum = $user['newMessageNum'] - 1;
        if ($newMessageNum >= 0 && $num > 0) {
            $this->getUserDao()->update($id, ['newMessageNum' => $newMessageNum]);
            $user->__set('newMessageNum', $newMessageNum);
        }
    }

    public function makeUUID()
    {
        return sha1(uniqid(mt_rand(), true));
    }

    public function generateUUID()
    {
        $uuid = $this->makeUUID();
        $user = $this->getUserByUUID($uuid);

        if (empty($user)) {
            return $uuid;
        } else {
            return $this->generateUUID();
        }
    }

    /**
     * 发送短信动作是否需要图片拖动验证码
     * 不涉及具体业务
     * 因为后台没有可配置项，暂时先借用『注册防护机制』的规则。
     *
     * @TODO 建立独立的配置机制。参考『注册防护机制』，建立『短信(接口)防护机制』
     *
     * @param $clientIp
     * @param bool $recount 为true时，当前会变为必填图形验证码
     *
     * @return string captchaRequired , captchaIgnored 字面意思
     */
    public function getSmsCommonCaptchaStatus($clientIp, $recount = false)
    {
        $cloudSetting = $this->getSettingService()->get('cloud_sms');
        $smsEnable = isset($cloudSetting['sms_enabled']) ? $cloudSetting['sms_enabled'] : 0;

        if (!$smsEnable) {
            throw SettingException::FORBIDDEN_SMS_SEND();
        }

        $auth = $this->getSettingService()->get('auth');
        $registerProtectMode = isset($auth['register_protective']) ? $auth['register_protective'] : 'none';

        if (in_array($registerProtectMode, ['middle', 'low'])) {
            // 注册防护机制为『低』或『中』时，第二次开始就需要图形验证码
            $factory = $this->biz->offsetGet('ratelimiter.factory');
            $rateLimiter = $factory('sms_common_captcha_code', 1, 3600);
            $used = $recount ? 1 : 0;
            $remained = $rateLimiter->check($clientIp, $used);

            return $remained <= 0 ? 'captchaRequired' : 'captchaIgnored';
        } elseif ('high' == $registerProtectMode) {
            return 'captchaRequired';
        } else {
            return 'captchaIgnored';
        }
    }

    /**
     * @param $clientIp 客户端ip
     * @param $updateCount 默认为false，为true时，表示 在能发送短信的情况下， 查询后会变为必须填图形验证码
     *
     * @return
     *  1. captchaRequired  必须填图形验证码
     *  2. captchaIgnored  不需要图形验证码
     *  3. smsUnsendable 不能发送短信
     */
    public function getSmsRegisterCaptchaStatus($clientIp, $updateCount = false)
    {
        $registerSetting = $this->getSettingService()->get('auth', []);
        if (!empty($registerSetting['register_mode']) &&
            in_array($registerSetting['register_mode'], ['mobile', 'email_or_mobile'])) {
            $registerProtective = empty($registerSetting['register_protective']) ?
            'none' : $registerSetting['register_protective'];
            if (in_array($registerProtective, ['middle', 'low'])) {
                $factory = $this->biz->offsetGet('ratelimiter.factory');
                $rateLimiter = $factory('sms_registration_captcha_code', 1, 3600);
                $used = $updateCount ? 1 : 0;
                $leftTriedCount = $rateLimiter->check($clientIp, $used);
                if ($leftTriedCount <= 0) {
                    return 'captchaRequired';
                } else {
                    return 'captchaIgnored';
                }
            } elseif ('high' == $registerProtective) {
                return 'captchaRequired';
            } else {
                return 'captchaIgnored';
            }
        }

        return 'smsUnsendable';
    }

    public function updateSmsRegisterCaptchaStatus($clientIp)
    {
        return $this->getSmsRegisterCaptchaStatus($clientIp, true);
    }

    public function initPassword($id, $newPassword)
    {
        $this->beginTransaction();

        try {
            $fields = [
                'passwordInit' => 1,
                'passwordUpgraded' => 1,
            ];

            $this->getAuthService()->changePassword($id, null, $newPassword);
            $this->getUserDao()->update($id, $fields);

            $this->commit();
        } catch (\Exception $e) {
            $this->rollback();
            throw $e;
        }

        return $this->getUserDao()->update($id, $fields);
    }

    public function validatePassword($password)
    {
        return PasswordValidator::validate($password);
    }

    public function setFaceRegistered($id)
    {
        return $this->getUserDao()->update($id, ['faceRegistered' => 1]);
    }

    public function findUnLockedUsersByUserIds($userIds = [])
    {
        return $this->getUserDao()->findUnLockedUsersByUserIds($userIds);
    }

    public function updatePasswordChanged($id, $passwordChanged)
    {
        return $this->getUserDao()->update($id, ['passwordChanged' => $passwordChanged]);
    }

    public function getStudentOpenInfo($userId)
    {
        $user = $this->getUserDao()->get(intval($userId));

        if (empty($user)) {
            $user = $this->getUserDao()->getByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $userSetting = $this->getSettingService()->get('user_partner', []);
        $enable = isset($userSetting['open_student_info']) ? $userSetting['open_student_info'] : 1;
        $currentUserId = $this->getCurrentUser()->getId();
        if (empty($currentUserId)) {
            return 0;
        }
        if (!$this->decideUserJustStudentRole($userId) || $user['id'] === $currentUserId || !$this->decideUserJustStudentRole($currentUserId)) {
            $enable = 1;
        }

        return intval($enable);
    }

    public function syncBindUser($fromId)
    {
        $userBind = $this->getUserBindDao()->getByFromId($fromId);

        if ($userBind) {
            $user = $this->getUserDao()->get($userBind['toId']);

            return [
                'isExist' => '1',
                'user' => $user,
            ];
        }

        $this->getUserBindDao()->create([
            'type' => 'weixin',
            'fromId' => $fromId,
            'toId' => '0',
            'createdTime' => time(),
        ]);

        return [
            'isExist' => '0',
            'user' => '',
        ];
    }

    public function UserBindUpdate($openId, $userId)
    {
        $this->getUserBindDao()->UserBindUpdate($openId, $userId);
    }

    protected function decideUserJustStudentRole($userId)
    {
        $user = $this->getUserDao()->get($userId);

        if (empty($user)) {
            $user = $this->getUserDao()->getByUUID($userId);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        if (count(array_intersect($user['roles'], ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_TEACHER', 'ROLE_TEACHER_ASSISTANT', 'ROLE_EDUCATIONAL_ADMIN'])) > 0) {
            return false;
        }

        return true;
    }

    protected function filterCustomField($fields)
    {
        $numericalFields = ['intField1', 'intField2', 'intField3', 'intField4', 'intField5', 'floatField1', 'floatField2', 'floatField3', 'floatField4', 'floatField5'];
        foreach ($numericalFields as $field) {
            if (isset($fields[$field]) && empty($fields[$field])) {
                $fields[$field] = null;
            }
        }

        $dateFields = ['dateField1', 'dateField2', 'dateField3', 'dateField4', 'dateField5'];
        foreach ($dateFields as $dateField) {
            if (isset($fields[$dateField]) && empty($fields[$dateField])) {
                $fields[$dateField] = null;
            }

            if (!empty($fields[$dateField]) && !SimpleValidator::date($fields[$dateField])) {
                $this->createNewException(UserException::DATEFIELD_INVALID());
            }
        }

        return $fields;
    }

    protected function filterField($fields)
    {
        $textAndVarcharFields = ['textField1', 'textField2', 'textField3', 'textField4', 'textField5', 'textField6', 'textField7', 'textField8', 'textField9', 'textField10',
            'varcharField1', 'varcharField2', 'varcharField3', 'varcharField4', 'varcharField5', 'varcharField6', 'varcharField7', 'varcharField8', 'varcharField9', 'varcharField10', ];
        foreach ($textAndVarcharFields as $field) {
            if (!empty($fields[$field])) {
                $fields[$field] = $this->pregReplace($fields[$field]);
            }
        }

        return $fields;
    }

    protected function pregReplace($field)
    {
        return preg_replace('/^[=\s]+/', '', trim($field));
    }

    protected function _prepareApprovalConditions($conditions)
    {
        if (!empty($conditions['keywordType']) && 'truename' == $conditions['keywordType']) {
            $conditions['truename'] = trim($conditions['keyword']);
        }

        if (!empty($conditions['keywordType']) && 'idcard' == $conditions['keywordType']) {
            $conditions['idcard'] = trim($conditions['keyword']);
        }

        unset($conditions['keywordType']);
        unset($conditions['keyword']);

        return $conditions;
    }

    // #72812 修复越权删除头像漏洞
    protected function canManageAvatarFile($userId, $file)
    {
        if ($userId != $file['userId']) {
            return false;
        }

        return true;
    }

    /**
     * @return AuthService
     */
    protected function getAuthService()
    {
        return $this->createService('User:AuthService');
    }

    /**
     * @return UserApprovalDao
     */
    protected function getUserApprovalDao()
    {
        return $this->createDao('User:UserApprovalDao');
    }

    /**
     * @return FriendDao
     */
    protected function getFriendDao()
    {
        return $this->createDao('User:FriendDao');
    }

    /**
     * @return CouponDao
     */
    protected function getCouponDao()
    {
        return $this->createDao('Coupon:CouponDao');
    }

    /**
     * @return UserDao
     */
    protected function getUserDao()
    {
        return $this->createDao('User:UserDao');
    }

    /**
     * @return UserProfileDao
     */
    protected function getProfileDao()
    {
        return $this->createDao('User:UserProfileDao');
    }

    /**
     * @return UserSecureQuestionDao
     */
    protected function getUserSecureQuestionDao()
    {
        return $this->createDao('User:UserSecureQuestionDao');
    }

    /**
     * @return UserBindDao
     */
    protected function getUserBindDao()
    {
        return $this->createDao('User:UserBindDao');
    }

    /**
     * @return TokenDao
     */
    protected function getUserTokenDao()
    {
        return $this->createDao('User:TokenDao');
    }

    /**
     * @return UserFortuneLogDao
     */
    protected function getUserFortuneLogDao()
    {
        return $this->createDao('User:UserFortuneLogDao');
    }

    /**
     * @return CardService
     */
    protected function getCardService()
    {
        return $this->createService('Card:CardService');
    }

    /**
     * @return CouponService
     */
    protected function getCouponService()
    {
        return $this->createService('Coupon:CouponService');
    }

    /**
     * @return UserPayAgreementDao
     */
    protected function getUserPayAgreementDao()
    {
        return $this->createDao('User:UserPayAgreementDao');
    }

    /**
     * @return FileService
     */
    protected function getFileService()
    {
        return $this->createService('Content:FileService');
    }

    /**
     * @return NotificationService
     */
    protected function getNotificationService()
    {
        return $this->createService('User:NotificationService');
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    /**
     * @return LogService
     */
    protected function getLogService()
    {
        return $this->createService('System:LogService');
    }

    /**
     * @return IpBlacklistService
     */
    protected function getIpBlacklistService()
    {
        return $this->createService('System:IpBlacklistService');
    }

    protected function getPasswordEncoder()
    {
        return new MessageDigestPasswordEncoder('sha256');
    }

    /**
     * @return BlacklistService
     */
    protected function getBlacklistService()
    {
        return $this->createService('User:BlacklistService');
    }

    /**
     * @return InviteRecordService
     */
    protected function getInviteRecordService()
    {
        return $this->createService('User:InviteRecordService');
    }

    /**
     * @return RoleService
     */
    protected function getRoleService()
    {
        return $this->createService('Role:RoleService');
    }

    /**
     * @return OrgService
     */
    protected function getOrgService()
    {
        return $this->createService('Org:OrgService');
    }

    /**
     * @return TokenService
     */
    protected function getTokenService()
    {
        return $this->createService('User:TokenService');
    }

    protected function getStudentAssociationService()
    {
        return $this->createService('User:StudentAssociationService');
    }

    protected function getReviewService()
    {
        return $this->createService('Review:ReviewService');
    }

    protected function getNoteService()
    {
        return $this->createService('Course:CourseNoteService');
    }

    protected function getGroupThreadService()
    {
        return $this->createService('Group:ThreadService');
    }

    protected function getGroupService()
    {
        return $this->createService('Group:GroupService');
    }

    protected function getCourseThreadService()
    {
        return $this->createService('Course:ThreadService');
    }

    protected function getThreadService()
    {
        return $this->createService('Thread:ThreadService');
    }

    public function getKernel()
    {
        return ServiceKernel::instance();
    }

    /**
     * @param $type
     *
     * @return string
     */
    private function convertOAuthType($type)
    {
        if ('weixinweb' == $type || 'weixinmob' == $type) {
            $type = 'weixin';
        }

        return $type;
    }

    private function isValidOAuthClient($type)
    {
        $types = array_keys(OAuthClientFactory::clients());
        $types = array_merge($types, ['marketing', 'wechat_app', 'weixin']);

        return in_array($type, $types);
    }
}

class UserSerialize
{
    public static function serialize(array $user)
    {
        return $user;
    }

    public static function unserialize(?array $user = null)
    {
        if (empty($user)) {
            return null;
        }

        $user = self::_userRolesSort($user);

        return $user;
    }

    public static function unserializes(array $users)
    {
        return array_map(function ($user) {
            return UserSerialize::unserialize($user);
        }, $users);
    }

    private static function _userRolesSort($user)
    {
        if (!empty($user['roles'][1]) && 'ROLE_USER' == $user['roles'][1]) {
            $temp = $user['roles'][1];
            $user['roles'][1] = $user['roles'][0];
            $user['roles'][0] = $temp;
        }

        //交换学员角色跟roles数组第0个的位置;

        return $user;
    }
}
