<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\RepairLiveTaskDurationCommand;
use Biz\BaseTestCase;
use Biz\User\AnonymousUser;
use Doctrine\DBAL\Logging\DebugStack;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;

class RepairLiveTaskDurationCommandTest extends BaseTestCase
{
    private $logs;
    private $tester;
    private $studentId;
    private $courseId;
    private $taskId;
    private $activityId;
    private $roomId = 777;
    private $savepoints;

    protected function initCurrentUser()
    {
        $this->getServiceKernel()->setBiz($this->getBiz())->setCurrentUser(new AnonymousUser());

        return $this;
    }

    public function setUp()
    {
        $this->savepoints = self::$db->getNestTransactionsWithSavepoints();
        self::$db->setNestTransactionsWithSavepoints(true);
        parent::setUp();
        $this->logs = sys_get_temp_dir().'/live-repair-'.bin2hex(random_bytes(8));
        mkdir($this->logs, 0700);
        $container = new Container();
        $container->set('biz', $this->getBiz());
        $container->setParameter('kernel.logs_dir', $this->logs);
        $command = new RepairLiveTaskDurationCommand();
        $command->setContainer($container);
        $this->tester = new CommandTester($command);

        $user = $this->createDao('User:UserDao')->create([
            'nickname' => 'liveStudent', 'email' => 'live-student@example.org', 'password' => '!', 'salt' => '',
            'type' => 'default', 'roles' => ['ROLE_USER'],
        ]);
        $this->studentId = $user['id'];
        $db = $this->getBiz()['db'];
        $db->insert('course_set_v8', ['title' => '直播测试']);
        $courseSetId = $db->lastInsertId();
        $db->insert('course_v8', ['courseSetId' => $courseSetId, 'createdTime' => 1, 'compulsoryTaskNum' => 1]);
        $this->courseId = $db->lastInsertId();
        $db->insert('activity_live', ['liveId' => $this->roomId, 'liveProvider' => 1, 'progressStatus' => 'closed']);
        $db->insert('activity', [
            'title' => '直播', 'mediaType' => 'live', 'mediaId' => $db->lastInsertId(),
            'fromCourseId' => $this->courseId, 'finishType' => 'time', 'finishData' => '120',
        ]);
        $this->activityId = $db->lastInsertId();
        $db->insert('course_task', [
            'title' => '直播', 'type' => 'live', 'courseId' => $this->courseId, 'fromCourseSetId' => $courseSetId,
            'activityId' => $this->activityId, 'startTime' => 1000, 'endTime' => 20000,
            'createdUserId' => $this->getCurrentUser()->getId(), 'status' => 'published',
        ]);
        $this->taskId = $db->lastInsertId();
        $db->insert('course_member', [
            'courseId' => $this->courseId, 'courseSetId' => $courseSetId, 'userId' => $this->studentId,
            'role' => 'student', 'createdTime' => 1,
        ]);
    }

    public function tearDown()
    {
        foreach (glob($this->logs.'/live-task-duration-*') as $file) {
            unlink($file);
        }
        rmdir($this->logs);
        parent::tearDown();
        self::$db->setNestTransactionsWithSavepoints($this->savepoints);
    }

    public function testActualSecondsPreviewApplyAndRepeat()
    {
        $this->visitor(11676);
        $this->memberStat(11676);
        $this->existingResult(60);
        $actor = $this->getCurrentUser();
        $out = $this->runCommand();
        $this->assertContains('60 -> 11676  start -> finish', $out);
        $this->assertEquals(60, $this->result()['time']);
        $this->assertCount(0, glob($this->logs.'/*'));

        $out = $this->runCommand(['--apply' => true]);
        $this->assertContains('已补记 1 条', $out);
        $result = $this->result();
        $this->assertEquals(11676, $result['time']);
        $this->assertEquals('finish', $result['status']);
        $this->assertGreaterThan(0, $result['finishedTime']);
        $member = $this->createService('Course:MemberService')->getCourseMember($this->courseId, $this->studentId);
        $this->assertEquals(1, $member['learnedNum']);
        $this->assertEquals(1, $member['isLearned']);
        $this->assertSame($actor, $this->getCurrentUser());
        $files = glob($this->logs.'/*');
        $this->assertCount(1, $files);
        $snapshot = json_decode(trim(file_get_contents($files[0])), true);
        $this->assertEquals(60, $snapshot['resultBefore']['time']);
        $this->assertEquals(0, $snapshot['memberBefore']['learnedNum']);

        $this->assertContains('已补记 0 条', $this->runCommand(['--apply' => true]));
        $this->assertEquals($result, $this->result());
        $this->assertCount(1, glob($this->logs.'/*'));
    }

