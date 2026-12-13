<?php

namespace Tests\Unit\Course\Dao;

use Biz\BaseTestCase;

class StudentLearningDataDaoTest extends BaseTestCase
{
    public function testSearchMergesCurrentAndHistoricalStudentsBeforePagination()
    {
        $this->createUsers([101, 102, 103, 104, 105, 106]);

        $members = $this->createDao('Course:CourseMemberDao');
        foreach ([[1, 7, 1], [3, 7, 0], [5, 8, 0]] as [$userId, $courseId, $locked]) {
            $members->create([
                'userId' => 100 + $userId,
                'courseId' => $courseId,
                'courseSetId' => 2,
                'role' => 'student',
                'locked' => $locked,
            ]);
        }

        $records = $this->createDao('MemberOperation:MemberOperationRecordDao');
        foreach ([[2, 101, 7, 'join', 90], [2, 101, 7, 'exit', 100], [3, 102, 7, 'exit', 101],
            [4, 103, 7, 'join', 80], [4, 103, 7, 'exit', 100], [4, 104, 7, 'join', 110],
            [4, 103, 7, 'exit', 100], [5, 105, 8, 'exit', 100]] as [$userId, $memberId, $courseId, $operation, $time]) {
            $records->create([
                'user_id' => 100 + $userId,
                'member_id' => $memberId,
                'member_type' => 'student',
                'target_type' => 'course',
                'target_id' => $courseId,
                'operate_type' => $operation,
                'operate_time' => $time,
            ]);
        }

        $dao = $this->createDao('Course:StudentLearningDataDao');
        $sort = ['userId' => 'ASC'];
        $this->assertSame(4, $dao->countStudents(7, []));
        $this->assertEquals([101, 102], array_column($dao->searchStudents(7, [], $sort, 0, 2), 'userId'));
        $this->assertEquals([103, 104], array_column($dao->searchStudents(7, [], $sort, 2, 2), 'userId'));
        $this->assertEquals([101, 103], array_column($dao->searchStudents(7, ['memberStatus' => 'active'], $sort, 0, 10), 'userId'));
        $exited = $dao->searchStudents(7, ['memberStatus' => 'exited'], $sort, 0, 10);
        $this->assertEquals([102, 104], array_column($exited, 'userId'));
        $this->assertEquals(100, $exited[0]['exitedAt']);
        $this->assertEquals(104, $exited[1]['historyMemberId']);
        $this->assertNull($exited[1]['exitedAt']);
        $this->assertNull($exited[1]['currentMemberId']);
        $this->assertSame(0, $dao->countStudents(7, ['userIds' => []]));
        $this->assertSame(1, $dao->countStudents(7, ['userIds' => [102, 105]]));
        $this->createDao('Task:TaskDao')->create([
            'id' => 20, 'courseId' => 7, 'title' => 'task', 'type' => 'video', 'createdUserId' => 1,
        ]);
        $results = $this->createDao('Task:TaskResultDao');
        foreach ([101 => 'finish', 102 => 'finish', 103 => 'finish', 104 => 'start', 105 => 'finish', 106 => 'finish'] as $userId => $status) {
            $results->create(['userId' => $userId, 'courseId' => 7, 'courseTaskId' => 20, 'status' => $status]);
        }
        $this->assertSame(6, $dao->countTaskResults(7, 20, []));
        $this->assertSame(2, $dao->countTaskResults(7, 20, ['userIds' => [101, 102]]));
        $this->assertSame(0, $dao->countTaskResults(7, 20, ['userIds' => []]));
        $this->assertSame(0, $dao->countTaskResults(7, 20, ['userIds' => [105, 106]]));
        $this->assertSame(2, $dao->countTaskResults(7, 20, ['memberStatus' => 'exited']));
        $this->assertSame(2, $dao->countTaskResults(7, 20, ['memberStatus' => 'active']));
        $taskRows = $dao->searchTaskResults(7, 20, [], 0, 10);
        $this->assertSame([101 => 'active', 102 => 'exited', 103 => 'active', 104 => 'exited', 105 => null, 106 => null],
            array_column($taskRows, 'memberStatus', 'userId'));
        $exitedTaskRows = $dao->searchTaskResults(7, 20, ['memberStatus' => 'exited'], 1, 1);
        $this->assertEquals([104], array_column($exitedTaskRows, 'userId'));
        $sortByProgress = ['learnedCompulsoryTaskNum' => 'DESC'];
        $progressPage = $dao->searchStudents(7, ['memberStatus' => 'exited'], $sortByProgress, 0, 1);
        $this->assertEquals(102, $progressPage[0]['userId']);
        $this->assertEquals(1, $progressPage[0]['learnedCompulsoryTaskNum']);
        $this->assertSame(1, $dao->countStudents(7, ['memberStatus' => 'exited', 'learnedCompulsoryTaskNumLT' => 1]));

        $this->createDao('Course:CourseDao')->create([
            'id' => 7, 'courseSetId' => 2, 'title' => '课程', 'summary' => '', 'status' => 'published', 'compulsoryTaskNum' => 1,
        ]);
        $controller = new \AppBundle\Controller\TaskLearnDataController();
        $controller->setContainer(self::getContainer());
        $response = $controller->studentDataDetailModalAction(\Symfony\Component\HttpFoundation\Request::create('/'), 7, 102);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertContains('student-102', $response->getContent());
        $this->assertContains('100%', $response->getContent());
        $this->assertContains('class="cd-tag cd-tag-red"', $response->getContent());

    }

