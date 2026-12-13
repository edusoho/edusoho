<?php

namespace Tests\Unit\MobileV2;

use Biz\Activity\Service\ActivityService;
use Biz\Classroom\Service\ClassroomService;
use Biz\CloudPlatform\Service\AppService;
use Biz\Course\Dao\CourseMemberDao;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\Impl\MemberServiceImpl;
use Biz\File\Service\UploadFileService;
use Biz\MaterialLib\Service\MaterialLibService;
use Biz\System\Service\SettingService;
use Biz\Task\Service\TaskService;
use Biz\User\CurrentUser;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Topxia\MobileBundleV2\Controller\MobileBaseController;
use Topxia\MobileBundleV2\Processor\Impl\LessonProcessorImpl;

class LessonVideoAccessTest extends \PHPUnit_Framework_TestCase
{
    private $temporaryFiles = [];

    protected function tearDown()
    {
        foreach ($this->temporaryFiles as $path) {
            unlink($path);
        }
        $this->temporaryFiles = [];
        parent::tearDown();
    }

    public function testPaidVideoRejectsAnonymousUsersBeforeMediaOrLearningActivity()
    {
        $fixture = $this->createFixture(['user' => null]);
        $this->expectResolvedLesson($fixture);
        $fixture->courseService->expects($this->never())->method('hasCourseManagerRole');
        $fixture->memberDao->expects($this->never())->method('getByCourseIdAndUserId');
        $this->expectNoMediaOrLearningActivity($fixture);

        $this->assertPermissionDenied($fixture, 'not_login');
    }

    /**
     * @dataProvider ineligibleStudentProvider
     */
    public function testPaidVideoRejectsIneligibleStudents(array $options, $courseChecks, $taskChecks)
    {
        $fixture = $this->createFixture($options);
        $this->expectResolvedLesson($fixture);
        $fixture->memberDao->expects($this->once())->method('getByCourseIdAndUserId')->with(11, 17);
        $fixture->courseService->expects($this->exactly($courseChecks))->method('canLearnCourse')->with(11);
        $fixture->taskService->expects($this->exactly($taskChecks))->method('canLearnTask')->with(101);
        $this->expectNoMediaOrLearningActivity($fixture);

        $this->assertPermissionDenied($fixture);
    }

    public function ineligibleStudentProvider()
    {
        return [
            'not a member' => [['member' => null], 0, 0],
            'locked member' => [['member' => ['locked' => 1]], 0, 0],
            'teacher without a course management grant' => [['member' => ['role' => 'teacher']], 0, 0],
            'expired deadline checked by the real member service' => [['member' => ['deadline' => 1]], 1, 0],
            'learning period has not started' => [['course' => ['expiryStartDate' => PHP_INT_MAX]], 1, 0],
            'failure array must not count as truthy access' => [['courseAccess' => ['code' => 'member.expired', 'msg' => 'PRIVATE-MEDIA']], 1, 0],
            'unpublished course rejected by its accessor' => [['course' => ['status' => 'draft'], 'courseAccess' => ['code' => 'course.unpublished']], 1, 0],
            'task learning rules reject access' => [['taskAccess' => false], 1, 1],
        ];
    }

    /**
     * @dataProvider unavailableCourseProvider
     */
    public function testUnavailableCourseOrTaskStopsBeforeMemberAndMediaQueries(array $options)
    {
        $fixture = $this->createFixture($options);
        $this->expectResolvedLesson($fixture);
        $fixture->memberDao->expects($this->never())->method('getByCourseIdAndUserId');
        $fixture->courseService->expects($this->never())->method('canLearnCourse');
        $this->expectNoMediaOrLearningActivity($fixture);

        $this->assertPermissionDenied($fixture);
    }

    public function unavailableCourseProvider()
    {
        return [
            'unpublished task' => [['task' => ['status' => 'draft']]],
            'closed course' => [['course' => ['status' => 'closed', 'canLearn' => 0]]],
            'closed course set' => [['courseSet' => ['status' => 'closed', 'canLearn' => 0]]],
            'missing course set' => [['courseSet' => null]],
        ];
    }