    public function testMissingResultAndMinuteBoundary()
    {
        $this->getBiz()['db']->update('activity', ['finishData' => '195'], ['id' => $this->activityId]);
        $this->memberStat(11676);
        $this->assertContains('无记录 -> start', $this->runCommand(['--apply' => true]));
        $this->assertEquals(11676, $this->result()['time']);
        $this->assertEquals('start', $this->result()['status']);
        $this->getBiz()['db']->update('live_statistics_member_data', ['watchDuration' => 11700], ['liveId' => $this->roomId]);
        $this->assertContains('已补记 0 条', $this->runCommand(['--apply' => true]));
        $this->assertEquals(11676, $this->result()['time']);
        $this->assertEquals('start', $this->result()['status']);
        $this->getBiz()['db']->update('course_task_result', ['time' => 60], ['id' => $this->result()['id']]);
        $this->assertContains('start -> finish', $this->runCommand(['--apply' => true]));
        $this->assertEquals(11700, $this->result()['time']);
    }

    public function testJoinIsOnlyCompletedWithASignificantDurationRepair()
    {
        $this->getBiz()['db']->update('activity', ['finishType' => 'join'], ['id' => $this->activityId]);
        $this->visitor(0);
        $this->existingResult(200);
        $this->assertContains('已补记 0 条', $this->runCommand(['--apply' => true]));
        $this->assertEquals(200, $this->result()['time']);
        $this->assertEquals('start', $this->result()['status']);
        $this->getBiz()['db']->delete('live_statistics', ['liveId' => $this->roomId]);
        $this->visitor(2000);
        $this->assertContains('200 -> 2000  start -> finish', $this->runCommand(['--apply' => true]));
    }

    public function testConflictingSourcesAndSharedRoomStayForReview()
    {
        $this->visitor(3600);
        $this->memberStat(4500);
        $out = $this->runCommand(['--apply' => true]);
        $this->assertContains('待核对 1 条', $out);
        $this->assertNotContains('待核对 课程', $out);
        $this->assertContains('观看明细 3600 秒，成员统计 4500 秒', $this->runCommand([], OutputInterface::VERBOSITY_VERY_VERBOSE));
        $this->assertFalse($this->result());
        $db = $this->getBiz()['db'];
        $db->update('live_statistics_member_data', ['watchDuration' => 3600], ['liveId' => $this->roomId]);
        $db->insert('course_task', [
            'title' => '另一个任务', 'type' => 'live', 'createdUserId' => 1, 'courseId' => $this->courseId,
            'activityId' => $this->activityId, 'endTime' => 20000,
        ]);
        $this->assertContains('对应多个任务', $this->runCommand(['--apply' => true, '--task-id' => $this->taskId], OutputInterface::VERBOSITY_VERY_VERBOSE));
        $this->assertFalse($this->result());
    }

    public function testFinishedResultIsExcludedFromPreviewApplyAndReview()
    {
        $this->existingResult(60, 'finish', 12345);
        $this->visitor(7200);
        $before = $this->result();
        $this->assertContains('可补记 0 条，涉及 0 名学员，待核对 0 条', $this->runCommand());
        $this->assertContains('已补记 0 条', $this->runCommand(['--apply' => true]));
        $this->assertSame($before, $this->result());

        $this->memberStat(9000);
        $this->assertContains('已补记 0 条，涉及 0 名学员，待核对 0 条', $this->runCommand(['--apply' => true], OutputInterface::VERBOSITY_VERY_VERBOSE));
        $this->assertSame($before, $this->result());
        $this->assertCount(0, glob($this->logs.'/*'));
    }

