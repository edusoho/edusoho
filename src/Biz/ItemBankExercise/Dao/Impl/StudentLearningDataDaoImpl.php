<?php

namespace Biz\ItemBankExercise\Dao\Impl;

use Biz\ItemBankExercise\Dao\StudentLearningDataDao;
use Biz\MemberOperation\Dao\Impl\AbstractStudentLearningDataDao;

class StudentLearningDataDaoImpl extends AbstractStudentLearningDataDao implements StudentLearningDataDao
{
    protected $table = 'item_bank_exercise_member';

    protected function currentStudentsSql(array $fields)
    {
        return "SELECT m.id, m.id AS currentMemberId, NULL AS historyMemberId, 'active' AS memberStatus,
            m.userId, m.exerciseId, m.questionBankId, m.createdTime, NULL AS exitedAt, m.deadline, m.joinedChannel,
            m.remark, m.doneQuestionNum, m.rightQuestionNum, m.completionRate, m.masteryRate, m.canLearn, m.locked
            FROM (
                SELECT MAX(id) AS id FROM item_bank_exercise_member
                WHERE exerciseId = :currentTarget AND role = 'student'
                GROUP BY userId
            ) students INNER JOIN item_bank_exercise_member m ON m.id = students.id";
    }

    protected function exitedStudentsSql(array $fields)
    {
        return "SELECT NULL AS id, NULL AS currentMemberId, history.memberId AS historyMemberId, 'exited' AS memberStatus,
            latest.userId AS userId, exercise.id AS exerciseId, exercise.questionBankId AS questionBankId, COALESCE(joined.joinedAt, IF(history.operateType = 'join', NULLIF(history.operateTime, 0), NULL)) AS createdTime,
            IF(history.operateType = 'exit', NULLIF(history.operateTime, 0), NULL) AS exitedAt, NULL AS deadline, COALESCE(joined.joinedChannel, IF(history.operateType = 'join', NULLIF(history.reasonType, ''), NULL)) AS joinedChannel, '' AS remark,
            NULL AS doneQuestionNum, NULL AS rightQuestionNum, NULL AS completionRate, NULL AS masteryRate,
            0 AS canLearn, 0 AS locked
            FROM (
                SELECT candidates.userId, MAX(candidates.lastEvent) AS lastEvent
                FROM (
                    SELECT userId, MAX(CONCAT(LPAD(operateTime, 10, '0'), LPAD(id, 10, '0'))) AS lastEvent
                    FROM item_bank_exercise_member_operation_record WHERE exerciseId = :historyTarget AND memberType = 'student'
                    GROUP BY userId
                    UNION ALL
                    SELECT record.userId, NULL
                    FROM item_bank_exercise_module module
                    INNER JOIN item_bank_chapter_exercise_record record ON record.moduleId = module.id AND record.exerciseId = module.exerciseId
                    WHERE module.exerciseId = :chapterTarget
                    GROUP BY record.userId
                    UNION ALL
                    SELECT record.userId, NULL
                    FROM item_bank_exercise_module module
                    INNER JOIN item_bank_assessment_exercise_record record ON record.moduleId = module.id AND record.exerciseId = module.exerciseId
                    WHERE module.exerciseId = :assessmentTarget
                    GROUP BY record.userId
                ) candidates
                GROUP BY candidates.userId
            ) latest
            INNER JOIN item_bank_exercise exercise ON exercise.id = :exerciseTarget
            LEFT JOIN item_bank_exercise_member_operation_record history ON history.id = CAST(RIGHT(latest.lastEvent, 10) AS UNSIGNED)
            LEFT JOIN (
                SELECT userId, memberId, MIN(NULLIF(operateTime, 0)) AS joinedAt, MIN(NULLIF(reasonType, '')) AS joinedChannel
                FROM item_bank_exercise_member_operation_record
                WHERE exerciseId = :joinedTarget AND memberType = 'student' AND operateType = 'join'
                GROUP BY userId, memberId
            ) joined ON joined.userId = history.userId AND joined.memberId = history.memberId
            WHERE NOT EXISTS (
                SELECT 1 FROM item_bank_exercise_member m
                WHERE m.exerciseId = :checkTarget AND m.userId = latest.userId AND m.role = 'student'
            )";
    }

    protected function extraHistoryParameters($targetId, array $fields)
    {
        return [
            'chapterTarget' => $targetId,
            'assessmentTarget' => $targetId,
            'exerciseTarget' => $targetId,
            'joinedTarget' => $targetId,
        ];
    }
}
