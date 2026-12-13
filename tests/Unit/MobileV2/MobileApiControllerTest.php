<?php

namespace Tests\Unit\MobileV2;

use AppBundle\Twig\WebExtension;
use Biz\Activity\Service\ActivityService;
use Biz\Classroom\Service\ClassroomService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MemberService;
use Biz\System\Service\SettingService;
use Biz\Task\Service\TaskService;
use Biz\Taxonomy\Service\TagService;
use Biz\User\CurrentUser;
use Biz\User\Dao\TokenDao;
use Biz\User\Service\Impl\UserServiceImpl;
use Codeages\Biz\Framework\Context\Biz;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Topxia\MobileBundleV2\Controller\MobileApiController;
use Topxia\Service\Common\ServiceKernel;

/**
 * Exercises controller dispatch and responses with in-memory business services.
 * No application kernel, database connection, or HTTP server is started.
 */
class MobileApiControllerTest extends \PHPUnit_Framework_TestCase
{
    private $services;
    private $biz;
    private $container;
    private $controller;
    private $userService;
    private $tokenDao;
    private $serviceKernelProperty;
    private $originalServiceKernel;

    protected function setUp()
    {
        parent::setUp();
        $this->services = [];
        $this->serviceKernelProperty = null;
        $this->biz = $this->getMockBuilder(Biz::class)->setMethods(['service', 'dao'])->getMock();
        $this->biz->method('service')->willReturnCallback(function ($alias) {
            $this->assertArrayHasKey($alias, $this->services, 'Unexpected business service: '.$alias);

            return $this->services[$alias];
        });
        $this->biz->expects($this->never())->method('dao');
        $this->biz['user'] = $this->createUser();

        $this->tokenDao = $this->getMockBuilder(TokenDao::class)->getMock();
        $this->userService = $this->getMockBuilder(UserServiceImpl::class)->disableOriginalConstructor()
            ->setMethods([
                'getUserTokenDao', 'getUserByNickname', 'verifyPassword', 'isNicknameAvaliable',
                'findUsersByIds', 'findUserFollowingCount', 'findUserFollowerCount',
            ])->getMock();
        $this->userService->method('getUserTokenDao')->willReturn($this->tokenDao);
        $this->services['User:UserService'] = $this->userService;

        $this->container = new Container();
        $this->container->set('biz', $this->biz);
        $this->controller = $this->getMockBuilder(MobileApiController::class)
            ->setMethods(['isinstalledPlugin', 'setCurrentUser'])->getMock();
        $this->controller->method('isinstalledPlugin')->willReturn(false);
        $this->controller->expects($this->never())->method('setCurrentUser');
        $this->controller->setContainer($this->container);
    }

    protected function tearDown()
    {
        if (null !== $this->serviceKernelProperty) {
            $this->serviceKernelProperty->setValue(null, $this->originalServiceKernel);
        }
        parent::tearDown();
    }

    /**
     * @dataProvider protectedEndpointProvider
     */
    public function testProtectedEndpointsRejectUnauthenticatedRequestsBeforeBusinessServices($service, $method, $httpMethod, $authentication)
    {
        // A valid browser session must not rescue an absent or invalid mobile token.
        $this->biz['user'] = $this->createUser(99, ['ROLE_USER', 'ROLE_ADMIN']);
        $request = Request::create('/mapi_v2/'.$service.'/'.$method, $httpMethod, [
            'targetId' => 31, 'lessonId' => 41, 'courseId' => 11,
            'userId' => 99, 'fromId' => 99, 'toId' => 17, 'code' => 'private-coupon',
        ]);
        $this->configureRejectedAuthentication($request, $authentication);

        $this->assertErrorResponse('not_login', $this->dispatch($request, $service, $method));
    }

    public function protectedEndpointProvider()
    {
        $cases = [];
        foreach ([
            ['Lesson', 'getLocalVideo', 'GET'],
            ['Lesson', 'getLessonMaterial', 'GET'],
            ['Course', 'coupon', 'POST'],
            ['Course', 'getLearningCourseWithoutToken', 'GET'],
            ['User', 'getConversationIdByFromIdAndToId', 'GET'],
            ['User', 'getUserInfo', 'GET'],
        ] as $endpoint) {
            foreach (['missing', 'invalid', 'expired'] as $authentication) {
                $cases[$endpoint[0].'/'.$endpoint[1].' '.$authentication] = array_merge($endpoint, [$authentication]);
            }
        }

        return $cases;
    }

