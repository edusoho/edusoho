<?php

namespace Biz\Classroom\Service\Impl;

use Biz\BaseService;
use Biz\Classroom\ClassroomException;
use Biz\Classroom\Service\ClassroomService;
use Biz\Classroom\Service\ClassroomStudentBatchService;
use Biz\Common\BatchTransaction;
use Biz\User\Service\UserService;
use Biz\User\UserException;

class ClassroomStudentBatchServiceImpl extends BaseService implements ClassroomStudentBatchService
{
    public function addStudent($classroomId, $userId)
    {
        return (new BatchTransaction($this->biz))->run(function () use ($classroomId, $userId) {
            $classroom = $this->getClassroomDao()->get($classroomId, ['lock' => true]);
            if (empty($classroom)) {
                throw ClassroomException::NOTFOUND_CLASSROOM();
            }

            $user = $this->getUserService()->getUser($userId);
            if (empty($user)) {
                throw UserException::NOTFOUND_USER();
            }

            if (!empty($user['destroyed'])) {
                throw UserException::USER_IS_DESTROYED();
            }

            if (!empty($user['locked'])) {
                throw UserException::LOCKED_USER();
            }

            $member = $this->getClassroomService()->getClassroomMember($classroomId, $userId);
            if ($this->hasRole($member, 'student')) {
                return $this->makeResult($classroomId, $userId, $member, true);
            }

            if ($this->hasAnyRole($member, ['teacher', 'assistant', 'headTeacher'])) {
                throw ClassroomException::FORBIDDEN_BECOME_STUDENT();
            }

            $this->getClassroomService()->becomeStudentWithOrder($classroomId, $userId, [
                'price' => 0,
                'remark' => '',
            ]);

            $member = $this->getClassroomService()->getClassroomMember($classroomId, $userId);
            if (empty($member)) {
                throw ClassroomException::NOTFOUND_MEMBER();
            }

            return $this->makeResult($classroomId, $userId, $member, false);
        });
    }

    private function makeResult($classroomId, $userId, array $member, $alreadyMember)
    {
        return [
            'classroomId' => (int) $classroomId,
            'userId' => (int) $userId,
            'memberId' => (int) $member['id'],
            'role' => ['student'],
            'alreadyMember' => (bool) $alreadyMember,
            'joinedTime' => date('c', (int) $member['createdTime']),
        ];
    }

    private function hasRole($member, $role)
    {
        return !empty($member)
            && !empty($member['role'])
            && in_array($role, $member['role'], true);
    }

    private function hasAnyRole($member, array $roles)
    {
        return !empty($member)
            && !empty($member['role'])
            && !empty(array_intersect($roles, $member['role']));
    }

    /**
     * @return \Biz\Classroom\Dao\ClassroomDao
     */
    protected function getClassroomDao()
    {
        return $this->createDao('Classroom:ClassroomDao');
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }
}
