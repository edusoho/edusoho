<?php

namespace Tests\Unit\Api\AnswerRecord;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AnswerRecord\AnswerRecord;
use Biz\Activity\Service\ActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\Classroom\Service\ClassroomService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MemberService;
use Biz\System\Service\SettingService;
use Biz\Testpaper\Service\AnswerRecordAccessService;
use Biz\Testpaper\Service\Impl\AnswerRecordAccessServiceImpl;
use Biz\Testpaper\TestpaperException;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRandomSeqService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;

class AnswerRecordAccessTest extends TestCase
{
    public function testHiddenAnswersKeepOwnResponsesAndOnlyPromptAttachments()
    {
        $user = (new CurrentUser())->fromArray(['id' => 10, 'roles' => ['ROLE_USER']]);
        $record = [
            'id' => 1,
            'user_id' => 10,
            'answer_report_id' => 2,
            'answer_scene_id' => 3,
            'assessment_id' => 4,
            'status' => 'finished',
        ];
        $report = ['id' => 2, 'score' => 90, 'section_reports' => [['item_reports' => []]]];
        $assessment = $this->createAssessmentFixture();
        $response = ['section_responses' => [['item_responses' => []]]];

        $access = $this->createMock(AnswerRecordAccessService::class);
        $access->expects($this->once())->method('getRecordForView')->with(1)->willReturn($record);
        $access->expects($this->once())->method('isReportForRecord')->with($record, $this->isType('array'))->willReturn(true);
        $access->expects($this->once())->method('canViewAnswers')->with($record)->willReturn(false);

        $reports = $this->createMock(AnswerReportService::class);
        $reports->method('get')->with(2)->willReturn($report);
        $assessments = $this->createMock(AssessmentService::class);
        $assessments->method('showAssessment')->with(4)->willReturn($assessment);
        $order = $this->createMock(AnswerRandomSeqService::class);
        $order->method('shuffleItemsAndOptionsIfNecessary')->willReturnArgument(0);
        $answers = $this->createMock(AnswerService::class);
        $answers->method('getAssessmentResponseByAnswerRecordId')->with(1)->willReturn($response);
        $scenes = $this->createMock(AnswerSceneService::class);
        $scenes->method('get')->with(3)->willReturn(['id' => 3, 'pass_score' => 60]);
        $activities = $this->createMock(ActivityService::class);
        $activities->method('getActivityByAnswerSceneId')->with(3)->willReturn([
            'id' => 5,
            'fromCourseId' => 6,
            'mediaType' => 'testpaper',
        ]);
        $papers = $this->createMock(TestpaperActivityService::class);
        $papers->method('getActivityByAnswerSceneId')->with(3)->willReturn(['id' => 8, 'answerMode' => 0]);
        $settings = $this->createMock(SettingService::class);
        $settings->method('get')->willReturn(['testpaper_answers_show_mode' => 'submitted']);
        $records = $this->createMock(AnswerRecordService::class);
        $records->method('get')->with(1)->willReturn($record);
        $records->method('count')->willReturn(1);

        $biz = $this->getMockBuilder(Biz::class)->setMethods(['service'])->getMock();
        $biz['user'] = $user;
        $biz->method('service')->willReturnMap([
            ['Testpaper:AnswerRecordAccessService', $access],
            ['ItemBank:Answer:AnswerRecordService', $records],
            ['ItemBank:Answer:AnswerReportService', $reports],
            ['ItemBank:Assessment:AssessmentService', $assessments],
            ['ItemBank:Answer:AnswerRandomSeqService', $order],
            ['ItemBank:Answer:AnswerService', $answers],
            ['ItemBank:Answer:AnswerSceneService', $scenes],
            ['Activity:ActivityService', $activities],
            ['Activity:TestpaperActivityService', $papers],
            ['System:SettingService', $settings],
        ]);

        $resource = $this->getMockBuilder(AnswerRecord::class)
            ->setConstructorArgs([new Container(), $biz])
            ->setMethods(['wrapperAnswerRecord', 'wrapperAnswerScene'])
            ->getMock();
        $resource->method('wrapperAnswerRecord')->willReturnArgument(0);
        $resource->method('wrapperAnswerScene')->willReturnArgument(0);

        $result = $resource->get(new ApiRequest('/', 'GET'), 1);

        $this->assertFalse($result['resultShow']);
        $this->assertSame($record, $result['answer_record']);
        $this->assertSame($response, $result['assessment_response']);
        $this->assertSame(2, $result['answer_report']['id']);
        $this->assertSame(90, $result['answer_report']['score']);

        $item = $result['assessment']['sections'][0]['items'][0];
        $this->assertSame('Reading', $item['material']);
        $this->assertSame('', $item['analysis']);
        $this->assertSame([['module' => 'material']], $item['attachments']);
        $this->assertCount(2, $item['questions']);
        foreach ($item['questions'] as $question) {
            $this->assertSame('Question', $question['stem']);
            $this->assertSame([], $question['answer']);
            $this->assertSame('', $question['analysis']);
            $this->assertSame([['module' => 'stem']], $question['attachments']);
            $this->assertSame([['radio' => ['val' => 'A', 'text' => 'Choice A']]], $question['response_points']);
        }
    }

