<?php

namespace AppBundle\Extensions\DataTag;

use Biz\Classroom\Service\ClassroomService;

class PopularClassroomsDataTag extends ClassroomBaseDataTag implements DataTag
{
    public function getData(array $arguments)
    {
        $this->checkCount($arguments);

        $conditions = array(
            'status' => 'published',
            'showable' => 1,
        );
        if (!empty($arguments['categoryId'])) {
            $conditions['categoryId'] = $arguments['categoryId'];
        }
        $classrooms = $this->getClassroomService()->searchClassrooms(
            $conditions,
            array('studentNum' => 'DESC'),
            0,
            $arguments['count']
        );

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