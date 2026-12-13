<?php

namespace Biz\Course\Service;

interface StudentLearningDataService
{
    public function countStudents($courseId, array $filters);

    public function summarizeStudents($courseId, array $filters, $compulsoryTaskNum, $startTime);

    public function countStudentsByDate($courseId, array $filters, $dateField);

    public function countTaskResultsByStatus($courseId, array $filters, array $taskIds);

    public function searchStudents($courseId, array $filters, array $orderBy, $offset, $limit);

    public function getStudent($courseId, $userId);

    public function findStudentsByUserIds($courseId, array $userIds);

    public function countTaskResults(array $task, $memberStatus, $rosterOnly = false);

    public function searchTaskResults(array $task, $memberStatus, $offset, $limit, $rosterOnly = false);

    public function getRecordStudentIds($courseId, $memberStatus, array $userIds = null);
}