    /**
     * @dataProvider validStudentProvider
     */
    public function testAuthorizedStudentsReceiveLocalMediaAndStartOnlyTheirServerResolvedTask(array $options, $type)
    {
        $options['parameters'] = ['activityId' => 999, 'targetId' => 999, 'mediaId' => 999, 'userId' => 999];
        $fixture = $this->createFixture($options);
        $this->expectResolvedLesson($fixture);
        $this->expectStudentAuthorization($fixture);
        $path = $this->expectLocalMedia($fixture, true, $type);

        $response = $fixture->processor->getVideoMediaUrl();

        $this->assertLocalResponse($response, $path, $type);
    }

    public function validStudentProvider()
    {
        return [
            'active video learner' => [[], 'video'],
            'active audio learner' => [[], 'audio'],
            'unlimited learner' => [['member' => ['deadline' => 0]], 'video'],
            'enrolled learner of a free task' => [['task' => ['isFree' => 1]], 'video'],
        ];
    }

    /**
     * @dataProvider managerProvider
     */
    public function testAuthorizedManagersCanPreviewDraftMediaWithoutRecordingStudentLearning(array $roles)
    {
        $fixture = $this->createFixture([
            'roles' => $roles, 'manager' => true,
            'course' => ['status' => 'draft', 'canLearn' => 0],
            'task' => ['status' => 'draft'],
            'courseSet' => ['status' => 'draft', 'canLearn' => 0],
        ]);
        $this->expectResolvedLesson($fixture);
        $fixture->courseService->expects($this->once())->method('hasCourseManagerRole')->with(11);
        $fixture->courseService->expects($this->never())->method('canLearnCourse');
        $fixture->memberDao->expects($this->never())->method('getByCourseIdAndUserId');
        $fixture->courseSetService->expects($this->never())->method('getCourseSet');
        $path = $this->expectLocalMedia($fixture, false);

        $this->assertLocalResponse($fixture->processor->getVideoMediaUrl(), $path);
    }

    public function managerProvider()
    {
        return [
            'course teacher' => [['ROLE_USER', 'ROLE_TEACHER']],
            'course administrator' => [['ROLE_USER', 'ROLE_ADMIN']],
        ];
    }

    /**
     * @dataProvider mismatchedResourceProvider
     */
    public function testResourceSubstitutionCannotReachAuthorizationOrMedia(array $options, $courseLookups, $activityLookups)
    {
        $fixture = $this->createFixture($options);
        $fixture->taskService->expects($this->once())->method('getTask')->with($fixture->parameters['lessonId']);
        $fixture->courseService->expects($this->exactly($courseLookups))->method('getCourse');
        $fixture->activityService->expects($this->exactly($activityLookups))->method('getActivity');
        $fixture->courseService->expects($this->never())->method('hasCourseManagerRole');
        $fixture->memberDao->expects($this->never())->method('getByCourseIdAndUserId');
        $this->expectNoMediaOrLearningActivity($fixture);

        $this->assertSame([
            'error' => ['name' => 'not_courseId', 'message' => '课时信息不存在！'],
        ], $fixture->processor->getVideoMediaUrl());
    }

    public function mismatchedResourceProvider()
    {
        return [
            'missing task' => [['task' => null], 0, 0],
            'swapped course parameter' => [['parameters' => ['courseId' => 12]], 0, 0],
            'task belonging to another course' => [['parameters' => ['lessonId' => 102], 'task' => ['id' => 102, 'courseId' => 12]], 0, 0],
            'activity belongs to another course' => [['activity' => ['fromCourseId' => 12]], 1, 1],
            'missing activity' => [['activity' => null], 1, 1],
            'missing course' => [['course' => null], 1, 1],
        ];
    }

