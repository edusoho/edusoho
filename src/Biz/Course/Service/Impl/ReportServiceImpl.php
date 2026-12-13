<?php

namespace Biz\Course\Service\Impl;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\SimpleValidator;
use AppBundle\Component\DeviceDetector\DeviceDetectorAdapter;
use Biz\BaseService;
use Biz\Common\CommonException;
use Biz\Course\Dao\ReportDao;
use Biz\Course\Service\CourseNoteService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\MemberService;
use Biz\Course\Service\ReportService;
use Biz\Course\Service\ThreadService;
use Biz\Task\Service\TaskResultService;
use Biz\Task\Service\TaskService;
use Biz\Task\Service\TryViewLogService;
use Biz\User\Service\UserService;
use Biz\Visualization\Dao\ActivityLearnRecordDao;
use Biz\Visualization\Dao\ActivityVideoWatchRecordDao;

class ReportServiceImpl extends BaseService implements ReportService
{
    private static $mockStartTime;

    public function summary($courseId, $memberStatus = null)
    {
        $course = $this->getCourseService()->getCourse($courseId);
        $defaultSummary = [
            'studentNum' => 0,
            'studentNumToday' => 0,
            'finishedNum' => 0,
            'finishedNumToday' => 0,
            'tryViewNum' => 0,
            'tryViewNumToday' => 0,
            'noteNum' => 0,
            'noteNumToday' => 0,
            'askNum' => 0,
            'askNumToday' => 0,
            'discussionNum' => 0,
            'discussionNumToday' => 0,
        ];

        $startTime = strtotime(date('Y-m-d'));

        //仅供单元测试
        if (!empty(self::$mockStartTime)) {
            $startTime = self::$mockStartTime;
        }

        if (null === $memberStatus) {
            $members = ['courseId' => $courseId, 'role' => 'student'];
            $finished = $members + ['learnedCompulsoryTaskNumGreaterThan' => $course['compulsoryTaskNum']];
            $summary = [
                'studentNum' => $this->getCourseMemberService()->countMembers($members),
                'studentNumToday' => $this->getCourseMemberService()->countMembers($members + ['startTimeGreaterThan' => $startTime]),
                'finishedNum' => $this->getCourseMemberService()->countMembers($finished),
                'finishedNumToday' => $this->getCourseMemberService()->countMembers($finished + ['lastLearnTimeGreaterThan' => $startTime]),
            ];
        } else {
            $summary = $this->getStudentLearningDataService()->summarizeStudents($courseId, ['memberStatus' => $memberStatus], $course['compulsoryTaskNum'], $startTime);
        }
        $summary['tryViewNum'] = $this->getTaskTryViewService()->countTryViewLogs(['courseId' => $courseId]);
        $summary['tryViewNumToday'] = $this->getTaskTryViewService()->countTryViewLogs(['courseId' => $courseId, 'createdTime_GE' => $startTime]);
        $summary['noteNum'] = $this->getCourseNoteService()->countCourseNotes(['courseId' => $courseId]);
        $summary['noteNumToday'] = $this->getCourseNoteService()->countCourseNotes(['courseId' => $courseId, 'startTimeGreaterThan' => $startTime]);
        $summary['askNum'] = $this->getThreadService()->countThreads(['courseId' => $courseId, 'type' => 'question']);
        $summary['askNumToday'] = $this->getThreadService()->countThreads(['courseId' => $courseId, 'type' => 'question', 'startCreatedTime' => $startTime]);
        $summary['discussionNum'] = $this->getThreadService()->countThreads(['courseId' => $courseId, 'type' => 'discussion']);
        $summary['discussionNumToday'] = $this->getThreadService()->countThreads(['courseId' => $courseId, 'type' => 'discussion', 'startCreatedTime' => $startTime]);

        $summary = array_merge($defaultSummary, $summary);

        return $summary;
    }

