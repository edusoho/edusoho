<?php

namespace Biz\User\Dao\Impl;

use Biz\User\Dao\StudentAssociationDao;
use Codeages\Biz\Framework\Dao\AdvancedDaoImpl;

class StudentAssociationDaoImpl extends AdvancedDaoImpl implements StudentAssociationDao
{
    protected $table = 'user_associated_staff';

    public function getByStudentIdAndStaffId($studentId, $staffId)
    {
        return $this->getByFields(['studentId' => $studentId, 'staffId' => $staffId]);
    }

    public function findByStudentId($studentId)
    {
        return $this->findByFields(['studentId' => $studentId]);
    }

    public function findByStudentIds(array $studentIds)
    {
        return empty($studentIds) ? [] : $this->findInField('studentId', $studentIds);
    }

    public function deleteByStudentId($studentId)
    {
        return $this->db()->delete($this->table(), ['studentId' => $studentId]);
    }

    public function deleteByStaffId($staffId)
    {
        return $this->db()->delete($this->table(), ['staffId' => $staffId]);
    }

    public function declares()
    {
        return [
            'timestamps' => ['createdTime', 'updatedTime'],
            'orderbys' => ['id', 'createdTime'],
            'conditions' => [
                'studentId = :studentId',
                'staffId = :staffId',
                'studentId IN (:studentIds)',
                'staffId IN (:staffIds)',
            ],
        ];
    }
}
