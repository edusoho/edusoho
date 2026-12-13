<?php

namespace Biz\User\Service;

interface StudentAssociationService
{
    public function replaceStudentStaffIds($studentId, array $staffIds);

    public function findStaffIdsByStudentId($studentId);

    public function findStaffIdsByStudentIds(array $studentIds);

    public function isStudentAssociatedWithStaff($studentId, $staffId);

    public function assertCanManageAssociatedStudent($studentId, $staffId, $manageableOrgCode = null);

    public function searchAvailableStaff($keyword, $manageableOrgCode, $start, $limit);

    public function countAvailableStaff($keyword, $manageableOrgCode);

    public function deleteByStudentId($studentId);

    public function deleteByStaffId($staffId);
}
