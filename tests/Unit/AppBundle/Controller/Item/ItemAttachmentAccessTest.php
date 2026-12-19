<?php

namespace Tests\Unit\AppBundle\Controller\Item;

use AppBundle\Component\File\CloudAttachmentResponse;
use AppBundle\Controller\Activity\ExerciseController;
use AppBundle\Controller\Activity\HomeworkController;
use AppBundle\Controller\Activity\TestpaperController;
use AppBundle\Controller\Item\AttachmentController;
use Biz\Activity\Service\ActivityService;
use Biz\Activity\Service\ExerciseActivityService;
use Biz\Activity\Service\HomeworkActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\CloudFile\Service\CloudFileService;
use Biz\CloudPlatform\Service\Impl\ResourceFacadeServiceImpl;
use Biz\Course\Service\CourseService;
use Biz\File\Service\UploadFileService;
use Biz\QuestionBank\Service\QuestionBankService;
use Biz\System\Service\SettingService;
use Biz\Testpaper\Service\AnswerRecordAccessService;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentSectionItemService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Dao\AttachmentDao;
use Codeages\Biz\ItemBank\Item\Service\AttachmentService;
use Codeages\Biz\ItemBank\Item\Service\ItemService;
use Codeages\RateLimiter\RateLimiter;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Yaml\Yaml;

class ItemAttachmentAccessTest extends TestCase
{
    private $biz;
    private $controller;
    private $files;
    private $cloud;
    private $session;
    private $container;
    private $banks;
    private $limiter;
    private $file = [
        'id' => 10, 'file_name' => 'lesson.pdf', 'global_id' => 'sample', 'created_user_id' => 7,
        'status' => 'finish', 'target_type' => 'question', 'target_id' => 40, 'module' => 'stem',
    ];

    protected function setUp()
    {
        $this->biz = new Biz();
        $this->biz['user'] = (new CurrentUser())->fromArray(['id' => 7, 'nickname' => 'teacher', 'roles' => ['ROLE_USER']]);
        $this->biz['logger'] = new NullLogger();
        $this->limiter = $this->createMock(RateLimiter::class);
        $this->biz['ratelimiter.factory'] = $this->biz->protect(function () {
            return $this->limiter;
        });
        $this->session = new Session(new MockArraySessionStorage());
        $container = $this->container = new Container();
        $container->set('biz', $this->biz);
        $container->set('router', $this->attachmentUrlGenerator());
        $this->controller = $this->getMockBuilder(AttachmentController::class)->setMethods(['getCloudAttachmentResponse'])->getMock();
        $this->controller->setContainer($container);

        $this->files = $this->mockService('File:UploadFileService', UploadFileService::class);
        $this->cloud = $this->mockService('CloudFile:CloudFileService', CloudFileService::class);
        $this->banks = $this->mockService('QuestionBank:QuestionBankService', QuestionBankService::class);
        $this->banks->method('getQuestionBankByItemBankId')->with(23)->willReturn(['id' => 51]);
        $this->mockService('ItemBank:Item:AttachmentService', AttachmentService::class)
            ->method('getAttachment')->with(10)->willReturnCallback(function () {
                return $this->file;
            });
        $items = $this->mockService('ItemBank:Item:ItemService', ItemService::class);
        $items->method('getQuestion')->with(40)->willReturn(['id' => 40, 'item_id' => 29]);
        $items->method('getQuestionIncludeDeleted')->with(40)->willReturn(['id' => 40, 'item_id' => 29]);
        $items->method('getItemIncludeDeleted')->with(29)->willReturn(['id' => 29, 'bank_id' => 23]);
        $items->method('getItem')->with(29)->willReturn(['id' => 29, 'bank_id' => 23]);
    }

    private function attachmentUrlGenerator()
    {
        // Biz\BaseTestCase replaces the shared router, so load this route independently of suite order.
        static $routes;
        if (!$routes) {
            $config = Yaml::parse(file_get_contents(dirname(__DIR__, 5).'/src/AppBundle/Resources/config/routing.yml'));
            $route = $config['item_attachment_stream'];
            $routes = new RouteCollection();
            $routes->add('item_attachment_stream', new Route($route['path'], $route['defaults'], [], [], '', [], $route['methods']));
        }

        return new UrlGenerator($routes, new RequestContext());
    }

    private function mockService($name, $class)
    {
        return $this->biz['@'.$name] = $this->createMock($class);
    }

