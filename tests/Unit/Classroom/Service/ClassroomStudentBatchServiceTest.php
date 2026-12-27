<?php

namespace Tests\Unit\Classroom\Service;

use Biz\BaseTestCase;
use Biz\Classroom\ClassroomException;
use Biz\Classroom\Dao\ClassroomDao;
use Biz\Classroom\Dao\ClassroomMemberDao;
use Biz\Classroom\Service\ClassroomService;
use Biz\Classroom\Service\ClassroomStudentBatchService;
use Biz\Role\Util\PermissionBuilder;
use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use Biz\User\UserException;

class ClassroomStudentBatchServiceTest extends BaseTestCase
{
    private $classroomSequence = 0;

    public function testAddStudentToPublishedClassroom()
    {
        $classroom = $this->createClassroom('published');
        $user = $this->createUser('published');
        $this->assertSame(0, $this->getClassroomStudentNum($classroom['id']));

        $result = $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);

        $this->assertSame(
            ['classroomId', 'userId', 'memberId', 'role', 'alreadyMember', 'joinedTime'],
            array_keys($result)
        );
        $this->assertSame((int) $classroom['id'], $result['classroomId']);
        $this->assertSame((int) $user['id'], $result['userId']);
        $this->assertGreaterThan(0, $result['memberId']);
        $this->assertSame(['student'], $result['role']);
        $this->assertFalse($result['alreadyMember']);
        $this->assertNotFalse(\DateTime::createFromFormat(DATE_ATOM, $result['joinedTime']));