    public function testReplacingBothCourseAndTaskIdsStillChecksMembershipInTheRequestedCourse()
    {
        $fixture = $this->createFixture([
            'parameters' => ['courseId' => 12, 'lessonId' => 102],
            'course' => ['id' => 12], 'task' => ['id' => 102, 'courseId' => 12, 'activityId' => 202],
            'activity' => ['id' => 202, 'fromCourseId' => 12], 'member' => null,
        ]);
        $this->expectResolvedLesson($fixture);
        $fixture->courseService->expects($this->once())->method('hasCourseManagerRole')->with(12);
        $fixture->memberDao->expects($this->once())->method('getByCourseIdAndUserId')->with(12, 17);
        $this->expectNoMediaOrLearningActivity($fixture);

        $this->assertPermissionDenied($fixture);
    }

    public function testExpiredVipMembershipCannotUseAnUnlimitedCourseMembership()
    {
        $fixture = $this->createFixture(['member' => ['joinedChannel' => 'vip_join', 'deadline' => 0], 'vipStatus' => 'expired']);
        $this->expectResolvedLesson($fixture);
        $fixture->courseService->expects($this->once())->method('canLearnCourse')->with(11);
        $fixture->appService->expects($this->once())->method('getAppByCode')->with('vip');
        $fixture->vipService->expects($this->once())->method('checkUserVipRight')->with(17, 'course', 11);
        $fixture->taskService->expects($this->never())->method('canLearnTask');
        $this->expectNoMediaOrLearningActivity($fixture);

        $this->assertPermissionDenied($fixture);
    }

    /**
     * @dataProvider invalidClassroomProvider
     */
    public function testInvalidClassroomMembershipCannotReadPaidVideo(array $options, $accessChecks)
    {
        $options['member'] = ['joinedType' => 'classroom', 'classroomId' => 41];
        $fixture = $this->createFixture($options);
        $this->expectResolvedLesson($fixture);
        $fixture->classroomService->expects($this->once())->method('getClassroomMember')->with(41, 17);
        $fixture->classroomService->expects($this->exactly($accessChecks))->method('canLearnClassroom')->with(41);
        $fixture->taskService->expects($this->never())->method('canLearnTask');
        $this->expectNoMediaOrLearningActivity($fixture);

        $this->assertPermissionDenied($fixture);
    }

    public function invalidClassroomProvider()
    {
        return [
            'membership removed' => [['classroomMember' => null], 0],
            'membership locked' => [['classroomMember' => ['locked' => 1]], 0],
            'classroom access expired' => [['classroomAccess' => ['code' => 'member.expired', 'msg' => 'PRIVATE-MEDIA']], 1],
        ];
    }

    public function testAuthorizedClassroomStudentCanStillWatchVideo()
    {
        $fixture = $this->createFixture(['member' => ['joinedType' => 'classroom', 'classroomId' => 41]]);
        $this->expectResolvedLesson($fixture);
        $this->expectStudentAuthorization($fixture);
        $fixture->classroomService->expects($this->once())->method('getClassroomMember')->with(41, 17);
        $fixture->classroomService->expects($this->once())->method('canLearnClassroom')->with(41);
        $path = $this->expectLocalMedia($fixture, true);

        $this->assertLocalResponse($fixture->processor->getVideoMediaUrl(), $path);
    }

    /**
     * @dataProvider freePreviewProvider
     */
    public function testPublicFreePreviewsDoNotRecordStudentLearning(array $options)
    {
        $fixture = $this->createFixture(array_merge(['user' => null, 'task' => ['isFree' => 1]], $options));
        $this->expectResolvedLesson($fixture);
        $fixture->taskService->expects($this->never())->method('canLearnTask');
        $path = $this->expectLocalMedia($fixture, false);

        $this->assertLocalResponse($fixture->processor->getVideoMediaUrl(), $path);
    }

    public function freePreviewProvider()
    {
        return [
            'anonymous preview enabled' => [[]],
            'course set taken off sale retains public preview' => [['courseSet' => ['status' => 'unpublished']]],
            'logged in non-member may preview even when anonymous preview is off' => [[
                'user' => $this->createUser(), 'member' => null, 'anonymousPreview' => 0,
            ]],
            'expired student retains only the public free preview' => [[
                'user' => $this->createUser(), 'member' => ['deadline' => 1],
            ]],
        ];
    }