    public function getCompletionRateTrend($courseId, $startDate, $endDate, $memberStatus = null)
    {
        $course = $this->getCourseService()->getCourse($courseId);
        if (null === $memberStatus) {
            $studentNum = $course['studentNum'];
            $historyData = $this->getReportDao()->findCompleteCourseCountGroupByDate($courseId, 0, strtotime('-1 day', strtotime($startDate)));
            $userPickData = $this->getReportDao()->findCompleteCourseCountGroupByDate($courseId, strtotime($startDate), strtotime('+1 day', strtotime($endDate) - 1));
            $total = array_sum(array_column($historyData, 'count'));
        } else {
            $studentData = $this->getStudentLearningDataService();
            $scope = ['memberStatus' => $memberStatus];
            $studentNum = $studentData->countStudents($courseId, $scope);
            $userPickData = $studentData->countStudentsByDate($courseId, $scope + [
                'learnedCompulsoryTaskNumGreaterThan' => $course['compulsoryTaskNum'],
                'lastLearnTime_LT' => strtotime('+1 day', strtotime($endDate)),
            ], 'lastLearnTime');
            $total = 0;
            foreach ($userPickData as $day) {
                if ($day['date'] < $startDate) {
                    $total += $day['count'];
                }
            }
        }

        $end = new \DateTime($endDate);
        $end->modify('+1 day');
        $period = new \DatePeriod(
            new \DateTime($startDate),
            new \DateInterval('P1D'),
            $end
        );

        $userPickData = ArrayToolkit::index($userPickData, 'date');

        $result = [];
        foreach ($period as $date) {
            $dateStr = $date->format('Y-m-d');
            if (isset($userPickData[$dateStr])) {
                $total += $userPickData[$dateStr]['count'];
            }

            $result[] = [
                'date' => $dateStr,
                'finishedNum' => $total,
                'finishedRate' => $this->getPercent($total, $studentNum),
            ];
        }

        return $result;
    }

    public function getStudentTrend($courseId, $timeRange, $memberStatus = null)
    {
        $studentIncreaseData = null === $memberStatus
            ? $this->getCourseMemberService()->findDailyIncreaseNumByCourseIdAndRoleAndTimeRange($courseId, 'student', $timeRange)
            : $this->getStudentLearningDataService()->countStudentsByDate($courseId, [
                'memberStatus' => $memberStatus,
                'startTimeGreaterThan' => strtotime($timeRange['startDate']),
                'startTimeLessThan' => strtotime('+1 day', strtotime($timeRange['endDate'])),
            ], 'createdTime');
        $tryViewIncreaseData = $this->getTaskTryViewService()->searchLogCountsByCourseIdAndTimeRange($courseId, $timeRange);
        $end = new \DateTime($timeRange['endDate']);
        $end->modify('+1 day');
        $period = new \DatePeriod(
            new \DateTime($timeRange['startDate']),
            new \DateInterval('P1D'),
            $end
        );

        $studentIncreaseData = ArrayToolkit::index($studentIncreaseData, 'date');
        $tryViewIncreaseData = ArrayToolkit::index($tryViewIncreaseData, 'date');

        $result = [];
        foreach ($period as $date) {
            $dateStr = $date->format('Y-m-d');
            $studentIncreaseNum = isset($studentIncreaseData[$dateStr]) ? $studentIncreaseData[$dateStr]['count'] : 0;
            $tryViewIncreaseNum = isset($tryViewIncreaseData[$dateStr]) ? $tryViewIncreaseData[$dateStr]['count'] : 0;
            $result[] = [
                'date' => $dateStr,
                'studentIncrease' => $studentIncreaseNum,
                'tryViewIncrease' => $tryViewIncreaseNum,
            ];
        }

        return $result;
    }

    public function getStudentDetail($courseId, $userIds, $taskLimit = 20)
    {
        $users = $this->getUserService()->searchUsers(['userIds' => $userIds], [], 0, count($userIds));
        $users = ArrayToolkit::index($users, 'id');
        $userProfiles = $this->getUserService()->findUserProfilesByIds($userIds);
        $userProfiles = ArrayToolkit::index($userProfiles, 'id');
        $courseTasks = $this->getTaskService()->searchTasks(
            [
                'courseId' => $courseId,
                'isOptional' => 0,
                'status' => 'published',
            ],
            ['seq' => 'ASC'],
            0,
            $taskLimit
        );
        $taskIds = ArrayToolkit::column($courseTasks, 'id');

        $taskResults = $this->getTaskResultService()->searchTaskResults(
            [
                'courseId' => $courseId,
                'userIds' => $userIds,
                'courseTaskIds' => $taskIds,
            ],
            [],
            0,
            PHP_INT_MAX
        );

        $taskResults = ArrayToolkit::groupIndex($taskResults, 'userId', 'courseTaskId');

        return [$users, $courseTasks, $taskResults, $userProfiles];
    }

