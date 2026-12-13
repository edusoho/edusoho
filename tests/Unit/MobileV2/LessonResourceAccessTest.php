<?php

namespace Tests\Unit\MobileV2;

use Biz\Accessor\AccessorInterface;
use Biz\Activity\Service\ActivityService;
use Biz\Classroom\Service\ClassroomService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MaterialService;
use Biz\Course\Service\MemberService;
use Biz\File\Service\UploadFileService;
use Biz\Task\Service\TaskService;
use Biz\User\CurrentUser;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Topxia\MobileBundleV2\Controller\MobileBaseController;
use Topxia\MobileBundleV2\Processor\Impl\LessonProcessorImpl;

class LessonResourceAccessTest extends \PHPUnit_Framework_TestCase
{
    private $activityService;
    private $classroomService;
    private $courseService;
    private $courseSetService;
    private $materialService;
    private $memberService;
    private $taskService;
    private $uploadFileService;
    private $temporaryFiles = [];

    protected function setUp()
    {
        $this->activityService = $this->getMockBuilder(ActivityService::class)->getMock();
        $this->classroomService = $this->getMockBuilder(ClassroomService::class)->getMock();
        $this->courseService = $this->getMockBuilder(CourseService::class)->getMock();
        $this->courseSetService = $this->getMockBuilder(CourseSetService::class)->getMock();
        $this->materialService = $this->getMockBuilder(MaterialService::class)->getMock();
        $this->memberService = $this->getMockBuilder(MemberService::class)->getMock();
        $this->taskService = $this->getMockBuilder(TaskService::class)->getMock();
        $this->uploadFileService = $this->getMockBuilder(UploadFileService::class)->getMock();
    }

    protected function tearDown()
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * @dataProvider protectedActionProvider
     */
    public function testAuthenticationIsRequiredBeforeAnyResourceLookup($action, array $parameters)
    {
        $processor = $this->createProcessor($parameters, false);
        foreach (['getActivityService', 'getCourseService', 'getMaterialService', 'getTaskService', 'getUploadFileService'] as $method) {
            $processor->expects($this->never())->method($method);
        }
        $processor->controller->expects($this->never())->method('getMaterialService');
        $processor->controller->expects($this->never())->method('getUploadFileService');

        $this->assertSame([
            'error' => ['name' => 'not_login', 'message' => '您尚未登录！'],
        ], $processor->$action());
    }

    public function protectedActionProvider()
    {
        return [
            'local video' => ['getLocalVideo', ['targetId' => 501]],
            'lesson materials' => ['getLessonMaterial', ['lessonId' => 201]],
        ];
    }

    /**
     * @dataProvider invalidResourceIdProvider
     */
    public function testInvalidIdsDoNotResolveResources($action, array $parameters, $errorName)
    {
        $processor = $this->createProcessor($parameters);
        $this->activityService->expects($this->never())->method('getActivity');
        $this->uploadFileService->expects($this->never())->method('getFile');
        $this->materialService->expects($this->never())->method('searchMaterials');
        $this->uploadFileService->expects($this->never())->method('findFilesByIds');

        $this->assertErrorOnly($errorName, $processor->$action());
    }

    public function invalidResourceIdProvider()
    {
        return [
            'zero file id' => ['getLocalVideo', ['targetId' => 0], 'error'],
            'file id numeric prefix' => ['getLocalVideo', ['targetId' => '501secret'], 'error'],
            'file id array' => ['getLocalVideo', ['targetId' => [501]], 'error'],
            'zero lesson id cannot select unattached materials' => ['getLessonMaterial', ['lessonId' => 0], 'not_courseId'],
            'lesson id numeric prefix' => ['getLessonMaterial', ['lessonId' => '201secret'], 'not_courseId'],
            'lesson id array' => ['getLessonMaterial', ['lessonId' => [201]], 'not_courseId'],
        ];
    }

    /**
     * @dataProvider unsupportedLocalFileProvider
     */
    public function testLocalVideoRejectsMissingOrNonLocalMedia($fileFields)
    {
        $processor = $this->createProcessor(['targetId' => 501]);
        $file = null === $fileFields ? null : $this->createFile($fileFields);
        $this->uploadFileService->expects($this->once())->method('getFile')->with(501)->willReturn($file);
        $this->materialService->expects($this->never())->method('searchMaterials');

        $this->assertErrorOnly('error', $processor->getLocalVideo());
    }

