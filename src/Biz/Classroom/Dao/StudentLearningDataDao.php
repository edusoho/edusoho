<?php

namespace Biz\Classroom\Dao;

interface StudentLearningDataDao
{
    public function countStudents($classroomId, array $filters);

    public function searchStudents($classroomId, array $filters, array $orderBy, $offset, $limit);

    public function buildStudentScopeQuery($classroomId, $memberStatus);

    public function summarizeStudents($classroomId, $memberStatus, array $courseIds);

    public function countStudentsByJoinDate($classroomId, $memberStatus, $startTime, $endTime);
}
