<?php

namespace Biz\Classroom\Service;

interface ClassroomBatchService
{
    /**
     * 批量创建班级接口的单条处理。
     *
     * @return array
     */
    public function createClassroom(array $item);
}