    public function unsupportedLocalFileProvider()
    {
        return [
            'missing file' => [null],
            'cloud video' => [['storage' => 'cloud']],
            'local document' => [['type' => 'document']],
            'local image' => [['type' => 'image']],
        ];
    }

    public function testLocalVideoCannotUseUploadTargetOrClientIdsWithoutAnActualBinding()
    {
        $processor = $this->createProcessor(['targetId' => 501, 'courseId' => 999, 'lessonId' => 777]);
        $this->bindLocalFile($this->createFile(['targetId' => 999]), [], []);
        $this->activityService->expects($this->never())->method('findActivities');
        $this->courseService->expects($this->never())->method('getCourse');
        $this->taskService->expects($this->never())->method('getTaskByCourseIdAndActivityId');

        $this->assertErrorOnly('not_student', $processor->getLocalVideo());
    }

    public function testLocalVideoOnlyConsidersCourseActivityBindingsForTheRequestedFile()
    {
        $processor = $this->createProcessor(['targetId' => 501]);
        $file = $this->createFile();
        $this->uploadFileService->expects($this->once())->method('getFile')->with(501)->willReturn($file);
        $otherBindings = [
            $this->createBinding(['source' => 'coursematerial']),
            $this->createBinding(['type' => 'openCourse']),
            $this->createBinding(['fileId' => 502]),
        ];
        $this->materialService->expects($this->once())->method('searchMaterials')
            ->with(['fileId' => 501, 'source' => 'courseactivity', 'type' => 'course'], ['id' => 'ASC'], 0, PHP_INT_MAX)
            ->willReturnCallback(function ($conditions) use ($otherBindings) {
                return $this->filterRows($otherBindings, $conditions);
            });
        $this->activityService->expects($this->never())->method('findActivities');
        $this->courseService->expects($this->never())->method('hasCourseManagerRole');

        $this->assertErrorOnly('not_student', $processor->getLocalVideo());
    }

    /**
     * @dataProvider staleActivityBindingProvider
     */
    public function testLocalVideoRejectsStaleOrUnrelatedActivityReferences($activityFields)
    {
        $processor = $this->createProcessor(['targetId' => 501]);
        $activities = null === $activityFields ? [] : [$this->createActivity($activityFields)];
        $this->bindLocalFile($this->createFile(), [$this->createBinding()], $activities);
        $this->taskService->expects($this->never())->method('getTaskByCourseIdAndActivityId');
        $this->courseService->expects($this->never())->method('getCourse');

        $this->assertErrorOnly('not_student', $processor->getLocalVideo());
    }

    public function staleActivityBindingProvider()
    {
        return [
            'removed activity' => [null],
            'activity belongs to another course' => [['fromCourseId' => 102]],
            'activity now uses another file' => [['ext' => ['mediaSource' => 'self', 'mediaId' => 502]]],
            'external media cannot authorize a local file' => [['ext' => ['mediaSource' => 'youku', 'mediaId' => 501]]],
            'non-media activity' => [['mediaType' => 'document']],
            'missing media metadata' => [['ext' => []]],
        ];
    }

    /**
     * @dataProvider mismatchedLessonProvider
     */
    public function testResourceRequiresTheActualTaskAndCourseForItsActivity($action, $taskFields, $courseFields)
    {
        $processor = $this->createProcessor(['targetId' => 501, 'lessonId' => 201]);
        $activity = $this->createActivity();
        $task = null === $taskFields ? null : $this->createTask($taskFields);
        $course = null === $courseFields ? null : $this->createCourse($courseFields);
        if ('getLocalVideo' === $action) {
            $this->bindLocalFile($this->createFile(), [$this->createBinding()], [$activity]);
        } else {
            $this->activityService->expects($this->once())->method('getActivity')->with(201)->willReturn($activity);
            $this->materialService->expects($this->never())->method('searchMaterials');
        }
        $this->bindTaskAndCourse($activity, $task, $course);
        $this->courseService->expects($this->never())->method('hasCourseManagerRole');
        $this->uploadFileService->expects($this->never())->method('findFilesByIds');

        $this->assertErrorOnly('getLocalVideo' === $action ? 'not_student' : 'not_courseId', $processor->$action());
    }

