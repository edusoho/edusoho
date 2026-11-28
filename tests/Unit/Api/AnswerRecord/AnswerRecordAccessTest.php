<?php

namespace Tests\Unit\Api\AnswerRecord;

use AgentBundle\Biz\AgentConfig\Service\AgentConfigService;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AnswerRecord\AnswerRecord;
use Biz\Activity\Service\ActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\Classroom\Service\ClassroomService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\MemberService;
use Biz\System\Service\SettingService;
use Biz\Testpaper\TestpaperException;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRandomSeqService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Symfony\Component\DependencyInjection\Container;

class AnswerRecordAccessTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @dataProvider reportReaders
     */
    public function testReportAccess($userId, $mediaType, $status, $scope, $allowed)
    {
        $user = (new CurrentUser())->fromArray(['id' => $userId, 'roles' => ['ROLE_USER']]);
        $user->setPermissions('admin' === $scope ? ['admin' => true] : []);
        $record = ['id' => 1, 'user_id' => 10, 'answer_report_id' => 2, 'answer_scene_id' => 3, 'assessment_id' => 4, 'status' => $status];
        $activity = $mediaType ? ['id' => 5, 'fromCourseId' => 6, 'mediaType' => $mediaType] : [];

        $records = $this->createMock(AnswerRecordService::class);
        $records->method('get')->with(1)->willReturn($record);
        $activities = $this->createMock(ActivityService::class);
        $activities->method('getActivityByAnswerSceneId')->with(3)->willReturn($activity);
        $courses = $this->createMock(CourseService::class);
        $courses->method('hasCourseManagerRole')->with(6)->willReturn('course' === $scope);
        $members = $this->createMock(MemberService::class);
        $members->method('isCourseTeacher')->with(6, $userId)->willReturn('teacher' === $scope);
        $classrooms = $this->createMock(ClassroomService::class);
        $classrooms->method('getClassroomByCourseId')->with(6)->willReturn(['id' => 7]);
        $classrooms->method('canHandleClassroom')->with(7)->willReturn('classroom' === $scope);
        $reports = $this->createMock(AnswerReportService::class);
        $reports->expects($allowed ? $this->once() : $this->never())->method('get')->with(2)
            ->willReturn(['id' => 2, 'section_reports' => []]);
        $assessments = $this->createMock(AssessmentService::class);
        $assessments->method('showAssessment')->willReturn(['id' => 4, 'description' => '', 'sections' => []]);
        $order = $this->createMock(AnswerRandomSeqService::class);
        $order->method('shuffleItemsAndOptionsIfNecessary')->willReturnArgument(0);
        $scenes = $this->createMock(AnswerSceneService::class);
        $scenes->method('get')->willReturn(['id' => 3]);
        $papers = $this->createMock(TestpaperActivityService::class);
        $papers->method('getActivityByAnswerSceneId')->willReturn(['id' => 8]);

        $biz = $this->getMockBuilder(Biz::class)->setMethods(['service'])->getMock();
        $biz['user'] = $user;
        $biz->method('service')->willReturnMap([
            ['ItemBank:Answer:AnswerRecordService', $records], ['Activity:ActivityService', $activities],
            ['Course:CourseService', $courses], ['Course:MemberService', $members], ['Classroom:ClassroomService', $classrooms],
            ['ItemBank:Answer:AnswerReportService', $reports], ['ItemBank:Assessment:AssessmentService', $assessments],
            ['ItemBank:Answer:AnswerRandomSeqService', $order], ['ItemBank:Answer:AnswerSceneService', $scenes],
            ['ItemBank:Answer:AnswerService', $this->createMock(AnswerService::class)], ['Activity:TestpaperActivityService', $papers],
        ]);
        $resource = $this->getMockBuilder(AnswerRecord::class)->setConstructorArgs([new Container(), $biz])
            ->setMethods(['wrapperAnswerRecord', 'wrapperAnswerScene', 'getResultShow'])->getMock();
        $resource->method('wrapperAnswerRecord')->willReturnArgument(0);
        if (!$allowed) {
            $this->expectException(TestpaperException::class);
            $this->expectExceptionCode(TestpaperException::FORBIDDEN_ACCESS_TESTPAPER);
        }
        $result = $resource->get(new ApiRequest('/', 'GET'), 1);
        $this->assertSame(2, $result['answer_report']['id']);
        $this->assertSame($record, $result['answer_record']);
    }

    /**
     * @dataProvider answerVisibilitySettings
     */
    public function testExamResultRespectsAnswerVisibility($mode, $status, $passRequired, $score, $reviewer, $visible)
    {
        $user = (new CurrentUser())->fromArray(['id' => $reviewer ? 20 : 10, 'roles' => ['ROLE_USER']]);
        $user->setPermissions($reviewer ? ['admin' => true] : []);
        $record = ['id' => 1, 'user_id' => 10, 'answer_report_id' => 2, 'answer_scene_id' => 3, 'assessment_id' => 4, 'status' => $status];
        $activity = ['id' => 5, 'fromCourseId' => 6, 'mediaType' => 'testpaper'];
        $question = [
            'stem' => 'Question', 'answer' => ['B'], 'analysis' => 'Explanation',
            'response_points' => [['radio' => ['val' => 'A', 'text' => 'Choice A']]],
            'attachments' => [['module' => 'analysis'], ['module' => 'stem'], ['module' => 'answer']],
        ];
        $item = [
            'type' => 'material', 'material' => 'Reading', 'analysis' => 'Material explanation',
            'attachments' => [['module' => 'analysis'], ['module' => 'material']],
            'questions' => [$question, $question],
        ];
        $assessment = ['id' => 4, 'description' => '', 'sections' => [['items' => [$item]]]];
        $submission = ['question_id' => 7, 'response' => ['A'], 'attachments' => [['module' => 'answer']], 'isTag' => false];
        $response = ['section_responses' => [['item_responses' => [['question_responses' => [$submission]]]]]];
        $grade = ['score' => 2, 'response' => ['A'], 'comment' => 'Good work', 'attachments' => $submission['attachments']];
        $report = ['id' => 2, 'score' => $score, 'section_reports' => [['item_reports' => [['question_reports' => [$grade]]]]]];

        $fixtures = [
            ['ItemBank:Answer:AnswerRecordService', AnswerRecordService::class, 'get', $record],
            ['Activity:ActivityService', ActivityService::class, 'getActivityByAnswerSceneId', $activity],
            ['ItemBank:Answer:AnswerReportService', AnswerReportService::class, 'get', $report],
            ['ItemBank:Assessment:AssessmentService', AssessmentService::class, 'showAssessment', $assessment],
            ['ItemBank:Answer:AnswerRandomSeqService', AnswerRandomSeqService::class, 'shuffleItemsAndOptionsIfNecessary', $assessment],
            ['ItemBank:Answer:AnswerSceneService', AnswerSceneService::class, 'get', ['id' => 3, 'pass_score' => 60]],
            ['ItemBank:Answer:AnswerService', AnswerService::class, 'getAssessmentResponseByAnswerRecordId', $response],
            ['Activity:TestpaperActivityService', TestpaperActivityService::class, 'getActivityByAnswerSceneId', ['id' => 8, 'answerMode' => $passRequired]],
            ['System:SettingService', SettingService::class, 'get', ['testpaper_answers_show_mode' => $mode]],
            ['AgentBundle:AgentConfig:AgentConfigService', AgentConfigService::class, 'getAgentConfigByCourseId', ['isActive' => true]],
        ];
        $services = [];
        foreach ($fixtures as list($alias, $class, $method, $value)) {
            $service = $this->createMock($class);
            $service->method($method)->willReturn($value);
            $services[] = [$alias, $service];
        }
        $biz = $this->getMockBuilder(Biz::class)->setMethods(['service'])->getMock();
        $biz['user'] = $user;
        $biz->method('service')->willReturnMap($services);
        $resource = $this->getMockBuilder(AnswerRecord::class)->setConstructorArgs([new Container(), $biz])
            ->setMethods(['wrapperAnswerRecord', 'wrapperAnswerScene'])->getMock();
        $result = $resource->get(new ApiRequest('/', 'GET'), 1);

        $this->assertSame($response, $result['assessment_response']);
        $this->assertEquals($report, $result['answer_report']);
        $returned = $result['assessment']['sections'][0]['items'][0];
        $this->assertSame('Reading', $returned['material']);
        $this->assertSame($visible ? $item['analysis'] : '', $returned['analysis']);
        $this->assertSame($visible ? $item['attachments'] : [['module' => 'material']], $returned['attachments']);
        $this->assertCount(2, $returned['questions']);
        foreach ($returned['questions'] as $part) {
            $this->assertSame('Question', $part['stem']);
            $this->assertSame($question['response_points'], $part['response_points']);
            $this->assertSame($visible ? ['B'] : [], $part['answer']);
            $this->assertSame($visible ? 'Explanation' : '', $part['analysis']);
            $this->assertSame($visible ? $question['attachments'] : [['module' => 'stem']], $part['attachments']);
        }
    }

    public function answerVisibilitySettings()
    {
        return [
            'hidden' => ['hide', 'finished', 0, 90, false, false],
            'awaiting review' => ['reviewed', 'reviewing', 0, 0, false, false],
            'reviewed' => ['reviewed', 'finished', 0, 50, false, true],
            'below pass mark' => ['submitted', 'finished', 1, 59, false, false],
            'pass mark reached' => ['submitted', 'finished', 1, 60, false, true],
            'submitted' => ['submitted', 'reviewing', 0, 0, false, true],
            'staff reviewing another learner' => ['hide', 'reviewing', 0, 0, true, true],
        ];
    }

    public function reportReaders()
    {
        return [
            'own personal practice' => [10, null, 'finished', null, true],
            'other personal practice' => [20, null, 'finished', 'course', false],
            'anonymous' => [0, 'testpaper', 'finished', null, false],
            'unrelated teacher' => [20, 'testpaper', 'finished', null, false],
            'course reviewer' => [20, 'homework', 'reviewing', 'course', true],
            'classroom reviewer' => [20, 'testpaper', 'finished', 'classroom', true],
            'exercise teacher' => [20, 'exercise', 'finished', 'teacher', true],
            'exercise student' => [20, 'exercise', 'finished', null, false],
            'administrator' => [20, 'testpaper', 'finished', 'admin', true],
            'work in progress' => [20, 'testpaper', 'doing', 'course', false],
        ];
    }
}