    /**
     * @dataProvider rejectedAuthenticationProvider
     */
    public function testVideoMediaRejectsUnauthenticatedRequestsBeforeConvertingOrStartingTheLesson($authentication)
    {
        $this->biz['user'] = $this->createUser(99, ['ROLE_USER', 'ROLE_ADMIN']);
        $request = Request::create('/mapi_v2/Lesson/getVideoMediaUrl', 'GET', ['courseId' => 11, 'lessonId' => 41]);
        $this->configureRejectedAuthentication($request, $authentication);
        $taskService = $this->addService('Task:TaskService', TaskService::class);
        $taskService->expects($this->once())->method('getTask')->with(41)->willReturn([
            'id' => 41, 'courseId' => 11, 'activityId' => 51,
            'status' => 'published', 'isFree' => 0, 'type' => 'video',
        ]);
        $taskService->expects($this->never())->method('startTask');
        $courseService = $this->addService('Course:CourseService', CourseService::class);
        $courseService->expects($this->once())->method('getCourse')->with(11)->willReturn([
            'id' => 11, 'courseSetId' => 21, 'status' => 'published', 'canLearn' => 1,
        ]);
        $courseService->expects($this->never())->method('hasCourseManagerRole');
        $courseService->expects($this->never())->method('canLearnCourse');
        $courseService->expects($this->never())->method('convertTasks');
        $activityService = $this->addService('Activity:ActivityService', ActivityService::class);
        $activityService->expects($this->once())->method('getActivity')->with(51)->willReturn([
            'id' => 51, 'fromCourseId' => 11, 'mediaType' => 'video', 'content' => 'private lesson content',
        ]);
        $courseSetService = $this->addService('Course:CourseSetService', CourseSetService::class);
        $courseSetService->method('getCourseSet')->with(21)->willReturn([
            'id' => 21, 'status' => 'published', 'canLearn' => 1,
        ]);

        $this->assertErrorResponse('not_login', $this->dispatch($request, 'Lesson', 'getVideoMediaUrl'));
    }

    public function rejectedAuthenticationProvider()
    {
        return [['missing'], ['invalid'], ['expired']];
    }

    /**
     * @dataProvider publicVersionProvider
     */
    public function testVersionEndpointsRemainPublic($service, $httpMethod)
    {
        $this->tokenDao->expects($this->never())->method('getByToken');
        $request = Request::create('/mapi_v2/'.$service.'/getVersion', $httpMethod, ['clientVersion' => 'legacy-client']);

        $this->assertSame(['clientVersion' => 'legacy-client'], $this->dispatch($request, $service, 'getVersion'));
    }

    public function publicVersionProvider()
    {
        return [['Course', 'GET'], ['Course', 'POST'], ['User', 'GET'], ['User', 'POST']];
    }

    public function testLoginReachesCredentialValidationWithoutAMobileToken()
    {
        $this->tokenDao->expects($this->never())->method('getByToken');
        $this->userService->expects($this->once())->method('getUserByNickname')->with('missing-account')->willReturn(null);
        $this->userService->expects($this->never())->method('verifyPassword');
        $request = Request::create('/mapi_v2/User/login', 'POST', ['_username' => 'missing-account', '_password' => 'invalid-password']);

        $this->assertErrorResponse('username_error', $this->dispatch($request, 'User', 'login'));
    }

    public function testRegistrationReachesValidationWithoutAMobileTokenOrCreatingAUser()
    {
        $this->tokenDao->expects($this->never())->method('getByToken');
        $this->userService->expects($this->once())->method('isNicknameAvaliable')->with('new-account')->willReturn(true);
        $settingService = $this->addService('System:SettingService', SettingService::class);
        $settingService->expects($this->once())->method('get')->with('auth', [])->willReturn([
            'register_enabled' => 'opened', 'register_mode' => 'email',
        ]);
        $request = Request::create('/mapi_v2/User/regist', 'POST', [
            'email' => 'invalid-email', 'nickname' => 'new-account',
            'password' => 'invalid-password', 'registeredWay' => 'ios',
        ]);

        $this->assertErrorResponse('email_invalid', $this->dispatch($request, 'User', 'regist'));
    }