    public function testClassroomProgressBelongsToStudent()
    {
        $db = $this->getBiz()['db'];
        $classroomId = $this->enrollInClassroom();
        $this->visitor(7200);
        $this->runCommand(['--apply' => true]);
        $member = $db->fetchAssoc('SELECT learnedNum, isFinished FROM classroom_member WHERE classroomId = ? AND userId = ?', [$classroomId, $this->studentId]);
        $this->assertEquals(1, $member['learnedNum']);
        $this->assertEquals(1, $member['isFinished']);
    }

    public function testOptionalTaskPreservesPriorGraduationDates()
    {
        $db = $this->getBiz()['db'];
        $classroomId = $this->enrollInClassroom();
        $db->update('course_task', ['isOptional' => 1], ['id' => $this->taskId]);
        $db->update('course_v8', ['compulsoryTaskNum' => 0], ['id' => $this->courseId]);
        $db->update('course_member', ['isLearned' => 1, 'finishedTime' => 4000], ['courseId' => $this->courseId, 'userId' => $this->studentId]);
        $db->update('classroom_member', ['isFinished' => 1, 'finishedTime' => 6000], ['classroomId' => $classroomId, 'userId' => $this->studentId]);
        $this->visitor(7200);
        $this->runCommand(['--apply' => true]);
        $this->assertEquals('finish', $this->result()['status']);
        $this->assertEquals(4000, $db->fetchColumn('SELECT finishedTime FROM course_member WHERE courseId = ? AND userId = ?', [$this->courseId, $this->studentId]));
        $this->assertEquals(6000, $db->fetchColumn('SELECT finishedTime FROM classroom_member WHERE classroomId = ? AND userId = ?', [$classroomId, $this->studentId]));
    }

    public function testLegacyIdRequiresMatchingSyncedAttendance()
    {
        $this->visitor(7200, 987654321);
        $options = ['--user-id' => $this->studentId, '--apply' => true];
        $this->assertContains('已补记 0 条', $this->runCommand($options));
        $this->assertFalse($this->result());
        $this->memberStat(7200);
        $this->getBiz()['db']->update('live_statistics_member_data', ['firstEnterTime' => 1100], ['liveId' => $this->roomId]);
        $this->assertContains('已补记 0 条', $this->runCommand($options));
        $this->assertFalse($this->result());
        $this->getBiz()['db']->update('live_statistics_member_data', ['firstEnterTime' => 1010], ['liveId' => $this->roomId]);
        $this->assertContains('已同步观看明细', $this->runCommand(['--apply' => true]));
        $this->assertEquals(7200, $this->result()['time']);
    }

    public function testFiltersAndIneligibleMembers()
    {
        $this->visitor(7200);
        $this->assertContains('检查任务 0', $this->runCommand(['--from' => '2026-12-01']));
        $this->assertContains('可补记 0 条', $this->runCommand(['--user-id' => 9000]));
        $this->getBiz()['db']->update('course_member', ['role' => 'teacher'], ['userId' => $this->studentId]);
        $this->assertContains('已补记 0 条', $this->runCommand(['--apply' => true]));
        $this->assertFalse($this->result());
    }

    public function testFailureRollsBackTimeAndRestoresUser()
    {
        $this->existingResult(60);
        $this->visitor(7200);
        $actor = $this->getCurrentUser();
        $biz = $this->getBiz();
        $previous = $biz['dispatcher'];
        unset($biz['dispatcher']);
        $dispatcher = new EventDispatcher();
        $biz['dispatcher'] = $dispatcher;
        $listener = function () { throw new \RuntimeException('test learning event failure'); };
        $dispatcher->addListener('course.task.finish', $listener, 999);
        try {
            $this->runCommand(['--apply' => true]);
            $this->fail('The test listener must interrupt the repair.');
        } catch (\RuntimeException $e) {
            $this->assertSame('test learning event failure', $e->getMessage());
        } finally {
            unset($biz['dispatcher']);
            $biz['dispatcher'] = $previous;
        }
        $this->assertSame($actor, $this->getCurrentUser());
        $this->assertEquals(60, $this->result()['time']);
        $this->assertSame('start', $this->result()['status']);
    }