    /**
     * @dataProvider forbiddenFreePreviewProvider
     */
    public function testFreePreviewStillRequiresItsPublicAvailabilityRules(array $options)
    {
        $fixture = $this->createFixture(array_merge(['user' => null, 'task' => ['isFree' => 1]], $options));
        $this->expectResolvedLesson($fixture);
        $this->expectNoMediaOrLearningActivity($fixture);

        $this->assertPermissionDenied($fixture, 'not_login');
    }

    public function forbiddenFreePreviewProvider()
    {
        return [
            'anonymous preview disabled' => [['anonymousPreview' => 0]],
            'draft free task' => [['task' => ['isFree' => 1, 'status' => 'draft']]],
            'draft course' => [['course' => ['status' => 'draft']]],
            'closed course' => [['course' => ['status' => 'closed']]],
            'draft course set' => [['courseSet' => ['status' => 'draft']]],
            'closed course set' => [['courseSet' => ['status' => 'closed']]],
        ];
    }

    /**
     * @dataProvider permissionExceptionProvider
     */
    public function testPermissionExceptionsCannotLeakMediaOrFallThroughToFreePreview($throwAt, array $options)
    {
        $options['throwAt'] = $throwAt;
        $options['task'] = ['isFree' => 1];
        $fixture = $this->createFixture($options);
        $this->expectResolvedLesson($fixture);
        list($service, $method) = $fixture->permissionCalls[$throwAt];
        $service->expects($this->once())->method($method);
        $this->expectNoMediaOrLearningActivity($fixture);

        $this->assertPermissionDenied($fixture, null === $fixture->user ? 'not_login' : 'not_student');
    }

    public function permissionExceptionProvider()
    {
        return [
            ['manager', []],
            ['courseSet', []],
            ['member', []],
            ['courseAccess', []],
            ['taskAccess', []],
            ['vip', ['member' => ['joinedChannel' => 'vip_join']]],
            ['classroomMember', ['member' => ['joinedType' => 'classroom', 'classroomId' => 41]]],
            ['classroomAccess', ['member' => ['joinedType' => 'classroom', 'classroomId' => 41]]],
            ['anonymousPreview', ['user' => null]],
        ];
    }

    public function testAuthorizedCloudVideoKeepsItsExistingResponseAfterPermissionChecks()
    {
        $fixture = $this->createFixture();
        $this->expectResolvedLesson($fixture);
        $this->expectStudentAuthorization($fixture);
        $fixture->courseService->expects($this->once())->method('convertTasks')->with([$fixture->task], $fixture->course)->willReturn([$fixture->lesson]);
        $fixture->taskService->expects($this->once())->method('startTask')->with(101);
        $file = ['id' => 301, 'storage' => 'cloud', 'type' => 'video', 'status' => 'ok', 'metas' => ['hd' => ['key' => 'private-key']], 'globalId' => 'private-global-id'];
        $fixture->uploadFileService->expects($this->once())->method('getFile')->with(301)->willReturn($file);
        $fixture->uploadFileService->expects($this->once())->method('getFullFile')->with(301)->willReturn($file);
        $fixture->controller->expects($this->once())->method('getUserToken');
        $fixture->materialLibService->expects($this->once())->method('player')->with('private-global-id')
            ->willReturn(['url' => 'https://media.example.test/private?token=signed']);
        $fixture->processor->expects($this->once())->method('curlRequest')->with('GET', 'https://media.example.test/private?token=signed', null)
            ->willReturn('PRIVATE-MEDIA');

        $response = $fixture->processor->getVideoMediaUrl();

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('PRIVATE-MEDIA', $response->getContent());
    }