    public function testCourseTeacherEndpointRemainsPublicAndMasksRealEmail()
    {
        $this->configurePublicPresentation();
        $this->tokenDao->expects($this->never())->method('getByToken');
        $courseService = $this->addService('Course:CourseService', CourseService::class);
        $courseService->expects($this->once())->method('getCourse')->with(11)->willReturn(['id' => 11, 'teacherIds' => [17]]);
        $this->userService->expects($this->once())->method('findUsersByIds')->with([17])->willReturn([17 => $this->teacher()]);
        $request = Request::create('/mapi_v2/User/getCourseTeachers', 'GET', ['courseId' => 11]);

        $body = $this->dispatch($request, 'User', 'getCourseTeachers');

        $this->assertCount(1, $body);
        $this->assertSame(17, $body[0]['id']);
        $this->assertSame('', $body[0]['email']);
        $this->assertNotContains('private-teacher@example.test', json_encode($body));
    }

    public function testClassroomDetailRemainsPublicAndMasksTeacherEmail()
    {
        $this->configurePublicPresentation();
        $this->tokenDao->expects($this->once())->method('getByToken')->with('')->willReturn(null);
        $classroomService = $this->addService('Classroom:ClassroomService', ClassroomService::class);
        $classroomService->expects($this->once())->method('getClassroom')->with(61)->willReturn([
            'id' => 61, 'title' => 'Public classroom', 'status' => 'published', 'teacherIds' => [17],
            'vipLevelId' => 0, 'smallPicture' => '', 'middlePicture' => '', 'largePicture' => '',
            'recommendedTime' => 0, 'createdTime' => 1700000000, 'about' => '<p>Classroom introduction</p>',
            'service' => [], 'price' => '120.00',
        ]);
        $classroomService->expects($this->once())->method('getClassroomMember')->with(61, 0)->willReturn(null);
        $this->userService->expects($this->once())->method('findUsersByIds')->with([17])->willReturn([17 => $this->teacher()]);
        $request = Request::create('/mapi_v2/ClassRoom/getClassRoom', 'GET', ['id' => 61]);

        $body = $this->dispatch($request, 'ClassRoom', 'getClassRoom');

        $this->assertSame(61, $body['classRoom']['id']);
        $this->assertSame('Public classroom', $body['classRoom']['title']);
        $this->assertNull($body['member']);
        $this->assertSame('', $body['classRoom']['teachers'][0]['email']);
        $this->assertNotContains('private-teacher@example.test', json_encode($body));
    }

    public function testCourseDetailRemainsPublicWithTheRealResponseFormatter()
    {
        $this->configurePublicPresentation();
        $this->installLegacyServiceKernel();
        $this->tokenDao->expects($this->once())->method('getByToken')->with('')->willReturn(null);
        $courseService = $this->addService('Course:CourseService', CourseService::class);
        $courseService->expects($this->once())->method('getCourse')->with(11)->willReturn([
            'id' => 11, 'courseSetId' => 21, 'status' => 'published', 'title' => 'Plan',
            'teacherIds' => [17], 'parentId' => 0, 'expiryDays' => 30, 'taskNum' => 2,
            'creator' => 17, 'tryLookLength' => 0, 'summary' => 'Course introduction',
            'createdTime' => 1700000000, 'price' => '99.00',
        ]);
        $courseSet = [
            'id' => 21, 'title' => 'Public course', 'tags' => [], 'hitNum' => 0,
            'orgCode' => '1.', 'orgId' => 1, 'discount' => 0, 'categoryId' => 0,
            'recommended' => 0, 'recommendedSeq' => 0, 'recommendedTime' => 0,
            'subtitle' => '', 'discountId' => 0, 'cover' => [],
        ];
        $courseSetService = $this->addService('Course:CourseSetService', CourseSetService::class);
        $courseSetService->expects($this->once())->method('getCourseSet')->with(21)->willReturn($courseSet);
        $courseSetService->expects($this->once())->method('findCourseSetsByCourseIds')->with([11])->willReturn([21 => $courseSet]);
        $memberService = $this->addService('Course:MemberService', MemberService::class);
        $memberService->expects($this->once())->method('becomeStudentByClassroomJoined')->with(11, 0)->willReturn(null);
        $memberService->expects($this->never())->method('updateMember');
        $classroomService = $this->addService('Classroom:ClassroomService', ClassroomService::class);
        $classroomService->expects($this->once())->method('getClassroomByCourseId')->with(11)->willReturn(null);
        $this->userService->expects($this->once())->method('findUsersByIds')->with([17])->willReturn([17 => $this->teacher()]);
        $this->userService->method('findUserFollowingCount')->willReturn(0);
        $this->userService->method('findUserFollowerCount')->willReturn(0);
        $tagService = $this->addService('Taxonomy:TagService', TagService::class);
        $tagService->expects($this->once())->method('findTagsByOwner')->with(['ownerType' => 'course-set', 'ownerId' => 21])->willReturn([]);
        $request = Request::create('/mapi_v2/Course/getCourse', 'GET', ['courseId' => 11]);

        $body = $this->dispatch($request, 'Course', 'getCourse');

        $this->assertSame(11, $body['course']['id']);
        $this->assertSame('Public course-Plan', $body['course']['title']);
        $this->assertSame(17, $body['course']['teachers'][0]['id']);
        $this->assertArrayNotHasKey('email', $body['course']['teachers'][0]);
        $this->assertNull($body['member']);
        $this->assertFalse($body['userFavorited']);
        $this->assertNotContains('private-teacher@example.test', json_encode($body));
    }

