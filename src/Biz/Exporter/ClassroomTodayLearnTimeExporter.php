<?php

namespace Biz\Exporter;

use AppBundle\Common\ArrayToolkit;
use Biz\Classroom\ClassroomException;
use Biz\Classroom\Service\ClassroomService;
use Biz\User\Service\UserService;
use Biz\Visualization\Service\ActivityDataDailyStatisticsService;
use Biz\Visualization\Service\CoursePlanLearnDataDailyStatisticsService;

class ClassroomTodayLearnTimeExporter extends BaseSheetAddStyleExporter
{
    const BATCH_SIZE = 500;

    protected $classroomId;

    protected $processedCount = 0;

    protected $progressCallback;

    public function getExportFileName()
    {
        return sprintf('classroom_%d_today_learn_time_%s.xls', $this->classroomId, date('Ymd_His'));
    }

    public function getSortedHeadingRow()
    {
        return [
            '用户名' => 'nickname',
            '手机号' => 'verifiedMobile',
            '加入班级时间' => 'createdTime',
            '课程累加学习时长（分）' => 'learnedTime',
            '完课率' => 'finishedRate',
        ];
    }

    public function buildExportSheetData($params)
    {
        $this->classroomId = (int) $params['classroomId'];
        $this->processedCount = 0;

        $classroom = $this->getClassroomService()->getClassroom($this->classroomId);
        if (empty($classroom)) {
            throw ClassroomException::NOTFOUND_CLASSROOM();
        }

        $today = strtotime(date('Y-m-d'));
        $this->refreshTodayLearnData($today);

        $classroomCourses = $this->getClassroomService()->findCoursesByClassroomId($this->classroomId);
        $courseIds = ArrayToolkit::column($classroomCourses, 'id');
        $memberConditions = [
            'classroomId' => $this->classroomId,
            'role' => 'student',
        ];
        $memberCount = $this->getClassroomService()->searchMemberCount($memberConditions);

        $sheet = $this->PHPExcel->getActiveSheet();
        $sheet->setTitle('学员学习时长');
        $this->writeHeader($sheet);

        $rowNumber = 2;
        while ($this->processedCount < $memberCount) {
            $members = $this->getClassroomService()->searchMembers(
                $memberConditions,
                ['createdTime' => 'DESC'],
                $this->processedCount,
                self::BATCH_SIZE,
                ['userId', 'createdTime', 'learnedCompulsoryTaskNum']
            );
            if (empty($members)) {
                break;
            }

            $userIds = ArrayToolkit::column($members, 'userId');
            $users = ArrayToolkit::index($this->getUserService()->findUsersByIds($userIds), 'id');
            $learnedTimes = empty($courseIds) ? [] : ArrayToolkit::index(
                $this->getCoursePlanLearnDataDailyStatisticsService()->sumLearnedTimeGroupByUserId([
                    'courseIds' => $courseIds,
                    'userIds' => $userIds,
                ]),
                'userId'
            );

            foreach ($members as $member) {
                $user = empty($users[$member['userId']]) ? [] : $users[$member['userId']];
                $learnedTime = empty($learnedTimes[$member['userId']]['learnedTime']) ? 0 : $learnedTimes[$member['userId']]['learnedTime'];
                $rate = empty($classroom['compulsoryTaskNum'])
                    ? 0
                    : min(100, round($member['learnedCompulsoryTaskNum'] * 100 / $classroom['compulsoryTaskNum'], 3));

                $this->writeRow($sheet, $rowNumber, [
                    empty($user['nickname']) ? '--' : $user['nickname'],
                    empty($user['verifiedMobile']) ? '--' : $user['verifiedMobile'],
                    date('Y-m-d H:i', $member['createdTime']),
                    round($learnedTime / 60),
                    $rate.'%',
                ]);
                ++$rowNumber;
            }

            $this->processedCount += count($members);
            if (is_callable($this->progressCallback)) {
                call_user_func($this->progressCallback, $this->processedCount, $memberCount);
            }
        }

        $sheet->freezePane('A2');
        $sheet->getColumnDimension('A')->setWidth(24);
        $sheet->getColumnDimension('B')->setWidth(18);
        $sheet->getColumnDimension('C')->setWidth(20);
        $sheet->getColumnDimension('D')->setWidth(24);
        $sheet->getColumnDimension('E')->setWidth(12);
    }

    public function setProgressCallback(callable $callback)
    {
        $this->progressCallback = $callback;
    }

    public function getProcessedCount()
    {
        return $this->processedCount;
    }

    protected function refreshTodayLearnData($today)
    {
        $statisticsService = $this->getActivityDataDailyStatisticsService();
        $statisticsService->statisticsCoursePlanStayDailyData($today, time() + 1);
        $statisticsService->statisticsCoursePlanLearnDailyData($today);
    }

    protected function writeHeader(\PHPExcel_Worksheet $sheet)
    {
        foreach (array_keys($this->getSortedHeadingRow()) as $column => $header) {
            $sheet->setCellValueByColumnAndRow($column, 1, $header);
        }
        $sheet->getStyle('A1:E1')->getFont()->setBold(true);
    }

    protected function writeRow(\PHPExcel_Worksheet $sheet, $rowNumber, array $row)
    {
        $sheet->setCellValueExplicitByColumnAndRow(0, $rowNumber, (string) $row[0], \PHPExcel_Cell_DataType::TYPE_STRING);
        $sheet->setCellValueExplicitByColumnAndRow(1, $rowNumber, (string) $row[1], \PHPExcel_Cell_DataType::TYPE_STRING);
        $sheet->setCellValueByColumnAndRow(2, $rowNumber, $row[2]);
        $sheet->setCellValueByColumnAndRow(3, $rowNumber, $row[3]);
        $sheet->setCellValueByColumnAndRow(4, $rowNumber, $row[4]);
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }

    /**
     * @return ActivityDataDailyStatisticsService
     */
    protected function getActivityDataDailyStatisticsService()
    {
        return $this->createService('Visualization:ActivityDataDailyStatisticsService');
    }

    /**
     * @return CoursePlanLearnDataDailyStatisticsService
     */
    protected function getCoursePlanLearnDataDailyStatisticsService()
    {
        return $this->createService('Visualization:CoursePlanLearnDataDailyStatisticsService');
    }
}
