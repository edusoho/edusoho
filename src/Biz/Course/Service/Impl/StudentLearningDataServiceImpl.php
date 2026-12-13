<?php

namespace Biz\Course\Service\Impl;

use AppBundle\Common\ArrayToolkit;
use Biz\BaseService;
use Biz\Course\MemberException;
use Biz\Course\Service\StudentLearningDataService;

class StudentLearningDataServiceImpl extends BaseService implements StudentLearningDataService
{
    public function countStudents($courseId, array $filters)
    {
        return $this->getDao()->countStudents($courseId, $this->scopeFilters($courseId, $filters));
    }

    public function summarizeStudents($courseId, array $filters, $compulsoryTaskNum, $startTime)
    {
        return $this->getDao()->summarizeStudents($courseId, $this->scopeFilters($courseId, $filters), $compulsoryTaskNum, $startTime);
    }

    public function countStudentsByDate($courseId, array $filters, $dateField)
    {
        return $this->getDao()->countStudentsByDate($courseId, $this->scopeFilters($courseId, $filters), $dateField);
    }

    public function countTaskResultsByStatus($courseId, array $filters, array $taskIds)
    {
        return $this->getDao()->countTaskResultsByStatus($courseId, $this->scopeFilters($courseId, $filters), $taskIds);
    }

    public function searchStudents($courseId, array $filters, array $orderBy, $offset, $limit)
    {
        return $this->getDao()->searchStudents($courseId, $this->scopeFilters($courseId, $filters), $orderBy, $offset, $limit);
    }

    public function countTaskResults(array $task, $memberStatus, $rosterOnly = false)
    {
        $filters = $this->scopeFilters($task['courseId'], ['memberStatus' => $memberStatus, 'rosterOnly' => $rosterOnly]);

        return $this->getDao()->countTaskResults($task['courseId'], $task['id'], $filters);
    }

    public function searchTaskResults(array $task, $memberStatus, $offset, $limit, $rosterOnly = false)
    {
        $filters = $this->scopeFilters($task['courseId'], ['memberStatus' => $memberStatus, 'rosterOnly' => $rosterOnly]);

        return $this->getDao()->searchTaskResults($task['courseId'], $task['id'], $filters, $offset, $limit);
    }

    public function getRecordStudentIds($courseId, $memberStatus, array $userIds = null)
    {
        $filters = ['memberStatus' => $memberStatus];
        if (null !== $userIds) {
            $filters['userIds'] = $userIds;
        }
        $filters = $this->scopeFilters($courseId, $filters);
        if ('all' === $memberStatus) {
            return $filters['userIds'] ?? null;
        }

        return $this->getDao()->findStudentUserIds($courseId, $filters);
    }

    public function getStudent($courseId, $userId)
    {
        $students = $this->searchStudents($courseId, ['userIds' => [(int) $userId]], [], 0, 1);
        if (!$students) {
            $this->createNewException(MemberException::NOTFOUND_MEMBER());
        }

        return reset($students);
    }

    public function findStudentsByUserIds($courseId, array $userIds)
    {
        $userIds = array_unique($userIds);
        if (!$userIds) {
            return [];
        }

        return ArrayToolkit::index($this->searchStudents($courseId, ['userIds' => $userIds, 'includeProgress' => false], [], 0, count($userIds)), 'userId');
    }

    private function scopeFilters($courseId, array $filters)
    {
        $this->createService('Course:CourseService')->tryManageCourse($courseId);
        if (isset($filters['userId'])) {
            $requested = [(int) $filters['userId']];
            $filters['userIds'] = isset($filters['userIds']) ? array_intersect($filters['userIds'], $requested) : $requested;
        }

        $user = $this->getCurrentUser();
        if (!$user->isAdmin() && $this->createService('Course:MemberService')->isCourseAssistant($courseId, $user->getId())) {
            $relations = $this->createService('Assistant:AssistantStudentService')->findRelationsByAssistantIdAndCourseId($user->getId(), $courseId);
            $studentIds = array_column($relations, 'studentId');
            $filters['userIds'] = isset($filters['userIds']) ? array_intersect($filters['userIds'], $studentIds) : $studentIds;
        }

        return $filters;
    }

    private function getDao()
    {
        return $this->createDao('Course:StudentLearningDataDao');
    }
}
