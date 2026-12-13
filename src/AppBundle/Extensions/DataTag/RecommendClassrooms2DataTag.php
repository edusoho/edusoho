<?php

namespace AppBundle\Extensions\DataTag;

class RecommendClassrooms2DataTag extends ClassroomBaseDataTag implements DataTag
{
    /**
     * 获取推荐班级列表
     * 与 RecommendClassroomsDataTag 的区别是，该数据标签返回的班级列表只包含推荐班级
     *
     * 可传入的参数：
     *   count    必需 班级数量，取值不能超过100
     *
     * @param array $arguments 参数
     *
     * @return array 班级推荐列表
     */
    public function getData(array $arguments)
    {
        $this->checkCount($arguments);

        $conditions = [
            'status' => 'published',
            'showable' => 1,
            'recommended' => 1,
        ];
        if (!empty($arguments['categoryId'])) {
            $conditions['categoryId'] = $arguments['categoryId'];
        }

        $classrooms = $this->getClassroomService()->searchClassrooms(
            $conditions,
            ['recommendedSeq' => 'ASC'],
            0,
            $arguments['count']
        );

        foreach ($classrooms as &$classroom) {
            $teacherIds = $this->getClassroomService()->findTeachers($classroom['id']);
            $teachers = $this->getUserService()->findUsersByIds($teacherIds);
            $classroom['users'] = $teachers;
        }

        $classrooms =  $this->getWebExtension()->filterClassroomsVipRight($classrooms);
        $this->appendVipInfo($classrooms);
        return $classrooms;
    }
}