    public function mismatchedLessonProvider()
    {
        $cases = [];
        foreach (['getLocalVideo', 'getLessonMaterial'] as $action) {
            $cases[$action.' missing task'] = [$action, null, []];
            $cases[$action.' missing course'] = [$action, [], null];
            $cases[$action.' task in another course'] = [$action, ['courseId' => 102], []];
            $cases[$action.' same-number task in another activity'] = [$action, ['id' => 201, 'activityId' => 202], []];
        }

        return $cases;
    }

    public function testLessonMaterialsRejectMissingActivitiesBeforeQueryingMaterials()
    {
        $processor = $this->createProcessor(['lessonId' => 201]);
        $this->activityService->expects($this->once())->method('getActivity')->with(201)->willReturn(null);
        $this->taskService->expects($this->never())->method('getTaskByCourseIdAndActivityId');
        $this->materialService->expects($this->never())->method('searchMaterials');
        $this->uploadFileService->expects($this->never())->method('findFilesByIds');

        $this->assertErrorOnly('not_courseId', $processor->getLessonMaterial());
    }

    /**
     * @dataProvider deniedAccessProvider
     */
    public function testDeniedAccessCannotReadFileContentOrMaterialLinks($action, array $permissions, array $courseFields, array $taskFields)
    {
        // These supplied associations must not override the resource's real course.
        $processor = $this->createProcessor(['targetId' => 501, 'lessonId' => 201, 'courseId' => 999, 'taskId' => 777]);
        $activity = $this->createActivity();
        $course = $this->createCourse($courseFields);
        $task = $this->createTask($taskFields);
        if ('getLocalVideo' === $action) {
            // A nonexistent path also makes accidental binary output fail this test.
            $this->bindLocalFile($this->createFile(), [$this->createBinding()], [$activity]);
        } else {
            $this->activityService->expects($this->once())->method('getActivity')->with(201)->willReturn($activity);
            $processor->controller->expects($this->never())->method('getMaterialService');
            $processor->controller->expects($this->never())->method('getUploadFileService');
            $this->materialService->expects($this->never())->method('searchMaterials');
        }
        $this->bindTaskAndCourse($activity, $task, $course);
        $this->configureAccess($course, $task, $permissions);
        $this->uploadFileService->expects($this->never())->method('findFilesByIds');

        $this->assertErrorOnly('not_student', $processor->$action());
    }

    public function deniedAccessProvider()
    {
        $denials = [
            'not a member' => [['member' => null], [], []],
            'expired membership' => [['nonExpired' => false], [], []],
            'locked membership' => [['memberFields' => ['locked' => 1]], [], []],
            'course learning permission denied' => [['courseAccess' => 'course.expired']],
            'task learning permission denied' => [['taskAccess' => false]],
            'permission service exception' => [['throwPermissionException' => true]],
            'unpublished task' => [[], [], ['status' => 'unpublished']],
            'course cannot be learned' => [[], ['canLearn' => 0]],
            'course set cannot be learned' => [['courseSetFields' => ['canLearn' => 0]]],
            'classroom membership locked' => [['memberFields' => ['joinedType' => 'classroom', 'classroomId' => 801], 'classroomMember' => ['locked' => 1]]],
            'classroom learning permission expired' => [['memberFields' => ['joinedType' => 'classroom', 'classroomId' => 801], 'classroomAccess' => 'classroom.expired']],
        ];
        $cases = [];
        foreach (['getLocalVideo', 'getLessonMaterial'] as $action) {
            foreach ($denials as $name => $denial) {
                $cases[$action.' '.$name] = [$action, $denial[0], isset($denial[1]) ? $denial[1] : [], isset($denial[2]) ? $denial[2] : []];
            }
        }
        $cases['free preview does not grant material access'] = ['getLessonMaterial', ['member' => null], [], ['isFree' => 1]];

        return $cases;
    }

    /**
     * @dataProvider authorizedLocalMediaProvider
     */
    public function testLocalMediaReturnsTheAuthorizedBinaryWithItsMimeType($mediaType, $extension, $mimeType, array $permissions)
    {
        $processor = $this->createProcessor(['targetId' => 501, 'courseId' => 999, 'lessonId' => 777]);
        $file = $this->createTemporaryMedia($mediaType, $extension);
        $activity = $this->createActivity([
            'mediaType' => $mediaType,
            'ext' => 'audio' === $mediaType ? ['mediaId' => 501] : ['mediaSource' => 'self', 'mediaId' => 501],
        ]);
        $course = $this->createCourse();
        $task = $this->createTask(['isFree' => !empty($permissions['preview']) ? 1 : 0]);
        $this->bindLocalFile($file, [$this->createBinding()], [$activity]);
        $this->bindTaskAndCourse($activity, $task, $course);
        $this->configureAccess($course, $task, $permissions);
        $this->taskService->expects($this->never())->method('startTask');

        $response = $processor->getLocalVideo();

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($file['fullpath'], $response->getFile()->getPathname());
        $this->assertSame($mimeType, $response->headers->get('Content-Type'));
        $this->assertSame("private media\0payload", $this->captureBinaryResponse($response));
    }

