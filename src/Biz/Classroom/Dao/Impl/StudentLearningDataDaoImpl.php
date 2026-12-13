<?php

namespace Biz\Classroom\Dao\Impl;

use Biz\Classroom\Dao\StudentLearningDataDao;
use Biz\MemberOperation\Dao\Impl\AbstractStudentLearningDataDao;
use Doctrine\DBAL\Connection;

class StudentLearningDataDaoImpl extends AbstractStudentLearningDataDao implements StudentLearningDataDao
{
    protected $table = 'classroom_member';

    public function buildStudentScopeQuery($classroomId, $memberStatus)
    {
        list($roster, $parameters) = $this->buildQuery($classroomId, ['memberStatus' => $memberStatus], false, []);
        $placeholders = $scopedParameters = [];
        foreach ($parameters as $name => $value) {
            $scopedName = 'classroom_'.$name;
            $placeholders[':'.$name] = ':'.$scopedName;
            $scopedParameters[$scopedName] = $value;
        }

        return ['SELECT students.userId, students.memberStatus FROM ('.strtr($roster, $placeholders).') students', $scopedParameters];
    }

    public function summarizeStudents($classroomId, $memberStatus, array $courseIds)
    {
        list($roster, $params, $types) = $this->buildQuery($classroomId, ['memberStatus' => $memberStatus], false, []);
        $summary = $this->db()->fetchAssoc("SELECT COUNT(*) AS studentCount,
            COUNT(CASE WHEN students.isLearned = 1 THEN 1 END) AS finishedStudentNum FROM ({$roster}) students", $params, $types);
        $summary['sumLearnedTime'] = $courseIds && $summary['studentCount'] ? $this->db()->fetchColumn(
            "SELECT COALESCE(SUM(learn.sumTime), 0) FROM course_plan_learn_daily learn
                INNER JOIN ({$roster}) students ON students.userId = learn.userId WHERE learn.courseId IN (:courseIds)",
            $params + ['courseIds' => $courseIds],
            0,
            $types + ['courseIds' => Connection::PARAM_INT_ARRAY]
        ) : 0;

        return array_map('intval', $summary);
    }

    public function countStudentsByJoinDate($classroomId, $memberStatus, $startTime, $endTime)
    {
        list($roster, $params, $types) = $this->buildQuery($classroomId, [
            'memberStatus' => $memberStatus,
            'startTimeGreaterThan' => $startTime,
            'startTimeLessThan' => $endTime,
        ], false, []);
        $sql = "SELECT FROM_UNIXTIME(students.createdTime, '%Y-%m-%d') AS date, COUNT(*) AS count
            FROM ({$roster}) students GROUP BY date";

        return $this->db()->fetchAll($sql, $params, $types);
    }

    protected function currentStudentsSql(array $fields)
    {
        return "SELECT m.id, m.id AS currentMemberId, NULL AS historyMemberId, 'active' AS memberStatus,
            m.userId, m.classroomId, m.createdTime, NULL AS exitedAt, m.deadline, m.joinedChannel, m.remark,
            m.lastLearnTime, m.learnedCompulsoryTaskNum, m.isFinished AS isLearned, m.finishedTime
            FROM (
                SELECT MAX(id) AS id FROM classroom_member
                WHERE classroomId = :currentTarget AND role LIKE '%|student|%'
                GROUP BY userId
            ) students INNER JOIN classroom_member m ON m.id = students.id";
    }

    protected function exitedStudentsSql(array $fields)
    {
        $createdTime = $this->snapshot('createdTime');
        $deadline = $this->snapshot('deadline');
        $joinedChannel = $this->snapshot('joinedChannel');
        $remark = $this->snapshot('remark');
        $lastLearnTime = $this->snapshot('lastLearnTime');
        $completed = $this->snapshot('learnedCompulsoryTaskNum');
        $isFinished = $this->snapshot('isFinished');
        $finishedTime = $this->snapshot('finishedTime');
        $isStudent = '('.$this->snapshotHasStudentRole('r').')';
        $wasStudent = '('.$this->snapshotHasStudentRole('j').')';

        return "SELECT NULL AS id, NULL AS currentMemberId, history.member_id AS historyMemberId, 'exited' AS memberStatus,
            history.user_id AS userId, history.target_id AS classroomId, IF(history.operate_type = 'join', NULLIF(history.operate_time, 0), CAST({$createdTime} AS UNSIGNED)) AS createdTime, IF(history.operate_type = 'exit', NULLIF(history.operate_time, 0), NULL) AS exitedAt,
            CAST({$deadline} AS UNSIGNED) AS deadline, COALESCE({$joinedChannel}, IF(history.operate_type = 'join', history.reason_type, NULL)) AS joinedChannel, COALESCE({$remark}, '') AS remark, IF(history.operate_type = 'exit', CAST({$lastLearnTime} AS UNSIGNED), NULL) AS lastLearnTime,
            IF(history.operate_type = 'exit', CAST({$completed} AS UNSIGNED), NULL) AS learnedCompulsoryTaskNum, IF(history.operate_type = 'exit', CAST({$isFinished} AS UNSIGNED), NULL) AS isLearned, IF(history.operate_type = 'exit', CAST({$finishedTime} AS UNSIGNED), NULL) AS finishedTime
            FROM (
                SELECT r.user_id, MAX(CONCAT(LPAD(r.operate_time, 10, '0'), LPAD(r.id, 10, '0'))) AS lastEvent
                FROM member_operation_record r
                WHERE r.target_type = 'classroom' AND r.target_id = :historyTarget AND r.operate_type IN ('join', 'exit')
                    AND ({$isStudent} OR (r.operate_type = 'exit' AND EXISTS (
                        SELECT 1 FROM member_operation_record j
                        WHERE j.user_id = r.user_id AND j.member_id = r.member_id AND j.target_type = r.target_type
                            AND j.target_id = r.target_id AND j.operate_type = 'join' AND j.id < r.id
                            AND {$wasStudent}
                    )))
                GROUP BY r.user_id
            ) latest
            INNER JOIN member_operation_record history ON history.id = CAST(RIGHT(latest.lastEvent, 10) AS UNSIGNED)
            WHERE NOT EXISTS (
                SELECT 1 FROM classroom_member m
                WHERE m.classroomId = :checkTarget AND m.userId = latest.user_id AND m.role LIKE '%|student|%'
            )";
    }
}
