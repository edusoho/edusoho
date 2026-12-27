<?php

namespace Biz\LiveStatistics;

use Biz\BaseService;
use Biz\Live\Constant\LiveStatus;
use Biz\User\CurrentUser;
use Doctrine\DBAL\Connection;

class LiveTaskProgress extends BaseService
{
    public function syncClosedRoom($liveId, array $members, $idField, $durationField)
    {
        if (empty($liveId)) {
            return;
        }
        $durations = [];
        foreach ($members as $member) {
            $userId = filter_var($member[$idField] ?? null, FILTER_VALIDATE_INT);
            $duration = $member[$durationField] ?? null;
            if ($userId > 0 && is_numeric($duration) && (int) $duration > 0) {
                $durations[$userId] = max($durations[$userId] ?? 0, (int) $duration);
            }
        }
        foreach (array_chunk($durations, 500, true) as $batch) {
            $this->syncBatch($liveId, $batch);
        }
    }

    private function syncBatch($liveId, array $durations)
    {
        $targets = $this->studentTasks($liveId, array_keys($durations), false);
        $students = [];
        foreach ($targets as $userId => $tasks) {
            if (1 === count($tasks)) {
                $task = reset($tasks);
                if (LiveStatus::CLOSED === $task['progressStatus'] && 'published' === $task['taskStatus']) {
                    $students[$task['id']][] = $userId;
                }
            }
        }
        foreach ($students as $taskId => $userIds) {
            $results = $this->taskResults($taskId, $userIds, false);
            foreach ($userIds as $userId) {
                $result = $results[$userId] ?? null;
                if ($result && $result['time'] >= $durations[$userId]
                    && ('finish' === $result['status'] || !$this->isComplete($targets[$userId][$taskId], $durations[$userId]))) {
                    continue;
                }
                $this->syncStudent($liveId, $userId, $durations[$userId]);
            }
        }
    }

    private function syncStudent($liveId, $userId, $seconds)
    {
        $this->beginTransaction();
        try {
            $this->applyReport($liveId, $userId, $seconds);
            $this->commit();
        } catch (\Throwable $error) {
            $this->rollback();
            $this->getLogger()->error('直播学习时长同步失败', ['liveId' => $liveId, 'userId' => $userId, 'exception' => $error]);
        }
    }

    private function applyReport($liveId, $userId, $seconds)
    {
        $tasks = $this->studentTasks($liveId, [$userId], true)[$userId] ?? [];
        if (1 !== count($tasks)) {
            return;
        }
        $task = reset($tasks);
        if (LiveStatus::CLOSED !== $task['progressStatus'] || 'published' !== $task['taskStatus']
            || $userId == $task['anchorId'] || $task['enrolledTime'] > $task['endTime']
            || $task['endTime'] <= 0 || $task['endTime'] > time() || $seconds <= 0) {
            return;
        }
        $before = $this->taskResults($task['id'], [$userId], true)[$userId] ?? null;
        if ($before && ($before['activityId'] != $task['activityId'] || $before['courseId'] != $task['courseId']
            || !in_array($before['status'], ['start', 'doing', 'finish'], true))) {
            return;
        }
        $finish = $this->isComplete($task, $seconds);
        if (null === $finish) {
            return;
        }
        $oldStatus = $before['status'] ?? 'start';
        $time = (int) ($before['time'] ?? 0);
        if ('finish' === $oldStatus) {
            if ($seconds > $time) {
                $this->createService('Task:TaskResultService')->updateTaskResult($before['id'], ['time' => $seconds]);
            }

            return;
        }
        if ($seconds <= $time && !$finish) {
            return;
        }

        $change = ['time' => max($seconds, $time), 'oldStatus' => $oldStatus, 'status' => $finish ? 'finish' : $oldStatus];
        $this->applyChange($task, $userId, $before, $change, $finish ? $this->progressSnapshot($task, $userId) : []);
    }

    public function isComplete(array $task, $seconds)
    {
        if ('join' === $task['finishType']) {
            return $seconds > 0;
        }
        if ('time' === $task['finishType'] && is_numeric($task['finishData']) && $task['finishData'] >= 0) {
            return $seconds > 0 && $seconds / 60 >= $task['finishData'];
        }

        return null;
    }

