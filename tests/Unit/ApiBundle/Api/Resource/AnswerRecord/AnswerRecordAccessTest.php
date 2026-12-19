<?php

namespace Tests\Unit\ApiBundle\Api\Resource\AnswerRecord;

use AgentBundle\Biz\AgentConfig\Service\AgentConfigService;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AnswerRecord\AnswerRecordComment;
use ApiBundle\Api\Resource\AnswerRecord\AnswerRecordFillAnswer;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\Classroom\Service\ClassroomService;
use Biz\Common\CommonException;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MemberService;
use Biz\System\Service\LogService;
use Biz\System\Service\SettingService;
use Biz\Testpaper\TestpaperException;
use Biz\User\Service\UserService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRandomSeqService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Service\QuestionFavoriteService;
use Symfony\Component\DependencyInjection\Container;
use Topxia\Service\Common\ServiceKernel;

class AnswerRecordAccessTest extends AnswerRecordApiTestCase
{
    private $exam;

    protected function setUp()
    {
        parent::setUp();
        $this->exam = $this->mockService('Activity:TestpaperActivityService', TestpaperActivityService::class);
    }

    public function testAnonymousReadRequiresLogin()
    {
        $this->biz['user']->id = 0;
        $this->records->expects($this->never())->method('get');
        $this->getResponse('/api/answer_records/12', 401);
    }

    public function testOtherStudentCannotReadAnUnsubmittedRecord()
    {
        $this->biz['user']->id = 9;
        $this->record['status'] = 'doing';
        $this->record['answer_report_id'] = 0;
        $this->records->method('get')->willReturn($this->record);
        $this->reports->expects($this->never())->method('get');
        $error = $this->getResponse('/api/answer_records/12', 403);
        $this->assertEquals(TestpaperException::FORBIDDEN_ACCESS_TESTPAPER, $error['code']);
    }

    public function testOwnerWithNoReportReceivesEmptyObject()
    {
        $this->record['answer_report_id'] = 0;
        $this->records->method('get')->willReturn($this->record);
        $this->assertEquals(new \stdClass(), $this->getResponse('/api/answer_record/12'));
    }

    public function testDeniedBeforeFetchingReportForAnotherStudent()
    {
        $this->biz['user']->id = 9;
        $this->mockCourse('student');
        $this->records->method('get')->willReturn($this->record);
        $this->reports->expects($this->never())->method('get');
        $this->reports->expects($this->never())->method('search');
        $this->getResponse('/api/answer_records/12', 403);
        $this->getResponse('/api/answer_record/12/submit_list', 403);
    }

    public function testSubmitListRespectsSceneAndUser()
    {
        $this->records->method('get')->willReturn($this->record);
        $this->reports->expects($this->once())->method('search')->with([
            'user_id' => 7, 'assessment_id' => 15, 'answer_scene_id' => 42, 'exclude_id' => 8,
        ], ['id' => 'ASC'], 0, PHP_INT_MAX)->willReturn([]);
        $this->assertSame([], $this->getResponse('/api/answer_record/12/submit_list'));
    }

    public function testHiddenAnswersAreUnavailableInQuestionText()
    {
        $this->records->method('get')->willReturn($this->record);
        $this->mockPublication('hide');
        $this->getResponse('/api/answer_record/12/question_text/23', 403);
    }

    public function testRateLimitBeforeLookup()
    {
        $this->limiter->expects($this->once())->method('check')->with(7)->willReturn(0);
        $this->records->expects($this->never())->method('get');
        $error = $this->getResponse('/api/answer_record/12', 403);
        $this->assertEquals(CommonException::FORBIDDEN_FREQUENT_OPERATION, $error['code']);
    }

    /**
     * @dataProvider reviewerCases
     */
    public function testReviewerScope($status, $type, $role, $expected)
    {
        $this->biz['user']->id = 9;
        $this->biz['user']->roles = ['ROLE_USER', 'ROLE_TEACHER'];
        $this->record['status'] = $status;
        $this->mockCourse($role, $type);
        $access = $this->biz->service('Testpaper:AnswerRecordAccessService');
        $this->assertSame($expected, $access->canViewRecord($this->record));
        $this->assertSame($expected, $access->canViewAnswers($this->record));
    }

