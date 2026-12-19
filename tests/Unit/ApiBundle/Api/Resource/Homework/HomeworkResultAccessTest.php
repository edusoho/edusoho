<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Homework;

use AgentBundle\Biz\AgentConfig\Service\AgentConfigService;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Homework\HomeworkResult;
use Biz\Activity\Service\HomeworkActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\MemberService;
use Biz\Task\Service\TaskService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Service\AttachmentService;
use Symfony\Component\DependencyInjection\Container;
use Tests\Unit\ApiBundle\Api\Resource\AnswerRecord\AnswerRecordApiTestCase;
use Topxia\Service\Common\ServiceKernel;

class HomeworkResultAccessTest extends AnswerRecordApiTestCase
{
    const PATH = '/api/homeworks/15/results/12';

    private $assessments;
    private $questions;
    private $courses;
    private $homeworks;
    private $scene;
    private $members;

    protected function setUp()
    {
        parent::setUp();
        $this->record += [
            'limited_time' => 0, 'exam_mode' => 0, 'begin_time' => 1, 'end_time' => 2,
            'updated_time' => 2, 'admission_ticket' => '', 'used_time' => 1, 'exercise_mode' => 0,
        ];
        $this->assessments = $this->mockService('ItemBank:Assessment:AssessmentService', AssessmentService::class);
        $this->questions = $this->mockService('ItemBank:Answer:AnswerQuestionReportService', AnswerQuestionReportService::class);
        $this->scene = $this->mockService('ItemBank:Answer:AnswerSceneService', AnswerSceneService::class);
        $this->courses = $this->mockService('Course:CourseService', CourseService::class);
        $this->members = $this->mockService('Course:MemberService', MemberService::class);
        $this->homeworks = $this->mockService('Activity:HomeworkActivityService', HomeworkActivityService::class);
        $this->mockService('Activity:TestpaperActivityService', TestpaperActivityService::class);
    }

    public function deniedCases()
    {
        return [
            ['doing', 'student'],
            ['paused', 'student'],
            ['reviewing', 'student'],
            ['finished', 'student'],
            ['doing', 'teacher'],
            ['paused', 'teacher'],
            ['reviewing', null],
            ['finished', null],
        ];
    }

    /**
     * @dataProvider deniedCases
     */
    public function testReadingAnotherStudentsWorkRequiresReviewPermission($status, $role)
    {
        $this->record['status'] = $status;
        $this->biz['user']->id = 9;
        $this->biz['user']->roles = ['ROLE_USER', 'ROLE_TEACHER'];
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->mockCourse($role);
        $this->assertNoResultQueries();
        $this->getResponse(self::PATH, 403);
    }

    public function testAnonymousRequiresLogin()
    {
        $this->biz['user']->id = 0;
        $this->records->expects($this->never())->method('get');
        $this->getResponse(self::PATH, 401);
    }

    public function testMissingRecordReturnsNotFound()
    {
        $this->records->method('get')->with(12)->willReturn([]);
        $this->assertNoResultQueries();
        $this->getResponse(self::PATH, 404);
    }

    public function testMismatchedHomeworkRejectedBeforeLoadingAnswers()
    {
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->mockCourse('student');
        $this->assertNoResultQueries();
        $this->getResponse('/api/homeworks/16/results/12', 403);
    }

    public function testOwnerWhoLeftCourseIsDenied()
    {
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->mockCourse('student', false);
        $this->assertNoResultQueries();
        $this->getResponse(self::PATH, 403);
    }

    public function testUnrelatedAssessmentSnapshotIsDenied()
    {
        $this->record['assessment_id'] = 22;
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->assessments->method('getAssessmentSnapshotBySnapshotAssessmentId')->with(22)->willReturn([
            'origin_assessment_id' => 21, 'snapshot_assessment_id' => 22,
        ]);
        $this->mockCourse('student');
        $this->assertNoResultQueries();
        $this->getResponse(self::PATH, 403);
    }

    public function testNonHomeworkSceneIsDenied()
    {
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->activity->method('getActivityByAnswerSceneId')->willReturn(['mediaType' => 'exercise', 'fromCourseId' => 32, 'mediaId' => 11]);
        $this->homeworks->method('getByAnswerSceneId')->with(42)->willReturn([]);
        $this->assertNoResultQueries();
        $this->getResponse(self::PATH, 403);
    }

