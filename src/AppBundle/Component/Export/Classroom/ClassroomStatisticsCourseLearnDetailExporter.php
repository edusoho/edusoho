<?php

namespace AppBundle\Component\Export\Classroom;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Component\Export\Exporter;
use Biz\Classroom\Service\ClassroomService;
use Biz\Classroom\Service\ReportService;

class ClassroomStatisticsCourseLearnDetailExporter extends Exporter
{
    public function getTitles()
    {
        return [
            '用户名',
            '学习情况',
            '学习进度',
            '完成时间',
            '当前学员状态',
        ];
    }

    public function getContent($start, $limit)
    {
        $results = $this->getReportService()->getCourseLearnDetail($this->conditions['classroomId'], $this->conditions['courseId'], $this->conditions, $start, $limit);
        $userIds = ArrayToolkit::column($results, 'userId');

        $users = ArrayToolkit::index($this->getUserService()->findUsersByIds($userIds), 'id');
        $content = [];
        $statusLabels = ['learned' => '已完成', 'learning' => '学习中', 'unLearn' => '未学', 'unknown' => '未记录'];

        foreach ($results as $result) {
            $user = empty($users[$result['userId']]) ? [] : $users[$result['userId']];
            $nickname = empty($user['nickname']) ? '--' : $user['nickname'];

            $content[] = [
                is_numeric($nickname) ? $nickname."\t" : $nickname,
                $statusLabels[$result['learnStatus']],
                $result['finishRate'].'%',
                $result['isLearned'] && $result['finishedTime'] ? date('Y-m-d H:i:s', $result['finishedTime']) : '--',
                'exited' === ($result['memberStatus'] ?? '') ? '已退出' : '在读',
            ];
        }

        return $content;
    }

    public function canExport()
    {
        return $this->getClassroomService()->canHandleClassroom($this->conditions['classroomId'])
            && $this->getClassroomService()->getClassroomCourse($this->conditions['classroomId'], $this->conditions['courseId']);
    }

    public function getCount()
    {
        return $this->getReportService()->getCourseLearnDetailCount($this->conditions['classroomId'], $this->conditions['courseId'], $this->conditions);
    }

    public function buildCondition($conditions)
    {
        $conditions['memberStatus'] = 'all' === ($conditions['memberStatus'] ?? null) ? 'all' : 'active';

        return $conditions;
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->getBiz()->service('Classroom:ClassroomService');
    }

    /**
     * @return ReportService
     */
    protected function getReportService()
    {
        return $this->getBiz()->service('Classroom:ReportService');
    }
}