    public function reviewerCases()
    {
        return [
            ['doing', 'testpaper', 'teacher', false],
            ['paused', 'testpaper', 'teacher', false],
            ['reviewing', 'testpaper', 'assistant', true],
            ['finished', 'homework', 'teacher', true],
            ['finished', 'exercise', 'assistant', false],
            ['finished', 'exercise', 'teacher', true],
            ['finished', 'testpaper', null, false],
            ['finished', 'testpaper', 'student', false],
        ];
    }

    /**
     * @dataProvider creatorCases
     */
    public function testReviewerIsScopedToTheActualPlanAndTeacherIdentity($type, $status, $creator, $setCreator, $isTeacher, $member, $parentId, $expected)
    {
        $this->biz['user']->id = 9;
        $this->biz['user']->setPermissions($isTeacher ? ['web' => true] : []);
        $this->record['status'] = $status;
        $this->activity->method('getActivityByAnswerSceneId')->with(42)->willReturn(['mediaType' => $type, 'fromCourseId' => 32]);
        $this->mockService('Course:CourseService', CourseService::class)->method('getCourse')->with(32)->willReturn([
            'id' => 32, 'creator' => $creator, 'courseSetId' => 18, 'parentId' => $parentId,
        ]);
        $this->mockService('Course:CourseSetService', CourseSetService::class)->method('getCourseSet')->with(18)->willReturn(['id' => 18, 'creator' => $setCreator]);
        $this->mockService('Course:MemberService', MemberService::class)->method('getCourseMember')->with(32, 9)->willReturn($member);
        $this->mockService('Classroom:ClassroomService', ClassroomService::class)->method('getClassroomByCourseId')->willReturn([]);
        $access = $this->biz->service('Testpaper:AnswerRecordAccessService');
        $this->assertSame($expected, $access->canViewRecord($this->record));
        $this->assertSame($expected, $access->canViewAnswers($this->record));

        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->reports->method('search')->willReturn([]);
        $this->getResponse('/api/answer_record/12/submit_list', $expected ? 200 : 403);
    }

    public function creatorCases()
    {
        return [
            ['testpaper', 'reviewing', 9, 10, true, [], 0, true],
            ['homework', 'finished', 10, 9, true, [], 0, true],
            ['homework', 'reviewing', 9, 10, true, [], 0, true],
            ['testpaper', 'finished', 10, 9, true, [], 0, true],
            ['testpaper', 'doing', 9, 9, true, [], 0, false],
            ['homework', 'paused', 9, 9, true, [], 0, false],
            ['exercise', 'finished', 9, 9, true, [], 0, false],
            ['homework', 'reviewing', 9, 9, false, [], 0, false],
            ['testpaper', 'finished', 8, 8, true, [], 0, false],
            ['homework', 'reviewing', 9, 9, true, ['role' => 'teacher', 'locked' => 1], 0, false],
            ['homework', 'reviewing', 9, 9, true, ['role' => 'student'], 0, false],
            ['testpaper', 'finished', 9, 9, true, [], 1, false],
        ];
    }

    public function testClassroomAndCourseAdminScope()
    {
        $this->biz['user']->id = 9;
        $this->mockCourse('student', 'testpaper', 11);
        $classroom = $this->mockService('Classroom:ClassroomService', ClassroomService::class);
        $classroom->method('getClassroomByCourseId')->with(32)->willReturn(['id' => 31]);
        $classroom->method('getClassroomMember')->with(31, 9)->willReturn(['role' => ['headTeacher']]);
        $access = $this->biz->service('Testpaper:AnswerRecordAccessService');
        $this->assertTrue($access->canViewRecord($this->record));
        $this->biz['user']->setPermissions(['admin_v2' => true, 'admin_v2_course_content_manage' => true]);
        $this->assertTrue($access->canViewRecord($this->record));
    }

    public function testOwnerOutsideCourseAndMissingReviewerContext()
    {
        $this->activity->method('getActivityByAnswerSceneId')->willReturn([]);
        $access = $this->biz->service('Testpaper:AnswerRecordAccessService');
        $this->assertTrue($access->canViewAnswers($this->record));
        $this->biz['user']->id = 9;
        $this->assertFalse($access->canViewRecord($this->record));
    }