    /**
     * @dataProvider durationExamples
     */
    public function testPreviewAndApplyOnlyIncludeLargeShortfalls($oldTime, $watchTime, $eligible)
    {
        $this->getBiz()['db']->update('activity', ['finishType' => 'join'], ['id' => $this->activityId]);
        $this->existingResult($oldTime);
        $this->visitor($watchTime);
        $this->assertContains('可补记 '.(int) $eligible.' 条', $this->runCommand());
        $this->assertContains('已补记 '.(int) $eligible.' 条', $this->runCommand(['--apply' => true]));
        $this->assertEquals($eligible ? $watchTime : $oldTime, $this->result()['time']);
        $this->assertSame($eligible ? 'finish' : 'start', $this->result()['status']);
    }

    public function durationExamples()
    {
        return [
            [1438, 5798, true], [4982, 4955, false], [60, 66, false], [5261, 5831, false],
            [0, 8, false], [1440, 7102, true], [3183, 6394, false], [4018, 5422, false],
            [2160, 6853, true], [1201, 6835, true], [5347, 5311, false],
            [900, 2700, true], [901, 2701, false], [0, 1799, false], [0, 1800, true],
        ];
    }

    public function testFullScanLimitsOutputAndSkipsPerStudentQueriesForOrdinaryRecords()
    {
        $db = $this->getBiz()['db'];
        $courseSetId = $db->fetchColumn('SELECT courseSetId FROM course_v8 WHERE id = ?', [$this->courseId]);
        $detail = [];
        for ($i = 1; $i <= 100; ++$i) {
            $name = 'learner'.$i;
            $user = $this->createDao('User:UserDao')->create([
                'nickname' => $name, 'email' => $name.'@example.org', 'password' => '!', 'salt' => '',
                'uuid' => md5($name), 'type' => 'default', 'roles' => ['ROLE_USER'],
            ]);
            $db->insert('course_member', [
                'courseId' => $this->courseId, 'courseSetId' => $courseSetId, 'userId' => $user['id'],
                'role' => 'student', 'createdTime' => 1,
            ]);
            $db->insert('course_task_result', [
                'courseTaskId' => $this->taskId, 'courseId' => $this->courseId, 'activityId' => $this->activityId,
                'userId' => $user['id'], 'status' => $i > 25 && $i <= 50 ? 'finish' : 'start',
                'time' => $i <= 50 ? 60 : 5300,
            ]);
            $detail[] = ['userId' => $user['id'], 'nickname' => $name, 'learnTime' => 5400];
        }
        $db->insert('live_statistics', [
            'liveId' => $this->roomId, 'type' => 'visitor', 'createdTime' => 1, 'data' => json_encode(['detail' => $detail]),
        ]);
        $config = $db->getConfiguration();
        $previous = $config->getSQLLogger();
        $queries = new DebugStack();
        $config->setSQLLogger($queries);
        try {
            $out = $this->runCommand();
        } finally {
            $config->setSQLLogger($previous);
        }
        $this->assertSame(20, substr_count($out, '(learner'));
        $this->assertContains('可补记 25 条，涉及 25 名学员', $out);
        $this->assertNotContains('无可用观看明细', $out);
        $this->assertNotContains('待核对 课程', $out);
        $taskChecks = array_filter($queries->queries, function ($query) {
            return false !== strpos($query['sql'], 'l.liveId = ? AND m.userId IN (');
        });
        $this->assertCount(1, $taskChecks);
        $this->assertCount(25, reset($taskChecks)['params'][1]);
        $this->assertSame(25, substr_count($this->runCommand([], OutputInterface::VERBOSITY_VERBOSE), '(learner'));
    }

    public function testClosedRoomRecoversMissingMinuteAndRepeatedReportsDoNotAddTime()
    {
        $this->existingResult(7140);
        $classroomId = $this->enrollInClassroom();
        $actor = $this->getCurrentUser();
        $this->syncReport(7200);
        $result = $this->result();
        $this->assertEquals(7200, $result['time']);
        $this->assertSame('finish', $result['status']);
        $this->syncReport(7200);
        $this->syncReport(7100);
        $this->assertSame($result, $this->result());
        $this->assertSame($actor, $this->getCurrentUser());
        $member = self::$db->fetchAssoc('SELECT learnedNum, isFinished FROM classroom_member WHERE classroomId = ? AND userId = ?', [$classroomId, $this->studentId]);
        $this->assertEquals(1, $member['learnedNum']);
        $this->assertEquals(1, $member['isFinished']);
    }

