<?php

namespace Tests\Unit\User\Service;

use Biz\BaseTestCase;
use Biz\User\Service\StudentAssociationService;

class StudentAssociationServiceTest extends BaseTestCase
{
    public function testReplaceAndFindStudentStaffIds()
    {
        $student = $this->createUser('association_student');
        $staffA = $this->createStaff('association_staff_a');
        $staffB = $this->createStaff('association_staff_b');

        $this->getStudentAssociationService()->replaceStudentStaffIds($student['id'], [$staffB['id'], $staffA['id'], $staffA['id']]);

        $this->assertEquals([$staffA['id'], $staffB['id']], $this->getStudentAssociationService()->findStaffIdsByStudentId($student['id']));
        $this->assertTrue($this->getStudentAssociationService()->isStudentAssociatedWithStaff($student['id'], $staffA['id']));

        $this->getStudentAssociationService()->replaceStudentStaffIds($student['id'], [$staffB['id']]);
        $this->assertEquals([$staffB['id']], $this->getStudentAssociationService()->findStaffIdsByStudentId($student['id']));
    }

    public function testFindStaffIdsByStudentIds()
    {
        $studentA = $this->createUser('association_batch_student_a');
        $studentB = $this->createUser('association_batch_student_b');
        $studentWithoutStaff = $this->createUser('association_batch_student_empty');
        $staffA = $this->createStaff('association_batch_staff_a');
        $staffB = $this->createStaff('association_batch_staff_b');
        $this->getStudentAssociationService()->replaceStudentStaffIds($studentA['id'], [$staffB['id'], $staffA['id']]);
        $this->getStudentAssociationService()->replaceStudentStaffIds($studentB['id'], [$staffB['id']]);

        $this->assertEquals([
            $studentA['id'] => [$staffA['id'], $staffB['id']],
            $studentB['id'] => [$staffB['id']],
            $studentWithoutStaff['id'] => [],
        ], $this->getStudentAssociationService()->findStaffIdsByStudentIds([
            $studentA['id'],
            $studentB['id'],
            $studentWithoutStaff['id'],
        ]));
    }

    /**
     * @expectedException \Biz\User\UserException
     * @expectedExceptionMessage exception.user.associated_staff_limit_exceeded
     */
    public function testReplaceRejectsMoreThanFiveStaffMembers()
    {
        $this->getStudentAssociationService()->replaceStudentStaffIds(1, [1, 2, 3, 4, 5, 6]);
    }

    /**
     * @expectedException \Biz\User\UserException
     * @expectedExceptionMessage exception.user.invalid_associated_staff
     */
    public function testReplaceRejectsStudentAsStaff()
    {
        $student = $this->createUser('invalid_association_student');

        $this->getStudentAssociationService()->replaceStudentStaffIds($student['id'], [$student['id']]);
    }

    public function testLegacyStaffWithStudentFlagCanBeSearchedAndAssociated()
    {
        $student = $this->createUser('legacy_staff_student');
        $legacyStaff = $this->createUser('legacy_staff');
        $this->createService('User:UserService')->changeUserRoles($legacyStaff['id'], ['ROLE_USER', 'ROLE_ADMIN']);
        $legacyStaff = $this->createService('User:UserService')->getUser($legacyStaff['id']);

        $this->assertEquals(1, $legacyStaff['isStudent']);
        $staff = $this->getStudentAssociationService()->searchAvailableStaff('legacy_staff', null, 0, 10);
        $this->assertEquals([$legacyStaff['id']], array_column($staff, 'id'));
        $this->assertEquals(1, $this->getStudentAssociationService()->countAvailableStaff('legacy_staff', null));

        $this->getStudentAssociationService()->replaceStudentStaffIds($student['id'], [$legacyStaff['id']]);
        $this->assertTrue($this->getStudentAssociationService()->isStudentAssociatedWithStaff($student['id'], $legacyStaff['id']));
    }

    /**
     * @expectedException \Biz\User\UserException
     * @expectedExceptionMessage exception.user.student_association_permission_denied
     */
    public function testAssertCanManageRejectsUnassociatedStaff()
    {
        $student = $this->createUser('unassociated_student');
        $associatedStaff = $this->createStaff('associated_staff');
        $otherStaff = $this->createStaff('other_staff');
        $this->getStudentAssociationService()->replaceStudentStaffIds($student['id'], [$associatedStaff['id']]);

        $this->getStudentAssociationService()->assertCanManageAssociatedStudent($student['id'], $otherStaff['id']);
    }

    public function testRoleChangesRemoveInvalidAssociations()
    {
        $student = $this->createUser('role_change_student');
        $staff = $this->createStaff('role_change_staff');
        $this->getStudentAssociationService()->replaceStudentStaffIds($student['id'], [$staff['id']]);

        $this->createService('User:UserService')->changeUserRoles($staff['id'], ['ROLE_USER']);
        $this->assertFalse($this->getStudentAssociationService()->isStudentAssociatedWithStaff($student['id'], $staff['id']));

        $otherStaff = $this->createStaff('role_change_other_staff');
        $this->getStudentAssociationService()->replaceStudentStaffIds($student['id'], [$otherStaff['id']]);
        $this->createService('User:UserService')->changeUserRoles($student['id'], ['ROLE_USER', 'ROLE_ADMIN']);
        $this->assertSame([], $this->getStudentAssociationService()->findStaffIdsByStudentId($student['id']));
    }

    private function createUser($nickname)
    {
        return $this->createService('User:UserService')->register([
            'nickname' => $nickname,
            'email' => $nickname.'@example.com',
            'password' => 'Password123!',
        ]);
    }

    private function createStaff($nickname)
    {
        $staff = $this->createUser($nickname);
        $this->createService('User:UserService')->changeUserRoles($staff['id'], ['ROLE_USER', 'ROLE_ADMIN']);
        $this->createService('User:UserService')->updateUser($staff['id'], ['isStudent' => 0]);

        return $this->createService('User:UserService')->getUser($staff['id']);
    }

    /**
     * @return StudentAssociationService
     */
    private function getStudentAssociationService()
    {
        return $this->createService('User:StudentAssociationService');
    }
}
