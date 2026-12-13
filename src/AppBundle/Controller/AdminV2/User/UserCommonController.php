<?php

namespace AppBundle\Controller\AdminV2\User;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\Paginator;
use AppBundle\Common\SimpleValidator;
use AppBundle\Controller\AdminV2\BaseController;
use Biz\CloudPlatform\Service\AppService;
use Biz\Content\Service\FileService;
use Biz\Course\Service\CourseService;
use Biz\Org\Service\OrgService;
use Biz\Role\Service\RoleService;
use Biz\System\Service\LogService;
use Biz\System\Service\SettingService;
use Biz\User\Service\AuthService;
use Biz\User\Service\NotificationService;
use Biz\User\Service\TokenService;
use Biz\User\Service\UserFieldService;
use Biz\User\UserException;
use Biz\WeChat\Service\WeChatService;

class UserCommonController extends BaseController
{
    private $keywordType = ['verifiedMobile', 'idcard'];

    public function index($fields, $conditions, $indexTwigUrl, array $requiredConditions = [], array $viewParameters = [])
    {
        $conditions = array_merge($conditions, $fields);
        $conditions = $this->fillUserStatus($conditions);
        $conditions = $this->fillOrgCode($conditions);
        if (!empty($conditions['keyword']) && 'truename' == $conditions['keywordType']) {
            $conditions['userIds'] = $this->getUserService()->findUserIdsByProfileTruename($conditions['keyword']) ?: [0];
            unset($conditions['keywordType'], $conditions['keyword']);
        }
        $conditions = array_merge($conditions, $requiredConditions);

        $userCount = $this->getUserService()->countUsers($conditions);
        $paginator = new Paginator(
            $this->get('request'),
            $userCount,
            20
        );

        $users = $this->getUserService()->searchUsers(
            $conditions,
            ['createdTime' => 'DESC'],
            $paginator->getOffsetCount(),
            $paginator->getPerPageCount()
        );

        //根据mobile或者idcard查询user_profile获得userIds
        if (!empty($conditions['keywordType']) && !empty($conditions['keyword'])) {
            if (in_array($conditions['keywordType'], $this->keywordType)) {
                $preConditions = $this->getUserProfileConditions($conditions);
                $userProfiles = $this->getUserService()->searchUserProfiles(
                    $preConditions,
                    ['id' => 'DESC'],
                    0,
                    $this->getUserService()->searchUserProfileCount($preConditions)
                );

                $userIds = ArrayToolkit::column($userProfiles, 'id');
            }
            if ('wechatNickname' == $conditions['keywordType']) {
                $wechatUsers = $this->getWeChatService()->searchWeChatUsers(['wechatname' => str_replace('%', '\%', urlencode($conditions['keyword']))], [], 0, PHP_INT_MAX, ['userId']);
                $userIds = array_column($wechatUsers, 'userId');
            }

            if (!empty($userIds)) {
                unset($conditions['keywordType']);
                unset($conditions['keyword']);
                $conditions['userIds'] = array_merge(ArrayToolkit::column($users, 'userId'), $userIds);
            } elseif (in_array($conditions['keywordType'], ['idcard', 'wechatNickname'])) {
                unset($conditions['keywordType']);
                unset($conditions['keyword']);
                $conditions['userIds'] = [0];
            }

            $userCount = $this->getUserService()->countUsers($conditions);
            $paginator = new Paginator(
                $this->get('request'),
                $userCount,
                20
            );

            $users = $this->getUserService()->searchUsers(
                $conditions,
                ['createdTime' => 'DESC'],
                $paginator->getOffsetCount(),
                $paginator->getPerPageCount()
            );
        }

        $userIds = ArrayToolkit::column($users, 'id');
        $profiles = $this->getUserService()->findUserProfilesByIds($userIds);
        $wechatUsers = $this->getWeChatService()->findWechatUsersByUserIds($userIds);
        foreach ($wechatUsers as &$wechatUser) {
            $wechatUser['nickname'] = urldecode($wechatUser['nickname']);
        }

        return $this->render($indexTwigUrl, array_merge([
            'users' => $users,
            'userCount' => $userCount,
            'canExport' => $this->getCurrentUser()->hasPermission('custom_export_permission'),
            'allRoles' => $this->getAllRoles(),
            'paginator' => $paginator,
            'profiles' => $profiles,
            'wechatUsers' => array_column($wechatUsers, null, 'userId'),
            'showUserExport' => $this->showUserExport(),
        ], $viewParameters));
    }