    /**
     * @dataProvider publicationCases
     */
    public function testPublicationRules($mode, $unreviewed, $passingOnly, $score, $expected)
    {
        $this->mockPublication($mode, $passingOnly);
        $this->records->method('count')->with(['answer_scene_id' => 42, 'statusNeq' => 'finished'])->willReturn($unreviewed);
        $this->mockService('ItemBank:Answer:AnswerSceneService', AnswerSceneService::class)->method('get')->with(42)->willReturn(['pass_score' => 60]);
        $this->reports->method('getSimple')->with(8)->willReturn(['answer_record_id' => 12, 'score' => $score]);
        $this->assertSame($expected, $this->biz->service('Testpaper:AnswerRecordAccessService')->canViewAnswers($this->record));
    }

    public function publicationCases()
    {
        return [
            ['reviewed', 1, 0, 90, false],
            ['reviewed', 0, 0, 90, true],
            ['submitted', 0, 1, 59, false],
            ['submitted', 0, 1, 60, true],
            ['submitted', 1, 0, 40, true],
            ['hide', 0, 0, 90, false],
        ];
    }

    public function examPublicationCases()
    {
        return [
            ['reviewed', 1, 0, 'finished', false],
            ['reviewed', 0, 0, 'finished', true],
            ['reviewed', 0, 0, 'reviewing', false],
            ['hide', 0, 0, 'finished', false],
            ['submitted', 0, 1, 'finished', true],
            ['submitted', 0, 0, 'finished', false],
        ];
    }

    /**
     * @dataProvider examPublicationCases
     */
    public function testMobileExamRespectsWholeSceneAndKeepsScore($mode, $unreviewed, $attempts, $status, $visible)
    {
        $this->mockPublication($mode, 1);
        $this->record['status'] = $status;
        $this->record += [
            'limited_time' => 0, 'exam_mode' => 0, 'begin_time' => 1, 'end_time' => 2,
            'updated_time' => 2, 'admission_ticket' => '', 'used_time' => 1, 'exercise_mode' => 0,
        ];
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->records->method('count')->with(['answer_scene_id' => 42, 'statusNeq' => 'finished'])->willReturn($unreviewed);
        $this->reports->method('getSimple')->with(8)->willReturn(['answer_record_id' => 12, 'score' => 55]);
        $this->mockService('ItemBank:Answer:AnswerSceneService', AnswerSceneService::class)->method('get')->with(42)->willReturn(['id' => 42, 'do_times' => $attempts, 'pass_score' => 60]);
        $this->mockService('ItemBank:Answer:AnswerQuestionReportService', AnswerQuestionReportService::class)->method('findByAnswerRecordId')->willReturn([]);
        $shuffle = $this->mockService('ItemBank:Answer:AnswerRandomSeqService', AnswerRandomSeqService::class);
        $shuffle->method('shuffleItemsAndOptionsIfNecessary')->willReturnArgument(0);
        $shuffle->method('shuffleQuestionReportsAndConvertOptionsIfNecessary')->willReturnArgument(0);
        $this->mockService('ItemBank:Item:QuestionFavoriteService', QuestionFavoriteService::class)->method('search')->willReturn([]);
        $this->activity->method('getActivityByAnswerSceneId')->with(42)->willReturn(['fromCourseId' => 32]);
        $this->mockService('AgentBundle:AgentConfig:AgentConfigService', AgentConfigService::class)->method('getAgentConfigByCourseId')->willReturn(['isActive' => true]);

        $question = ['id' => 23, 'answer_mode' => 'rich_text', 'stem' => 'prompt', 'score' => 100, 'analysis' => 'solution', 'answer' => ['solution'], 'attachments' => []];
        $item = ['id' => 19, 'type' => 'essay', 'difficulty' => 'normal', 'category_id' => 1, 'isDelete' => 0, 'score' => 100, 'questions' => [$question]];
        $this->mockService('ItemBank:Assessment:AssessmentService', AssessmentService::class)->method('showAssessment')->with(15)->willReturn([
            'id' => 15, 'name' => 'exam', 'description' => '', 'bank_id' => 1, 'total_score' => 100, 'item_count' => 1,
            'created_user_id' => 9, 'updated_user_id' => 9, 'created_time' => 1, 'updated_time' => 1, 'sections' => [['id' => 2, 'items' => [$item]]],
        ]);

        $kernel = ServiceKernel::instance();
        $previous = $kernel->getBiz();
        $kernel->setBiz($this->biz);
        try {
            $result = $this->getResponse('/api/testpaper_results/12');
        } finally {
            $kernel->setBiz($previous);
        }
        $this->assertSame(55, $result['testpaperResult']['score']);
        $this->assertSame($visible, $result['resultShow']);
        $this->assertSame($visible, false !== strpos(json_encode($result['items']), 'solution'));
    }