    public function authorizedLocalMediaProvider()
    {
        return [
            'student video' => ['video', 'mp4', 'video/mp4', []],
            'student audio' => ['audio', 'mp3', 'audio/mpeg', []],
            'course manager without student membership' => ['video', 'mp4', 'video/mp4', ['manager' => true, 'member' => null]],
            'authenticated free preview' => ['video', 'mp4', 'video/mp4', ['preview' => true, 'member' => null]],
        ];
    }

    public function testSharedLocalFileMayUseALaterAuthorizedCourseReference()
    {
        $processor = $this->createProcessor(['targetId' => 501, 'courseId' => 999, 'lessonId' => 777]);
        $file = $this->createTemporaryMedia('video', 'mp4');
        $firstActivity = $this->createActivity();
        $secondActivity = $this->createActivity(['id' => 202, 'fromCourseId' => 102]);
        $firstTask = $this->createTask();
        $secondTask = $this->createTask(['id' => 302, 'courseId' => 102, 'activityId' => 202]);
        $firstCourse = $this->createCourse();
        $secondCourse = $this->createCourse(['id' => 102, 'courseSetId' => 402]);
        $this->bindLocalFile($file, [
            $this->createBinding(),
            $this->createBinding(['id' => 602, 'courseId' => 102, 'lessonId' => 202]),
        ], [$firstActivity, $secondActivity]);
        $this->taskService->expects($this->never())->method('getTask');
        $this->taskService->expects($this->exactly(2))->method('getTaskByCourseIdAndActivityId')
            ->withConsecutive([101, 201], [102, 202])->willReturnOnConsecutiveCalls($firstTask, $secondTask);
        $this->courseService->expects($this->exactly(2))->method('getCourse')
            ->withConsecutive([101], [102])->willReturnOnConsecutiveCalls($firstCourse, $secondCourse);
        $this->courseService->method('hasCourseManagerRole')->willReturn(false);
        $this->courseSetService->method('getCourseSet')->willReturn(['status' => 'published', 'canLearn' => 1]);
        $member = $this->createMember(['courseId' => 102]);
        $this->memberService->expects($this->exactly(2))->method('getCourseMember')
            ->withConsecutive([101, 17], [102, 17])->willReturnOnConsecutiveCalls(null, $member);
        $this->courseService->expects($this->once())->method('canLearnCourse')->with(102)
            ->willReturn(['code' => AccessorInterface::SUCCESS]);
        $this->memberService->expects($this->once())->method('isMemberNonExpired')->with($secondCourse, $member)->willReturn(true);
        $this->taskService->expects($this->once())->method('canLearnTask')->with(302)->willReturn(true);

        $response = $processor->getLocalVideo();

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame("private media\0payload", $this->captureBinaryResponse($response));
    }

