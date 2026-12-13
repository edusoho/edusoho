<?php

namespace Biz\Course\Dao;

interface StudentLearningDataDao
{
    public function findClassroomHistory($classroomId, array $userIds);

    public function searchTaskResults($courseId, $taskId, array $filters, $offset, $limit);

    public function countTaskResults($courseId, $taskId, array $filters);

    public function countStudents($courseId, array $filters);

    public function summarizeStudents($courseId, array $filters, $compulsoryTaskNum, $startTime);

    public function summarizeClassroomCourseStudents($courseId, $classroomId, $classroomMemberStatus);

    public function countStudentsByDate($courseId, array $filters, $dateField);

    public function countTaskResultsByStatus($courseId, array $filters, array $taskIds);

    public function searchStudents($courseId, array $filters, array $orderBy, $offset, $limit);

    public function findStudentUserIds($courseId, array $filters);
}