    private function request($action, array $data = [])
    {
        $request = Request::create('/item/attachment/'.$action, 'POST', $data + ['id' => 10]);
        $request->setSession($this->session);

        return $this->controller->{$action.'Action'}($request);
    }

    public function testDeleteRequiresLoginAndValidId()
    {
        $this->files->expects($this->never())->method('deleteAttachment');
        $this->assertSame(403, $this->request('delete', ['id' => 0])->getStatusCode());
        $this->biz['user']->id = 0;
        $this->assertSame(401, $this->request('delete')->getStatusCode());
    }

    public function testOnlyBankEditorsMayDeleteQuestionAttachment()
    {
        $this->banks->method('canManageBank')->with(51)->willReturnOnConsecutiveCalls(false, true);
        $this->mockService('ItemBank:Item:AttachmentDao', AttachmentDao::class)->method('count')->with(['globalId' => 'sample'])->willReturn(1);
        $this->files->expects($this->once())->method('deleteAttachment')->with(10)->willReturn(true);
        $this->assertSame(403, $this->request('delete')->getStatusCode());
        $this->assertTrue(json_decode($this->request('delete')->getContent(), true)['result']);
    }

    public function testDeleteDraftRequiresUploaderAndActiveRecord()
    {
        $this->mockRecord(true, false);
        $this->file['target_type'] = '';
        $this->file['target_id'] = 0;
        $this->mockService('ItemBank:Item:AttachmentDao', AttachmentDao::class)->method('count')->willReturn(1);
        $this->files->expects($this->once())->method('deleteAttachment')->with(10)->willReturn(true);
        $this->assertSame(403, $this->request('delete')->getStatusCode());
        $this->file['created_user_id'] = 8;
        $this->assertSame(403, $this->request('delete', ['answerRecordId' => 15])->getStatusCode());
        $this->file['created_user_id'] = 7;
        $this->assertSame(200, $this->request('delete', ['answerRecordId' => 15])->getStatusCode());
    }

    public function testOnlyAuthorMayRemoveAutosavedAnswerBeforeSubmission()
    {
        $this->file['target_type'] = AttachmentService::ANSWER_TYPE;
        $this->file['module'] = AttachmentService::ANSWER_MODULE;
        $this->mockService('ItemBank:Item:AttachmentDao', AttachmentDao::class)->method('count')->willReturn(1);
        $this->mockService('ItemBank:Answer:AnswerQuestionReportService', AnswerQuestionReportService::class)
            ->method('findByIds')->with([40])->willReturn([40 => ['answer_record_id' => 15, 'assessment_id' => 60]]);
        $record = ['id' => 15, 'user_id' => 7, 'assessment_id' => 60];
        $this->mockService('ItemBank:Answer:AnswerRecordService', AnswerRecordService::class)
            ->method('get')->with(15)->willReturnOnConsecutiveCalls($record + ['status' => 'doing'], $record + ['status' => 'finished']);
        $this->mockService('Testpaper:AnswerRecordAccessService', AnswerRecordAccessService::class)->method('canViewRecord')->willReturn(true);
        $this->files->expects($this->once())->method('deleteAttachment')->with(10)->willReturn(true);
        $this->assertSame(403, $this->request('delete', ['answerRecordId' => 16])->getStatusCode());
        $this->assertSame(200, $this->request('delete', ['answerRecordId' => 15])->getStatusCode());
        $this->assertSame(403, $this->request('delete', ['answerRecordId' => 15])->getStatusCode());
    }

    public function testSharedFileAndSubmittedAnswerArePreserved()
    {
        $this->banks->method('canManageBank')->willReturn(true);
        $this->mockService('ItemBank:Item:AttachmentDao', AttachmentDao::class)->expects($this->once())->method('count')->willReturn(2);
        $this->files->expects($this->never())->method('deleteAttachment');
        $this->assertSame(403, $this->request('delete')->getStatusCode());
        $this->file['target_type'] = AttachmentService::ANSWER_TYPE;
        $this->assertSame(403, $this->request('delete')->getStatusCode());
    }

    public function testAnonymousDeniedBeforeCloudLookup()
    {
        $this->biz['user']->id = 0;
        $this->cloud->expects($this->never())->method('getByGlobalId');
        $this->files->expects($this->never())->method('downloadAttachment');
        foreach (['preview', 'download'] as $action) {
            $this->assertSame(401, $this->request($action)->getStatusCode());
        }
    }