    protected function getAllRoles()
    {
        $roles = $this->getRoleService()->searchRoles([], 'created', 0, PHP_INT_MAX);

        $roleDicts = [];
        foreach ($roles as $role) {
            if (($role['code']) != 'ROLE_USER') {
                $roleDicts[$role['code']] = $role['name'];
            }
        }

        return $roleDicts;
    }

    public function emailCheck($request)
    {
        $email = $request->query->get('value');
        $email = str_replace('!', '.', $email);
        list($result, $message) = $this->getAuthService()->checkEmail($email);

        return $this->validateResult($result, $message);
    }

    public function mobileCheck($request)
    {
        $mobile = $request->query->get('value');
        $mobile = str_replace('!', '.', $mobile);
        list($result, $message) = $this->getAuthService()->checkMobile($mobile);

        return $this->validateResult($result, $message);
    }

    public function nicknameCheck($request)
    {
        $nickname = $request->query->get('value');
        list($result, $message) = $this->getAuthService()->checkUsername($nickname);

        return $this->validateResult($result, $message);
    }

    public function emailOrMobileCheck($request)
    {
        $emailOrMobile = $request->query->get('value');
        $emailOrMobile = str_replace('!', '.', $emailOrMobile);
        list($result, $message) = $this->getAuthService()->checkEmailOrMobile($emailOrMobile);

        return $this->validateResult($result, $message);
    }

    protected function validateResult($result, $message)
    {
        if ('success' === $result) {
            $response = ['success' => true, 'message' => ''];
        } else {
            $response = ['success' => false, 'message' => $message];
        }

        return $this->createJsonResponse($response);
    }

    public function create($request, $route, $isStaff = false)
    {
        if ('POST' === $request->getMethod()) {
            $formData = $request->request->all();
            $formData['type'] = 'import';
            $registration = $this->getRegisterData($formData, $request->getClientIp());

            if ($isStaff) {
                if (1 == count($formData['roles'])) {
                    throw UserException::MUST_SELECT_A_STAFFROLE();
                }

                $user = $this->getAuthService()->register($registration);

                $this->get('session')->set('registed_email', $user['email']);

                $this->getUserService()->changeUserRoles($user['id'], $formData['roles']);
                $this->getUserService()->updateUser($user['id'], ['isStudent' => 0]);

                $this->getLogService()->info('user', 'add', "管理员添加新员工 {$user['nickname']} ({$user['id']})");

                return $this->redirect($this->generateUrl($route));
            }

            $staffIds = isset($formData['associatedStaffIds']) ? (array) $formData['associatedStaffIds'] : [];
            $roles = isset($formData['roles']) ? $formData['roles'] : [];
            $user = $this->getStudentManagementService()->createStudentWithAssociations($registration, $staffIds, $roles);

            $this->get('session')->set('registed_email', $user['email']);

            $this->getLogService()->info('user', 'add', "管理员添加新学员 {$user['nickname']} ({$user['id']})");

            if ('admin_v2_my_student' === $route) {
                return $this->createJsonResponse([
                    'currentUserAssigned' => $this->getStudentAssociationService()->isStudentAssociatedWithStaff($user['id'], $this->getCurrentUser()->getId()),
                ]);
            }

            return $this->redirect($this->generateUrl($route));
        }

        return $this->render($this->getCreateUserModal($isStaff));
    }

    protected function getRegisterData($formData, $clientIp)
    {
        if (isset($formData['email'])) {
            $userData['email'] = $formData['email'];
        }

        if (isset($formData['emailOrMobile'])) {
            $userData['emailOrMobile'] = $formData['emailOrMobile'];
            if (SimpleValidator::email($formData['emailOrMobile'])) {
                $userData['email'] = $formData['emailOrMobile'];
            } elseif (SimpleValidator::mobile($formData['emailOrMobile'])) {
                $userData['mobile'] = $formData['emailOrMobile'];
                $userData['verifiedMobile'] = $formData['emailOrMobile'];
            }
        }

        if (isset($formData['mobile'])) {
            $userData['mobile'] = $formData['mobile'];
        }

        $userData['nickname'] = $formData['nickname'];
        $userData['password'] = $formData['password'];
        $userData['createdIp'] = $clientIp;
        $userData['type'] = $formData['type'];
        $userData['passwordInit'] = 1;

        if (isset($formData['orgCode'])) {
            $userData['orgCode'] = $formData['orgCode'];
        }

        return $userData;
    }

