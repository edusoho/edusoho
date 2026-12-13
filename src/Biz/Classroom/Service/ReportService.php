<?php

namespace Biz\Classroom\Service;

use Biz\Classroom\DateTimeRange;

interface ReportService
{
    public function getStatisticsOverview($classroomId, $memberStatus);

    public function getStudentTrend($classroomId, DateTimeRange $timeRange, $memberStatus = null);

    public function getStudentDetailList($classroomId, $filterConditions, $sort, $start, $limit);

    public function getStudentDetail($classroomId, $userId, $includeHistory = false);

    public function addStudentLearningData($classroomId, array $members);

    public function getStudentDetailCount($classroomId, $filterConditions);

    public function getCourseDetailList($classroomId, $filterConditions, $start, $limit);

    public function getCourseDetailCount($classroomId, $filterConditions);

    public function getCourseLearnDetail($classroomId, $courseId, $filterConditions, $start, $limit);

    public function getCourseLearnDetailCount($classroomId, $courseId, $filterConditions);
}
