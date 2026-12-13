<?php

namespace Biz\Course\Service;

interface ReportService
{
    public function summary($courseId, $memberStatus = null);

    public function getCompletionRateTrend($courseId, $startDate, $endDate, $memberStatus = null);

    public function getStudentTrend($courseId, $timeRange, $memberStatus = null);

    public function searchUserIdsByCourseIdAndFilterAndSortAndKeyword($courseId, $filter, $sort, $start, $limit);

    public function getStudentDetail($courseId, $userIds);

    public function getStudentVideoWatchDetail($courseId, $userId, $taskId);
}