    /**
     * @dataProvider mismatchedReports
     */
    public function testMismatchedReportIsNotReturned($report)
    {
        $this->records->method('get')->willReturn($this->record);
        $this->reports->method('get')->willReturn($report);
        $this->getResponse('/api/answer_record/12', 403);
    }

    public function testReferencedReportIsMissing()
    {
        $this->records->method('get')->willReturn($this->record);
        $this->reports->method('get')->with(8)->willReturn(null);
        $this->getResponse('/api/answer_record/12', 403);
    }

    public function reportCases()
    {
        return [
            ['hide', false],
            ['submitted', true],
        ];
    }

    /**
     * @dataProvider reportCases
     */
    public function testReportPreservesOwnResponsesAndRespectsPublication($mode, $show)
    {
        $this->mockPublication($mode);
        $this->mockCourse('student');
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->records->method('count')->willReturn(1);
        $this->reports->method('get')->with(8)->willReturn([
            'id' => 8, 'answer_record_id' => 12, 'user_id' => 7, 'assessment_id' => 15,
            'answer_scene_id' => 42, 'score' => 80, 'section_reports' => [],
        ]);
        $this->mockService('User:UserService', UserService::class)->method('getUser')->with(7)->willReturn(['nickname' => 'student']);
        $this->mockService('ItemBank:Answer:AnswerSceneService', AnswerSceneService::class)->method('get')->willReturn(['id' => 42, 'do_times' => 0]);
        $this->mockService('ItemBank:Answer:AnswerService', AnswerService::class)->method('getAssessmentResponseByAnswerRecordId')->with(12)->willReturn(['own-response']);
        $this->mockService('ItemBank:Answer:AnswerRandomSeqService', AnswerRandomSeqService::class)->method('shuffleItemsAndOptionsIfNecessary')->willReturnArgument(0);
        $this->mockService('AgentBundle:AgentConfig:AgentConfigService', AgentConfigService::class);
        $item = [
            'material' => 'material', 'analysis' => 'private', 'attachments' => [['module' => 'material'], ['module' => 'analysis']],
            'questions' => [['stem' => 'stem', 'answer' => ['private'], 'analysis' => 'private', 'attachments' => [['module' => 'stem'], ['module' => 'analysis']]]],
        ];
        $this->mockService('ItemBank:Assessment:AssessmentService', AssessmentService::class)->method('showAssessment')->with(15)->willReturn([
            'id' => 15, 'description' => 'example', 'sections' => [['items' => [$item]]],
        ]);

        $result = $this->getResponse('/api/answer_record/12');
        $this->assertSame(80, $result['answer_report']['score']);
        $this->assertSame(['own-response'], $result['assessment_response']);
        $this->assertSame($show, $result['resultShow']);
        $item = $result['assessment']['sections'][0]['items'][0];
        if ($show) {
            $this->assertSame(['private'], $item['questions'][0]['answer']);
            $this->assertSame('private', $item['analysis']);

            return;
        }
        $this->assertNotContains('private', json_encode($result));
        $this->assertSame([['module' => 'material']], $item['attachments']);
        $this->assertSame([['module' => 'stem']], $item['questions'][0]['attachments']);
    }

    public function deniedCorrections()
    {
        return [
            [7, 'student', 'finished', 12],
            [9, 'student', 'finished', 12],
            [9, 'teacher', 'doing', 12],
            [9, 'teacher', 'finished', 13],
            [0, 'teacher', 'finished', 12],
        ];
    }

    /**
     * @dataProvider deniedCorrections
     */
    public function testDeniedCorrectionsDoNotWrite($userId, $role, $status, $reportRecord)
    {
        $this->biz['user']->id = $userId;
        $this->record['status'] = $status;
        $this->mockCourse($role);
        $this->mockCorrectionReport($reportRecord);
        $this->reports->expects($this->never())->method('update');
        $this->mockService('ItemBank:Answer:AnswerService', AnswerService::class)->expects($this->never())->method('reviseFillAnswer');
        foreach ([AnswerRecordComment::class, AnswerRecordFillAnswer::class] as $class) {
            try {
                (new $class(new Container(), $this->biz))->add(new ApiRequest('/', 'POST', [], ['comment' => 'test']), 12);
                $this->fail('Expected access denial.');
            } catch (TestpaperException $e) {
                $this->assertEquals(TestpaperException::FORBIDDEN_ACCESS_TESTPAPER, $e->getCode());
            }
        }
    }

