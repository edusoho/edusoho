<?php

namespace AppBundle\Extensions\DataTag;

use Biz\Classroom\Service\ClassroomService;

class ClassroomsByIdsDataTag extends ClassroomBaseDataTag implements DataTag
{
    public function getData(array $arguments)
    {
        if (empty($arguments['ids'])) {
            return [];
        }
        $classrooms = $this->getClassroomService()->findClassroomsByIds($arguments['ids']);
        $classrooms = array_values(array_filter($classrooms, function ($classroom) {
            return isset($classroom['status']) && $classroom['status'] === 'published';
        }));

        $limit = empty($arguments['limit']) ? count($arguments['ids']) : $arguments['limit'];

        // 按传入 ids 顺序排序
        $idsPos = array_flip($arguments['ids']);
        usort($classrooms, function ($a, $b) use ($idsPos) {
            return $idsPos[$a['id']] <=> $idsPos[$b['id']];
        });

        $classrooms = array_slice($classrooms, 0, $limit);

        $users = array();
        foreach ($classrooms as &$classroom) {
            if (empty($classroom['teacherIds'])) {
                $classroomTeacherIds = array();
            } else {
                $classroomTeacherIds = $classroom['teacherIds'];
            }

            $users = $this->getUserService()->findUsersByIds($classroomTeacherIds);
            $classroom['users'] = $users;
        }
        $this->appendVipInfo($classrooms);

        return $classrooms;
    }
}