    public function testSceneAndActivityMustReferToTheSameHomework()
    {
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->activity->method('getActivityByAnswerSceneId')->with(42)->willReturn(['mediaType' => 'homework', 'fromCourseId' => 32, 'mediaId' => 12]);
        $this->homeworks->method('getByAnswerSceneId')->with(42)->willReturn(['id' => 11, 'answerSceneId' => 42, 'assessmentId' => 15]);
        $this->assertNoResultQueries();
        $this->getResponse(self::PATH, 403);
    }

    /**
     * @dataProvider mismatchedReports
     */
    public function testReportMustBelongToCurrentRecord($report)
    {
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->mockCourse('student');
        $this->reports->method('getSimple')->with(8)->willReturn($report);
        $this->questions->expects($this->never())->method('findByAnswerRecordId');
        $this->assessments->expects($this->never())->method('showAssessment');
        $this->getResponse(self::PATH, 403);
    }

    public function testSharedAssessmentDoesNotMixTeachersBetweenCourses()
    {
        $this->biz['user']->id = 9;
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->activity->method('getActivityByAnswerSceneId')->with(42)->willReturn(['mediaId' => 11, 'mediaType' => 'homework', 'fromCourseId' => 32]);
        $this->courses->method('getCourse')->with(32)->willReturn(['id' => 32, 'parentId' => 0, 'creator' => 'creator' === $role ? 9 : 1]);
        $this->members->method('getCourseMember')->willReturnMap([[32, 9, []], [33, 9, ['role' => 'teacher']]]);
        $this->homeworks->expects($this->never())->method('getByAssessmentId');
        $this->assertNoResultQueries();
        $this->getResponse(self::PATH, 403);
    }

    public function allowedCases()
    {
        return [
            ['student', 'finished', 15],
            ['student', 'finished', 22],
            ['teacher', 'reviewing', 15],
            ['creator', 'reviewing', 15],
            ['creator', 'finished', 22],
            ['assistant', 'finished', 15],
            ['admin', 'finished', 15],
        ];
    }

    /**
     * @dataProvider allowedCases
     */
    public function testOwnerAndAssignedReviewersCanReadResults($role, $status, $assessmentId)
    {
        $this->biz['user']->id = 'student' === $role ? 7 : 9;
        if ('creator' === $role) {
            $this->biz['user']->setPermissions(['web' => true]);
        }
        if ('admin' === $role) {
            $this->biz['user']->setPermissions(['admin_v2' => true, 'admin_v2_course_content_manage' => true]);
        }
        $this->record['assessment_id'] = $assessmentId;
        $this->record['status'] = $status;
        $this->mockCourse($role);
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->assessments->method('getAssessmentSnapshotBySnapshotAssessmentId')->with(22)->willReturn([
            'origin_assessment_id' => 15, 'snapshot_assessment_id' => 22,
        ]);
        $this->assessments->method('showAssessment')->with($assessmentId)->willReturn($this->assessment());
        $this->reports->method('getSimple')->with(8)->willReturn([
            'answer_record_id' => 12, 'user_id' => 7, 'assessment_id' => $assessmentId, 'answer_scene_id' => 42, 'comment' => 'feedback', 'score' => 90,
        ]);
        $this->questions->method('findByAnswerRecordId')->with(12)->willReturn([[
            'id' => 18, 'question_id' => 23, 'assessment_id' => $assessmentId, 'answer_record_id' => 12,
            'response' => ['student work'], 'score' => 90, 'status' => 'right', 'comment' => '',
        ]]);
        $this->mockService('ItemBank:Item:AttachmentService', AttachmentService::class)->method('findAttachmentsByTargetIdsAndTargetType')->willReturn([['target_id' => 18]]);
        $this->mockService('AgentBundle:AgentConfig:AgentConfigService', AgentConfigService::class)->method('getAgentConfigByCourseId')->willReturn(['isActive' => true]);

        // TestpaperWrapper 使用旧内核加载附件和 AI 设置，替换后需要恢复。
        $kernel = ServiceKernel::instance();
        $previous = $kernel->getBiz();
        $kernel->setBiz($this->biz);
        try {
            $result = $this->getResponse(self::PATH);
        } finally {
            $kernel->setBiz($previous);
        }

        $this->assertSame(7, $result['userId']);
        $this->assertSame($assessmentId, $result['testId']);
        $this->assertSame(90, $result['score']);
        $this->assertSame('feedback', $result['teacherSay']);
        $this->assertSame(['student work'], $result['items'][0]['testResult']['answer']);
        $this->assertSame(['solution'], $result['items'][0]['answer']);
    }

