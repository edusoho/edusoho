<?php

namespace AppBundle\Extensions\DataTag;

class OpenCoursesByIdsDataTag extends CourseBaseDataTag implements DataTag
{
    public function getData(array $arguments)
    {
        if (empty($arguments['ids'])) {
            return [];
        }

        $conditions = [
            'status' => 'published',
            'ids'=> $arguments['ids'],
        ];
        $limit = empty($arguments['limit']) ? count($arguments['ids']) : $arguments['limit'];

        $courses = $this->getOpenCourseService()->searchCourses($conditions, ['createdTime' => 'DESC'], 0, count($arguments['ids']));
        // 按传入 ids 顺序排序
        $idsPos = array_flip($arguments['ids']);
        usort($courses, function ($a, $b) use ($idsPos) {
            return $idsPos[$a['id']] <=> $idsPos[$b['id']];
        });

        $courses = array_slice($courses, 0, $limit);

        return $this->getCourseTeachersAndCategories($courses);
    }

    /**
     * @return \Biz\OpenCourse\Service\OpenCourseService
     */
    protected function getOpenCourseService()
    {
        return $this->getServiceKernel()->getBiz()->service('OpenCourse:OpenCourseService');
    }
}