    protected function getCreateUserModal($isStaff = false)
    {
        $auth = $this->getSettingService()->get('auth');

        if (isset($auth['register_mode']) && 'email_or_mobile' == $auth['register_mode']) {
            if ($isStaff) {
                return 'admin-v2/user/user-manage/staff-manage/create-by-mobile-or-email-modal.html.twig';
            }

            return 'admin-v2/user/user-manage/create-by-mobile-or-email-modal.html.twig';
        } elseif (isset($auth['register_mode']) && 'mobile' == $auth['register_mode']) {
            if ($isStaff) {
                return 'admin-v2/user/user-manage/staff-manage/create-by-mobile-modal.html.twig';
            }

            return 'admin-v2/user/user-manage/create-by-mobile-modal.html.twig';
        } else {
            if ($isStaff) {
                return 'admin-v2/user/user-manage/staff-manage/create-modal.html.twig';
            }

            return 'admin-v2/user/user-manage/create-modal.html.twig';
        }
    }

    public function edit($request, $id, $route, $editTwigUrl, $manageAssociations = false)
    {
        $user = $this->getUserService()->getUser($id);

        $profile = $this->getUserService()->getUserProfile($user['id']);
        $profile['title'] = $user['title'];

        if ('POST' === $request->getMethod()) {
            $profile = $request->request->all();
            if ($manageAssociations) {
                $staffIds = isset($profile['associatedStaffIds']) ? (array) $profile['associatedStaffIds'] : [];
                unset($profile['associatedStaffIds']);
            }

            if (!((strlen($user['verifiedMobile']) > 0) && isset($profile['mobile']))) {
                if ($manageAssociations) {
                    $this->getStudentManagementService()->updateStudentWithAssociations($user['id'], $profile, $staffIds);
                } else {
                    $this->getUserService()->updateUserProfile($user['id'], $profile, false);
                }
            } else {
                $this->setFlashMessage('danger', 'user.settings.profile.unable_change_bind_mobile');
            }

            if ('admin_v2_my_student' === $route) {
                return $this->createJsonResponse([
                    'currentUserAssigned' => $this->getStudentAssociationService()->isStudentAssociatedWithStaff($user['id'], $this->getCurrentUser()->getId()),
                ]);
            }

            return $this->redirect($this->generateUrl($route));
        }

        $fields = $this->getFields();
        $associatedStaff = [];
        if ($manageAssociations) {
            $associatedStaffIds = $this->getStudentAssociationService()->findStaffIdsByStudentId($user['id']);
            $associatedStaff = $this->getUserService()->findUsersByIds($associatedStaffIds);
        }

        return $this->render($editTwigUrl, [
            'user' => $user,
            'profile' => $profile,
            'fields' => $fields,
            'associatedStaff' => $associatedStaff,
            'manageAssociations' => $manageAssociations,
        ]);
    }

    public function orgUpdate($request, $id, $orgUpdateTwigUrl)
    {
        $user = $this->getUserService()->getUser($id);

        if ($request->isMethod('POST')) {
            $orgCode = $request->request->get('orgCode', $user['orgCode']);
            $this->getUserService()->changeUserOrg($user['id'], $orgCode);
        }

        $org = $this->getOrgService()->getOrgByOrgCode($user['orgCode']);

        return $this->render($orgUpdateTwigUrl, [
            'user' => $user,
            'org' => $org,
        ]);
    }