    public function testFormerUploaderCannotReadBoundFileWithoutBankAccess()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->banks->method('canManageBank')->with(51)->willReturn(false);
        $this->cloud->expects($this->never())->method('getByGlobalId');
        $this->files->expects($this->never())->method('downloadAttachment');
        foreach (['preview', 'download'] as $action) {
            $response = $this->request($action, ['bankId' => 20]);
            $this->assertSame(403, $response->getStatusCode());
            $this->assertEmpty(json_decode($response->getContent(), true)['url']);
        }
    }

    public function testTeacherGetsSdkContextOnlyAfterBankAuthorization()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->banks->expects($this->once())->method('canManageBank')->with(51)->willReturn(true);
        $this->expectPreview();
        $response = $this->request('preview');
        $this->assertSame(200, $response->getStatusCode());
        $body = json_decode($response->getContent(), true);
        $this->assertTrue($body['result']);
        $this->assertSame('sample', $body['data']['resNo']);
        $this->assertSame(7, $body['data']['user']['id']);
        $this->assertFalse($response->headers->has('Location'));
    }

    public function testDownloadReturnsLocalUrlAndRechecksOnStream()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->banks->expects($this->exactly(2))->method('canManageBank')->with(51)->willReturnOnConsecutiveCalls(true, false);
        $this->mockService('System:SettingService', SettingService::class)->method('get')->willReturn(['enable' => '1']);
        $this->files->expects($this->never())->method('downloadAttachment');
        $body = json_decode($this->request('download')->getContent(), true);
        $request = Request::create($body['url']);
        $request->setSession($this->session);
        $this->assertSame('/item/attachment/stream', $request->getPathInfo());
        $this->assertSame(403, $this->controller->streamAction($request)->getStatusCode());
    }

    public function testDownloadDisabledAndPreviewStillWorks()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->banks->method('canManageBank')->willReturn(true);
        $this->mockService('System:SettingService', SettingService::class)->method('get')->willReturn(['enable' => '0']);
        $this->expectPreview();
        $this->assertSame(403, $this->request('download')->getStatusCode());
        $this->assertSame(200, $this->request('preview')->getStatusCode());
    }

    public function testDownloadCannotMoveBetweenSessionsOrUsers()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->banks->method('canManageBank')->willReturn(true);
        $this->mockService('System:SettingService', SettingService::class)->method('get')->willReturn(['enable' => '1']);
        $this->files->expects($this->never())->method('downloadAttachment');
        $request = Request::create(json_decode($this->request('download')->getContent(), true)['url']);
        $this->assertSame(403, $this->controller->streamAction($request)->getStatusCode());
        $request->setSession(new Session(new MockArraySessionStorage()));
        $this->assertSame(403, $this->controller->streamAction($request)->getStatusCode());
        $request->setSession($this->session);
        $this->biz['user']->id = 8;
        $this->assertSame(403, $this->controller->streamAction($request)->getStatusCode());
        $this->biz['user']->id = 7;
        $this->session->clear();
        $this->assertSame(403, $this->controller->streamAction($request)->getStatusCode());
    }

    public function testLimitsRequestsBeforeIssuingCredentials()
    {
        $this->limiter->method('check')->with(7)->willReturn(0);
        $this->cloud->expects($this->never())->method('getByGlobalId');
        $this->assertSame(429, $this->request('preview')->getStatusCode());
        $this->assertSame(429, $this->request('download')->getStatusCode());
    }

    /**
     * @dataProvider recordCases
     */
    public function testContentFromActualAssessment($module, $visible, $included, $published, $expected)
    {
        $this->file['module'] = $module;
        $this->limiter->method('check')->willReturn(1);
        $this->banks->expects($this->never())->method('canManageBank');
        $this->mockRecord($visible, $published);
        $this->mockSection($included);
        if (200 === $expected) {
            $this->expectPreview();
        } else {
            $this->cloud->expects($this->never())->method('getByGlobalId');
        }
        $this->assertSame($expected, $this->request('preview', ['answerRecordId' => 15])->getStatusCode());
    }

    public function recordCases()
    {
        return [
            'own question' => ['stem', true, true, false, 200],
            'not in snapshot' => ['stem', true, false, false, 403],
            'unpublished' => ['analysis', true, true, false, 403],
            'published' => ['analysis', true, true, true, 200],
            'different user' => ['stem', false, true, true, 403],
        ];
    }

    public function testSubmissionUsesQuestionReportInsteadOfBankManager()
    {
        $this->file['target_type'] = $this->file['module'] = 'answer';
        $this->limiter->method('check')->willReturn(1);
        $this->banks->expects($this->never())->method('canManageBank');
        $this->mockService('ItemBank:Answer:AnswerQuestionReportService', AnswerQuestionReportService::class)
            ->method('findByIds')->with([40])->willReturn([40 => ['answer_record_id' => 15, 'assessment_id' => 60]]);
        $this->mockRecord(true, false);
        $this->expectPreview();
        $this->assertSame(403, $this->request('preview', ['answerRecordId' => 11])->getStatusCode());
        $this->assertSame(200, $this->request('preview', ['answerRecordId' => 15])->getStatusCode());
    }

    public function testOnlyUploaderWithValidContextCanReadDraft()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->file['target_type'] = '';
        $this->file['target_id'] = 0;
        $this->banks->expects($this->once())->method('canManageBank')->with(51)->willReturn(true);
        $this->expectPreview();
        $this->assertSame(403, $this->request('preview')->getStatusCode());
        $this->assertSame(200, $this->request('preview', ['itemBankId' => 23])->getStatusCode());
        $this->file['created_user_id'] = 9;
        $this->assertSame(403, $this->request('preview', ['itemBankId' => 23])->getStatusCode());
    }

    public function testSceneReportChecksItsCourseAndAssessment()
    {
        $this->limiter->method('check')->willReturn(1);
        $activities = $this->mockService('Activity:ActivityService', ActivityService::class);
        $activities->method('getActivityByAnswerSceneId')->with(14)->willReturn(['id' => 30, 'fromCourseId' => 3]);
        $activities->method('getActivity')->with(30, true)->willReturn(['ext' => ['answerSceneId' => 14, 'testpaper' => ['id' => 60]]]);
        $this->mockService('Course:CourseService', CourseService::class)->expects($this->once())->method('tryManageCourse')->with(3)->willReturn(['id' => 3]);
        $this->mockSection(true);
        $this->expectPreview();
        $this->assertSame(200, $this->request('preview', ['answerSceneId' => 14])->getStatusCode());
    }

    public function testActualRecordPolicyForOwnAndOtherStudents()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->mockService('ItemBank:Answer:AnswerRecordService', AnswerRecordService::class)->method('get')->with(15)
            ->willReturn(['id' => 15, 'user_id' => 7, 'assessment_id' => 60, 'answer_scene_id' => 14, 'status' => 'doing']);
        $this->mockSection(true);
        $this->expectPreview();
        $this->assertSame(200, $this->request('preview', ['answerRecordId' => 15])->getStatusCode());
        $this->biz['user']->id = 9;
        $this->assertSame(403, $this->request('preview', ['answerRecordId' => 15])->getStatusCode());
    }

    public function testMaterialOfActualItemIsVisibleDuringExam()
    {
        $this->file['target_type'] = 'item';
        $this->file['target_id'] = 29;
        $this->file['module'] = 'material';
        $this->limiter->method('check')->willReturn(1);
        $this->mockRecord(true, false);
        $this->mockSection(true);
        $this->expectPreview();
        $this->assertSame(200, $this->request('preview', ['answerRecordId' => 15])->getStatusCode());
    }

    public function testUploadMustBeFinishedAndContextMustBeValid()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->cloud->expects($this->never())->method('getByGlobalId');
        $this->assertSame(403, $this->request('preview', ['answerRecordId' => 0])->getStatusCode());
        $this->file['status'] = 'uploading';
        $this->assertSame(403, $this->request('preview')->getStatusCode());
    }

    public function testDownloadCanResumeAcrossUpstreamRenewalsAndStopsAfterRebinding()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->banks->expects($this->exactly(4))->method('canManageBank')->with(51)->willReturn(true);
        $this->mockService('System:SettingService', SettingService::class)->method('get')->willReturn(['enable' => '1']);
        $this->files->expects($this->exactly(2))->method('downloadAttachment')->with(10, true)
            ->willReturnOnConsecutiveCalls(['url' => 'https://play.qiqiuyun.net/sdk_api/download?first'], ['url' => 'https://play.qiqiuyun.net/sdk_api/download?renewed']);
        $mock = new MockHandler([new Response(206, [], 'abc'), new Response(206, [], 'def')]);
        $this->controller->method('getCloudAttachmentResponse')->willReturn(new CloudAttachmentResponse(new Client(['handler' => $mock])));
        $body = json_decode($this->request('download')->getContent(), true);
        $this->assertNotContains('sample', $body['url']);
        foreach (['bytes=0-2' => 'first', 'bytes=3-5' => 'renewed'] as $range => $query) {
            $request = Request::create($body['url']);
            $request->setSession($this->session);
            $request->headers->set('Range', $range);
            $response = $this->controller->streamAction($request);
            $this->assertSame(206, $response->getStatusCode());
            $this->assertSame($query, $mock->getLastRequest()->getUri()->getQuery());
            $this->assertSame($range, $mock->getLastRequest()->getHeaderLine('Range'));
        }
        $this->file['global_id'] = 'replacement';
        $this->assertSame(403, $this->controller->streamAction($request)->getStatusCode());
    }

    /**
     * @dataProvider previewCases
     */
    public function testCoursePreviewChecksRenderedPaperWithoutSourceBankAccess($type, $assigned, $selected, $included, $expected)
    {
        $this->limiter->method('check')->willReturn(1);
        $this->banks->expects($this->never())->method('canManageBank');
        $courses = $this->mockService('Course:CourseService', CourseService::class);
        $courses->method('hasCourseManagerRole')->with(3)->willReturn(true);
        $scope = $this->renderCoursePreview($type, $assigned, $selected);
        $this->mockSection($included);
        if (200 === $expected) {
            $this->expectPreview();
        } else {
            $this->cloud->expects($this->never())->method('getByGlobalId');
        }
        $this->assertSame($expected, $this->request('preview', $scope)->getStatusCode());
    }

    public function previewCases()
    {
        $fixed = ['id' => 60, 'type' => 'regular'];
        $parent = ['id' => 50, 'type' => 'random', 'parent_id' => 0];
        $child = ['id' => 60, 'type' => 'random', 'parent_id' => 50];

        return [
            'homework' => ['homework', $fixed, $fixed, true, 200],
            'regular exam' => ['testpaper', $fixed, $fixed, true, 200],
            'selected random paper' => ['testpaper', $parent, $child, true, 200],
            'other random family' => ['testpaper', $parent, ['id' => 60, 'type' => 'random', 'parent_id' => 51], true, 403],
            'subquestion no longer in the paper' => ['testpaper', $fixed, $fixed, false, 403],
        ];
    }

    public function testTemporaryDrawUsesOnlyRenderedAttachmentsAndCurrentCourseRole()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->banks->expects($this->never())->method('canManageBank');
        $this->mockService('Course:CourseService', CourseService::class)->method('hasCourseManagerRole')
            ->with(3)->willReturnOnConsecutiveCalls(true, true, true, false);
        $this->mockService('System:SettingService', SettingService::class)->method('get')->willReturn(['enable' => '1']);
        $this->files->expects($this->never())->method('downloadAttachment');
        $scope = $this->renderCoursePreview('exercise');
        $this->expectPreview();
        $this->assertSame(200, $this->request('preview', $scope)->getStatusCode());
        $this->assertSame(403, $this->request('preview', ['previewToken' => $scope['previewToken'].'x'])->getStatusCode());
        $this->assertSame(403, $this->request('preview', $scope + ['answerRecordId' => 15])->getStatusCode());
        $this->file['module'] = 'analysis';
        $this->assertSame(403, $this->request('preview', $scope)->getStatusCode());
        $this->file['module'] = 'stem';
        $body = json_decode($this->request('download', $scope)->getContent(), true);
        $this->assertTrue($body['result']);
        $request = Request::create($body['url']);
        $request->setSession($this->session);
        $this->assertSame(403, $this->controller->streamAction($request)->getStatusCode());
    }

    public function testExerciseMaterialRemainsPreviewableWithDownloadsDisabled()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->file['target_type'] = 'item';
        $this->file['target_id'] = 29;
        $this->file['module'] = 'material';
        $this->mockService('Course:CourseService', CourseService::class)->method('hasCourseManagerRole')->with(3)->willReturn(true);
        $this->mockService('System:SettingService', SettingService::class)->method('get')->willReturn(['enable' => '0']);
        $scope = $this->renderCoursePreview('exercise');
        $this->expectPreview();
        $this->assertSame(200, $this->request('preview', $scope)->getStatusCode());
        $this->assertSame(403, $this->request('download', $scope)->getStatusCode());
    }

    public function testExercisePreviewStopsWhenTheCourseDrawChanges()
    {
        $this->limiter->method('check')->willReturn(1);
        $this->mockService('Course:CourseService', CourseService::class)->method('hasCourseManagerRole')->with(3)->willReturn(true);
        $scope = $this->renderCoursePreview('exercise', [], [], true);
        $this->cloud->expects($this->never())->method('getByGlobalId');
        $this->assertSame(403, $this->request('preview', $scope)->getStatusCode());
    }

    private function renderCoursePreview($type, array $assigned = [], array $selected = [], $changeDraw = false)
    {
        $request = Request::create('/course/3/preview');
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);
        $this->container->set('request_stack', $stack);
        $item = ['id' => 29, 'questions' => [['id' => 40]]];
        if ('item' === $this->file['target_type']) {
            $item['attachments'] = [$this->file];
        } else {
            $item['questions'][0]['attachments'] = [$this->file];
        }
        $sections = [['items' => [$item]]];
        $assessment = $this->mockService('ItemBank:Assessment:AssessmentService', AssessmentService::class);
        $activity = ['id' => 30, 'fromCourseId' => 3, 'mediaType' => $type, 'mediaId' => 20, 'title' => '课程预览'];
        $task = ['activityId' => 30, 'courseId' => 3];
        if ('exercise' === $type) {
            $class = ExerciseController::class;
            $activity['ext']['drawCondition'] = ['range' => ['bank_id' => 23], 'section' => ['item_count' => 1]];
            $this->mockService('Activity:ExerciseActivityService', ExerciseActivityService::class)->method('getActivity')
                ->with(20)->willReturnCallback(function () use (&$activity) {
                    return $activity['ext'];
                });
            $assessment->expects($this->once())->method('drawItems')->willReturn($sections);
        } elseif ('testpaper' === $type) {
            $class = TestpaperController::class;
            $activity['ext']['testpaper'] = $assigned;
            $task['assessmentId'] = $selected['id'];
            $this->mockService('Activity:TestpaperActivityService', TestpaperActivityService::class)->method('getActivity')
                ->with(20)->willReturn(['mediaId' => $assigned['id']]);
            $assessment->method('searchAssessments')->willReturn([['id' => 60]]);
            $assessment->method('getAssessment')->willReturnMap([[$assigned['id'], $assigned], [$selected['id'], $selected]]);
        } else {
            $class = HomeworkController::class;
            $activity['ext']['assessment'] = $assigned;
            $this->mockService('Activity:HomeworkActivityService', HomeworkActivityService::class)->method('get')
                ->with(20)->willReturn(['assessmentId' => $assigned['id']]);
        }
        $assessment->method('showAssessment')->with(60)->willReturn($selected + ['sections' => $sections, 'status' => 'open']);
        $this->mockService('Activity:ActivityService', ActivityService::class)->method('getActivity')->with(30)->willReturn($activity);
        $controller = $this->getMockBuilder($class)->setMethods(['render'])->getMock();
        $controller->setContainer($this->container);
        $controller->method('render')->willReturnCallback(function ($view, $params) {
            return $params;
        });
        $page = $controller->previewAction($request, $task);
        $this->assertSame([10], array_keys($page['previewAttachmentTokens']));
        if ($changeDraw) {
            $activity['ext']['drawCondition']['section']['item_count'] = 2;
        }

        return ['previewToken' => $page['previewAttachmentTokens'][10]];
    }

    private function mockSection($included)
    {
        $this->mockService('ItemBank:Assessment:AssessmentSectionItemService', AssessmentSectionItemService::class)
            ->method('getItemByAssessmentIdAndItemId')->with(60, 29)->willReturn(['question_scores' => [['question_id' => $included ? 40 : 41]]]);
    }

    private function mockRecord($visible, $published)
    {
        $this->mockService('ItemBank:Answer:AnswerRecordService', AnswerRecordService::class)->method('get')->with(15)
            ->willReturn(['id' => 15, 'user_id' => 7, 'assessment_id' => 60, 'answer_scene_id' => 14, 'status' => 'doing']);
        $access = $this->mockService('Testpaper:AnswerRecordAccessService', AnswerRecordAccessService::class);
        $access->method('canViewRecord')->willReturn($visible);
        $access->method('canViewAnswers')->willReturn($published);
    }

    private function expectPreview()
    {
        $this->cloud->expects($this->once())->method('getByGlobalId')->with('sample')->willReturn(['globalId' => 'sample', 'type' => 'document']);
        $this->mockService('CloudPlatform:ResourceFacadeService', ResourceFacadeServiceImpl::class)
            ->expects($this->once())->method('getPlayerContext')->willReturn(['token' => 'sample-playback']);
    }
}