    public function testAuthorizedExternalVideoKeepsItsMediaUri()
    {
        $fixture = $this->createFixture(['lesson' => ['mediaSource' => 'bilibili', 'mediaUri' => 'https://player.example.test/authorized-video']]);
        $this->expectResolvedLesson($fixture);
        $this->expectStudentAuthorization($fixture);
        $fixture->courseService->expects($this->once())->method('convertTasks')->with([$fixture->task], $fixture->course)->willReturn([$fixture->lesson]);
        $fixture->taskService->expects($this->once())->method('startTask')->with(101);
        $fixture->controller->expects($this->once())->method('getUserToken');
        $fixture->uploadFileService->expects($this->never())->method('getFile');
        $fixture->uploadFileService->expects($this->never())->method('getFullFile');
        $fixture->materialLibService->expects($this->never())->method('player');
        $fixture->processor->expects($this->never())->method('curlRequest');

        $this->assertSame('https://player.example.test/authorized-video', $fixture->processor->getVideoMediaUrl());
    }

    private function expectResolvedLesson($fixture)
    {
        $fixture->taskService->expects($this->once())->method('getTask')->with($fixture->parameters['lessonId']);
        $fixture->courseService->expects($this->once())->method('getCourse')->with($fixture->task['courseId']);
        $fixture->activityService->expects($this->once())->method('getActivity')->with($fixture->task['activityId']);
    }

    private function expectStudentAuthorization($fixture)
    {
        $fixture->courseService->expects($this->once())->method('hasCourseManagerRole')->with(11);
        $fixture->courseSetService->expects($this->once())->method('getCourseSet')->with(21);
        $fixture->memberDao->expects($this->once())->method('getByCourseIdAndUserId')->with(11, 17);
        $fixture->courseService->expects($this->once())->method('canLearnCourse')->with(11);
        $fixture->taskService->expects($this->once())->method('canLearnTask')->with(101);
    }

    private function expectNoMediaOrLearningActivity($fixture)
    {
        $fixture->courseService->expects($this->never())->method('convertTasks');
        $fixture->taskService->expects($this->never())->method('startTask');
        $fixture->uploadFileService->expects($this->never())->method('getFile');
        $fixture->uploadFileService->expects($this->never())->method('getFullFile');
        $fixture->materialLibService->expects($this->never())->method('player');
        $fixture->controller->expects($this->never())->method('getUserToken');
        $fixture->processor->expects($this->never())->method('curlRequest');
    }

    private function expectLocalMedia($fixture, $startLearning, $type = 'video')
    {
        $path = tempnam(sys_get_temp_dir(), 'edusoho-video-access-');
        $this->temporaryFiles[] = $path;
        file_put_contents($path, 'PRIVATE-MEDIA');
        $fixture->courseService->expects($this->once())->method('convertTasks')->with([$fixture->task], $fixture->course)->willReturn([$fixture->lesson]);
        $fixture->taskService->expects($startLearning ? $this->once() : $this->never())->method('startTask')->with($fixture->task['id']);
        $fixture->uploadFileService->expects($this->once())->method('getFile')->with(301)->willReturn([
            'id' => 301, 'storage' => 'local', 'type' => $type, 'ext' => 'video' === $type ? 'mp4' : 'mp3', 'fullpath' => $path,
        ]);
        $fixture->uploadFileService->expects($this->never())->method('getFullFile');
        $fixture->materialLibService->expects($this->never())->method('player');
        $fixture->controller->expects($this->never())->method('getUserToken');
        $fixture->processor->expects($this->never())->method('curlRequest');

        return $path;
    }

    private function assertLocalResponse($response, $path, $type = 'video')
    {
        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame($path, $response->getFile()->getPathname());
        $this->assertSame('PRIVATE-MEDIA', file_get_contents($response->getFile()->getPathname()));
        $this->assertSame('video' === $type ? 'video/mp4' : 'audio/mpeg', $response->headers->get('Content-Type'));
        $this->assertSame(200, $response->getStatusCode());
    }