    public function testThirdPartyDelayedReportUsesCumulativeDuration()
    {
        $this->syncReport(7199, false);
        $this->assertEquals(7199, $this->result()['time']);
        $this->assertSame('start', $this->result()['status']);
        $this->syncReport(7200, false);
        $this->assertEquals(7200, $this->result()['time']);
        $this->assertSame('finish', $this->result()['status']);
    }

    public function testCloudEvidenceIsRequiredEvenWhenLocalTimeIsLonger()
    {
        $this->existingResult(7500);
        $this->syncReport(7100);
        $this->assertSame('start', $this->result()['status']);
        $this->syncReport(7200);
        $this->assertSame('finish', $this->result()['status']);
        $this->assertEquals(7500, $this->result()['time']);
    }

    public function testJoinRequiresPositiveAttendanceInClosedRoom()
    {
        self::$db->update('activity', ['finishType' => 'join'], ['id' => $this->activityId]);
        self::$db->update('activity_live', ['progressStatus' => 'live'], ['liveId' => $this->roomId]);
        $this->syncReport(15);
        $this->assertFalse($this->result());
        self::$db->update('activity_live', ['progressStatus' => 'closed'], ['liveId' => $this->roomId]);
        $this->syncReport(0);
        $this->assertFalse($this->result());
        $this->syncReport(15);
        $this->assertSame('finish', $this->result()['status']);
        $this->assertEquals(15, $this->result()['time']);
    }

    public function testSharedRoomCannotCreditAmbiguousTask()
    {
        self::$db->insert('course_task', [
            'title' => '另一任务', 'type' => 'live', 'createdUserId' => 1, 'courseId' => $this->courseId,
            'activityId' => $this->activityId, 'endTime' => 20000, 'status' => 'published',
        ]);
        $this->syncReport(7500);
        $this->assertFalse($this->result());
    }

    public function testNextDayVisitorEventsUseActualAttendanceAndDoNotStackWithMemberReport()
    {
        $this->mockBiz('Live:LiveStatisticsService', [
            ['functionName' => 'updateCheckinStatistics', 'returnValue' => []],
            ['functionName' => 'updateVisitorStatistics', 'returnValue' => [
                'data' => ['success' => 1, 'detail' => [[
                    'userId' => $this->studentId, 'firstJoin' => 1010, 'lastLeave' => 19000, 'learnTime' => 7100,
                ]]],
            ]],
        ]);
        $job = new \Biz\Live\Job\LiveStatisticsJob(['args' => ['liveId' => $this->roomId]], $this->getBiz());
        $job->execute();
        $this->assertEquals(7100, $this->result()['time']);
        $this->assertSame('start', $this->result()['status']);
        $this->syncReport(7200);
        $this->assertEquals(7200, $this->result()['time']);
        $this->assertSame('finish', $this->result()['status']);
    }

    public function testCompletedTaskGetsOnlyMissingTime()
    {
        $this->existingResult(100, 'finish', 12345);
        $this->syncReport(7300);
        $this->assertEquals(7300, $this->result()['time']);
        $this->assertEquals(12345, $this->result()['finishedTime']);
        $this->assertSame('finish', $this->result()['status']);
    }

    public function testLateEnrollmentAndAnchorAreExcluded()
    {
        self::$db->update('course_member', ['createdTime' => 20001], ['userId' => $this->studentId]);
        $this->syncReport(7200);
        $this->assertFalse($this->result());
        self::$db->update('course_member', ['createdTime' => 1], ['userId' => $this->studentId]);
        self::$db->update('activity_live', ['anchorId' => $this->studentId], ['liveId' => $this->roomId]);
        $this->syncReport(7200);
        $this->assertFalse($this->result());
    }

    public function testFailedCompletionRollsBackAndNextSyncCanRecover()
    {
        $this->existingResult(60);
        $actor = $this->getCurrentUser();
        $biz = $this->getBiz();
        $previous = $biz['dispatcher'];
        unset($biz['dispatcher']);
        $dispatcher = new EventDispatcher();
        $biz['dispatcher'] = $dispatcher;
        $listener = function () {
            throw new \RuntimeException('test failed completion');
        };
        $dispatcher->addListener('course.task.finish', $listener, 999);
        try {
            $this->syncReport(7200);
            $this->assertSame($actor, $this->getCurrentUser());
            $this->assertEquals(60, $this->result()['time']);
            $this->assertSame('start', $this->result()['status']);
        } finally {
            unset($biz['dispatcher']);
            $biz['dispatcher'] = $previous;
        }

        $this->syncReport(7200);
        $this->assertSame('finish', $this->result()['status']);
        $this->assertEquals(7200, $this->result()['time']);
    }

