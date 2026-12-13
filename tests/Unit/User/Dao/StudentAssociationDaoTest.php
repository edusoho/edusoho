<?php

namespace Tests\Unit\User\Dao;

use Tests\Unit\Base\BaseDaoTestCase;

class StudentAssociationDaoTest extends BaseDaoTestCase
{
    public function testFindAndDeleteAssociations()
    {
        $first = $this->getDao()->create($this->getDefaultMockFields());
        $second = $this->getDao()->create([
            'studentId' => 10,
            'staffId' => 21,
            'createdUserId' => 1,
        ]);

        $this->assertEquals($first['id'], $this->getDao()->getByStudentIdAndStaffId(10, 20)['id']);
        $this->assertCount(2, $this->getDao()->findByStudentId(10));

        $this->getDao()->deleteByStaffId(20);
        $this->assertNull($this->getDao()->getByStudentIdAndStaffId(10, 20));

        $this->getDao()->deleteByStudentId(10);
        $this->assertNull($this->getDao()->get($second['id']));
    }

    protected function getDefaultMockFields()
    {
        return [
            'studentId' => 10,
            'staffId' => 20,
            'createdUserId' => 1,
        ];
    }
}