    public function testCoursePageHydratesTheSelectedMembershipAndKeepsFilterValues()
    {
        $this->createUsers([101, 102, 103]);
        $records = $this->createDao('MemberOperation:MemberOperationRecordDao');
        $courseRecord = ['target_type' => 'course', 'target_id' => 7, 'member_type' => 'student'];
        foreach ([[101, 11, 80, 'free_join'], [101, 12, 100, 'buy_join'], [102, 13, 100, 'buy_join']] as [$userId, $memberId, $time, $channel]) {
            $records->create($courseRecord + [
                'user_id' => $userId, 'member_id' => $memberId, 'operate_type' => 'join', 'operate_time' => $time, 'reason_type' => $channel,
            ]);
        }
        foreach ([[101, 11, 90, ['remark' => '旧报名']], [101, 12, 200, ['remark' => '最新报名', 'deadline' => 0, 'startLearnTime' => 105]],
            [102, 13, 210, []], [103, 14, 220, []]] as [$userId, $memberId, $time, $snapshot]) {
            $records->create($courseRecord + [
                'user_id' => $userId, 'member_id' => $memberId, 'operate_type' => 'exit', 'operate_time' => $time, 'data' => ['member' => $snapshot],
            ]);
        }

        $dao = $this->createDao('Course:StudentLearningDataDao');
        $filters = ['memberStatus' => 'exited', 'startTimeGreaterThan' => 100, 'startTimeLessThan' => 101, 'joinedChannel' => 'buy_join'];
        $order = ['createdTime' => 'DESC'];
        $this->assertSame(2, $dao->countStudents(7, $filters));
        $this->assertEquals([101, 102], $dao->findStudentUserIds(7, $filters));
        $this->assertEquals([101], array_column($dao->searchStudents(7, $filters, $order, 0, 1), 'userId'));
        $this->assertEquals([102], array_column($dao->searchStudents(7, $filters, $order, 1, 1), 'userId'));

        $student = $dao->searchStudents(7, ['userId' => 101], [], 0, 1)[0];
        $this->assertEquals(12, $student['historyMemberId']);
        $this->assertEquals(100, $student['createdTime']);
        $this->assertEquals(200, $student['exitedAt']);
        $this->assertSame('buy_join', $student['joinedChannel']);
        $this->assertSame('最新报名', $student['remark']);
        $this->assertSame(105, $student['startLearnTime']);
        $this->assertSame(1, $dao->countStudents(7, $filters + ['deadlineAfter' => 200]));
        $this->assertNull($dao->searchStudents(7, $filters, $order, 1, 1)[0]['deadline']);
    }

