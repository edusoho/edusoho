<?php

namespace Biz\MemberOperation\Dao\Impl;

use Codeages\Biz\Framework\Dao\GeneralDaoImpl;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;

abstract class AbstractStudentLearningDataDao extends GeneralDaoImpl
{
    const SORT_FIELDS = ['userId', 'createdTime', 'learnedCompulsoryTaskNum', 'lastLearnTime'];

    private $jsonFunctions;

    public function countStudents($targetId, array $filters)
    {
        list($sql, $parameters, $types) = $this->buildQuery($targetId, $filters, true, []);
        return (int) $this->db()->fetchColumn($sql, $parameters, 0, $types);
    }

    public function searchStudents($targetId, array $filters, array $orderBy, $offset, $limit)
    {
        list($sql, $parameters, $types) = $this->buildQuery($targetId, $filters, false, $orderBy);
        $sql = $this->paginateStudentsSql($sql, $this->studentOrderSql($orderBy), $offset, $limit);

        return $this->db()->fetchAll($sql, $parameters, $types);
    }

    protected function studentOrderSql(array $orderBy)
    {
        $fields = array_intersect_key($orderBy, array_flip(self::SORT_FIELDS));
        $fields += ['userId' => 'ASC'];
        $order = [];
        foreach ($fields as $field => $direction) {
            if ('userId' !== $field) {
                $order[] = "roster.{$field} IS NULL ASC";
            }
            $order[] = "roster.{$field} ".('DESC' === strtoupper($direction) ? 'DESC' : 'ASC');
        }

        return ' ORDER BY '.implode(', ', $order);
    }

    protected function paginateStudentsSql($sql, $order, $offset, $limit)
    {
        return $sql.$order.' LIMIT '.max(0, (int) $limit).' OFFSET '.max(0, (int) $offset);
    }

    protected function buildQuery($targetId, array $filters, $count, array $orderBy, array $selectedFields = [])
    {
        $fields = array_merge($selectedFields, array_keys(array_intersect_key($orderBy, array_flip(self::SORT_FIELDS))));
        $where = $parameters = $types = [];
        if (isset($filters['userIds'])) {
            if ($filters['userIds']) {
                $where[] = 'roster.userId IN (:userIds)';
                $parameters['userIds'] = array_values(array_unique(array_map('intval', $filters['userIds'])));
                $types['userIds'] = Connection::PARAM_INT_ARRAY;
            } else {
                $where[] = '1 = 0';
            }
        }
        $predicates = [
            'startTimeGreaterThan' => ['createdTime', 'roster.createdTime >= :startTimeGreaterThan'],
            'startTimeLessThan' => ['createdTime', 'roster.createdTime < :startTimeLessThan'],
            'joinedChannel' => ['joinedChannel', 'roster.joinedChannel = :joinedChannel'],
            'userId' => ['userId', 'roster.userId = :userId'],
            'classroomId' => ['classroomId', 'roster.classroomId = :classroomId'],
            'deadlineAfter' => ['deadline', '(roster.deadline = 0 OR roster.deadline > :deadlineAfter)'],
            'deadlineBefore' => ['deadline', '(roster.deadline > 0 AND roster.deadline <= :deadlineBefore)'],
            'lastLearnTimeLessThen' => ['lastLearnTime', 'roster.lastLearnTime < :lastLearnTimeLessThen'],
            'lastLearnTime_LT' => ['lastLearnTime', 'roster.lastLearnTime < :lastLearnTime_LT'],
            'lastLearnTime_GT' => ['lastLearnTime', 'roster.lastLearnTime > :lastLearnTime_GT'],
            'lastLearnTime' => ['lastLearnTime', 'roster.lastLearnTime = :lastLearnTime'],
            'learnedCompulsoryTaskNumGreaterThan' => ['learnedCompulsoryTaskNum', 'roster.learnedCompulsoryTaskNum >= :learnedCompulsoryTaskNumGreaterThan'],
            'learnedCompulsoryTaskNumLT' => ['learnedCompulsoryTaskNum', 'roster.learnedCompulsoryTaskNum < :learnedCompulsoryTaskNumLT'],
            'learnedCompulsoryTaskNum_LT' => ['learnedCompulsoryTaskNum', 'roster.learnedCompulsoryTaskNum < :learnedCompulsoryTaskNum_LT'],
            'isLearned' => ['isLearned', 'roster.isLearned = :isLearned'],
            'finishedTime_GT' => ['finishedTime', 'roster.finishedTime > :finishedTime_GT'],
        ];
        foreach ($predicates as $key => list($field, $predicate)) {
            if (isset($filters[$key]) && is_scalar($filters[$key]) && '' !== $filters[$key]) {
                $where[] = $predicate;
                $fields[] = $field;
                $parameters[$key] = $filters[$key];
            }
        }

        $fields = array_diff(array_unique($fields), ['userId']);
        $status = $filters['memberStatus'] ?? 'all';
        $queries = [];
        if ('exited' !== $status) {
            $queries[] = $this->currentStudentsSql($fields);
            $parameters['currentTarget'] = (int) $targetId;
        }
        if ('active' !== $status) {
            $queries[] = $this->exitedStudentsSql($fields);
            $parameters += ['historyTarget' => (int) $targetId, 'checkTarget' => (int) $targetId];
            $parameters += $this->extraHistoryParameters((int) $targetId, $fields);
        }

        $columns = $count ? 'COUNT(*)' : 'roster.*';
        $sql = "SELECT {$columns} FROM (".implode(' UNION ALL ', $queries).') roster INNER JOIN user u ON u.id = roster.userId';
        if ($where) {
            $sql .= ' WHERE '.implode(' AND ', $where);
        }

        return [$sql, $parameters, $types, $fields];
    }

