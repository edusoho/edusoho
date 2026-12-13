<?php

namespace AppBundle\Component\Export\Course;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Component\Export\Exporter;
use Biz\Task\Service\TaskResultService;

class OverviewNormalTaskDetailExporter extends Exporter
{
    public function canExport()
    {
        $user = $this->getUser();
        $task = $this->getTaskService()->getTask($this->parameter['courseTaskId']);

        try {
            $tryManageCourse = $this->getCourseService()->tryManageCourse($task['courseId']);
        } catch (\Exception $e) {
            return false;
        }

        return $user->isAdmin() || !empty($tryManageCourse);
    }

    public function getCount()
    {
        if (isset($this->conditions['memberStatus'])) {
            $task = $this->getTaskService()->getTask($this->parameter['courseTaskId']);

            return $this->getBiz()->service('Course:StudentLearningDataService')->countTaskResults($task, $this->conditions['memberStatus'], true);
        }

        return $this->getTaskResultService()->countTaskResults($this->conditions);
    }

    public function getTitles()
    {
        $task = $this->getTaskService()->getTask($this->parameter['courseTaskId']);
        //需要重构
        if ('video' === $task['type']) {
            return array_merge($this->studentStatusTitles(), [
                'task.learn_data_detail.join_time',
                'task.learn_data_detail.finished_time',
                'task.learn_data_detail.stay_total_time',
                'task.learn_data_detail.video_total_time',
                'task.learn_data_detail.stay_de_weight_time',
                'task.learn_data_detail.video_de_weight_time',
            ]);
        }

        return array_merge($this->studentStatusTitles(), [
            'task.learn_data_detail.join_time',
            'task.learn_data_detail.finished_time',
            'task.learn_data_detail.learn_total_time',
            'task.learn_data_detail.learn_deWeight_time',
        ]);
    }

    private function studentStatusTitles()
    {
        $titles = ['task.learn_data_detail.nickname'];
        if (isset($this->conditions['memberStatus'])) {
            $titles[] = 'student.learning_status';
        }

        return $titles;
    }

    public function getContent($start, $limit)
    {
        $task = $this->getTaskService()->getTask($this->parameter['courseTaskId']);
        $taskResults = isset($this->conditions['memberStatus'])
            ? $this->getBiz()->service('Course:StudentLearningDataService')->searchTaskResults($task, $this->conditions['memberStatus'], $start, $limit, true)
            : $this->getTaskResultService()->searchTaskResults($this->conditions, ['createdTime' => 'ASC'], $start, $limit);

        $userIds = ArrayToolkit::column($taskResults, 'userId');
        $users = $this->getUserService()->findUsersByIds($userIds);

        $datas = [];

        foreach ($taskResults as $taskResult) {
            $user = $users[$taskResult['userId']];

            $data = [];
            $data[] = is_numeric($user['nickname']) ? $user['nickname']."\t" : $user['nickname'];
            if (isset($taskResult['memberStatus'])) {
                $data[] = $this->container->get('translator')->trans('student.learning_status.'.$taskResult['memberStatus']);
            }
            $data[] = date('Y-m-d H:i:s', $taskResult['createdTime']);
            $data[] = empty($taskResult['finishedTime']) ? '-' : date('Y-m-d H:i:s', $taskResult['finishedTime']);
            $data[] = empty($taskResult['time']) ? '-' : round(($taskResult['time'] / 60), 1);
            if ('video' === $task['type']) {
                $data[] = empty($taskResult['watchTime']) ? '-' : round(($taskResult['watchTime'] / 60), 1);
            }
            $data[] = empty($taskResult['pureStayTime']) ? '-' : round(($taskResult['pureStayTime'] / 60), 1);
            if ('video' === $task['type']) {
                $data[] = empty($taskResult['pureWatchTime']) ? '-' : round(($taskResult['pureWatchTime'] / 60), 1);
            }
            $datas[] = $data;
        }

        return $datas;
    }

    public function buildParameter($conditions)
    {
        $parameter = parent::buildParameter($conditions);
        $parameter['courseTaskId'] = $conditions['courseTaskId'];

        return $parameter;
    }

    public function buildCondition($conditions)
    {
        return ArrayToolkit::parts($conditions, ['courseTaskId', 'memberStatus']);
    }

    protected function getReportService()
    {
        return $this->getBiz()->service('Course:ReportService');
    }

    /**
     * @return TaskService
     */
    protected function getTaskService()
    {
        return $this->getBiz()->service('Task:TaskService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->getBiz()->service('Course:CourseService');
    }

    protected function getCourseMemberService()
    {
        return $this->getBiz()->service('Course:MemberService');
    }

    /**
     * @return TaskResultService
     */
    protected function getTaskResultService()
    {
        return $this->getBiz()->service('Task:TaskResultService');
    }
}
