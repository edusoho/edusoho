<?php

namespace Tests\Unit\ApiBundle\Api\Resource\AnswerRecord;

use AppBundle\Controller\AnswerEngine\AnswerEngineController;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\MemberService;
use Biz\Review\Service\ReviewService;
use Biz\User\UserException;
use Codeages\Biz\ItemBank\Answer\Service\AnswerService;
use Symfony\Component\HttpFoundation\Request;

class ReviewSaveAccessTest extends AnswerRecordApiTestCase
{
    private $controller;
    private $answers;
    private $reviews;
    private $report = ['id' => 8, 'answer_record_id' => 12, 'answer_scene_id' => 42, 'assessment_id' => 15, 'user_id' => 7];

    protected function setUp()
    {
        parent::setUp();
        $this->controller = $this->getMockBuilder(AnswerEngineController::class)->setMethods(['getBiz', 'getUser'])->getMock();
        $this->controller->method('getBiz')->willReturn($this->biz);
        $this->controller->method('getUser')->willReturn($this->biz['user']);
        $this->answers = $this->mockService('ItemBank:Answer:AnswerService', AnswerService::class);
        $this->reviews = $this->mockService('Review:ReviewService', ReviewService::class);
        $this->record['status'] = 'reviewing';
    }

    public function reviewCases()
    {
        return [
            'teacher' => [9, 'teacher', false, 'reviewing', true],
            'assistant' => [9, 'assistant', false, 'reviewing', true],
            'unrelated teacher' => [9, 'student', false, 'reviewing', false],
            'locked teacher' => [9, 'locked', false, 'reviewing', false],
            'self assessment' => [7, 'student', true, 'reviewing', true],
            'teacher taking exam' => [7, 'teacher', false, 'reviewing', false],
            'already graded' => [9, 'teacher', false, 'finished', false],
            'not submitted' => [9, 'teacher', false, 'doing', false],
            'anonymous' => [0, 'teacher', false, 'reviewing', false],
        ];
    }

    /**
     * @dataProvider reviewCases
     */
    public function testSaveChecksCurrentScope($userId, $role, $self, $status, $allowed)
    {
        $this->biz['user']->id = $userId;
        $this->biz['user']->roles = ['ROLE_USER', 'ROLE_TEACHER'];
        $this->biz['user']->setPermissions(['web' => true]);
        $this->record['status'] = $status;
        $this->reports->method('getSimple')->with(8)->willReturn($this->report);
        $this->records->method('get')->with(12)->willReturn($this->record);
        $this->reviews->method('canReviewBySelf')->willReturn($self);
        $this->activity->method('getActivityByAnswerSceneId')->with(42)->willReturn(['fromCourseId' => 5, 'mediaType' => 'homework']);
        $this->mockService('Course:CourseService', CourseService::class)->method('getCourse')->with(5)->willReturn(['id' => 5]);
        $this->mockService('Course:MemberService', MemberService::class)->method('getCourseMember')->with(5, $userId)
            ->willReturn(['role' => 'locked' === $role ? 'teacher' : $role, 'locked' => 'locked' === $role]);
        if (!$allowed) {
            $this->answers->expects($this->never())->method('review');
            $this->expectException(UserException::class);
        } else {
            $this->answers->expects($this->once())->method('review')->willReturn(['success' => true]);
        }
        $this->assertSame(200, $this->save(8)->getStatusCode());
    }

    public function testRecheckPermissionsOnSave()
    {
        $this->biz['user']->id = 9;
        $this->reports->method('getSimple')->willReturn($this->report);
        $this->records->method('get')->willReturn($this->record);
        $this->activity->method('getActivityByAnswerSceneId')->willReturn(['fromCourseId' => 5, 'mediaType' => 'testpaper']);
        $this->mockService('Course:CourseService', CourseService::class)->method('getCourse')->willReturn(['id' => 5]);
        $this->mockService('Course:MemberService', MemberService::class)->method('getCourseMember')
            ->willReturnOnConsecutiveCalls(['role' => 'teacher'], ['role' => 'student']);
        $this->assertTrue($this->biz->service('Testpaper:AnswerRecordAccessService')->canReviewRecord($this->record, $this->report));
        $this->answers->expects($this->never())->method('review');
        $this->expectException(UserException::class);
        $this->save(8);
    }

    public function testHeadTeacherCanOnlyReviewTheirCopiedCourse()
    {
        $this->biz['user']->id = 9;
        $this->reports->method('getSimple')->willReturn($this->report);
        $this->records->method('get')->willReturn($this->record);
        $this->activity->method('getActivityByAnswerSceneId')->with(42)->willReturn(['fromCourseId' => 5, 'mediaType' => 'testpaper']);
        $this->mockService('Course:CourseService', CourseService::class)->method('getCourse')->willReturn(['id' => 5, 'parentId' => 3]);
        $this->mockService('Course:MemberService', MemberService::class);
        $classrooms = $this->mockService('Classroom:ClassroomService', \Biz\Classroom\Service\ClassroomService::class);
        $classrooms->method('getClassroomByCourseId')->with(5)->willReturn(['id' => 21]);
        $classrooms->method('getClassroomMember')->with(21, 9)->willReturnOnConsecutiveCalls(['role' => ['headTeacher']], null);
        $this->answers->expects($this->once())->method('review')->willReturn(['success' => true]);
        $this->assertSame(200, $this->save(8)->getStatusCode());
        $this->expectException(UserException::class);
        $this->save(8);
    }

    public function testSupersededReportCannotBeSaved()
    {
        $this->record['answer_report_id'] = 9;
        $this->reviews->method('canReviewBySelf')->willReturn(true);
        $this->reports->method('getSimple')->willReturn($this->report);
        $this->records->method('get')->willReturn($this->record);
        $this->answers->expects($this->never())->method('review');
        $this->expectException(UserException::class);
        $this->save(8);
    }

    private function save($id)
    {
        $request = Request::create('/', 'POST', [], [], [], [], json_encode(['report_id' => $id, 'question_reports' => []]));

        return $this->controller->reviewSaveAction($request);
    }
}