    public function testCourseOverviewUsesTheSameRosterForStatisticsAndTaskResults()
    {
        $this->createUsers([101, 102, 103, 104]);
        $joinedAt = strtotime('2017-07-02 12:00:00');
        $this->createDao('Course:CourseDao')->create([
            'id' => 7, 'courseSetId' => 2, 'title' => '课程', 'summary' => '', 'status' => 'published', 'compulsoryTaskNum' => 1,
        ]);
        $members = $this->createDao('Course:CourseMemberDao');
        $member = ['courseId' => 7, 'courseSetId' => 2, 'role' => 'student'];
        $current = $members->create($member + ['userId' => 101]);
        $completed = $members->create($member + ['userId' => 103, 'learnedCompulsoryTaskNum' => 1, 'lastLearnTime' => strtotime('2017-07-03 12:00:00')]);
        $members->update($current['id'], ['createdTime' => $joinedAt]);
        $members->update($completed['id'], ['createdTime' => $joinedAt]);
        $this->createDao('MemberOperation:MemberOperationRecordDao')->create([
            'user_id' => 102, 'member_id' => 20, 'target_type' => 'course', 'target_id' => 7, 'member_type' => 'student',
            'operate_type' => 'exit', 'operate_time' => strtotime('2017-07-05 12:00:00'),
            'data' => ['member' => ['createdTime' => $joinedAt, 'lastLearnTime' => strtotime('2017-07-04 12:00:00')]],
        ]);

        $task = $this->createDao('Task:TaskDao')->create([
            'id' => 20, 'courseId' => 7, 'title' => 'task', 'type' => 'video', 'status' => 'published', 'createdUserId' => 1,
        ]);
        $results = $this->createDao('Task:TaskResultDao');
        foreach ([101 => 'start', 102 => 'finish', 103 => 'finish', 104 => 'finish'] as $userId => $status) {
            $results->create(['userId' => $userId, 'courseId' => 7, 'courseTaskId' => 20, 'status' => $status]);
        }

        $report = $this->createService('Course:ReportService');
        $studentData = $this->createService('Course:StudentLearningDataService');
        $controller = new \AppBundle\Controller\Activity\BaseActivityController();
        $controller->setContainer(self::getContainer());
        foreach (['active' => [2, 1], 'all' => [3, 2]] as $status => list($studentCount, $finishedCount)) {
            $summary = $report->summary(7, $status);
            $this->assertSame($studentCount, $summary['studentNum']);
            $this->assertSame($finishedCount, $summary['finishedNum']);
            $joiningTrend = $report->getStudentTrend(7, ['startDate' => '2017-07-02', 'endDate' => '2017-07-02'], $status);
            $this->assertEquals($studentCount, $joiningTrend[0]['studentIncrease']);
            $completionTrend = $report->getCompletionRateTrend(7, '2017-07-04', '2017-07-04', $status);
            $this->assertSame($finishedCount, $completionTrend[0]['finishedNum']);
            $this->assertSame(round(100 * $finishedCount / $studentCount, 3), $completionTrend[0]['finishedRate']);
            $taskReport = $report->getCourseTaskLearnData([$task], 7, $status)[0];
            $this->assertSame($studentCount, $taskReport['studentNum']);
            $this->assertSame($finishedCount, $taskReport['finishedNum']);
            $this->assertSame(0, $taskReport['notStartedNum']);
            $this->assertSame($studentCount, $studentData->countTaskResults($task, $status, true));
            $request = \Symfony\Component\HttpFoundation\Request::create('/?memberStatus='.$status);
            $modal = $controller->learnDataDetailAction($request, $task)->getContent();
            $this->assertContains('name="memberStatus" value="'.$status.'"', $modal);
            $this->assertNotContains('class="btn-group"', $modal);
            $this->assertSame('all' === $status, false !== strpos($modal, 'class="cd-tag cd-tag-red"'));
        }
    }