    public function testPausedOwnerRetainsStemWithoutUnpublishedSolution()
    {
        $this->record['status'] = 'paused';
        $this->record['answer_report_id'] = 0;
        $this->mockCourse('student');
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->assessments->method('showAssessment')->with(15)->willReturn($this->assessment());
        $this->questions->method('findByAnswerRecordId')->with(12)->willReturn([]);
        $result = $this->getResponse(self::PATH);
        $this->assertSame('prompt', $result['items'][0]['stem']);
        $this->assertNotContains('solution', json_encode($result));
    }

    public function testStudentStartAndSubmitRemainCompatible()
    {
        $this->mockService('Task:TaskService', TaskService::class)->method('getTask')->with(2)->willReturn(['courseId' => 32, 'activityId' => 11]);
        $this->activity->method('getActivity')->with(11, true)->willReturn(['ext' => ['answerSceneId' => 42]]);
        $this->courses->method('getCourse')->with(32)->willReturn(['id' => 32]);
        $this->courses->method('canTakeCourse')->with(['id' => 32])->willReturn(true);
        $this->scene->method('get')->with(42)->willReturn(['id' => 42]);
        $this->assessments->method('getAssessment')->with(15)->willReturn(['id' => 15, 'displayable' => 0, 'status' => 'open']);
        $this->assessments->method('showAssessment')->with(15)->willReturn($this->assessment());
        $doing = array_merge($this->record, ['status' => 'doing', 'answer_report_id' => 0]);
        $answers = $this->mockService('ItemBank:Answer:AnswerService', AnswerService::class);
        $answers->expects($this->once())->method('startAnswer')->with(42, 15, 7)->willReturn($doing);
        $this->records->method('get')->with(12)->willReturn($doing);
        $this->questions->method('findByAnswerRecordId')->willReturn([]);
        $answers->expects($this->once())->method('submitAnswer')->with($this->callback(function ($response) {
            return 12 === $response['answer_record_id'] && ['student work'] === $response['section_responses'][0]['item_responses'][0]['question_responses'][0]['response'];
        }))->willReturn($this->record);

        $resource = new HomeworkResult(new Container(), $this->biz);
        $started = $resource->add(new ApiRequest('/api/homeworks/15/results', 'POST', [], ['targetId' => 2]), 15);
        $this->assertSame('doing', $started['status']);
        $submitted = $resource->update(new ApiRequest(self::PATH, 'PUT', [], ['answer' => [23 => ['student work']]]), 15, 12);
        $this->assertSame('finished', $submitted['status']);
    }

    private function assessment()
    {
        $question = ['id' => 23, 'answer_mode' => 'rich_text', 'stem' => 'prompt', 'score' => 100, 'analysis' => 'solution', 'answer' => ['solution'], 'attachments' => []];
        $item = ['id' => 19, 'type' => 'essay', 'difficulty' => 'normal', 'category_id' => 1, 'isDelete' => 0, 'questions' => [$question]];

        return ['id' => $this->record['assessment_id'], 'name' => 'homework', 'sections' => [['id' => 2, 'items' => [$item]]]];
    }

    private function mockCourse($role, $canTake = true)
    {
        $this->activity->method('getActivityByAnswerSceneId')->with(42)->willReturn(['mediaId' => 11, 'mediaType' => 'homework', 'fromCourseId' => 32]);
        $this->courses->method('getCourse')->with(32)->willReturn(['id' => 32, 'parentId' => 0, 'creator' => 'creator' === $role ? 9 : 1]);
        $this->courses->method('canTakeCourse')->with(32)->willReturn($canTake);
        $this->members->method('getCourseMember')->with(32, $this->biz['user']->id)->willReturn($role && 'creator' !== $role ? ['role' => $role] : []);
        $this->homeworks->method('getByAnswerSceneId')->with(42)->willReturn(['id' => 11, 'answerSceneId' => 42, 'assessmentId' => 15]);
        $this->scene->method('get')->with(42)->willReturn(['id' => 42]);
    }

    private function assertNoResultQueries()
    {
        $this->questions->expects($this->never())->method('findByAnswerRecordId');
        $this->reports->expects($this->never())->method('getSimple');
        $this->assessments->expects($this->never())->method('showAssessment');
    }
}