    /**
     * @dataProvider authorizedMaterialUserProvider
     */
    public function testMaterialResponseKeepsActivityIdScopePaginationAndExternalLinks($manager)
    {
        $processor = $this->createProcessor(['lessonId' => 201, 'courseId' => 999, 'taskId' => 201, 'start' => '2', 'limit' => '3']);
        $activity = $this->createActivity();
        // Activity 201 is task 301; a different task numbered 201 must never be used.
        $task = $this->createTask();
        $course = $this->createCourse();
        $this->activityService->expects($this->once())->method('getActivity')->with(201)->willReturn($activity);
        $this->bindTaskAndCourse($activity, $task, $course);
        $this->configureAccess($course, $task, ['manager' => $manager, 'member' => $manager ? null : $this->createMember()]);
        $materials = [
            $this->createBinding(['source' => 'coursematerial', 'title' => 'Course handout', 'createdTime' => 1470000000, 'link' => '']),
            $this->createBinding(['id' => 602, 'source' => 'coursematerial', 'fileId' => 0, 'title' => 'External resource', 'createdTime' => 1470000001, 'link' => 'https://example.test/private-lesson-resource']),
        ];
        $otherMaterials = [
            $this->createBinding(['id' => 603, 'source' => 'courseactivity']),
            $this->createBinding(['id' => 604, 'source' => 'coursematerial', 'type' => 'openCourse']),
            $this->createBinding(['id' => 605, 'source' => 'coursematerial', 'courseId' => 102]),
            $this->createBinding(['id' => 606, 'source' => 'coursematerial', 'lessonId' => 202]),
        ];
        $this->materialService->expects($this->once())->method('searchMaterials')
            ->with(['courseId' => 101, 'lessonId' => 201, 'source' => 'coursematerial', 'type' => 'course'], ['createdTime' => 'DESC'], 0, 1000)
            ->willReturnCallback(function ($conditions) use ($materials, $otherMaterials) {
                return $this->filterRows(array_merge($materials, $otherMaterials), $conditions);
            });
        $this->uploadFileService->expects($this->once())->method('findFilesByIds')->with([501, 0])
            ->willReturn([['id' => 501, 'type' => 'document']]);
        $materials[0]['createdTime'] = date('c', 1470000000);
        $materials[0]['fileMime'] = 'document';
        $materials[1]['createdTime'] = date('c', 1470000001);
        $materials[1]['fileMime'] = '';

        $this->assertSame([
            'start' => 2,
            'limit' => 3,
            'total' => 1000,
            'data' => $materials,
        ], $processor->getLessonMaterial());
    }

    public function authorizedMaterialUserProvider()
    {
        return [
            'student' => [false],
            'course manager' => [true],
        ];
    }

    private function createProcessor(array $parameters, $authenticated = true)
    {
        $services = [
            'getActivityService' => $this->activityService,
            'getCourseService' => $this->courseService,
            'getCourseMemberService' => $this->memberService,
            'getMaterialService' => $this->materialService,
            'getTaskService' => $this->taskService,
            'getUploadFileService' => $this->uploadFileService,
        ];
        $processor = $this->getMockBuilder(LessonProcessorImpl::class)->disableOriginalConstructor()
            ->setMethods(array_merge(['getAuthenticatedUser'], array_keys($services)))->getMock();
        foreach ($services as $method => $service) {
            $processor->method($method)->willReturn($service);
        }
        $user = $authenticated ? (new CurrentUser())->fromArray(['id' => 17]) : null;
        $processor->expects($this->once())->method('getAuthenticatedUser')->willReturn($user);
        $processor->request = Request::create('/mapi_v2/Lesson', 'GET', $parameters);
        $processor->controller = $this->getMockBuilder(MobileBaseController::class)->disableOriginalConstructor()
            ->setMethods(['getCourseSetService', 'getMaterialService', 'getUploadFileService', 'getService'])->getMock();
        $processor->controller->method('getCourseSetService')->willReturn($this->courseSetService);
        $processor->controller->method('getMaterialService')->willReturn($this->materialService);
        $processor->controller->method('getUploadFileService')->willReturn($this->uploadFileService);
        $processor->controller->method('getService')->with('Classroom:ClassroomService')->willReturn($this->classroomService);

        return $processor;
    }

    private function bindLocalFile(array $file, array $bindings, array $activities)
    {
        $this->uploadFileService->expects($this->once())->method('getFile')->with($file['id'])->willReturn($file);
        $this->materialService->expects($this->once())->method('searchMaterials')
            ->with(['fileId' => $file['id'], 'source' => 'courseactivity', 'type' => 'course'], ['id' => 'ASC'], 0, PHP_INT_MAX)
            ->willReturn($bindings);
        if ($bindings) {
            $this->activityService->expects($this->once())->method('findActivities')
                ->with(array_column($bindings, 'lessonId'), true)->willReturn($activities);
        }
    }

    private function bindTaskAndCourse(array $activity, $task, $course)
    {
        $this->taskService->expects($this->never())->method('getTask');
        $this->taskService->expects($this->once())->method('getTaskByCourseIdAndActivityId')
            ->with($activity['fromCourseId'], $activity['id'])->willReturn($task);
        $this->courseService->expects($this->once())->method('getCourse')->with($activity['fromCourseId'])->willReturn($course);
    }