    private function assertPermissionDenied($fixture, $error = 'not_student')
    {
        $this->assertSame([
            'error' => ['name' => $error, 'message' => '无权访问该课时！'],
        ], $fixture->processor->getVideoMediaUrl());
    }

    private function createFixture(array $options = [])
    {
        $fixture = new \stdClass();
        $fixture->parameters = array_merge(['courseId' => 11, 'lessonId' => 101], isset($options['parameters']) ? $options['parameters'] : []);
        $fixture->user = array_key_exists('user', $options) ? $options['user'] : $this->createUser(isset($options['roles']) ? $options['roles'] : ['ROLE_USER']);
        $fixture->course = $this->record($options, 'course', [
            'id' => 11, 'courseSetId' => 21, 'status' => 'published', 'canLearn' => 1, 'expiryStartDate' => time() - 86400,
        ]);
        $fixture->task = $this->record($options, 'task', ['id' => 101, 'courseId' => 11, 'activityId' => 201, 'status' => 'published', 'isFree' => 0]);
        $fixture->activity = $this->record($options, 'activity', ['id' => 201, 'fromCourseId' => 11]);
        $fixture->courseSet = $this->record($options, 'courseSet', ['id' => 21, 'canLearn' => 1, 'status' => 'published']);
        $fixture->member = $this->record($options, 'member', [
            'id' => 31, 'userId' => 17, 'courseId' => 11, 'role' => 'student', 'locked' => 0, 'deadline' => time() + 3600,
            'joinedChannel' => 'buy_join', 'joinedType' => 'course', 'classroomId' => 0,
        ]);
        $fixture->lesson = $this->record($options, 'lesson', [
            'id' => 101, 'mediaSource' => 'self', 'mediaId' => 301, 'mediaUri' => 'https://media.example.test/private',
            'type' => 'video', 'length' => 0, 'createdTime' => 1, 'content' => 'PRIVATE-MEDIA',
        ]);
        $fixture->courseService = $this->getMockBuilder(CourseService::class)->getMock();
        $fixture->courseService->method('getCourse')->willReturn($fixture->course);
        $fixture->taskService = $this->getMockBuilder(TaskService::class)->getMock();
        $fixture->taskService->method('getTask')->willReturn($fixture->task);
        $fixture->activityService = $this->getMockBuilder(ActivityService::class)->getMock();
        $fixture->activityService->method('getActivity')->willReturn($fixture->activity);
        $fixture->courseSetService = $this->getMockBuilder(CourseSetService::class)->getMock();
        $fixture->memberDao = $this->getMockBuilder(CourseMemberDao::class)->getMock();
        $fixture->appService = $this->getMockBuilder(AppService::class)->getMock();
        $fixture->appService->method('getAppByCode')->willReturn(['code' => 'vip']);
        // Vip is optional in this checkout; the real member service still performs its right check.
        $fixture->vipService = $this->getMockBuilder('stdClass')->setMethods(['checkUserVipRight'])->getMock();
        $fixture->classroomService = $this->getMockBuilder(ClassroomService::class)->getMock();
        $fixture->classroomService->method('getClassroom')->willReturn(['id' => 41]);
        $fixture->settingService = $this->getMockBuilder(SettingService::class)->getMock();
        $fixture->uploadFileService = $this->getMockBuilder(UploadFileService::class)->getMock();
        $fixture->materialLibService = $this->getMockBuilder(MaterialLibService::class)->getMock();
        $fixture->memberService = $this->getMockBuilder(MemberServiceImpl::class)->disableOriginalConstructor()
            ->setMethods(['getMemberDao', 'getAppService', 'getVipService', 'getClassroomService'])->getMock();
        $fixture->memberService->method('getMemberDao')->willReturn($fixture->memberDao);
        $fixture->memberService->method('getAppService')->willReturn($fixture->appService);
        $fixture->memberService->method('getVipService')->willReturn($fixture->vipService);
        $fixture->memberService->method('getClassroomService')->willReturn($fixture->classroomService);
        $fixture->permissionCalls = [
            'manager' => [$fixture->courseService, 'hasCourseManagerRole'],
            'courseSet' => [$fixture->courseSetService, 'getCourseSet'],
            'member' => [$fixture->memberDao, 'getByCourseIdAndUserId'],
            'courseAccess' => [$fixture->courseService, 'canLearnCourse'],
            'taskAccess' => [$fixture->taskService, 'canLearnTask'],
            'vip' => [$fixture->vipService, 'checkUserVipRight'],
            'classroomMember' => [$fixture->classroomService, 'getClassroomMember'],
            'classroomAccess' => [$fixture->classroomService, 'canLearnClassroom'],
            'anonymousPreview' => [$fixture->settingService, 'node'],
        ];
        $permissionResults = [
            'manager' => !empty($options['manager']), 'courseSet' => $fixture->courseSet, 'member' => $fixture->member,
            'courseAccess' => isset($options['courseAccess']) ? $options['courseAccess'] : ['code' => 'success'],
            'taskAccess' => array_key_exists('taskAccess', $options) ? $options['taskAccess'] : true,
            'vip' => isset($options['vipStatus']) ? $options['vipStatus'] : 'ok',
            'classroomMember' => $this->record($options, 'classroomMember', ['id' => 51, 'userId' => 17, 'locked' => 0]),
            'classroomAccess' => isset($options['classroomAccess']) ? $options['classroomAccess'] : ['code' => 'success'],
            'anonymousPreview' => isset($options['anonymousPreview']) ? $options['anonymousPreview'] : 1,
        ];
        foreach ($fixture->permissionCalls as $key => $call) {
            $stub = $call[0]->method($call[1]);
            if (isset($options['throwAt']) && $key === $options['throwAt']) {
                $stub->willThrowException(new \RuntimeException('PRIVATE-MEDIA https://media.example.test/private'));
            } else {
                $stub->willReturn($permissionResults[$key]);
            }
        }
        $fixture->controller = $this->getMockBuilder(MobileBaseController::class)->setMethods([
            'getService', 'getCourseSetService', 'getUploadFileService', 'getMaterialLibService', 'getUserToken',
        ])->getMock();
        $fixture->controller->method('getService')->willReturnMap([
            ['Course:CourseService', $fixture->courseService], ['Course:MemberService', $fixture->memberService],
            ['Task:TaskService', $fixture->taskService], ['Activity:ActivityService', $fixture->activityService],
            ['File:UploadFileService', $fixture->uploadFileService], ['System:SettingService', $fixture->settingService],
            ['Classroom:ClassroomService', $fixture->classroomService],
        ]);
        $fixture->controller->method('getCourseSetService')->willReturn($fixture->courseSetService);
        $fixture->controller->method('getUploadFileService')->willReturn($fixture->uploadFileService);
        $fixture->controller->method('getMaterialLibService')->willReturn($fixture->materialLibService);
        $fixture->controller->method('getUserToken')->willReturn(['userId' => 17, 'token' => 'mobile-token']);
        $fixture->processor = $this->getMockBuilder(LessonProcessorImpl::class)->disableOriginalConstructor()
            ->setMethods(['getAuthenticatedUser', 'curlRequest'])->getMock();
        $fixture->processor->expects($this->once())->method('getAuthenticatedUser')->willReturn($fixture->user);
        $fixture->processor->controller = $fixture->controller;
        $fixture->processor->request = Request::create('https://school.example.test/mapi_v2/Lesson/getVideoMediaUrl', 'GET', $fixture->parameters);

        return $fixture;
    }

    private function record(array $options, $key, array $defaults)
    {
        if (array_key_exists($key, $options) && null === $options[$key]) {
            return null;
        }

        return array_merge($defaults, isset($options[$key]) ? $options[$key] : []);
    }

    private function createUser(array $roles = ['ROLE_USER'])
    {
        $user = new CurrentUser();

        return $user->fromArray(['id' => 17, 'roles' => $roles, 'locked' => 0, 'destroyed' => 0]);
    }
}
