<?php

namespace Tests\Unit\User\Service;

use Biz\BaseTestCase;

class StudentManagementServiceTest extends BaseTestCase
{
    public function testCreateAndUpdateStudentWithAssociations()
    {
        $staffA = $this->createStaff('student_management_staff_a');
        $staffB = $this->createStaff('student_management_staff_b');

        $student = $this->createService('User:StudentManagementService')->createStudentWithAssociations([
            'nickname' => 'managed_student',
            'email' => 'managed_student@example.com',
            'password' => 'Password123!',
            'type' => 'default',
        ], [$staffA['id']]);

        $associationService = $this->createService('User:StudentAssociationService');
        $this->assertEquals([$staffA['id']], $associationService->findStaffIdsByStudentId($student['id']));

        $this->createService('User:StudentManagementService')->updateStudentWithAssociations(
            $student['id'],
            ['truename' => 'Managed Student'],
            [$staffB['id']]
        );

        $this->assertEquals([$staffB['id']], $associationService->findStaffIdsByStudentId($student['id']));
        $this->assertEquals('Managed Student', $this->createService('User:UserService')->getUserProfile($student['id'])['truename']);
    }

    private function createStaff($nickname)
    {
        $userService = $this->createService('User:UserService');
        $staff = $userService->register([
            'nickname' => $nickname,
            'email' => $nickname.'@example.com',
            'password' => 'Password123!',
        ]);
        $userService->changeUserRoles($staff['id'], ['ROLE_USER', 'ROLE_ADMIN']);
        $userService->updateUser($staff['id'], ['isStudent' => 0]);

        return $userService->getUser($staff['id']);
    }
}