    public function testClassroomRequiresStudentRoleAndKeepsAnExitAfterRoleRemoval()
    {
        $this->createUsers([101, 102, 103]);
        $members = $this->createDao('Classroom:ClassroomMemberDao');
        $members->create(['classroomId' => 7, 'userId' => 101, 'role' => ['student']]);
        $members->create(['classroomId' => 7, 'userId' => 101, 'role' => ['student']]);
        $members->create(['classroomId' => 7, 'userId' => 102, 'role' => ['teacher']]);
        $records = $this->createDao('MemberOperation:MemberOperationRecordDao');
        foreach ([[102, 'join', ['teacher', 'student']], [102, 'exit', ['teacher']], [103, 'join', ['auditor']]] as [$userId, $type, $roles]) {
            $records->create([
                'user_id' => $userId,
                'member_id' => $userId,
                'target_type' => 'classroom',
                'target_id' => 7,
                'operate_type' => $type,
                'operate_time' => 'exit' === $type ? 110 : 100,
                'data' => ['member' => ['role' => $roles, 'createdTime' => 99]],
            ]);
        }

        $dao = $this->createDao('Classroom:StudentLearningDataDao');
        $this->assertSame(2, $dao->countStudents(7, []));
        $this->assertSame(0, $dao->countStudents(7, ['userId' => -1]));
        $this->assertSame(1, $dao->countStudents(7, ['memberStatus' => 'exited']));
        $student = $dao->searchStudents(7, ['memberStatus' => 'exited'], [], 0, 1)[0];
        $this->assertEquals(102, $student['userId']);
        $this->assertEquals(110, $student['exitedAt']);

        $withoutJson = new class($this->getBiz()) extends \Biz\Classroom\Dao\Impl\StudentLearningDataDaoImpl {
            protected function supportsJsonFunctions()
            {
                return false;
            }
        };
        $legacy = $withoutJson->searchStudents(7, ['memberStatus' => 'exited'], [], 0, 1)[0];
        $this->assertEquals($student['userId'], $legacy['userId']);
        $this->assertEquals(110, $legacy['exitedAt']);
        $this->assertEquals(99, $legacy['createdTime']);

        $this->createDao('Classroom:ClassroomDao')->create(['id' => 7, 'title' => '班级', 'about' => '']);
        $this->createDao('Course:CourseDao')->create([
            'id' => 8, 'courseSetId' => 3, 'title' => '历史班内课程', 'summary' => '', 'status' => 'published', 'compulsoryTaskNum' => 1,
        ]);
        $records->create([
            'user_id' => 102, 'member_id' => 301, 'target_id' => 8, 'target_type' => 'course',
            'member_type' => 'student', 'operate_type' => 'exit', 'operate_time' => 109,
            'data' => ['member' => ['classroomId' => 7, 'learnedCompulsoryTaskNum' => 1, 'isLearned' => 1]],
        ]);
        $controller = new \AppBundle\Controller\Classroom\ClassroomManageController();
        $controller->setContainer(self::getContainer());
        $response = $controller->studentDetailModalAction(\Symfony\Component\HttpFoundation\Request::create('/'), 7, 102);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertContains('student-102', $response->getContent());
        $this->assertContains('历史班内课程', $response->getContent());
    }

