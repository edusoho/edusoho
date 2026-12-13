<?php

namespace Biz\User\Dao;

use Codeages\Biz\Framework\Dao\AdvancedDaoInterface;

interface StudentAssociationDao extends AdvancedDaoInterface
{
    public function getByStudentIdAndStaffId($studentId, $staffId);

    public function findByStudentId($studentId);

    public function findByStudentIds(array $studentIds);

    public function deleteByStudentId($studentId);

    public function deleteByStaffId($staffId);
}
