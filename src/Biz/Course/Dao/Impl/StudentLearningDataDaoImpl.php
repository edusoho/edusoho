<?php

namespace Biz\Course\Dao\Impl;

use Biz\Course\Dao\StudentLearningDataDao;
use Biz\MemberOperation\Dao\Impl\AbstractStudentLearningDataDao;
use Doctrine\DBAL\Connection;

class StudentLearningDataDaoImpl extends AbstractStudentLearningDataDao implements StudentLearningDataDao
{
    const MEMBER_FIELDS = [
        'courseId', 'courseSetId', 'classroomId', 'createdTime', 'deadline', 'joinedChannel', 'remark', 'locked',
        'lastLearnTime', 'learnedCompulsoryTaskNum', 'isLearned', 'finishedTime', 'startLearnTime',
        'noteNum', 'noteLastUpdateTime', 'lastViewTime',
    ];

    protected $table = 'course_member';

    public function searchStudents($courseId, array $filters, array $orderBy, $offset, $limit)
    {
        list($sql, $parameters, $types, $fields) = $this->buildQuery($courseId, $filters, false, $orderBy);
        $order = $this->studentOrderSql($orderBy);
        $page = $this->paginateStudentsSql($sql, $order, $offset, $limit);
        $memberColumns = 'm.'.implode(', m.', array_diff(self::MEMBER_FIELDS, $fields));
        // The page is fixed before fetching member details, within the same database read.
        $rows = $this->db()->fetchAll("SELECT roster.*, m.id AS currentMemberId, {$memberColumns},
            history.member_id AS historyMemberId, history.target_id AS historyCourseId, history.course_set_id AS historyCourseSetId,
            history.operate_type AS operation, history.operate_time AS operationTime, history.reason_type AS operationReason,
            history.data AS memberSnapshot
            FROM ({$page}) roster
            LEFT JOIN course_member m ON roster.memberStatus = 'active' AND m.id = roster.recordId
            LEFT JOIN member_operation_record history ON roster.memberStatus = 'exited' AND history.id = roster.recordId
            {$order}", $parameters, $types);

        $selectedFields = array_flip($fields);
        $memberFields = array_flip(self::MEMBER_FIELDS);
        $students = $joinFallback = $exitedUsers = [];
        foreach ($rows as $index => $row) {
            $student = [
                'id' => $row['currentMemberId'],
                'currentMemberId' => $row['currentMemberId'],
                'historyMemberId' => $row['historyMemberId'],
                'memberStatus' => $row['classroomMemberStatus'] ?? $row['memberStatus'],
                'userId' => $row['userId'],
                'exitedAt' => null,
            ];
            if ('active' === $row['memberStatus']) {
                $students[$index] = $student + array_intersect_key($row, $memberFields);
                continue;
            }

            $student += array_intersect_key($row, $selectedFields) + $this->exitedMemberDetails($row);
            if ('exit' === $row['operation']) {
                $student['exitedAt'] = (int) $row['operationTime'] ?: null;
                if ((!isset($selectedFields['createdTime']) && null === $student['createdTime'])
                    || (!isset($selectedFields['joinedChannel']) && null === $student['joinedChannel'])) {
                    $joinFallback[$index] = $row['historyMemberId'];
                }
            }
            $students[$index] = $student;
            $exitedUsers[$index] = $row['userId'];
        }

        if ($joinFallback) {
            $joins = $this->db()->fetchAll($this->joinedStudentsSql(true), [
                'joinedTarget' => $courseId,
                'joinedUsers' => array_values(array_intersect_key($exitedUsers, $joinFallback)),
            ], ['joinedUsers' => Connection::PARAM_INT_ARRAY]);
            $byMember = [];
            foreach ($joins as $join) {
                $byMember[$join['user_id']][$join['member_id']] = $join;
            }
            foreach ($joinFallback as $index => $memberId) {
                $join = $byMember[$exitedUsers[$index]][$memberId] ?? [];
                foreach (['createdTime' => 'joinedAt', 'joinedChannel' => 'joinedChannel'] as $field => $source) {
                    if (!isset($selectedFields[$field])) {
                        $students[$index][$field] = $students[$index][$field] ?? $join[$source] ?? null;
                    }
                }
            }
        }

        if ($exitedUsers && !empty($filters['includeProgress'] ?? true) && !isset($selectedFields['learnedCompulsoryTaskNum'])) {
            $results = $this->db()->fetchAll($this->completedCompulsoryTasksSql(true), [
                'progressTarget' => $courseId,
                'userIds' => array_values($exitedUsers),
            ], ['userIds' => Connection::PARAM_INT_ARRAY]);
            $completed = array_column($results, 'completed', 'userId');
            foreach ($exitedUsers as $index => $userId) {
                $students[$index]['learnedCompulsoryTaskNum'] = $completed[$userId] ?? 0;
            }
        }

        return $students;
    }

    public function findStudentUserIds($courseId, array $filters)
    {
        return array_column(parent::searchStudents($courseId, $filters, [], 0, PHP_INT_MAX), 'userId');
    }

    public function summarizeStudents($courseId, array $filters, $compulsoryTaskNum, $startTime)
    {
        list($roster, $params, $types) = $this->buildQuery($courseId, $filters, false, [], ['createdTime', 'learnedCompulsoryTaskNum', 'lastLearnTime']);
        $sql = "SELECT COUNT(*) AS studentNum,
            COUNT(CASE WHEN createdTime >= :studentSince THEN 1 END) AS studentNumToday,
            COUNT(CASE WHEN learnedCompulsoryTaskNum >= :requiredTasks THEN 1 END) AS finishedNum,
            COUNT(CASE WHEN learnedCompulsoryTaskNum >= :requiredTasksToday AND lastLearnTime >= :finishedSince THEN 1 END) AS finishedNumToday
            FROM ({$roster}) students";
        $params += [
            'studentSince' => $startTime,
            'finishedSince' => $startTime,
            'requiredTasks' => $compulsoryTaskNum,
            'requiredTasksToday' => $compulsoryTaskNum,
        ];

        return array_map('intval', $this->db()->fetchAssoc($sql, $params, $types));
    }

    public function summarizeClassroomCourseStudents($courseId, $classroomId, $classroomMemberStatus)
    {
        list($roster, $params, $types) = $this->buildQuery($courseId, [
            'classroomId' => $classroomId,
            'classroomMemberStatus' => $classroomMemberStatus,
        ], false, [], ['isLearned', 'lastLearnTime', 'learnedCompulsoryTaskNum']);
        $sql = "SELECT COUNT(*) AS studentNum,
            COUNT(CASE WHEN isLearned = 1 THEN 1 END) AS finishedNum,
            COUNT(CASE WHEN isLearned = 0 AND lastLearnTime > 0 THEN 1 END) AS learnNum,
            COUNT(CASE WHEN isLearned = 0 AND lastLearnTime = 0 THEN 1 END) AS notStartedNum,
            COALESCE(SUM(learnedCompulsoryTaskNum), 0) AS finishedTasksNum FROM ({$roster}) students";

        return array_map('intval', $this->db()->fetchAssoc($sql, $params, $types));
    }

    protected function buildQuery($targetId, array $filters, $count, array $orderBy, array $selectedFields = [])
    {
        if (!isset($filters['classroomMemberStatus'])) {
            return parent::buildQuery($targetId, $filters, $count, $orderBy, $selectedFields);
        }

        list($courseRoster, $params, $types, $fields) = parent::buildQuery($targetId, $filters, false, $orderBy, $selectedFields);
        list($classroomRoster, $classroomParams) = $this->biz->dao('Classroom:StudentLearningDataDao')
            ->buildStudentScopeQuery($filters['classroomId'], $filters['classroomMemberStatus']);
        $columns = $count ? 'COUNT(*)' : 'roster.*, classroomStudents.memberStatus AS classroomMemberStatus';
        $sql = "SELECT {$columns} FROM ({$courseRoster}) roster
            INNER JOIN ({$classroomRoster}) classroomStudents ON classroomStudents.userId = roster.userId";

        return [$sql, $params + $classroomParams, $types, $fields];
    }

    public function countStudentsByDate($courseId, array $filters, $dateField)
    {
        if (!in_array($dateField, ['createdTime', 'lastLearnTime'], true)) {
            throw new \InvalidArgumentException('Invalid student trend date field.');
        }

        list($roster, $params, $types) = $this->buildQuery($courseId, $filters, false, [], [$dateField]);
        $sql = "SELECT FROM_UNIXTIME(students.{$dateField}, '%Y-%m-%d') AS date, COUNT(*) AS count
            FROM ({$roster}) students GROUP BY date";

        return $this->db()->fetchAll($sql, $params, $types);
    }

    public function countTaskResultsByStatus($courseId, array $filters, array $taskIds)
    {
        if (!$taskIds) {
            return [];
        }

        list($roster, $params, $types) = $this->buildQuery($courseId, $filters, false, []);
        $sql = "SELECT result.courseTaskId, result.status, COUNT(*) AS count
            FROM course_task_result result INNER JOIN ({$roster}) students ON students.userId = result.userId
            WHERE result.courseId = :resultCourseId AND result.courseTaskId IN (:taskIds) AND result.status IN ('start', 'finish')
            GROUP BY result.courseTaskId, result.status";

        return $this->db()->fetchAll($sql, $params + ['resultCourseId' => $courseId, 'taskIds' => $taskIds], $types + ['taskIds' => Connection::PARAM_INT_ARRAY]);
    }

    private function exitedMemberDetails(array $row)
    {
        $member = json_decode($row['memberSnapshot'] ?? '', true)['member'] ?? [];
        $joined = 'join' === $row['operation'];
        $channel = $member['joinedChannel'] ?? null;
        $remark = $member['remark'] ?? null;
        $details = [
            'courseId' => $row['historyCourseId'],
            'courseSetId' => $row['historyCourseSetId'],
            'joinedChannel' => is_string($channel) && 'null' !== $channel ? $channel : ($joined ? $row['operationReason'] : null),
            'remark' => is_string($remark) && 'null' !== $remark ? $remark : '',
            'locked' => 0,
            'learnedCompulsoryTaskNum' => null,
            'noteNum' => 0,
            'noteLastUpdateTime' => 0,
            'lastViewTime' => 0,
        ];
        foreach (['classroomId', 'createdTime', 'deadline', 'lastLearnTime', 'isLearned', 'finishedTime', 'startLearnTime'] as $field) {
            $details[$field] = is_numeric($member[$field] ?? null) ? (int) $member[$field] : null;
        }
        $details['createdTime'] = $details['createdTime'] ?: ($joined ? ((int) $row['operationTime'] ?: null) : null);
        if ($joined) {
            $details['lastLearnTime'] = null;
        }

        return $details;
    }

    protected function currentStudentsSql(array $fields)
    {
        $fields = $fields ? ', m.'.implode(', m.', $fields) : '';

        return "SELECT m.userId, 'active' AS memberStatus, m.id AS recordId{$fields}
            FROM course_member m WHERE m.courseId = :currentTarget AND m.role = 'student'";
    }

    protected function exitedStudentsSql(array $fields)
    {
        // A later join can supersede an exit, and IDs only break ties in operation time.
        $latest = $this->courseStudentOperationsSql("user_id, MAX(CONCAT(LPAD(operate_time, 10, '0'), LPAD(id, 10, '0'))) AS lastEvent")
            .' GROUP BY user_id';
        $recordId = 'CAST(RIGHT(latest.lastEvent, 10) AS UNSIGNED)';
        $columns = '';
        foreach ($fields as $field) {
            $columns .= ', '.$this->exitedStudentFieldSql($field).' AS '.$field;
        }
        $historyJoin = array_diff($fields, ['learnedCompulsoryTaskNum'])
            ? "INNER JOIN member_operation_record history ON history.id = {$recordId}" : '';
        $joined = array_intersect($fields, ['createdTime', 'joinedChannel'])
            ? 'LEFT JOIN ('.$this->joinedStudentsSql().') joined ON joined.user_id = history.user_id AND joined.member_id = history.member_id' : '';
        $progress = in_array('learnedCompulsoryTaskNum', $fields, true)
            ? 'LEFT JOIN ('.$this->completedCompulsoryTasksSql().') progress ON progress.userId = latest.user_id' : '';

        return "SELECT latest.user_id AS userId, 'exited' AS memberStatus, {$recordId} AS recordId{$columns}
            FROM ({$latest}) latest
            {$historyJoin} {$joined} {$progress}
            WHERE NOT EXISTS (
                SELECT 1 FROM course_member m
                WHERE m.courseId = :checkTarget AND m.userId = latest.user_id AND m.role = 'student'
            )";
    }

    private function exitedStudentFieldSql($field)
    {
        if ('learnedCompulsoryTaskNum' === $field) {
            return 'COALESCE(progress.completed, 0)';
        }
        $value = $this->snapshot($field);
        switch ($field) {
            case 'createdTime':
                return "COALESCE(NULLIF(CAST({$value} AS UNSIGNED), 0), IF(history.operate_type = 'join', NULLIF(history.operate_time, 0), joined.joinedAt))";
            case 'joinedChannel':
                return "COALESCE({$value}, IF(history.operate_type = 'join', history.reason_type, joined.joinedChannel))";
            case 'lastLearnTime':
                return "IF(history.operate_type = 'exit', CAST({$value} AS UNSIGNED), NULL)";
            default:
                return "CAST({$value} AS UNSIGNED)";
        }
    }

    public function searchTaskResults($courseId, $taskId, array $filters, $offset, $limit)
    {
        list($sql, $params, $types) = $this->taskResultQuery($courseId, $taskId, $filters, false);
        $sql .= ' ORDER BY result.createdTime ASC, result.id ASC LIMIT '.max(0, (int) $limit).' OFFSET '.max(0, (int) $offset);

        return $this->db()->fetchAll($sql, $params, $types);
    }

    public function countTaskResults($courseId, $taskId, array $filters)
    {
        list($sql, $params, $types) = $this->taskResultQuery($courseId, $taskId, $filters, true);

        return (int) $this->db()->fetchColumn($sql, $params, 0, $types);
    }

    private function taskResultQuery($courseId, $taskId, array $filters, $count)
    {
        $status = $filters['memberStatus'] ?? 'all';
        $scoped = 'all' !== $status || isset($filters['userIds']) || !empty($filters['rosterOnly']);
        $params = ['courseId' => $courseId, 'taskId' => $taskId];
        $types = [];
        $where = 'WHERE result.courseId = :courseId AND result.courseTaskId = :taskId';
        if ($count && !$scoped) {
            return ["SELECT COUNT(*) FROM course_task_result result {$where}", $params, $types];
        }

        $columns = $count ? 'COUNT(*)' : "result.*, CASE
            WHEN u.id IS NULL THEN NULL
            WHEN m.id IS NOT NULL THEN 'active'
            WHEN history.user_id IS NOT NULL THEN 'exited'
            END AS memberStatus";
        $history = $this->courseStudentOperationsSql('DISTINCT user_id');
        $params['historyTarget'] = $courseId;
        $sql = "SELECT {$columns} FROM course_task_result result
            LEFT JOIN user u ON u.id = result.userId
            LEFT JOIN course_member m ON m.courseId = result.courseId AND m.userId = result.userId AND m.role = 'student'
            LEFT JOIN ({$history}) history ON history.user_id = result.userId
            {$where}";

        if ($scoped) {
            $sql .= ' AND u.id IS NOT NULL';
            if ('active' === $status) {
                $sql .= ' AND m.id IS NOT NULL';
            } elseif ('exited' === $status) {
                $sql .= ' AND m.id IS NULL AND history.user_id IS NOT NULL';
            } else {
                $sql .= ' AND (m.id IS NOT NULL OR history.user_id IS NOT NULL)';
            }
        }
        if (isset($filters['userIds'])) {
            $sql .= ' AND result.userId IN (:userIds)';
            $params['userIds'] = array_values($filters['userIds']);
            $types['userIds'] = Connection::PARAM_INT_ARRAY;
        }

        return [$sql, $params, $types];
    }

    public function findClassroomHistory($classroomId, array $userIds)
    {
        if (!$userIds) {
            return [];
        }

        $classroom = $this->snapshot('classroomId', 'r');
        $completed = $this->snapshot('learnedCompulsoryTaskNum');
        $start = $this->snapshot('startLearnTime');
        $finished = $this->snapshot('finishedTime');
        $isLearned = $this->snapshot('isLearned');
        $sql = "SELECT history.user_id AS userId, history.target_id AS courseId,
                IF(history.operate_type = 'exit', CAST({$completed} AS UNSIGNED), NULL) AS learnedCompulsoryTaskNum,
                IF(history.operate_type = 'exit', CAST({$start} AS UNSIGNED), NULL) AS startLearnTime,
                IF(history.operate_type = 'exit', CAST({$finished} AS UNSIGNED), NULL) AS finishedTime,
                IF(history.operate_type = 'exit', CAST({$isLearned} AS UNSIGNED), NULL) AS isLearned
            FROM (
                SELECT r.user_id, r.target_id, MAX(CONCAT(LPAD(r.operate_time, 10, '0'), LPAD(r.id, 10, '0'))) AS lastEvent
                FROM member_operation_record r
                WHERE r.user_id IN (:userIds) AND r.target_type = 'course' AND r.member_type = 'student'
                    AND r.operate_type IN ('join', 'exit') AND CAST({$classroom} AS UNSIGNED) = :classroomId
                GROUP BY r.user_id, r.target_id
            ) latest
            INNER JOIN member_operation_record history ON history.id = CAST(RIGHT(latest.lastEvent, 10) AS UNSIGNED)";

        return $this->db()->fetchAll($sql, ['userIds' => array_values($userIds), 'classroomId' => $classroomId], ['userIds' => Connection::PARAM_INT_ARRAY]);
    }

    protected function extraHistoryParameters($targetId, array $fields)
    {
        $params = [];
        if (array_intersect($fields, ['createdTime', 'joinedChannel'])) {
            $params['joinedTarget'] = $targetId;
        }
        if (in_array('learnedCompulsoryTaskNum', $fields, true)) {
            $params['progressTarget'] = $targetId;
        }

        return $params;
    }

    private function courseStudentOperationsSql($columns)
    {
        return "SELECT {$columns}
            FROM member_operation_record
            WHERE target_type = 'course' AND target_id = :historyTarget
                AND member_type = 'student' AND operate_type IN ('join', 'exit')";
    }

    private function joinedStudentsSql($limitToUsers = false)
    {
        $userFilter = $limitToUsers ? ' AND user_id IN (:joinedUsers)' : '';

        return "SELECT user_id, member_id, MIN(NULLIF(operate_time, 0)) AS joinedAt, MIN(NULLIF(reason_type, '')) AS joinedChannel
            FROM member_operation_record
            WHERE target_type = 'course' AND target_id = :joinedTarget AND member_type = 'student' AND operate_type = 'join'{$userFilter}
            GROUP BY user_id, member_id";
    }

    private function completedCompulsoryTasksSql($limitToUsers = false)
    {
        $userFilter = $limitToUsers ? ' AND result.userId IN (:userIds)' : '';

        return "SELECT result.userId, COUNT(*) AS completed
            FROM course_task_result result
            INNER JOIN course_task task ON task.id = result.courseTaskId AND task.courseId = result.courseId
            WHERE result.courseId = :progressTarget AND result.status = 'finish' AND task.isOptional = 0{$userFilter}
            GROUP BY result.userId";
    }
}