    public function testClassroomOverviewCourseListModalAndExportUseClassroomMembership()
    {
        $this->createUsers([101, 102, 103]);
        $day = '2017-07-02';
        $joinedAt = strtotime($day.' 12:00:00');
        $this->createDao('Classroom:ClassroomDao')->create(['id' => 7, 'title' => '班级', 'about' => '']);
        $this->createDao('Course:CourseDao')->create([
            'id' => 8, 'courseSetId' => 3, 'title' => '班内课程', 'summary' => '', 'status' => 'published', 'compulsoryTaskNum' => 1,
        ]);
        $this->createDao('Classroom:ClassroomCourseDao')->create(['classroomId' => 7, 'courseId' => 8, 'parentCourseId' => 1]);
        $members = $this->createDao('Classroom:ClassroomMemberDao');
        $active = $members->create(['classroomId' => 7, 'userId' => 101, 'role' => ['student']]);
        $members->update($active['id'], ['createdTime' => $joinedAt]);
        $members->create(['classroomId' => 7, 'userId' => 103, 'role' => ['auditor']]);
        $records = $this->createDao('MemberOperation:MemberOperationRecordDao');
        $records->create([
            'user_id' => 102, 'member_id' => 30, 'target_id' => 7, 'target_type' => 'classroom',
            'operate_type' => 'exit', 'operate_time' => $joinedAt + 60,
            'data' => ['member' => ['role' => ['student'], 'createdTime' => $joinedAt, 'isFinished' => 1]],
        ]);
        $records->create([
            'user_id' => 101, 'member_id' => 31, 'target_id' => 8, 'target_type' => 'course', 'member_type' => 'student',
            'operate_type' => 'exit', 'operate_time' => $joinedAt + 60,
            'data' => ['member' => ['classroomId' => 7, 'isLearned' => 0, 'lastLearnTime' => $joinedAt]],
        ]);
        $courseMembers = $this->createDao('Course:CourseMemberDao');
        $courseMember = ['courseId' => 8, 'courseSetId' => 3, 'classroomId' => 7, 'role' => 'student', 'isLearned' => 1, 'learnedCompulsoryTaskNum' => 1];
        foreach ([102, 103] as $userId) {
            $courseMembers->create($courseMember + ['userId' => $userId]);
        }
        foreach ([101 => 120, 102 => 60, 103 => 500] as $userId => $time) {
            $this->getBiz()['db']->insert('course_plan_learn_daily', [
                'userId' => $userId, 'courseId' => 8, 'courseSetId' => 3, 'dayTime' => strtotime($day),
                'sumTime' => $time, 'pureTime' => $time, 'createdTime' => $joinedAt, 'updatedTime' => $joinedAt,
            ]);
        }

        $report = $this->createService('Classroom:ReportService');
        $controller = new \AppBundle\Controller\Classroom\ClassroomManageController();
        $controller->setContainer(self::getContainer());
        foreach (['active' => [1, 0, 120, 120], 'all' => [2, 1, 180, 90]] as $status => list($count, $finished, $time, $average)) {
            $scope = ['memberStatus' => $status];
            $overview = $report->getStatisticsOverview(7, $status);
            $this->assertEquals([$count, $finished, $time, $average, 1], [
                $overview['studentCount'], $overview['finishedStudentNum'], $overview['sumLearnedTime'], $overview['averageLearnedTime'], $overview['auditorCount'],
            ]);
            $trend = $report->getStudentTrend(7, new \Biz\Classroom\DateTimeRange($day, $day), $status);
            $this->assertEquals($count, $trend[0]['studentIncrease']);
            $course = $report->getCourseDetailList(7, $scope, 0, 20)[0];
            $this->assertSame([$count, $finished, 1], [$course['studentNum'], $course['finishedNum'], $course['learnNum']]);
            $this->assertSame($finished, $report->getCourseLearnDetailCount(7, 8, $scope + ['filter' => 'learned']));

            $request = \Symfony\Component\HttpFoundation\Request::create('/?memberStatus='.$status);
            $chart = $controller->courseDetailListAction($request, 7)->getContent();
            $this->assertContains('已学完 : '.$finished, $chart);
            $modal = $controller->courseDetailModalAction($request, 7, 8)->getContent();
            $this->assertContains('name="memberStatus" value="'.$status.'"', $modal);
            $this->assertNotContains('class="btn-group"', $modal);
            $this->assertSame('all' === $status, false !== strpos($modal, 'class="cd-tag cd-tag-red"'));

            $exporter = new \AppBundle\Component\Export\Classroom\ClassroomStatisticsCourseLearnDetailExporter(
                self::getContainer(), $scope + ['classroomId' => 7, 'courseId' => 8]
            );
            $expectedStatuses = 'all' === $status ? ['在读', '已退出'] : ['在读'];
            $this->assertSame($count, $exporter->getCount());
            $this->assertSame($expectedStatuses, array_column($exporter->getContent(0, 20), 4));
            $studentsExporter = new \AppBundle\Component\Export\Classroom\ClassroomStatisticsStudentsLearnExporter(
                self::getContainer(), $scope + ['classroomId' => 7, 'orderBy' => 'joinTimeAsc']
            );
            $this->assertSame($expectedStatuses, array_column($studentsExporter->getContent(0, 20), 5));
            $coursesExporter = new \AppBundle\Component\Export\Classroom\ClassroomStatisticsCoursesLearnExporter(
                self::getContainer(), $scope + ['classroomId' => 7]
            );
            $this->assertSame([$finished], array_column($coursesExporter->getContent(0, 20), 2));
        }
    }