    public function testMismatchedReportIsRejectedBeforeAssessmentLoads()
    {
        $user = (new CurrentUser())->fromArray(['id' => 10, 'roles' => ['ROLE_USER']]);
        $record = [
            'id' => 1,
            'user_id' => 10,
            'answer_report_id' => 2,
            'answer_scene_id' => 3,
            'assessment_id' => 4,
            'status' => 'finished',
        ];

        $access = $this->createMock(AnswerRecordAccessService::class);
        $access->expects($this->once())->method('getRecordForView')->with(1)->willReturn($record);
        $access->expects($this->once())->method('isReportForRecord')->with($record, ['id' => 2])->willReturn(false);
        $access->expects($this->never())->method('canViewAnswers');
        $reports = $this->createMock(AnswerReportService::class);
        $reports->method('get')->with(2)->willReturn(['id' => 2]);
        $assessments = $this->createMock(AssessmentService::class);
        $assessments->expects($this->never())->method('showAssessment');

        $biz = $this->getMockBuilder(Biz::class)->setMethods(['service'])->getMock();
        $biz['user'] = $user;
        $biz->method('service')->willReturnMap([
            ['Testpaper:AnswerRecordAccessService', $access],
            ['ItemBank:Answer:AnswerReportService', $reports],
            ['ItemBank:Assessment:AssessmentService', $assessments],
        ]);

        $resource = $this->getMockBuilder(AnswerRecord::class)
            ->setConstructorArgs([new Container(), $biz])
            ->setMethods(['wrapperAnswerRecord', 'wrapperAnswerScene'])
            ->getMock();

        $this->expectException(TestpaperException::class);
        $this->expectExceptionCode(TestpaperException::FORBIDDEN_ACCESS_TESTPAPER);
        $resource->get(new ApiRequest('/', 'GET'), 1);
    }

    /**
     * @dataProvider adminPermissionCases
     */
    public function testAdminRequiresCourseContentPermission(array $roles, array $permissions, $expected)
    {
        $user = (new CurrentUser())->fromArray(['id' => 20, 'roles' => $roles]);
        $user->setPermissions($permissions);
        $record = [
            'id' => 12,
            'user_id' => 7,
            'answer_report_id' => 8,
            'answer_scene_id' => 42,
            'assessment_id' => 15,
            'status' => 'finished',
        ];

        $activities = $this->createMock(ActivityService::class);
        $activities->method('getActivityByAnswerSceneId')->with(42)->willReturn([
            'mediaType' => 'testpaper',
            'fromCourseId' => 32,
        ]);
        $courses = $this->createMock(CourseService::class);
        $courses->method('getCourse')->with(32)->willReturn([
            'id' => 32,
            'creator' => 10,
            'courseSetId' => 18,
            'parentId' => 0,
        ]);
        $courseSets = $this->createMock(CourseSetService::class);
        $members = $this->createMock(MemberService::class);
        $members->method('getCourseMember')->with(32, 20)->willReturn([]);
        $classrooms = $this->createMock(ClassroomService::class);
        $classrooms->method('getClassroomByCourseId')->with(32)->willReturn([]);

        $biz = $this->getMockBuilder(Biz::class)->setMethods(['service'])->getMock();
        $biz['user'] = $user;
        $biz->method('service')->willReturnMap([
            ['Activity:ActivityService', $activities],
            ['Course:CourseService', $courses],
            ['Course:CourseSetService', $courseSets],
            ['Course:MemberService', $members],
            ['Classroom:ClassroomService', $classrooms],
        ]);

        $service = new AnswerRecordAccessServiceImpl($biz);

        $this->assertSame($expected, $service->canViewRecord($record));
    }

    public function adminPermissionCases()
    {
        return [
            'ordinary admin' => [['ROLE_USER'], ['admin' => true], false],
            'course content manager' => [
                ['ROLE_USER'],
                ['admin_v2' => true, 'admin_v2_course_content_manage' => true],
                true,
            ],
            'super admin' => [['ROLE_SUPER_ADMIN'], [], true],
        ];
    }

    private function createAssessmentFixture()
    {
        $question = [
            'stem' => 'Question',
            'answer' => ['B'],
            'analysis' => 'Explanation',
            'response_points' => [['radio' => ['val' => 'A', 'text' => 'Choice A']]],
            'attachments' => [
                ['module' => 'analysis'],
                ['module' => 'stem'],
                ['module' => 'answer'],
            ],
        ];
        $item = [
            'type' => 'material',
            'material' => 'Reading',
            'analysis' => 'Material explanation',
            'attachments' => [['module' => 'analysis'], ['module' => 'material']],
            'questions' => [$question, $question],
        ];

        return ['id' => 4, 'description' => '', 'sections' => [['items' => [$item]]]];
    }
}