    private function dispatch(Request $request, $service, $method)
    {
        $this->container->set('request', $request);
        $response = $this->controller->indexAction($request, $service, $method);
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('*', $response->headers->get('Access-Control-Allow-Origin'));

        return json_decode($response->getContent(), true);
    }

    private function assertErrorResponse($name, array $body)
    {
        $this->assertSame(['error'], array_keys($body));
        $this->assertSame(['name', 'message'], array_keys($body['error']));
        $this->assertSame($name, $body['error']['name']);
        $this->assertNotEmpty($body['error']['message']);
    }

    private function configureRejectedAuthentication(Request $request, $authentication)
    {
        if ('missing' === $authentication) {
            $this->tokenDao->expects($this->never())->method('getByToken');

            return;
        }

        $request->headers->set('token', 'rejected-mobile-token');
        $token = 'expired' === $authentication ? [
            'id' => 1, 'token' => 'rejected-mobile-token', 'userId' => 17,
            'type' => 'mobile_login', 'expiredTime' => 1,
        ] : null;
        $this->tokenDao->expects($this->once())->method('getByToken')->with('rejected-mobile-token')->willReturn($token);
    }

    private function addService($alias, $interface)
    {
        $service = $this->getMockBuilder($interface)->getMock();
        $this->services[$alias] = $service;

        return $service;
    }

    private function configurePublicPresentation()
    {
        $extension = $this->getMockBuilder(WebExtension::class)->disableOriginalConstructor()->setMethods(['getFurl', 'getSetting'])->getMock();
        $extension->method('getFurl')->willReturnCallback(function ($path, $default) {
            return 'https://school.example.test/'.($path ?: $default);
        });
        $extension->method('getSetting')->with('coin')->willReturn([
            'coin_enabled' => 1, 'cash_rate' => 1, 'price_type' => 'RMB', 'coin_name' => 'Coin',
        ]);
        $this->container->set('web.twig.extension', $extension);
    }

    private function teacher()
    {
        return [
            'id' => 17, 'nickname' => 'Public teacher', 'email' => 'private-teacher@example.test',
            'title' => 'Teacher', 'roles' => ['ROLE_USER', 'ROLE_TEACHER'], 'destroyed' => 0, 'locked' => 0,
            'smallAvatar' => '', 'mediumAvatar' => '', 'largeAvatar' => '',
        ];
    }

    private function createUser($id = 0, array $roles = [])
    {
        return (new CurrentUser())->fromArray(['id' => $id, 'roles' => $roles, 'locked' => 0, 'destroyed' => 0]);
    }

    private function installLegacyServiceKernel()
    {
        // TagUtil uses the legacy singleton; restore its previous instance in tearDown.
        $this->serviceKernelProperty = new \ReflectionProperty(ServiceKernel::class, '_instance');
        $this->serviceKernelProperty->setAccessible(true);
        $this->originalServiceKernel = $this->serviceKernelProperty->getValue();
        $kernel = new ServiceKernel();
        $kernel->setBiz($this->biz);
        $this->serviceKernelProperty->setValue(null, $kernel);
    }
}