    public function show($request, $id, $showTwigUrlOne, $showTwigUrlTwo, $showAssociations = false)
    {
        $user = $this->getUserService()->getUserByUUID($id);
        if (empty($user)) {
            $this->createNewException(UserException::NOTFOUND_USER());
        }

        if (1 == $user['destroyed']) {
            return $this->render($showTwigUrlOne, []);
        }
        $profile = $this->getUserService()->getUserProfile($user['id']);
        $profile['title'] = $user['title'];

        $fields = $this->getFields();
        $associatedStaff = [];
        if ($showAssociations) {
            $associatedStaffIds = $this->getStudentAssociationService()->findStaffIdsByStudentId($user['id']);
            $associatedStaff = $this->getUserService()->findUsersByIds($associatedStaffIds);
        }

        return $this->render($showTwigUrlTwo, [
            'user' => $user,
            'profile' => $profile,
            'fields' => $fields,
            'associatedStaff' => $associatedStaff,
        ]);
    }

    public function roles($request, $id, $rolesTwigUrlOne, $rolesTwigUrlTwo, $studentToStaff = false)
    {
        $user = $this->getUserService()->getUser($id);
        $currentUser = $this->getUser();

        if ('POST' === $request->getMethod()) {
            $roles = $request->request->get('roles');
            $isStudent = (int) (count($roles) === 1 && $roles[0] === 'ROLE_USER');
            $this->getUserService()->changeUserRoles($user['id'], $roles);

            if ($studentToStaff) {
                $this->getUserService()->updateUser($user['id'], ['isStudent' => $isStudent]);
            }

            if (!empty($roles)) {
                $roleSet = $this->getRoleService()->searchRoles([], 'created', 0, 9999);
                $rolesByIndexCode = ArrayToolkit::index($roleSet, 'code');
                $roleNames = $this->getRoleNames($roles, $rolesByIndexCode);

                $message = [
                    'userId' => $currentUser['id'],
                    'userName' => $currentUser['nickname'],
                    'role' => implode(',', $roleNames),
                ];

                $this->getNotifiactionService()->notify($user['id'], 'role', $message);
            }
            $user = $this->getUserService()->getUser($id);

            return $this->render($rolesTwigUrlOne, [
                'user' => $user,
                'profile' => $this->getUserService()->getUserProfile($id),
            ]);
        }

        return $this->render($rolesTwigUrlTwo, [
            'user' => $user,
        ]);
    }

    public function updateNicknameCheck($request, $userId)
    {
        $nickname = $request->query->get('value');
        $user = $this->getUserService()->getUser($userId);

        if ($user['nickname'] == $nickname) {
            return $this->createJsonResponse(['success' => true, 'message' => '']);
        }

        list($result, $message) = $this->getAuthService()->checkUsername($nickname);

        return $this->validateResult($result, $message);
    }

    protected function getRoleNames($roles, $roleSet)
    {
        $roleNames = [];
        $roles = array_unique($roles);

        $userRoleDict = $this->get('codeages_plugin.dict_twig_extension')->getDict('userRole');

        $roleDictCodes = array_keys($userRoleDict);

        foreach ($roles as $role) {
            if (in_array($role, $roleDictCodes)) {
                $roleNames[] = $userRoleDict[$role];
            } elseif ('ROLE_BACKEND' === $role) {
                continue;
            } else {
                $role = $roleSet[$role];
                $roleNames[] = $role['name'];
            }
        }

        return $roleNames;
    }

    public function avatar($request, $id, $avatarTwigUrl)
    {
        $user = $this->getUserService()->getUser($id);

        return $this->render($avatarTwigUrl, [
            'user' => $user,
        ]);
    }

    public function qrCode($request, $id, $qrCodeTwigUrl)
    {
        $user = $this->getUserService()->getUser($id);

        return $this->render($qrCodeTwigUrl, [
            'user' => $user,
        ]);
    }

    protected function getFields()
    {
        $fields = $this->getUserFieldService()->getEnabledFieldsOrderBySeq();

        for ($i = 0; $i < count($fields); ++$i) {
            if (strstr($fields[$i]['fieldName'], 'textField')) {
                $fields[$i]['type'] = 'text';
            }

            if (strstr($fields[$i]['fieldName'], 'varcharField')) {
                $fields[$i]['type'] = 'varchar';
            }

            if (strstr($fields[$i]['fieldName'], 'intField')) {
                $fields[$i]['type'] = 'int';
            }

            if (strstr($fields[$i]['fieldName'], 'floatField')) {
                $fields[$i]['type'] = 'float';
            }

            if (strstr($fields[$i]['fieldName'], 'dateField')) {
                $fields[$i]['type'] = 'date';
            }
        }

        return $fields;
    }

