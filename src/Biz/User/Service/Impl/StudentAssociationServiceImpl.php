<?php

namespace Biz\User\Service\Impl;

use AppBundle\Common\ArrayToolkit;
use Biz\BaseService;
use Biz\System\Service\SettingService;
use Biz\User\Dao\StudentAssociationDao;
use Biz\User\Dao\UserDao;
use Biz\User\Service\StudentAssociationService;
use Biz\User\Service\UserService;
use Biz\User\Support\RoleHelper;
use Biz\User\UserException;

class StudentAssociationServiceImpl extends BaseService implements StudentAssociationService
{
    const MAX_STAFF_COUNT = 5;

    public function replaceStudentStaffIds($studentId, array $staffIds)
    {
        $staffIds = $this->normalizeStaffIds($staffIds);
        if (count($staffIds) > self::MAX_STAFF_COUNT) {
            $this->createNewException(UserException::ASSOCIATED_STAFF_LIMIT_EXCEEDED());
        }

        try {
            $this->beginTransaction();
            $student = $this->getUserService()->getUser($studentId, true);
            $this->assertValidStudent($student);

            sort($staffIds, SORT_NUMERIC);
            foreach ($staffIds as $staffId) {
                $staff = $this->getUserService()->getUser($staffId, true);
                $this->assertValidStaff($staff);
                $this->assertUserInManageableOrg($staff);
            }

            $beforeStaffIds = $this->findStaffIdsByStudentId($studentId);
            $this->getStudentAssociationDao()->deleteByStudentId($studentId);
            foreach ($staffIds as $staffId) {
                $this->getStudentAssociationDao()->create([
                    'studentId' => $studentId,
                    'staffId' => $staffId,
                    'createdUserId' => $this->getCurrentUser()->getId(),
                ]);
            }

            $this->commit();
        } catch (\Exception $e) {
            $this->rollback();
            throw $e;
        }

        $this->getLogService()->info('user', 'association_update', sprintf(
            '更新学员关联人员，学员ID：%s，变更前：%s，变更后：%s',
            $studentId,
            implode(',', $beforeStaffIds),
            implode(',', $staffIds)
        ));

        return $this->getStudentAssociationDao()->findByStudentId($studentId);
    }

    public function findStaffIdsByStudentId($studentId)
    {
        $staffIds = array_values(ArrayToolkit::column($this->getStudentAssociationDao()->findByStudentId($studentId), 'staffId'));
        sort($staffIds, SORT_NUMERIC);

        return $staffIds;
    }

    public function findStaffIdsByStudentIds(array $studentIds)
    {
        $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
        $staffIdsByStudentId = array_fill_keys($studentIds, []);
        foreach ($this->getStudentAssociationDao()->findByStudentIds($studentIds) as $association) {
            $staffIdsByStudentId[$association['studentId']][] = (int) $association['staffId'];
        }

        foreach ($staffIdsByStudentId as $studentId => $staffIds) {
            sort($staffIds, SORT_NUMERIC);
            $staffIdsByStudentId[$studentId] = $staffIds;
        }

        return $staffIdsByStudentId;
    }

    public function isStudentAssociatedWithStaff($studentId, $staffId)
    {
        return !empty($this->getStudentAssociationDao()->getByStudentIdAndStaffId($studentId, $staffId));
    }

    public function assertCanManageAssociatedStudent($studentId, $staffId, $manageableOrgCode = null)
    {
        $student = $this->getUserService()->getUser($studentId);
        $this->assertValidStudent($student);

        if (!$this->isStudentAssociatedWithStaff($studentId, $staffId)) {
            $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
        }

        $this->assertUserInManageableOrg($student, $manageableOrgCode);

        return $student;
    }

    public function searchAvailableStaff($keyword, $manageableOrgCode, $start, $limit)
    {
        $manageableOrgCode = $this->normalizeManageableOrgCode($manageableOrgCode);

        return $this->getUserDao()->searchAvailableStaff($keyword, $manageableOrgCode, $start, $limit);
    }

    public function countAvailableStaff($keyword, $manageableOrgCode)
    {
        $manageableOrgCode = $this->normalizeManageableOrgCode($manageableOrgCode);

        return $this->getUserDao()->countAvailableStaff($keyword, $manageableOrgCode);
    }

    public function deleteByStudentId($studentId)
    {
        return $this->getStudentAssociationDao()->deleteByStudentId($studentId);
    }

    public function deleteByStaffId($staffId)
    {
        return $this->getStudentAssociationDao()->deleteByStaffId($staffId);
    }

    private function assertValidStudent($student)
    {
        if (empty($student)
            || !empty($student['destroyed'])
            || 'system' === $student['type']
            || empty($student['isStudent'])
            || empty($student['roles'])
            || !RoleHelper::isStudent($student['roles'])) {
            $this->createNewException(UserException::INVALID_ASSOCIATED_STUDENT());
        }
    }

    private function normalizeStaffIds(array $staffIds)
    {
        $normalizedIds = [];
        foreach ($staffIds as $staffId) {
            if ((!is_int($staffId) && !is_string($staffId)) || !ctype_digit((string) $staffId) || (int) $staffId <= 0) {
                $this->createNewException(UserException::INVALID_ASSOCIATED_STAFF());
            }
            $normalizedIds[] = (int) $staffId;
        }

        return array_values(array_unique($normalizedIds));
    }

    private function assertValidStaff($staff)
    {
        if (empty($staff)
            || !empty($staff['destroyed'])
            || 'system' === $staff['type']
            || empty($staff['roles'])
            || !RoleHelper::isStaff($staff['roles'])) {
            $this->createNewException(UserException::INVALID_ASSOCIATED_STAFF());
        }
    }

    private function assertUserInManageableOrg($user, $manageableOrgCode = null)
    {
        $manageableOrgCode = $this->normalizeManageableOrgCode($manageableOrgCode);
        if (null !== $manageableOrgCode && 0 !== strpos($user['orgCode'], $manageableOrgCode)) {
            $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
        }
    }

    private function normalizeManageableOrgCode($manageableOrgCode)
    {
        $magic = $this->getSettingService()->get('magic', []);
        if (empty($magic['enable_org'])) {
            return null;
        }

        $currentOrgCode = $this->getCurrentUser()->getSelectOrgCode();
        if (empty($manageableOrgCode)) {
            return $currentOrgCode;
        }

        if (!is_string($manageableOrgCode)) {
            $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
        }

        if (0 !== strpos($manageableOrgCode, $currentOrgCode)) {
            $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
        }

        return $manageableOrgCode;
    }

    /**
     * @return StudentAssociationDao
     */
    private function getStudentAssociationDao()
    {
        return $this->createDao('User:StudentAssociationDao');
    }

    /**
     * @return UserDao
     */
    private function getUserDao()
    {
        return $this->createDao('User:UserDao');
    }

    /**
     * @return UserService
     */
    private function getUserService()
    {
        return $this->createService('User:UserService');
    }

    /**
     * @return SettingService
     */
    private function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    private function getLogService()
    {
        return $this->createService('System:LogService');
    }
}
