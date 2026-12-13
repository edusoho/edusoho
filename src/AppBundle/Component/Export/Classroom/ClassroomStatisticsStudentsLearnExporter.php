<?php

namespace AppBundle\Component\Export\Classroom;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Component\Export\Exporter;
use Biz\Classroom\Service\ClassroomService;
use Biz\Classroom\Service\ReportService;

class ClassroomStatisticsStudentsLearnExporter extends Exporter
{
    public function getTitles()
    {
        return [
            '用户名',
            '手机号',
            '加入班级时间',
            '课程累加学习时长（分）',
            '完课率',
            '当前学员状态',
        ];
    }

    public function getContent($start, $limit)
    {
        $membersResult = $this->getReportService()->getStudentDetailList($this->conditions['classroomId'], $this->conditions, $this->conditions['orderBy'], $start, $limit);
        $userIds = ArrayToolkit::column($membersResult, 'userId');

        $users = ArrayToolkit::index($this->getUserService()->findUsersByIds($userIds), 'id');
        $content = [];
        foreach ($membersResult as $memberResult) {
            $user = empty($users[$memberResult['userId']]) ? [] : $users[$memberResult['userId']];
            $nickname = empty($user) ? '--' : $user['nickname'];
            $phone = empty($user) ? '--' : $user['verifiedMobile'];
            $content[] = [
                is_numeric($nickname) ? $nickname."\t" : $nickname,
                $phone,
                $memberResult['createdTime'] ? date('Y-m-d H:i', $memberResult['createdTime']) : '未记录',
                null === $memberResult['learnedTime'] ? '未记录' : round($memberResult['learnedTime'] / 60),
                null === $memberResult['rate'] ? '未记录' : $memberResult['rate'].'%',
                'exited' === ($memberResult['memberStatus'] ?? '') ? '已退出' : '在读',
            ];
        }

        return $content;
    }

    public function canExport()
    {
        return $this->getClassroomService()->canHandleClassroom($this->conditions['classroomId']);
    }

    public function getCount()
    {
        return $this->getReportService()->getStudentDetailCount($this->conditions['classroomId'], $this->conditions);
    }

    public function buildCondition($conditions)
    {
        if (!empty($conditions['range'])) {
            $conditions['filter'] = $conditions['range'];
        }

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
