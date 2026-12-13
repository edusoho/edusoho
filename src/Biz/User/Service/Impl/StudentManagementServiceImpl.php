<?php

namespace Biz\User\Service\Impl;

use Biz\BaseService;
use Biz\User\Service\AuthService;
use Biz\User\Service\StudentAssociationService;
use Biz\User\Service\StudentManagementService;
use Biz\User\Service\UserService;
use Biz\User\UserException;

class StudentManagementServiceImpl extends BaseService implements StudentManagementService
{
    public function createStudentWithAssociations(array $registration, array $staffIds = [], array $roles = [])
    {
        $this->assertCanManageStudents();
        $this->assertOrgCodeManageable(isset($registration['orgCode']) ? $registration['orgCode'] : null);

        try {
            $this->beginTransaction();
            $user = $this->getAuthService()->register($registration);
            if (!empty($roles)) {
                $roles[] = 'ROLE_USER';
                $this->getUserService()->changeUserRoles($user['id'], array_values(array_unique($roles)));
            }
            $this->getStudentAssociationService()->replaceStudentStaffIds($user['id'], $staffIds);
            $this->commit();
        } catch (\Exception $e) {
            $this->rollback();
            throw $e;
        }

        return $this->getUserService()->getUser($user['id']);
    }

    public function updateStudentWithAssociations($studentId, array $profile, array $staffIds = [])
    {
        $this->assertCanManageStudent($studentId);

        try {
            $this->beginTransaction();
            $this->getUserService()->getUser($studentId, true);
            $updatedProfile = $this->getUserService()->updateUserProfile($studentId, $profile, false);
            $this->getStudentAssociationService()->replaceStudentStaffIds($studentId, $staffIds);
            $this->commit();
        } catch (\Exception $e) {
            $this->rollback();
            throw $e;
        }

        return $updatedProfile;
    }

    private function assertCanManageStudents()
    {
        $currentUser = $this->getCurrentUser();
        if (!$currentUser->hasPermission('admin_v2_user_manage') && !$currentUser->hasPermission('admin_v2_my_student_manage')) {
            $this->createNewException(UserException::PERMISSION_DENIED());
        }
    }

    private function assertCanManageStudent($studentId)
    {
        $currentUser = $this->getCurrentUser();
        if ($currentUser->hasPermission('admin_v2_user_manage')) {
            return;
        }

        if (!$currentUser->hasPermission('admin_v2_my_student_manage')) {
            $this->createNewException(UserException::PERMISSION_DENIED());
        }

        $this->getStudentAssociationService()->assertCanManageAssociatedStudent($studentId, $currentUser->getId());
    }

    private function assertOrgCodeManageable($orgCode)
    {
        $magic = $this->getSettingService()->get('magic', []);
        if (empty($magic['enable_org']) || empty($orgCode)) {
            return;
        }

        if (!is_string($orgCode)) {
            $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
        }

        if (0 !== strpos($orgCode, $this->getCurrentUser()->getSelectOrgCode())) {
            $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
        }
    }

    /**
     * @return AuthService
     */
    private function getAuthService()
    {
        return $this->createService('User:AuthService');
    }

    /**
     * @return UserService
     */
    private function getUserService()
    {
        return $this->createService('User:UserService');
    }

    /**
     * @return StudentAssociationService
     */
    private function getStudentAssociationService()
    {
        return $this->createService('User:StudentAssociationService');
    }

    private function getSettingService()
    {
        return $this->createService('System:SettingService');
    }
}
