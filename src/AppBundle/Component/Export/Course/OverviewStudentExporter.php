<?php

namespace AppBundle\Component\Export\Course;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Component\Export\Exporter;

class OverviewStudentExporter extends Exporter
{
    public function canExport()
    {
        $user = $this->getUser();
        try {
            $tryManageCourse = $this->getCourseService()->tryManageCourse($this->parameter['courseId']);
        } catch (\Exception $e) {
            return false;
        }

        return $user->isAdmin() || !empty($tryManageCourse);
    }

    public function getCount()
    {
        if (isset($this->conditions['memberStatus'])) {
            return $this->getStudentLearningDataService()->countStudents($this->parameter['courseId'], $this->conditions);
        }

        return $this->getCourseMemberService()->countMembers($this->conditions);
    }

    public function getTitles()
    {
        $titles = [
            'task.learn_data_detail.nickname',
            'task.learn_data_detail.mobile',
            'task.learn_data_detail.finished_rate',
        ];
        $tasks = $this->getAllTaskByCourseId();

        $taskTitles = ArrayToolkit::column($tasks, 'title');
        foreach ($taskTitles as &$taskTitle) {
            $taskTitle = is_numeric($taskTitle) ? $taskTitle."\t" : $taskTitle;
        }

        if (isset($this->conditions['memberStatus'])) {
            $titles[] = 'student.learning_status';
        }

        return array_merge($titles, $taskTitles);
    }

    public function getContent($start, $limit)
    {
        $course = $this->getCourseService()->getCourse($this->parameter['courseId']);

        $members = isset($this->conditions['memberStatus'])
            ? $this->getStudentLearningDataService()->searchStudents($course['id'], $this->conditions, $this->parameter['orderBy'], $start, $limit)
            : $this->getCourseMemberService()->searchMembers($this->conditions, $this->parameter['orderBy'], $start, $limit);

        $userIds = ArrayToolkit::column($members, 'userId');
        $taskCount = $this->countTasksByCourseId();

        list($users, $tasks, $taskResults, $userProfiles) = $this->getReportService()->getStudentDetail($course['id'], $userIds, $taskCount);

        $datas = [];

        $status = [
            'finish' => '已完成',
            'start' => '学习中',
        ];

        foreach ($members as $member) {
            $userTaskResults = !empty($taskResults[$member['userId']]) ? $taskResults[$member['userId']] : [];

            $user = $users[$member['userId']];
            $data = [];
            $data[] = is_numeric($user['nickname']) ? $user['nickname']."\t" : $user['nickname'];
            $userProfile = $userProfiles[$member['userId']];
            $data[] = empty($user['mobile']) ? empty($userProfile['mobile']) ? '' : $userProfile['mobile'] : $user['mobile'];
            $learnProccess = (empty($member['learnedCompulsoryTaskNum']) || empty($course['compulsoryTaskNum'])) ? 0 : (int) ($member['learnedCompulsoryTaskNum'] * 100 / $course['compulsoryTaskNum']);
            $data[] = $learnProccess > 100 ? '100%' : $learnProccess.'%';

            if (isset($member['memberStatus'])) {
                $data[] = $this->container->get('translator')->trans('student.learning_status.'.$member['memberStatus']);
            }

            foreach ($tasks as $task) {
                $taskResult = !empty($userTaskResults[$task['id']]) ? $userTaskResults[$task['id']] : [];
                $data[] = empty($taskResult) ? '未开始' : $status[$taskResult['status']];
            }

            $datas[] = $data;
        }

        return $datas;
    }

    private function getAllTaskByCourseId()
    {
        return $this->getTaskService()->searchTasks(
            [
                'courseId' => $this->parameter['courseId'],
                'isOptional' => 0,
                'status' => 'published',
            ],
            ['seq' => 'ASC'],
            0,
            PHP_INT_MAX
        );
    }

    private function countTasksByCourseId()
    {
        return $this->getTaskService()->countTasks(
            [
                'courseId' => $this->parameter['courseId'],
                'isOptional' => 0,
                'status' => 'published',
            ]
        );
    }

    public function buildParameter($conditions)
    {
        $parameter = parent::buildParameter($conditions);
        $parameter['courseId'] = $conditions['courseId'];
        $parameter['orderBy'] = $this->getReportService()->buildStudentDetailOrderBy($conditions);

        return $parameter;
    }

    public function buildCondition($conditions)
    {
        return $this->getReportService()->buildStudentDetailConditions($conditions, $conditions['courseId']);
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

    private function getStudentLearningDataService()
    {
        return $this->getBiz()->service('Course:StudentLearningDataService');
    }

    protected function getCourseMemberService()
    {
        return $this->getBiz()->service('Course:MemberService');
    }
}