    public function getStudentVideoWatchDetail($courseId, $userId, $taskId)
    {
        $task = $this->getTaskService()->getTask($taskId);
        $user = $this->getUserService()->getUser($userId);
        $taskResults = $this->getTaskResultService()->searchTaskResults(
            [
                'courseId' => $courseId,
                'userIds' => [$userId],
                'courseTaskIds' => [$taskId],
            ],
            [],
            0,
            1
        );
        $taskResult = empty($taskResults) ? [] : reset($taskResults);
        $conditions = [
            'courseId' => $courseId,
            'userId' => $userId,
            'taskId' => $taskId,
            'activityId' => empty($task['activityId']) ? 0 : $task['activityId'],
        ];

        $watchRecords = $this->getActivityVideoWatchRecordDao()->search($conditions, ['startTime' => 'ASC'], 0, PHP_INT_MAX);
        $learnRecords = $this->getActivityLearnRecordDao()->search($conditions, ['startTime' => 'ASC'], 0, PHP_INT_MAX);
        $watchRecords = $this->decorateWatchRecords($watchRecords);
        $learnRecords = $this->decorateLearnRecords($learnRecords);
        $trackRecords = $this->buildTrackRecords($learnRecords, $task);
        $watchedSegments = $this->buildWatchedSegments($trackRecords, empty($task['length']) ? 0 : (int) $task['length']);
        $trackPoints = $this->buildTrackPoints($trackRecords, empty($task['length']) ? 0 : (int) $task['length']);
        $watchSessions = $this->buildWatchSessions($trackRecords, empty($task['length']) ? 0 : (int) $task['length']);
        $userAgentInfo = $this->findFirstUserAgentInfo($trackRecords, array_merge($learnRecords, $watchRecords));

        return [
            'task' => $task,
            'user' => $user,
            'taskResult' => $taskResult,
            'taskStatusName' => $this->getTaskResultStatusName(empty($taskResult['status']) ? '' : $taskResult['status']),
            'videoStayTime' => empty($taskResult['time']) ? 0 : (int) $taskResult['time'],
            'watchRecords' => $watchRecords,
            'learnRecords' => $learnRecords,
            'trackRecords' => $trackRecords,
            'watchSessions' => $watchSessions,
            'watchedSegments' => $watchedSegments,
            'unwatchedSegments' => $this->buildUnwatchedSegments($watchedSegments, empty($task['length']) ? 0 : (int) $task['length']),
            'trackMeta' => [
                'videoLength' => empty($task['length']) ? 0 : (int) $task['length'],
                'trackType' => 'history',
                'flowSign' => $this->findTrackFlowSign($trackRecords),
                'points' => $trackPoints,
                'deduplicatedWatchTime' => $this->getDeduplicatedWatchTime($trackPoints),
                'currentPlayTime' => $this->getDeduplicatedWatchTime($trackPoints),
                'browser' => $userAgentInfo['client'],
                'os' => $userAgentInfo['os'],
                'userAgentInfo' => $userAgentInfo,
            ],
            'watchSummary' => $this->buildRecordSummary($watchRecords),
            'learnSummary' => $this->buildRecordSummary($learnRecords),
            'sessionSummary' => $this->buildSessionSummary($watchRecords, $learnRecords),
            'userAgentInfo' => $userAgentInfo,
        ];
    }

    public function buildStudentDetailOrderBy($conditions)
    {
        $orderBy = ['createdTime' => 'DESC'];
        if (!empty($conditions['orderBy'])) {
            switch ($conditions['orderBy']) {
                case 'createdTimeDesc':
                    $orderBy = ['createdTime' => 'DESC'];
                    break;
                case 'createdTimeAsc':
                    $orderBy = ['createdTime' => 'ASC'];
                    break;
                case 'learnedCompulsoryTaskNumDesc':
                    $orderBy = ['learnedCompulsoryTaskNum' => 'DESC'];
                    break;
                case 'learnedCompulsoryTaskNumAsc':
                    $orderBy = ['learnedCompulsoryTaskNum' => 'ASC'];
                    break;
            }
        }

        return $orderBy;
    }

    public function buildStudentDetailConditions($conditions, $courseId)
    {
        $course = $this->getCourseService()->getCourse($courseId);
        $memberConditions = [
            'courseId' => $course['id'],
            'role' => 'student',
        ];
        if (isset($conditions['memberStatus'])) {
            $memberConditions['memberStatus'] = $conditions['memberStatus'];
        }

        if (!empty($conditions['range'])) {
            switch ($conditions['range']) {
                case 'unLearnedSevenDays':
                    $endTime = strtotime(date('Y-m-d', strtotime('-7 days')));
                    $memberConditions['lastLearnTimeLessThen'] = $endTime;
                    $memberConditions['learnedCompulsoryTaskNumLT'] = $course['compulsoryTaskNum'];
                    break;
                case 'unFinished':
                    $memberConditions['learnedCompulsoryTaskNumLT'] = $course['compulsoryTaskNum'];
                    break;
            }
        }

        if (!empty($conditions['nameOrMobile'])) {
            $mobile = SimpleValidator::mobile($conditions['nameOrMobile']);
            if ($mobile) {
                $user = $this->getUserService()->getUserByVerifiedMobile($conditions['nameOrMobile']);
                $users = empty($user) ? [] : [$user];
            } else {
                $users = $this->getUserService()->searchUsers(
                    ['nickname' => $conditions['nameOrMobile']],
                    [],
                    0,
                    PHP_INT_MAX
                );
            }

            if (empty($users)) {
                $memberConditions['userId'] = 0;
            } else {
                $userIds = ArrayToolkit::column($users, 'id');
                $memberConditions['userIds'] = $userIds;
            }
        }

        return $memberConditions;
    }