    public function testExerciseUsesScopedAttemptAsHistoricalEvidence()
    {
        $this->createUsers([101, 102, 103]);
        $exercise = $this->createDao('ItemBankExercise:ExerciseDao')->create(['title' => '练习', 'questionBankId' => 1]);
        $other = $this->createDao('ItemBankExercise:ExerciseDao')->create(['title' => '另一项练习', 'questionBankId' => 1]);
        $modules = $this->createDao('ItemBankExercise:ExerciseModuleDao');
        $records = $this->createDao('ItemBankExercise:ChapterExerciseRecordDao');
        foreach ([[$exercise, 102], [$other, 103]] as [$target, $userId]) {
            $module = $modules->create(['exerciseId' => $target['id'], 'type' => 'chapter']);
            $records->create(['exerciseId' => $target['id'], 'moduleId' => $module['id'], 'userId' => $userId]);
        }
        $this->createDao('ItemBankExercise:ExerciseMemberDao')->create([
            'exerciseId' => $exercise['id'],
            'userId' => 101,
            'questionBankId' => 1,
            'role' => 'student',
            'remark' => '',
        ]);

        $dao = $this->createDao('ItemBankExercise:StudentLearningDataDao');
        $this->assertSame(2, $dao->countStudents($exercise['id'], []));
        $students = $dao->searchStudents($exercise['id'], ['memberStatus' => 'exited'], [], 0, 20);
        $this->assertEquals([102], array_column($students, 'userId'));
        $this->assertNull($students[0]['exitedAt']);
        $this->assertNull($students[0]['historyMemberId']);

        $controller = new \AppBundle\Controller\ItemBankExercise\StudentManageController();
        $controller->setContainer(self::getContainer());
        $response = $controller->learningDataAction(\Symfony\Component\HttpFoundation\Request::create('/'), $exercise['id'], 102);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertContains('student-102', $response->getContent());
        $this->assertContains('class="cd-tag cd-tag-red"', $response->getContent());
        $this->assertContains('章节练习', $response->getContent());
        $this->assertContains('试卷练习', $response->getContent());
    }

    public function testTeachingAssistantCannotRequestAnUnassignedHistoricalStudent()
    {
        $this->createUsers([101, 102]);
        $this->createDao('Course:CourseMemberDao')->create([
            'userId' => 101,
            'courseId' => 7,
            'courseSetId' => 2,
            'role' => 'student',
        ]);
        $this->createDao('MemberOperation:MemberOperationRecordDao')->create([
            'user_id' => 102,
            'member_id' => 100,
            'target_id' => 7,
            'target_type' => 'course',
            'member_type' => 'student',
            'operate_type' => 'exit',
            'operate_time' => 200,
        ]);
        $this->getCurrentUser()->fromArray(['id' => 50, 'roles' => ['ROLE_USER', 'ROLE_TEACHER']])->setPermissions([]);
        $this->mockBiz('Course:CourseService', [['functionName' => 'tryManageCourse', 'returnValue' => ['id' => 7]]]);
        $this->mockBiz('Course:MemberService', [['functionName' => 'isCourseAssistant', 'returnValue' => true]]);
        $this->mockBiz('Assistant:AssistantStudentService', [
            ['functionName' => 'findRelationsByAssistantIdAndCourseId', 'returnValue' => [['studentId' => 101]]],
        ]);

        $service = $this->createService('Course:StudentLearningDataService');
        $this->assertSame(1, $service->countStudents(7, []));
        $this->assertEquals([101], $service->getRecordStudentIds(7, 'all'));
        $this->expectException(\Biz\Course\MemberException::class);
        $service->getStudent(7, 102);
    }

    private function createUsers(array $userIds)
    {
        foreach ($userIds as $userId) {
            $this->createDao('User:UserDao')->create([
                'id' => $userId,
                'nickname' => 'student-'.$userId,
                'email' => $userId.'@example.invalid',
                'uuid' => 'learner-'.$userId,
                'type' => 'default',
                'password' => '',
                'salt' => '',
                'roles' => ['ROLE_USER'],
            ]);
        }
    }
}