    private function syncReport($seconds, $esLive = true)
    {
        $live = self::$db->fetchAssoc('SELECT * FROM activity_live WHERE liveId = ?', [$this->roomId]);
        $live['liveProvider'] = $esLive ? 13 : 4;
        $live['cloudStatisticData'] = [];
        $client = $this->getMockBuilder(\stdClass::class)->setMethods(['getEsLiveMembers', 'getLiveStudentStatistics'])->getMock();
        $client->method('getEsLiveMembers')->willReturn(['data' => [[
            'userId' => $this->studentId, 'userName' => 'liveStudent', 'firstEnterTime' => 1010, 'watchDuration' => $seconds, 'checkinNum' => 0,
        ]]]);
        $client->method('getLiveStudentStatistics')->willReturn(['list' => [[
            'studentId' => $this->studentId, 'joinTime' => 1010, 'onlineDuration' => $seconds, 'checkinNumber' => 0, 'chatNumber' => 0,
        ]]]);
        $activities = $this->createMock(\Biz\Activity\Service\ActivityService::class);
        $activities->method('getActivity')->willReturn(['id' => $this->activityId, 'endTime' => 20000, 'ext' => $live]);
        $job = $this->getMockBuilder(\Biz\LiveStatistics\Job\SyncLiveMemberDataJob::class)
            ->setConstructorArgs([['args' => ['activityId' => $this->activityId]], $this->getBiz()])
            ->setMethods(['getCloudLiveClient', 'getActivityService'])->getMock();
        $job->method('getCloudLiveClient')->willReturn($client);
        $job->method('getActivityService')->willReturn($activities);
        $job->execute();
    }

    private function runCommand(array $options = [], $verbosity = OutputInterface::VERBOSITY_NORMAL)
    {
        $this->assertSame(0, $this->tester->execute($options, ['verbosity' => $verbosity]));

        return $this->tester->getDisplay();
    }

    private function result()
    {
        return $this->getBiz()['db']->fetchAssoc('SELECT * FROM course_task_result WHERE courseTaskId = ? AND userId = ?', [$this->taskId, $this->studentId]);
    }

    private function enrollInClassroom()
    {
        $db = $this->getBiz()['db'];
        $db->insert('classroom', ['title' => '班级']);
        $classroomId = $db->lastInsertId();
        $db->insert('classroom_courses', ['classroomId' => $classroomId, 'courseId' => $this->courseId, 'parentCourseId' => 321]);
        $db->update('course_v8', ['parentId' => 321], ['id' => $this->courseId]);
        $db->insert('classroom_member', ['classroomId' => $classroomId, 'userId' => $this->studentId, 'role' => '|student|']);

        return $classroomId;
    }

    private function existingResult($seconds, $status = 'start', $finished = 0)
    {
        $this->getBiz()['db']->insert('course_task_result', [
            'courseTaskId' => $this->taskId, 'courseId' => $this->courseId, 'activityId' => $this->activityId,
            'userId' => $this->studentId, 'time' => $seconds, 'status' => $status, 'finishedTime' => $finished,
        ]);
    }

    private function visitor($seconds, $cloudUserId = null)
    {
        $detail = [
            'userId' => $cloudUserId ?? $this->studentId, 'nickname' => 'liveStudent',
            'firstJoin' => 1010, 'lastLeave' => 19000, 'learnTime' => $seconds,
        ];
        $this->getBiz()['db']->insert('live_statistics', [
            'liveId' => $this->roomId, 'type' => 'visitor', 'createdTime' => 1, 'data' => json_encode(['detail' => [$detail]]),
        ]);
    }

    private function memberStat($seconds)
    {
        $this->getBiz()['db']->insert('live_statistics_member_data', [
            'liveId' => $this->roomId, 'userId' => $this->studentId, 'watchDuration' => $seconds, 'firstEnterTime' => 1010,
        ]);
    }
}