    public function studentTasks($liveId, array $userIds, $lock)
    {
        $rows = $this->biz['db']->fetchAll("SELECT t.id, t.courseId, t.activityId, t.endTime, t.status AS taskStatus, a.finishType, a.finishData,
                l.progressStatus, l.anchorId, m.userId, u.nickname, m.id AS memberId, m.createdTime AS enrolledTime
            FROM activity_live l JOIN activity a ON a.mediaId = l.id AND a.mediaType = 'live'
            JOIN course_task t ON t.activityId = a.id AND t.type = 'live'
            JOIN course_member m ON m.courseId = t.courseId AND m.role = 'student'
            JOIN user u ON u.id = m.userId WHERE l.liveId = ? AND m.userId IN (?)
            ORDER BY t.id".($lock ? ' FOR UPDATE' : ''), [$liveId, $userIds], [\PDO::PARAM_INT, Connection::PARAM_INT_ARRAY]);
        $targets = [];
        foreach ($rows as $row) {
            $targets[$row['userId']][$row['id']] = $row;
        }

        return $targets;
    }

    public function taskResults($taskId, array $userIds, $lock)
    {
        $rows = $this->biz['db']->fetchAll('SELECT id, courseId, activityId, courseTaskId, userId, time, status, finishedTime, createdTime, updatedTime
            FROM course_task_result WHERE courseTaskId = ? AND userId IN (?)'.($lock ? ' FOR UPDATE' : ''),
            [$taskId, $userIds], [\PDO::PARAM_INT, Connection::PARAM_INT_ARRAY]);

        return array_column($rows, null, 'userId');
    }

    public function progressSnapshot(array $target, $userId)
    {
        $db = $this->biz['db'];
        $member = $db->fetchAssoc('SELECT * FROM course_member WHERE id = ? FOR UPDATE', [$target['memberId']]);
        $classroomMembers = $db->fetchAll('SELECT m.*
            FROM classroom_courses c JOIN classroom_member m ON m.classroomId = c.classroomId
            WHERE c.courseId = ? AND m.userId = ? FOR UPDATE', [$target['courseId'], $userId]);
        $progressFields = array_flip(['id', 'classroomId', 'learnedNum', 'learnedCompulsoryTaskNum', 'learnedElectiveTaskNum',
            'isLearned', 'isFinished', 'finishedTime', 'startLearnTime', 'lastLearnTime',
        ]);

        return [
            'userId' => $userId,
            'courseId' => $target['courseId'],
            'memberBefore' => array_intersect_key($member, $progressFields),
            'classroomMembersBefore' => array_map(function ($member) use ($progressFields) {
                return array_intersect_key($member, $progressFields);
            }, $classroomMembers),
        ];
    }

    public function applyChange(array $target, $userId, $before, array $change, array $snapshot)
    {
        $biz = $this->biz;
        $originalUser = $biz['user'];
        $student = new CurrentUser();
        $student->fromArray($this->createService('User:UserService')->getUser($userId) + ['currentIp' => '127.0.0.1']);
        $biz['user'] = $student;
        try {
            $tasks = $this->createService('Task:TaskService');
            $results = $this->createService('Task:TaskResultService');
            $result = $before ?: $tasks->startTask($target['id']);
            if (empty($result['id'])) {
                throw new \RuntimeException('创建直播任务结果失败');
            }
            $results->updateTaskResult($result['id'], ['time' => $change['time']]);
            if ('finish' === $change['status'] && 'finish' !== $change['oldStatus']) {
                $tasks->finishTaskResult($target['id'], $userId);
                $this->preserveCompletionDates($snapshot);
            }
            $saved = $biz['db']->fetchAssoc('SELECT time, status FROM course_task_result WHERE id = ?', [$result['id']]);
            if (!$saved || $saved['time'] != $change['time'] || $saved['status'] !== $change['status']) {
                throw new \RuntimeException("补记回读不一致，任务 {$target['id']} 用户 {$userId}");
            }
        } finally {
            $biz['user'] = $originalUser;
        }
    }

    private function preserveCompletionDates(array $snapshot)
    {
        $member = $snapshot['memberBefore'];
        if ($member['isLearned'] && $member['finishedTime'] > 0) {
            $service = $this->createService('Course:MemberService');
            $after = $service->getCourseMember($snapshot['courseId'], $snapshot['userId']);
            if ($after['isLearned'] && $after['finishedTime'] != $member['finishedTime']) {
                $service->updateMember($member['id'], ['finishedTime' => $member['finishedTime']]);
            }
        }
        $classrooms = $this->createService('Classroom:ClassroomService');
        foreach ($snapshot['classroomMembersBefore'] as $member) {
            if ($member['isFinished'] && $member['finishedTime'] > 0) {
                $after = $classrooms->getClassroomMember($member['classroomId'], $snapshot['userId']);
                if ($after['isFinished'] && $after['finishedTime'] != $member['finishedTime']) {
                    $classrooms->updateMember($member['id'], ['finishedTime' => $member['finishedTime']]);
                }
            }
        }
    }
}