    private function configureAccess(array $course, array $task, array $permissions = [])
    {
        $permissions = array_merge([
            'manager' => false,
            'member' => $this->createMember(),
            'memberFields' => [],
            'courseAccess' => AccessorInterface::SUCCESS,
            'nonExpired' => true,
            'taskAccess' => true,
            'courseSetFields' => [],
            'classroomMember' => ['locked' => 0],
            'classroomAccess' => AccessorInterface::SUCCESS,
            'throwPermissionException' => false,
        ], $permissions);
        if ($permissions['throwPermissionException']) {
            $this->courseService->method('hasCourseManagerRole')->with($course['id'])->willThrowException(new \RuntimeException('private permission failure'));
        } else {
            $this->courseService->method('hasCourseManagerRole')->with($course['id'])->willReturn($permissions['manager']);
        }
        $courseSet = array_merge(['id' => $course['courseSetId'], 'status' => 'published', 'canLearn' => 1], $permissions['courseSetFields']);
        $this->courseSetService->method('getCourseSet')->with($course['courseSetId'])->willReturn($courseSet);
        $member = null === $permissions['member'] ? null : array_merge($permissions['member'], $permissions['memberFields']);
        $this->memberService->method('getCourseMember')->with($course['id'], 17)->willReturn($member);
        $this->memberService->method('isMemberNonExpired')->with($course, $member)->willReturn($permissions['nonExpired']);
        $this->courseService->method('canLearnCourse')->with($course['id'])->willReturn(['code' => $permissions['courseAccess']]);
        $this->taskService->method('canLearnTask')->with($task['id'])->willReturn($permissions['taskAccess']);
        $this->classroomService->method('getClassroomMember')->with(801, 17)->willReturn($permissions['classroomMember']);
        $this->classroomService->method('canLearnClassroom')->with(801)->willReturn(['code' => $permissions['classroomAccess']]);
    }

    private function createFile(array $fields = [])
    {
        return array_merge([
            'id' => 501,
            'targetId' => 999,
            'storage' => 'local',
            'type' => 'video',
            'ext' => 'mp4',
            'fullpath' => sys_get_temp_dir().'/mobile-v2-denied-resource-must-not-be-read',
        ], $fields);
    }

    private function createBinding(array $fields = [])
    {
        return array_merge([
            'id' => 601,
            'fileId' => 501,
            'courseId' => 101,
            'lessonId' => 201,
            'source' => 'courseactivity',
            'type' => 'course',
        ], $fields);
    }

    private function createActivity(array $fields = [])
    {
        return array_merge([
            'id' => 201,
            'fromCourseId' => 101,
            'mediaType' => 'video',
            'ext' => ['mediaSource' => 'self', 'mediaId' => 501],
        ], $fields);
    }

    private function createTask(array $fields = [])
    {
        return array_merge([
            'id' => 301,
            'courseId' => 101,
            'activityId' => 201,
            'status' => 'published',
            'isFree' => 0,
        ], $fields);
    }

    private function createCourse(array $fields = [])
    {
        return array_merge(['id' => 101, 'courseSetId' => 401, 'canLearn' => 1, 'status' => 'published'], $fields);
    }

    private function createMember(array $fields = [])
    {
        return array_merge([
            'id' => 701,
            'courseId' => 101,
            'userId' => 17,
            'role' => 'student',
            'locked' => 0,
            'joinedType' => 'course',
            'classroomId' => 0,
        ], $fields);
    }

    private function createTemporaryMedia($type, $extension)
    {
        $path = tempnam(sys_get_temp_dir(), 'mobile-v2-media-');
        $this->temporaryFiles[] = $path;
        file_put_contents($path, "private media\0payload");

        return $this->createFile(['fullpath' => $path, 'type' => $type, 'ext' => $extension]);
    }

    private function captureBinaryResponse(BinaryFileResponse $response)
    {
        ob_start();
        try {
            $response->sendContent();

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function filterRows(array $rows, array $conditions)
    {
        return array_values(array_filter($rows, function ($row) use ($conditions) {
            foreach ($conditions as $key => $value) {
                if ($row[$key] !== $value) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function assertErrorOnly($name, $response)
    {
        $this->assertInternalType('array', $response);
        $this->assertSame(['error'], array_keys($response));
        $this->assertSame(['name', 'message'], array_keys($response['error']));
        $this->assertSame($name, $response['error']['name']);
        $this->assertNotContains('private', $response['error']['message']);
    }
}
