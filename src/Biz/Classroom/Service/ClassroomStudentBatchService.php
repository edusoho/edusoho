<?php

namespace Biz\Classroom\Service;

interface ClassroomStudentBatchService
{
    /**
     * 批量添加班级学员接口的单条处理。
     *
     * @param int $classroomId
     * @param int $userId
     *
     * @return array
     */
    public function addStudent($classroomId, $userId);
}