    abstract protected function currentStudentsSql(array $fields);

    abstract protected function exitedStudentsSql(array $fields);

    protected function extraHistoryParameters($targetId, array $fields)
    {
        return [];
    }

    protected function snapshot($field, $alias = 'history')
    {
        if ($this->supportsJsonFunctions()) {
            return "NULLIF(JSON_UNQUOTE(".$this->jsonSnapshot($field, $alias)."), 'null')";
        }

        // Older MySQL supports the scalar fields of the compact, server-generated member snapshot.
        if ('remark' === $field) {
            return 'NULL';
        }
        $value = $this->legacySnapshotValue($field, $alias);
        $token = "TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX({$value}, ',', 1), '}', 1))";
        $pattern = 'joinedChannel' === $field ? '^"[a-z0-9_]+"$' : '^("[0-9]+"|[0-9]+|true|false)$';

        return "CASE WHEN {$token} REGEXP '{$pattern}' THEN TRIM(BOTH '\"' FROM {$token}) END";
    }

    protected function snapshotHasStudentRole($alias)
    {
        if ($this->supportsJsonFunctions()) {
            return "JSON_CONTAINS(".$this->jsonSnapshot('role', $alias).", JSON_QUOTE('student'))
                OR JSON_SEARCH(".$this->jsonSnapshot('role', $alias).", 'one', 'student') IS NOT NULL";
        }

        $value = $this->legacySnapshotValue('role', $alias);

        return "(LEFT({$value}, 9) = '\"student\"'
            OR (LEFT({$value}, 1) = '[' AND LOCATE('\"student\"', SUBSTRING_INDEX({$value}, ']', 1)) > 0)
            OR (LEFT({$value}, 1) = '{' AND LOCATE(':\"student\"', SUBSTRING_INDEX({$value}, '}', 1)) > 0))";
    }

    private function jsonSnapshot($field, $alias)
    {
        return "JSON_EXTRACT(IF(JSON_VALID({$alias}.data), {$alias}.data, NULL), '$.member.{$field}')";
    }

    private function legacySnapshotValue($field, $alias)
    {
        $key = "'\"".$field."\":'";
        $found = "LOCATE({$key}, {$alias}.data)";

        return "IF({$found} > 0, LTRIM(SUBSTRING({$alias}.data, {$found} + CHAR_LENGTH({$key}))), NULL)";
    }

    protected function supportsJsonFunctions()
    {
        if (null === $this->jsonFunctions) {
            try {
                $this->jsonFunctions = (bool) $this->db()->fetchColumn("SELECT JSON_VALID('[]')");
            } catch (DriverException $e) {
                if (1305 !== (int) $e->getErrorCode()) {
                    throw $e;
                }
                $this->jsonFunctions = false;
            }
        }

        return $this->jsonFunctions;
    }

    public function declares()
    {
        return [];
    }
}