    public function avatarCrop($request, $id, $avatarCropTwigUrl)
    {
        $user = $this->getUserService()->getUser($id);

        if ('POST' === $request->getMethod()) {
            $options = $request->request->all();
            $this->getUserService()->changeAvatar($id, $options['images']);

            return $this->createJsonResponse(true);
        }

        $fileId = $request->getSession()->get('fileId');
        list($pictureUrl, $naturalSize, $scaledSize) = $this->getFileService()->getImgFileMetaInfo($fileId, 270, 270);

        return $this->render($avatarCropTwigUrl, [
            'user' => $user,
            'pictureUrl' => $pictureUrl,
            'naturalSize' => $naturalSize,
            'scaledSize' => $scaledSize,
        ]);
    }

    public function assistantQrCodeCrop($request, $id, $assistantQrCodeCropTwigUrl)
    {
        $user = $this->getUserService()->getUser($id);

        if ('POST' === $request->getMethod()) {
            $options = $request->request->all();
            $this->getUserService()->changeAssistantQrCode($id, $options['images']);

            return $this->createJsonResponse(true);
        }

        $fileId = $request->getSession()->get('fileId');
        list($pictureUrl, $naturalSize, $scaledSize) = $this->getFileService()->getImgFileMetaInfo($fileId, 270, 270);

        return $this->render($assistantQrCodeCropTwigUrl, [
            'user' => $user,
            'pictureUrl' => $pictureUrl,
            'naturalSize' => $naturalSize,
            'scaledSize' => $scaledSize,
        ]);
    }

    public function lock($id, $lockTwigUrl)
    {
        $this->getUserService()->lockUser($id);
        $this->kickUserLogout($id);

        return $this->render($lockTwigUrl, [
            'user' => $this->getUserService()->getUser($id),
            'profile' => $this->getUserService()->getUserProfile($id),
        ]);
    }

    public function unlock($id, $unlockTwigUrl)
    {
        $this->getUserService()->unlockUser($id);

        return $this->render($unlockTwigUrl, [
            'user' => $this->getUserService()->getUser($id),
            'profile' => $this->getUserService()->getUserProfile($id),
        ]);
    }

    public function delete($id)
    {
        if ($id == $this->getCurrentUser()->getId()) {
            $this->createNewException(UserException::DELETE_USER_PERMISSION_DENIED());
        }

        $this->getUserService()->deleteUser($id);

        return $this->createJsonResponse(true);
    }

