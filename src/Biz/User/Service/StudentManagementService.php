<?php

namespace Biz\User\Service;

interface StudentManagementService
{
    public function createStudentWithAssociations(array $registration, array $staffIds = [], array $roles = []);

    public function updateStudentWithAssociations($studentId, array $profile, array $staffIds = []);
}