    public function testAssignedTeacherMayCorrectFinishedResult()
    {
        $this->biz['user']->id = 9;
        $this->mockCourse('teacher', 'homework');
        $this->mockCorrectionReport(12);
        $this->mockService('System:LogService', LogService::class);
        $this->mockService('ItemBank:Answer:AnswerQuestionReportService', AnswerQuestionReportService::class)
            ->method('getByAnswerRecordIdAndQuestionId')->with(12, 2)->willReturn(['item_id' => 1, 'assessment_id' => 15]);
        $this->mockService('ItemBank:Item:ItemService', \Codeages\Biz\ItemBank\Item\Service\ItemService::class)
            ->method('getQuestionIncludeDeleted')->with(2)->willReturn(['answer_mode' => 'text', 'answer' => ['one']]);
        $data = ['item_id' => 1, 'question_id' => 2, 'answer' => [1]];
        $fill = new AnswerRecordFillAnswer(new Container(), $this->biz);
        $this->assertFalse($fill->add(new ApiRequest('/', 'POST', [], ['item_id' => 3] + $data), 12));
        $this->assertFalse($fill->add(new ApiRequest('/', 'POST', [], ['answer' => [1, 1]] + $data), 12));
        $this->mockService('ItemBank:Answer:AnswerService', AnswerService::class)->expects($this->once())->method('reviseFillAnswer')->with(12, $data)->willReturn(true);
        $this->reports->expects($this->once())->method('update')->with(8, ['comment' => ''])->willReturn(['id' => 8]);
        $this->assertTrue((new AnswerRecordFillAnswer(new Container(), $this->biz))->add(new ApiRequest('/', 'POST', [], $data), 12));
        $this->assertEquals(['id' => 8], (new AnswerRecordComment(new Container(), $this->biz))->add(new ApiRequest('/', 'POST', [], ['comment' => '']), 12));
    }

    public function testCommentNotifiesOnlyTheRecordOwner()
    {
        $this->biz['user']->id = 9;
        $this->biz['user']->nickname = 'reviewer';
        $this->mockCorrectionReport(12);
        $this->mockService('System:LogService', LogService::class);
        $this->activity->method('getActivityByAnswerSceneId')->with(42)->willReturn(['mediaType' => 'homework', 'fromCourseId' => 32, 'title' => 'task']);
        $this->mockService('Course:CourseService', CourseService::class)->method('getCourse')->willReturn(['id' => 32]);
        $this->mockService('Course:MemberService', MemberService::class)->method('getCourseMember')->willReturn(['role' => 'teacher']);
        $this->mockService('User:NotificationService', \Biz\User\Service\NotificationService::class)
            ->expects($this->once())->method('notify')->with(7, 'answer-comment', $this->anything());
        $this->reports->expects($this->once())->method('update')->with(8, ['comment' => 'good'])->willReturn(['id' => 8]);
        $resource = new AnswerRecordComment(new Container(), $this->biz);
        $this->assertSame(['id' => 8], $resource->add(new ApiRequest('/', 'POST', [], ['comment' => 'good']), 12));
    }

    private function mockCorrectionReport($recordId)
    {
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->reports->method('getSimple')->with(8)->willReturn([
            'id' => 8, 'answer_record_id' => $recordId, 'assessment_id' => 15, 'user_id' => 7, 'answer_scene_id' => 42,
        ]);
    }

    private function mockCourse($role, $type = 'testpaper', $parentId = 0)
    {
        $this->activity->method('getActivityByAnswerSceneId')->with(42)->willReturn(['mediaType' => $type, 'fromCourseId' => 32]);
        $this->mockService('Course:CourseService', CourseService::class)->method('getCourse')->with(32)->willReturn(['id' => 32, 'parentId' => $parentId]);
        $this->mockService('Course:MemberService', MemberService::class)->method('getCourseMember')->with(32, $this->biz['user']->id)->willReturn($role ? ['role' => $role] : []);
    }

    private function mockPublication($mode, $passingOnly = 0)
    {
        $this->exam->method('getActivityByAnswerSceneId')->with(42)->willReturn(['answerMode' => $passingOnly]);
        $this->mockService('System:SettingService', SettingService::class)->method('get')->willReturn(['testpaper_answers_show_mode' => $mode]);
    }
}
