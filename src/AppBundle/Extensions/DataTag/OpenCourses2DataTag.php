<?php

namespace AppBundle\Extensions\DataTag;

class OpenCourses2DataTag extends OpenCoursesDataTag implements DataTag
{
    /**
     * 获取公开课列表.
     *
     * 当前 OpenCourses2DataTag 与 OpenCoursesDataTag 的区别是，推荐课程不补全。
     *
     * 可传入的参数：
     *   count      必需 课程数量
     *   orderType  可选 排序规则
     *   categoryId 可选 分类ID
     *
     * @param array $arguments 参数
     *
     * @return array 课程列表
     */
    public function getData(array $arguments)
    {
        $this->checkCount($arguments);
        list($conditions, $orderBy) = $this->filterConditions($arguments);

        $courses = $this->getOpenCourseService()->searchCourses($conditions, $orderBy, 0, $arguments['count']);
        return $this->getCourseTeachersAndCategories($courses);
    }

    protected function filterConditions($arguments)
    {
        $conditions = ['status' => 'published'];
        $orderBy = ['createdTime' => 'DESC'];

        if (!empty($arguments['orderBy']) && 'recommendedSeq' == $arguments['orderBy']) {
            $conditions['recommended'] = 1;
            $orderBy = ['recommendedSeq' => 'ASC'];
        } elseif (!empty($arguments['orderBy']) && 'hitNum' == $arguments['orderBy']) {
            $orderBy = ['hitNum' => 'DESC'];
        } elseif (!empty($arguments['orderBy']) && 'studentNum' == $arguments['orderBy']) {
            $orderBy = ['studentNum' => 'DESC'];
        }

        if (!empty($arguments['categoryId'])) {
            $conditions['categoryId'] = $arguments['categoryId'];
        }

        return [$conditions, $orderBy];
    }
}
