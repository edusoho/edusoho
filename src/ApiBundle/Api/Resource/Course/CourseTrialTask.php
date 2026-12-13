<?php

namespace ApiBundle\Api\Resource\Course;

use ApiBundle\Api\Annotation\ApiConf;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\Common\CommonException;
use Biz\Course\CourseException;

class CourseTrialTask extends AbstractResource
{
    /**
     * @ApiConf(isRequiredAuth=false)
     */
    public function get(ApiRequest $request, $courseId, $indicator)
    {
        $course = $this->service('Course:CourseService')->getCourse($courseId);

        if (!$course) {
            throw CourseException::NOTFOUND_COURSE();
        }

        if ($indicator == 'first') {
            return $this->getFirstTrailTask($course);
        } else {
            throw CommonException::ERROR_PARAMETER();
        }
    }

    private function getFirstTrailTask($course)
    {
        $freeTasks = $this->service('Task:TaskService')->searchTasks(
            array('courseId' => $course['id'], 'isFree' => '1', 'status' => 'published'),
            array('seq' => 'ASC'),
            0,
            PHP_INT_MAX
        );

        foreach ($freeTasks as $freeTask) {
            if (in_array($freeTask['type'], array('video', 'audio', 'ppt', 'doc', 'text'))) {
                return $freeTask;
            }
        }

        if (empty($course['tryLookable']) || empty($course['tryLookLength'])) {
            return null;
        }

        $trialVideoTasks = $this->service('Task:TaskService')->searchTasks(
            array('courseId' => $course['id'], 'type' => 'video', 'status' => 'published'),
            array('seq' => 'ASC'),
            0,
            PHP_INT_MAX
        );
        foreach ($trialVideoTasks as $trialVideoTask) {
            $activity = $this->service('Activity:ActivityService')->getActivity($trialVideoTask['activityId'], true);
            if (!empty($activity['ext']['file']) && 'cloud' === $activity['ext']['file']['storage']) {
                return $trialVideoTask;
            }
        }

        return null;
    }
}