    public function sendPasswordResetEmail($request, $id)
    {
        $user = $this->getUserService()->getUser($id);

        if (empty($user)) {
            $user = $this->getUserService()->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $token = $this->getUserService()->makeToken('password-reset', $user['id'], strtotime('+1 day'));
        $site = $this->setting('site', []);
        try {
            $mailOptions = [
                'to' => $user['email'],
                'template' => 'email_reset_password',
                'params' => [
                    'nickname' => $user['nickname'],
                    'verifyurl' => $this->getHttpHost() . '/password/reset/update?token=' . $token,
                    'sitename' => $site['name'],
                    'siteurl' => $site['url'],
                ],
            ];
            $mailFactory = $this->getBiz()->offsetGet('mail_factory');
            $mail = $mailFactory($mailOptions);
            $mail->send();
            $this->getLogService()->info('user', 'password-reset', "管理员给用户 ${user['nickname']}({$user['id']}) 发送密码重置邮件");
        } catch (\Exception $e) {
            $this->getLogService()->error('user', 'password-reset', "管理员给用户 ${user['nickname']}({$user['id']}) 发送密码重置邮件失败：" . $e->getMessage());
            throw $e;
        }

        return $this->createJsonResponse(true);
    }

    public function sendEmailVerifyEmail($request, $id)
    {
        $user = $this->getUserService()->getUser($id);

        if (empty($user)) {
            $user = $this->getUserService()->getUserByUUID($id);
            if (empty($user)) {
                $this->createNewException(UserException::NOTFOUND_USER());
            }
        }

        $token = $this->getUserService()->makeToken('email-verify', $user['id'], strtotime('+1 day'));

        $site = $this->getSettingService()->get('site', []);
        $verifyurl = $this->getHttpHost() . '/register/email/verify/' . $token;
        try {
            $mailOptions = [
                'to' => $user['email'],
                'template' => 'email_registration',
                'params' => [
                    'sitename' => $site['name'],
                    'siteurl' => $site['url'],
                    'verifyurl' => $verifyurl,
                    'nickname' => $user['nickname'],
                ],
            ];

            $mailFactory = $this->getBiz()->offsetGet('mail_factory');
            $mail = $mailFactory($mailOptions);
            $mail->send();
            $this->getLogService()->info('user', 'send_email_verify', "管理员给用户 {$user['nickname']}({$user['id']}) 发送Email验证邮件");
        } catch (\Exception $e) {
            $this->getLogService()->error('user', 'send_email_verify', "管理员给用户 {$user['nickname']}({$user['id']}) 发送Email验证邮件失败：" . $e->getMessage());
            throw $e;
        }

        return $this->createJsonResponse(true);
    }

    public function changeNickname($request, $userId, $changeNicknameTwigUrl)
    {
        $user = $this->getUserService()->getUser($userId);

        if ('POST' === $request->getMethod()) {
            $formData = $request->request->all();
            $this->getAuthService()->changeNickname($user['id'], $formData['nickname']);
            $this->kickUserLogout($user['id']);

            return $this->createJsonResponse(true);
        }

        return $this->render($changeNicknameTwigUrl, [
            'user' => $user,
        ]);
    }

    public function changePassword($request, $userId, $changePasswordTwigUrl)
    {
        $user = $this->getUserService()->getUser($userId);

        if ('POST' === $request->getMethod()) {
            $formData = $request->request->all();
            $this->getAuthService()->changePassword($user['id'], null, $formData['newPassword']);
            $this->kickUserLogout($user['id']);

            return $this->createJsonResponse(true);
        }

        return $this->render($changePasswordTwigUrl, [
            'user' => $user,
        ]);
    }

    private function showUserExport()
    {
        $app = $this->getAppService()->findInstallApp('UserImporter');
        if (!empty($app) && array_key_exists('version', $app)) {
            return version_compare($app['version'], '1.0.2', '>=');
        }

        return false;
    }

    protected function kickUserLogout($userId)
    {
        $tokens = $this->getTokenService()->findTokensByUserIdAndType($userId, 'mobile_login');
        if (!empty($tokens)) {
            foreach ($tokens as $token) {
                $this->getTokenService()->destoryToken($token['token']);
            }
        }
    }

    protected function getUserProfileConditions($conditions)
    {
        if ('verifiedMobile' == $conditions['keywordType']) {
            return ['mobile' => $conditions['keyword']];
        } else {
            return ['idcard' => $conditions['keyword']];
        }
    }

    /**
     * @return RoleService
     */
    protected function getRoleService()
    {
        return $this->createService('Role:RoleService');
    }

    /**
     * @return NotificationService
     */
    protected function getNotificationService()
    {
        return $this->createService('User:NotificationService');
    }

    /**
     * @return LogService
     */
    protected function getLogService()
    {
        return $this->createService('System:LogService');
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    /**
     * @return TokenService
     */
    protected function getTokenService()
    {
        return $this->createService('User:TokenService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }

    /**
     * @return AuthService
     */
    protected function getAuthService()
    {
        return $this->createService('User:AuthService');
    }

    /**
     * @return AppService
     */
    protected function getAppService()
    {
        return $this->createService('CloudPlatform:AppService');
    }

    /**
     * @return UserFieldService
     */
    protected function getUserFieldService()
    {
        return $this->createService('User:UserFieldService');
    }

    /**
     * @return NotificationService
     */
    protected function getNotifiactionService()
    {
        return $this->createService('User:NotificationService');
    }

    /**
     * @return FileService
     */
    protected function getFileService()
    {
        return $this->createService('Content:FileService');
    }

    /**
     * @return OrgService
     */
    protected function getOrgService()
    {
        return $this->createService('Org:OrgService');
    }

    protected function getStudentAssociationService()
    {
        return $this->createService('User:StudentAssociationService');
    }

    protected function getStudentManagementService()
    {
        return $this->createService('User:StudentManagementService');
    }

    /**
     * @return WeChatService
     */
    protected function getWeChatService()
    {
        return $this->createService('WeChat:WeChatService');
    }
}