    public function searchUserIdsByCourseIdAndFilterAndSortAndKeyword($courseId, $filter, $sort, $start, $limit)
    {
        $conditions = $this->prepareCourseIdAndFilter($courseId, $filter);
        $orderBy = $this->prepareSort($sort);
        $userIds = $this->getCourseMemberService()->searchMemberIds($conditions, $orderBy, $start, $limit);

        return $userIds;
    }

    public function prepareCourseIdAndFilter($courseId, $filter)
    {
        switch ($filter) {
            case 'all':
                $conditions = [
                    'courseId' => $courseId,
                    'role' => 'student',
                ];
                break;
            case 'unLearnedSevenDays':
                $endTime = strtotime(date('Y-m-d', strtotime('-7 days')));
                $conditions = [
                    'courseId' => $courseId,
                    'role' => 'student',
                    'lastLearnTimeLessThen' => $endTime,
                    'isLearned' => 0,
                ];
                break;
            case 'unFinished':
                $conditions = [
                    'courseId' => $courseId,
                    'role' => 'student',
                    'isLearned' => 0,
                ];
                break;
            default:
                $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        return $conditions;
    }

    public function prepareSort($sort)
    {
        switch ($sort) {
            case 'createdTimeDesc':
                $orderBy = ['createdTime' => 'DESC'];
                break;
            case 'createdTimeAsc':
                $orderBy = ['createdTime' => 'ASC'];
                break;
            case 'CompletionRateDesc':
                $orderBy = ['learnedCompulsoryTaskNum' => 'DESC'];
                break;
            case 'CompletionRateDAsc':
                $orderBy = ['learnedCompulsoryTaskNum' => 'ASC'];
                break;
            default:
                $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        return $orderBy;
    }

    public function getCourseTaskLearnData($tasks, $courseId, $memberStatus = null)
    {
        if (empty($tasks)) {
            return [];
        }

        if (null === $memberStatus) {
            $course = $this->getCourseService()->getCourse($courseId);
            $studentNum = $course['studentNum'];
        } else {
            $studentData = $this->getStudentLearningDataService();
            $scope = ['memberStatus' => $memberStatus];
            $studentNum = $studentData->countStudents($courseId, $scope);
            $taskCounts = [];
            foreach ($studentData->countTaskResultsByStatus($courseId, $scope, array_column($tasks, 'id')) as $row) {
                $taskCounts[$row['courseTaskId']][$row['status']] = (int) $row['count'];
            }
        }

        foreach ($tasks as &$task) {
            if (null !== $memberStatus) {
                $task['studentNum'] = $studentNum;
            }
            if ('published' !== $task['status']) {
                $task['finishedNum'] = $task['learnNum'] = $task['notStartedNum'] = $task['rate'] = 0;

                continue;
            }

            $task['finishedNum'] = null === $memberStatus
                ? $this->getTaskResultService()->countUsersByTaskIdAndLearnStatus($task['id'], 'finish')
                : ($taskCounts[$task['id']]['finish'] ?? 0);
            $task['learnNum'] = null === $memberStatus
                ? $this->getTaskResultService()->countUsersByTaskIdAndLearnStatus($task['id'], 'start')
                : ($taskCounts[$task['id']]['start'] ?? 0);
            $task['notStartedNum'] = $studentNum - $task['finishedNum'] - $task['learnNum'];
            $task['rate'] = $this->getPercent($task['finishedNum'], $studentNum);
        }

        return $tasks;
    }

    private function getPercent($count, $total)
    {
        $percent = 0 == $total ? 0 : round($count * 100 / $total, 3);

        return $percent > 100 ? 100 : $percent;
    }

    private function getStudentLearningDataService()
    {
        return $this->createService('Course:StudentLearningDataService');
    }

    private function decorateWatchRecords($records)
    {
        foreach ($records as &$record) {
            $record['clientName'] = $this->getClientName(empty($record['client']) ? 0 : $record['client']);
            $record['userAgent'] = $this->extractUserAgent($record);
            $record['userAgentInfo'] = $this->parseUserAgent($record['userAgent']);
            $record['playerName'] = $this->buildPlayerName($record['userAgentInfo']);
        }

        return $records;
    }

    private function decorateLearnRecords($records)
    {
        foreach ($records as &$record) {
            $record['clientName'] = $this->getClientName(empty($record['client']) ? 0 : $record['client']);
            $record['eventName'] = $this->getEventName(empty($record['event']) ? 0 : $record['event']);
            $record['userAgent'] = $this->extractUserAgent($record);
            $record['userAgentInfo'] = $this->parseUserAgent($record['userAgent']);
            $record['playerName'] = $this->buildPlayerName($record['userAgentInfo']);
        }

        return $records;
    }

    private function buildRecordSummary($records)
    {
        $duration = 0;
        foreach ($records as $record) {
            $duration += empty($record['duration']) ? 0 : (int) $record['duration'];
        }

        return [
            'count' => count($records),
            'duration' => $duration,
        ];
    }

    private function buildSessionSummary($watchRecords, $learnRecords)
    {
        $sessions = [];
        foreach ($learnRecords as $record) {
            $flowSign = empty($record['flowSign']) ? '--' : $record['flowSign'];
            $this->appendSessionRecord($sessions, $flowSign, $record, 'learnDuration');
        }

        foreach ($watchRecords as $record) {
            $flowSign = empty($record['flowSign']) ? '--' : $record['flowSign'];
            $this->appendSessionRecord($sessions, $flowSign, $record, 'watchDuration');
        }

        usort($sessions, function ($left, $right) {
            return $left['startTime'] == $right['startTime'] ? 0 : ($left['startTime'] < $right['startTime'] ? -1 : 1);
        });

        return $sessions;
    }

    private function buildTrackRecords($learnRecords, $task)
    {
        $videoLength = empty($task['length']) ? 0 : (int) $task['length'];
        $trackRecords = [];

        foreach ($learnRecords as $record) {
            if (!$this->isTrackEvent($record)) {
                continue;
            }

            $lastLearnTime = $this->extractLastLearnTime($record, $videoLength);
            if (null === $lastLearnTime) {
                continue;
            }

            $record['lastLearnTime'] = $lastLearnTime;
            $record['videoStart'] = 0;
            $record['videoEnd'] = $lastLearnTime;
            $record['videoDuration'] = $lastLearnTime;
            $record['playerName'] = empty($record['playerName']) ? $this->buildPlayerName($record['userAgentInfo']) : $record['playerName'];
            $record['videoStartPercent'] = 0;
            $record['videoWidthPercent'] = $this->getVideoPercent($record['videoDuration'], $videoLength);
            $record['pointPercent'] = $this->getVideoPercent($lastLearnTime, $videoLength);
            $trackRecords[] = $record;
        }

        return $trackRecords;
    }

    private function buildWatchSessions($trackRecords, $videoLength)
    {
        $sessions = [];

        foreach ($trackRecords as $record) {
            $key = $this->getTrackSessionKey($record);
            if (empty($sessions[$key])) {
                $sessions[$key] = $this->createWatchSession($record, false);
            }

            $this->appendWatchSessionRecord($sessions[$key], $record);
            $sessions[$key]['trackRecords'][] = $record;
        }

        foreach ($sessions as &$session) {
            $session['points'] = $this->buildTrackPoints($session['trackRecords'], $videoLength);
            $session['segments'] = $this->buildSegmentsFromPoints($session['points'], $videoLength, $session['trackRecords']);
            $session['watchedDuration'] = $this->getDeduplicatedWatchTime($session['points']);
        }

        usort($sessions, function ($left, $right) {
            return $left['startTime'] == $right['startTime'] ? 0 : ($left['startTime'] < $right['startTime'] ? -1 : 1);
        });

        return $sessions;
    }

    private function createWatchSession($record, $unknownStart)
    {
        return [
            'flowSign' => empty($record['flowSign']) ? '' : $record['flowSign'],
            'unknownStart' => $unknownStart,
            'startTime' => empty($record['startTime']) ? 0 : (int) $record['startTime'],
            'endTime' => empty($record['endTime']) ? 0 : (int) $record['endTime'],
            'clientName' => empty($record['clientName']) ? '未知' : $record['clientName'],
            'playerName' => empty($record['playerName']) ? $this->buildPlayerName(empty($record['userAgentInfo']) ? [] : $record['userAgentInfo']) : $record['playerName'],
            'userAgentInfo' => empty($record['userAgentInfo']) ? $this->emptyUserAgentInfo() : $record['userAgentInfo'],
            'userAgent' => empty($record['userAgent']) ? '' : $record['userAgent'],
            'records' => [],
            'trackRecords' => [],
            'points' => [],
            'segments' => [],
            'watchedDuration' => 0,
        ];
    }

    private function appendWatchSessionRecord(&$session, $record)
    {
        $startTime = empty($record['startTime']) ? 0 : (int) $record['startTime'];
        $endTime = $this->getRecordEndTime($record);
        if (empty($session['startTime']) || ($startTime > 0 && $startTime < $session['startTime'])) {
            $session['startTime'] = $startTime;
        }
        $session['endTime'] = max($session['endTime'], $endTime);
        if ('未知' === $session['clientName'] && !empty($record['clientName'])) {
            $session['clientName'] = $record['clientName'];
        }
        if ('未采集' === $session['playerName'] && !empty($record['playerName']) && '未采集' !== $record['playerName']) {
            $session['playerName'] = $record['playerName'];
        }
        if (empty($session['userAgent']) && !empty($record['userAgent'])) {
            $session['userAgent'] = $record['userAgent'];
            $session['userAgentInfo'] = $record['userAgentInfo'];
        }
        $session['records'][] = $record;
    }

    private function getTrackSessionKey($record)
    {
        if (!empty($record['flowSign'])) {
            return $record['flowSign'];
        }

        return 'record-'.$record['id'];
    }

    private function buildWatchedSegments($trackRecords, $videoLength)
    {
        $points = $this->buildTrackPoints($trackRecords, $videoLength);

        return $this->buildSegmentsFromPoints($points, $videoLength, $trackRecords);
    }

    private function buildTrackPoints($trackRecords, $videoLength)
    {
        if (empty($trackRecords)) {
            return [];
        }

        $points = [0];
        foreach ($trackRecords as $record) {
            if (isset($record['lastLearnTime'])) {
                $points[] = $this->normalizeLastLearnTime($record['lastLearnTime'], $videoLength);
            }
        }

        $points = array_values(array_unique($points));
        sort($points, SORT_NUMERIC);

        return $points;
    }

    private function buildSegmentsFromPoints($points, $videoLength, $trackRecords)
    {
        $segments = [];
        if (count($points) < 2) {
            return [];
        }

        $pointTimes = $this->buildPointRealTimes($points, $trackRecords, $videoLength);
        for ($index = 1; $index < count($points); ++$index) {
            if ($points[$index] <= $points[$index - 1]) {
                continue;
            }

            $segment = $this->decorateVideoSegment($points[$index - 1], $points[$index], $videoLength);
            $segment['records'] = $this->findSegmentRecords($trackRecords, $segment['start'], $segment['end']);
            $segment['realStartTime'] = empty($pointTimes[$segment['start']]) ? 0 : $pointTimes[$segment['start']];
            $segment['realEndTime'] = empty($pointTimes[$segment['end']]) ? 0 : $pointTimes[$segment['end']];
            $segments[] = $segment;
        }

        return $segments;
    }

    private function buildPointRealTimes($points, $trackRecords, $videoLength)
    {
        $pointTimes = array_fill_keys($points, 0);
        foreach ($trackRecords as $record) {
            if (!isset($record['lastLearnTime'])) {
                continue;
            }

            $point = $this->normalizeLastLearnTime($record['lastLearnTime'], $videoLength);
            $pointTime = $this->getRecordPointTime($record);
            if (null === $point || $pointTime <= 0) {
                continue;
            }

            if (empty($pointTimes[$point]) || $pointTime < $pointTimes[$point]) {
                $pointTimes[$point] = $pointTime;
            }
        }

        if (isset($pointTimes[0]) && empty($pointTimes[0])) {
            $pointTimes[0] = $this->findFirstRecordStartTime($trackRecords);
        }

        return $pointTimes;
    }

    private function getRecordPointTime($record)
    {
        if (!empty($record['endTime'])) {
            return (int) $record['endTime'];
        }

        return empty($record['startTime']) ? 0 : (int) $record['startTime'];
    }

    private function findFirstRecordStartTime($trackRecords)
    {
        $firstStartTime = 0;
        foreach ($trackRecords as $record) {
            $startTime = empty($record['startTime']) ? 0 : (int) $record['startTime'];
            if ($startTime <= 0) {
                continue;
            }

            $firstStartTime = empty($firstStartTime) ? $startTime : min($firstStartTime, $startTime);
        }

        return $firstStartTime;
    }

    private function getDeduplicatedWatchTime($points)
    {
        if (empty($points)) {
            return 0;
        }

        return (int) max($points);
    }

    private function buildUnwatchedSegments($watchedSegments, $videoLength)
    {
        if ($videoLength <= 0) {
            return [];
        }

        $segments = [];
        $cursor = 0;
        foreach ($watchedSegments as $watchedSegment) {
            if ($watchedSegment['start'] > $cursor) {
                $segments[] = $this->decorateVideoSegment($cursor, $watchedSegment['start'], $videoLength);
            }
            $cursor = max($cursor, $watchedSegment['end']);
        }

        if ($cursor < $videoLength) {
            $segments[] = $this->decorateVideoSegment($cursor, $videoLength, $videoLength);
        }

        return $segments;
    }

    private function decorateVideoSegment($start, $end, $videoLength)
    {
        return [
            'start' => (int) $start,
            'end' => (int) $end,
            'duration' => max(0, (int) $end - (int) $start),
            'startPercent' => $this->getVideoPercent($start, $videoLength),
            'widthPercent' => $this->getVideoPercent(max(0, $end - $start), $videoLength),
        ];
    }

    private function getVideoPercent($value, $videoLength)
    {
        if ($videoLength <= 0) {
            return 0;
        }

        return round(max(0, $value) * 100 / $videoLength, 4);
    }

    private function extractLastLearnTime($record, $videoLength = 0)
    {
        if (isset($record['lastLearnTime'])) {
            return $this->normalizeLastLearnTime($record['lastLearnTime'], $videoLength);
        }

        if (empty($record['data']) || !is_array($record['data'])) {
            return null;
        }

        if (isset($record['data']['data']['lastLearnTime'])) {
            return $this->normalizeLastLearnTime($record['data']['data']['lastLearnTime'], $videoLength);
        }

        if (isset($record['data']['lastLearnTime'])) {
            return $this->normalizeLastLearnTime($record['data']['lastLearnTime'], $videoLength);
        }

        return null;
    }

    private function normalizeLastLearnTime($lastLearnTime, $videoLength)
    {
        if ('' === $lastLearnTime || is_array($lastLearnTime) || !is_numeric($lastLearnTime)) {
            return null;
        }

        $lastLearnTime = (int) floor((float) $lastLearnTime);
        $lastLearnTime = max(0, $lastLearnTime);
        if ($videoLength > 0) {
            $lastLearnTime = min($lastLearnTime, $videoLength);
        }

        return $lastLearnTime;
    }

    private function isTrackEvent($record)
    {
        return !empty($record['event']) && in_array((int) $record['event'], [1, 2, 3], true);
    }

    private function getRecordEndTime($record)
    {
        if (!empty($record['endTime'])) {
            return (int) $record['endTime'];
        }

        return empty($record['startTime']) ? 0 : (int) $record['startTime'];
    }

    private function findTrackFlowSign($trackRecords)
    {
        foreach ($trackRecords as $record) {
            if (!empty($record['flowSign'])) {
                return $record['flowSign'];
            }
        }

        return '';
    }

    private function findSegmentRecords($trackRecords, $start, $end)
    {
        $records = [];
        foreach ($trackRecords as $record) {
            if (isset($record['lastLearnTime']) && $record['lastLearnTime'] > $start && $record['lastLearnTime'] <= $end) {
                $records[] = $record;
            }
        }

        return $records;
    }

    private function getTaskResultStatusName($status)
    {
        $map = [
            '' => '未开始',
            'start' => '学习中',
            'finish' => '已完成',
            'finished' => '已完成',
            'failed' => '未通过',
            'fail' => '未通过',
        ];

        return isset($map[$status]) ? $map[$status] : $status;
    }

    private function appendSessionRecord(&$sessions, $flowSign, $record, $durationField)
    {
        if (!isset($sessions[$flowSign])) {
            $sessions[$flowSign] = [
                'flowSign' => $flowSign,
                'startTime' => empty($record['startTime']) ? 0 : (int) $record['startTime'],
                'endTime' => empty($record['endTime']) ? 0 : (int) $record['endTime'],
                'learnDuration' => 0,
                'watchDuration' => 0,
                'clientNames' => [],
                'userAgentInfo' => $record['userAgentInfo'],
                'userAgent' => $record['userAgent'],
            ];
        }

        $sessions[$flowSign]['startTime'] = min($sessions[$flowSign]['startTime'], empty($record['startTime']) ? 0 : (int) $record['startTime']);
        $sessions[$flowSign]['endTime'] = max($sessions[$flowSign]['endTime'], empty($record['endTime']) ? 0 : (int) $record['endTime']);
        $sessions[$flowSign][$durationField] += empty($record['duration']) ? 0 : (int) $record['duration'];
        if (!empty($record['clientName']) && !in_array($record['clientName'], $sessions[$flowSign]['clientNames'])) {
            $sessions[$flowSign]['clientNames'][] = $record['clientName'];
        }
        if (empty($sessions[$flowSign]['userAgent']) && !empty($record['userAgent'])) {
            $sessions[$flowSign]['userAgentInfo'] = $record['userAgentInfo'];
            $sessions[$flowSign]['userAgent'] = $record['userAgent'];
        }
    }

    private function findFirstUserAgentInfo($watchRecords, $learnRecords)
    {
        foreach (array_merge($watchRecords, $learnRecords) as $record) {
            if (!empty($record['userAgent'])) {
                return $record['userAgentInfo'];
            }
        }

        return $this->emptyUserAgentInfo();
    }

    private function extractUserAgent($record)
    {
        if (empty($record['data']) || !is_array($record['data'])) {
            return '';
        }

        $data = $record['data'];
        if (!empty($data['userAgent'])) {
            return $data['userAgent'];
        }
        if (!empty($data['user_agent'])) {
            return $data['user_agent'];
        }
        if (!empty($data['header']['user-agent'][0])) {
            return $data['header']['user-agent'][0];
        }
        if (!empty($data['headers']['user-agent'][0])) {
            return $data['headers']['user-agent'][0];
        }

        return '';
    }

    private function parseUserAgent($userAgent)
    {
        if (empty($userAgent)) {
            return $this->emptyUserAgentInfo();
        }

        $deviceDetector = new DeviceDetectorAdapter($userAgent);
        $client = $deviceDetector->getClient();
        $os = $deviceDetector->getOs();

        return [
            'device' => $deviceDetector->getDevice(),
            'client' => is_array($client) ? $client : [],
            'os' => is_array($os) ? $os : [],
        ];
    }

    private function emptyUserAgentInfo()
    {
        return [
            'device' => '',
            'client' => [],
            'os' => [],
        ];
    }

    private function buildPlayerName($userAgentInfo)
    {
        if (empty($userAgentInfo['client']['name'])) {
            return '未采集';
        }

        if (empty($userAgentInfo['client']['version'])) {
            return $userAgentInfo['client']['name'];
        }

        return $userAgentInfo['client']['name'].' '.$userAgentInfo['client']['version'];
    }

    private function getClientName($client)
    {
        $map = [
            1 => 'iOS',
            2 => 'Android',
            3 => '小程序',
            4 => 'H5',
            5 => 'PC',
            6 => 'WAP',
            100 => '未知',
        ];

        return isset($map[$client]) ? $map[$client] : '未知';
    }

    private function getEventName($event)
    {
        $map = [
            1 => 'start',
            2 => 'doing',
            3 => 'finish',
        ];

        return isset($map[$event]) ? $map[$event] : 'unknown';
    }

    //仅供单元测试
    public function mockStartTime($mockStartTime)
    {
        self::$mockStartTime = $mockStartTime;
    }

    /**
     * @return CourseNoteService
     */
    protected function getCourseNoteService()
    {
        return $this->createService('Course:CourseNoteService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }

    /**
     * @return MemberService
     */
    protected function getCourseMemberService()
    {
        return $this->createService('Course:MemberService');
    }

    /**
     * @return ThreadService
     */
    protected function getThreadService()
    {
        return $this->createService('Course:ThreadService');
    }

    /**
     * @return TaskService
     */
    protected function getTaskService()
    {
        return $this->createService('Task:TaskService');
    }

    /**
     * @return TaskResultService
     */
    protected function getTaskResultService()
    {
        return $this->createService('Task:TaskResultService');
    }

    /**
     * @return TryViewLogService
     */
    protected function getTaskTryViewService()
    {
        return $this->createService('Task:TryViewLogService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }

    /**
     * @return ReportDao
     */
    protected function getReportDao()
    {
        return $this->createDao('Course:ReportDao');
    }

    /**
     * @return ActivityVideoWatchRecordDao
     */
    protected function getActivityVideoWatchRecordDao()
    {
        return $this->createDao('Visualization:ActivityVideoWatchRecordDao');
    }

    /**
     * @return ActivityLearnRecordDao
     */
    protected function getActivityLearnRecordDao()
    {
        return $this->createDao('Visualization:ActivityLearnRecordDao');
    }
}