        $member = $this->findMember($classroom['id'], $user['id']);
        $this->assertNotEmpty($member);
        $this->assertSame($result['memberId'], (int) $member['id']);
        $this->assertSame('|student|', $member['role']);
        $this->assertSame($result['joinedTime'], date('c', (int) $member['createdTime']));
        $this->assertSame(1, $this->countMembers($classroom['id'], $user['id']));
        $this->assertSame(1, $this->getClassroomStudentNum($classroom['id']));
        $this->assertSame(1, $this->countJoinOperationRecords($classroom['id'], $user['id']));
        $this->assertTrue($this->getUserService()->verifyPassword($user['id'], 'Student123!'));
    }

    public function testAddStudentIsIdempotentForExistingMember()
    {
        $classroom = $this->createClassroom('published');
        $user = $this->createUser('idempotent');

        $first = $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);
        $originalJoinedTime = time() - 3600;
        $this->getClassroomMemberDao()->update($first['memberId'], ['createdTime' => $originalJoinedTime]);

        $second = $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);

        $this->assertSame($first['memberId'], $second['memberId']);
        $this->assertSame(date('c', $originalJoinedTime), $second['joinedTime']);
        $this->assertTrue($second['alreadyMember']);
        $this->assertSame(['student'], $second['role']);
        $this->assertSame(1, $this->countMembers($classroom['id'], $user['id']));
        $this->assertSame(1, $this->getClassroomStudentNum($classroom['id']));
        $this->assertSame(1, $this->countJoinOperationRecords($classroom['id'], $user['id']));
    }

    public function testExistingStudentWithAdditionalRoleIsIdempotent()
    {
        $classroom = $this->createClassroom('published');
        $user = $this->createUser('mixed_role');
        $member = $this->getClassroomMemberDao()->create([
            'classroomId' => $classroom['id'],
            'userId' => $user['id'],
            'role' => ['assistant', 'student'],
        ]);

        $result = $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);

        $this->assertSame((int) $member['id'], $result['memberId']);
        $this->assertTrue($result['alreadyMember']);
        $this->assertSame(['student'], $result['role']);
        $this->assertSame(1, $this->countMembers($classroom['id'], $user['id']));
        $this->assertSame('|assistant|student|', $this->findMember($classroom['id'], $user['id'])['role']);
    }

    public function testSequentialCallsInSameBatchDoNotCreateDuplicateMembers()
    {
        $classroom = $this->createClassroom('published');
        $user = $this->createUser('sequential');

        $first = $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);
        $second = $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);

        $this->assertFalse($first['alreadyMember']);
        $this->assertTrue($second['alreadyMember']);
        $this->assertSame($first['memberId'], $second['memberId']);
        $this->assertSame(1, $this->countMembers($classroom['id'], $user['id']));
    }

    public function testAddStudentToDraftClassroomAndRejectOrdinaryUserSelfJoin()
    {
        $classroom = $this->createClassroom('draft');
        $user = $this->createUser('draft');

        $result = $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);

        $this->assertFalse($result['alreadyMember']);
        $this->assertSame(['student'], $result['role']);
        $this->assertSame(1, $this->countMembers($classroom['id'], $user['id']));
        $this->assertSame('draft', $this->getClassroomRow($classroom['id'])['status']);

        $ordinaryUser = $this->createUser('ordinary');
        $this->switchCurrentUser($ordinaryUser);
        $this->assertBizException(
            ClassroomException::class,
            ClassroomException::UNPUBLISHED_CLASSROOM,
            function () use ($classroom, $ordinaryUser) {
                $this->getClassroomService()->becomeStudent($classroom['id'], $ordinaryUser['id']);
            }
        );
    }

    public function testAuditorIsConvertedToStudentWithoutDuplicateMember()
    {
        $classroom = $this->createClassroom('published');
        $user = $this->createUser('auditor');
        $auditor = $this->getClassroomMemberDao()->create([
            'classroomId' => $classroom['id'],
            'userId' => $user['id'],
            'role' => ['auditor'],
        ]);

        $result = $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);

        $this->assertSame((int) $auditor['id'], $result['memberId']);
        $this->assertFalse($result['alreadyMember']);
        $this->assertSame(['student'], $result['role']);
        $member = $this->findMember($classroom['id'], $user['id']);
        $this->assertSame('|student|', $member['role']);
        $this->assertSame($result['joinedTime'], date('c', (int) $member['createdTime']));
        $this->assertSame(1, $this->countMembers($classroom['id'], $user['id']));
        $this->assertSame(1, $this->getClassroomStudentNum($classroom['id']));
    }

    /**
     * @dataProvider roleConflictProvider
     */
    public function testRejectsRoleConflictWithoutChangingMember($role)
    {
        $classroom = $this->createClassroom('published');
        $user = $this->createUser('conflict');
        $member = $this->getClassroomMemberDao()->create([
            'classroomId' => $classroom['id'],
            'userId' => $user['id'],
            'role' => [$role],
        ]);

        $this->assertBizException(
            ClassroomException::class,
            ClassroomException::FORBIDDEN_BECOME_STUDENT,
            function () use ($classroom, $user) {
                $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);
            }
        );

        $storedMember = $this->findMember($classroom['id'], $user['id']);
        $this->assertSame((int) $member['id'], (int) $storedMember['id']);
        $this->assertSame('|'.$role.'|', $storedMember['role']);
        $this->assertSame(1, $this->countMembers($classroom['id'], $user['id']));
        $this->assertSame(0, $this->getClassroomStudentNum($classroom['id']));
    }

    public function roleConflictProvider()
    {
        return [
            ['teacher'],
            ['assistant'],
            ['headTeacher'],
        ];
    }

    /**
     * @dataProvider unavailableUserProvider
     */
    public function testRejectsUnavailableUser($field, $expectedCode)
    {
        $classroom = $this->createClassroom('published');
        $user = $this->createUser($field);
        $this->getUserService()->updateUser($user['id'], [$field => 1]);

        $this->assertBizException(
            UserException::class,
            $expectedCode,
            function () use ($classroom, $user) {
                $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);
            }
        );

        $this->assertSame(0, $this->countMembers($classroom['id'], $user['id']));
        $this->assertSame(0, $this->getClassroomStudentNum($classroom['id']));
    }

    public function unavailableUserProvider()
    {
        return [
            ['destroyed', UserException::USER_IS_DESTROYED],
            ['locked', UserException::LOCKED_USER],
        ];
    }

    public function testRejectsMissingUser()
    {
        $classroom = $this->createClassroom('published');

        $this->assertBizException(
            UserException::class,
            UserException::NOTFOUND_USER,
            function () use ($classroom) {
                $this->getClassroomStudentBatchService()->addStudent($classroom['id'], 999999);
            }
        );
    }

    public function testRejectsMissingClassroom()
    {
        $this->assertBizException(
            ClassroomException::class,
            ClassroomException::NOTFOUND_CLASSROOM,
            function () {
                $this->getClassroomStudentBatchService()->addStudent(999999, 888888);
            }
        );
    }

    public function testFailedItemRollsBackAndSubsequentAddStudentSucceeds()
    {
        $classroom = $this->createClassroom('published');

        $this->assertBizException(
            UserException::class,
            UserException::NOTFOUND_USER,
            function () use ($classroom) {
                $this->getClassroomStudentBatchService()->addStudent($classroom['id'], 999999);
            }
        );
        $this->assertTrue($this->biz['db']->isTransactionActive());

        $user = $this->createUser('afterrollback');
        $result = $this->getClassroomStudentBatchService()->addStudent($classroom['id'], $user['id']);

        $this->assertFalse($result['alreadyMember']);
        $this->assertSame(1, $this->countMembers($classroom['id'], $user['id']));
        $this->assertSame(1, $this->getClassroomStudentNum($classroom['id']));
    }

    private function assertBizException($expectedClass, $expectedCode, \Closure $callback)
    {
        $exception = null;
        try {
            $callback();
        } catch (\Exception $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception, 'Expected an exception to be thrown.');
        $this->assertInstanceOf($expectedClass, $exception);
        $this->assertSame($expectedCode, $exception->getCode());

        return $exception;
    }

    private function createUser($suffix)
    {
        return $this->getUserService()->register([
            'nickname' => 'student_'.$suffix,
            'email' => 'student_'.$suffix.'@example.com',
            'password' => 'Student123!',
            'createdIp' => '127.0.0.1',
            'roles' => ['ROLE_USER'],
        ]);
    }

    private function createClassroom($status)
    {
        ++$this->classroomSequence;
        $classroom = $this->getClassroomService()->addClassroom([
            'title' => 'Batch Classroom '.$this->classroomSequence,
        ]);

        if ('published' === $status) {
            $classroom = $this->getClassroomDao()->update($classroom['id'], ['status' => 'published']);
        }

        return $classroom;
    }

    private function switchCurrentUser(array $user)
    {
        $currentUser = new CurrentUser();
        $currentUser->fromArray($user);
        $currentUser->setPermissions(PermissionBuilder::instance()->getPermissionsByRoles($currentUser->getRoles()));
        $this->getServiceKernel()->setCurrentUser($currentUser);
    }

    private function getClassroomRow($classroomId)
    {
        return $this->biz['db']->fetchAssoc('SELECT * FROM classroom WHERE id = ?', [$classroomId]);
    }

    private function getClassroomStudentNum($classroomId)
    {
        return (int) $this->biz['db']->fetchColumn('SELECT studentNum FROM classroom WHERE id = ?', [$classroomId]);
    }

    private function findMember($classroomId, $userId)
    {
        return $this->biz['db']->fetchAssoc(
            'SELECT * FROM classroom_member WHERE classroomId = ? AND userId = ? LIMIT 1',
            [$classroomId, $userId]
        );
    }

    private function countMembers($classroomId, $userId)
    {
        return (int) $this->biz['db']->fetchColumn(
            'SELECT COUNT(*) FROM classroom_member WHERE classroomId = ? AND userId = ?',
            [$classroomId, $userId]
        );
    }

    private function countJoinOperationRecords($classroomId, $userId)
    {
        return (int) $this->biz['db']->fetchColumn(
            'SELECT COUNT(*) FROM member_operation_record WHERE target_id = ? AND target_type = ? AND user_id = ? AND operate_type = ?',
            [$classroomId, 'classroom', $userId, 'join']
        );
    }

    /**
     * @return ClassroomStudentBatchService
     */
    private function getClassroomStudentBatchService()
    {
        return $this->createService('Classroom:ClassroomStudentBatchService');
    }

    /**
     * @return ClassroomService
     */
    private function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

    /**
     * @return ClassroomDao
     */
    private function getClassroomDao()
    {
        return $this->createDao('Classroom:ClassroomDao');
    }

    /**
     * @return ClassroomMemberDao
     */
    private function getClassroomMemberDao()
    {
        return $this->createDao('Classroom:ClassroomMemberDao');
    }

    /**
     * @return UserService
     */
    private function getUserService()
    {
        return $this->createService('User:UserService');
    }
}
