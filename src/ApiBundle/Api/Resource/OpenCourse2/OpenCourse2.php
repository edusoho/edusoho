<?php

namespace ApiBundle\Api\Resource\OpenCourse2;

use ApiBundle\Api\Annotation\ApiConf;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\OpenCourse\Service\OpenCourseService;

class OpenCourse2 extends AbstractResource
{
    /**
     * 公共课查询接口
     * 原来的OpenCourse接口只是查询了直播公开课，当前接口同时查询直播、录播公开课
     *
     * @ApiConf(isRequiredAuth=false)
     */
    public function search(ApiRequest $request)
    {
        list($offset, $limit) = $this->getOffsetAndLimit($request);

        $sort = $this->getSort($request);
        if (empty($sort)) {
            $sort = ['createdTime' => 'DESC'];
        }

        $conditions = $request->query->all();
        $conditions['status'] = 'published';

        if (array_key_exists('recommendedSeq', $sort)) {
            $conditions['recommended'] = 1;
            $sort = ['recommendedSeq' => 'ASC'];
        }

        $searchLimit = empty($conditions['ids']) ? $limit : count($conditions['ids']);

        $total = $this->getOpenCourseService()->countCourses($conditions);
        $courses = $this->getOpenCourseService()->searchCourses($conditions, $sort, $offset, $searchLimit);

        if (!empty($conditions['ids'])) {
            // 按传入 ids 顺序排序
            $idsPos = array_flip($conditions['ids']);
            usort($courses, function ($a, $b) use ($idsPos) {
                return $idsPos[$a['id']] <=> $idsPos[$b['id']];
            });
            $courses = array_slice($courses, 0, $limit);
        }

        $this->getOCUtil()->multiple($courses, array('userId', 'teacherIds'));

        return $this->makePagingObject($courses, $total, $offset, $limit);
    }

    /**
     * @return OpenCourseService
     */
    protected function getOpenCourseService()
    {
        return $this->service('OpenCourse:OpenCourseService');
    }
}