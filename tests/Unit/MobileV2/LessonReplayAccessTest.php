<?php

namespace Tests\Unit\MobileV2;

use Biz\Activity\Service\ActivityService;
use Biz\Course\Service\CourseService;
use Biz\Task\Service\TaskService;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Silex\Application;
use Symfony\Component\HttpFoundation\Request;
use Topxia\Api\Resource\Course\Lesson;
use Topxia\Api\Resource\LessonReplay;

class LessonReplayAccessTest extends TestCase
{
    private $app;
    private $lesson;
    private $replay;
    private $tasks;
    private $courses;
    private $activities;

    protected function setUp()
    {
        $this->app = new Application();
        $this->lesson = $this->app['res.Course/Lesson'] = $this->createMock(Lesson::class);
        $this->replay = $this->getMockBuilder(LessonReplay::class)->setConstructorArgs([new Biz()])
            ->setMethods(['getCourseService', 'getTaskService', 'getActivityService', 'getHttpHost'])->getMock();
        $this->replay->expects($this->never())->method('getHttpHost');
        $this->replay->method('getCourseService')->willReturn($this->courses = $this->createMock(CourseService::class));
        $this->replay->method('getTaskService')->willReturn($this->tasks = $this->createMock(TaskService::class));
        $this->replay->method('getActivityService')->willReturn($this->activities = $this->createMock(ActivityService::class));
    }

    public function testMissingTaskDoesNotLoadActivity()
    {
        $this->activities->expects($this->never())->method('getActivity');
        $this->lesson->expects($this->never())->method('get');
        $this->assertArrayHasKey('error', $this->replay->get($this->app, Request::create('/'), 15));
    }

    public function testDeniedCourseDoesNotLoadLesson()
    {
        $this->tasks->method('getTask')->willReturn(['id' => 15, 'courseId' => 7, 'activityId' => 6]);
        $this->courses->method('canTakeCourse')->with(7)->willReturn(false);
        $this->activities->expects($this->never())->method('getActivity');
        $this->lesson->expects($this->never())->method('get');
        $this->assertSame(['message' => 'Access Denied'], $this->replay->get($this->app, Request::create('/'), 15));
    }

    public function replayCases()
    {
        return [
            ['live', 'http://school.test/', ['id' => 15, 'type' => 'video']],
            ['replay', 'https://second-school.test/', ['id' => 15, 'type' => 'video']],
            ['live', 'https://school.test/', ['error' => ['code' => 'not_allowed']]],
        ];
    }

    /**
     * @dataProvider replayCases
     */
    public function testGeneratedVideoUsesLocalLessonResource($type, $origin, $expected)
    {
        $this->tasks->method('getTask')->willReturn(['id' => 15, 'courseId' => 7, 'activityId' => 6, 'type' => $type]);
        $this->courses->method('canTakeCourse')->with(7)->willReturn(true);
        $this->activities->method('getActivity')->willReturnCallback(function ($id) use ($type) {
            if ('replay' === $type && 6 === $id) {
                return ['ext' => ['origin_lesson_id' => 12]];
            }

            return ['ext' => ['replayStatus' => 'videoGenerated']];
        });
        $request = Request::create($origin, 'GET', ['device' => 'mobile']);
        $this->lesson->expects($this->once())->method('get')->with($this->app, $this->callback(function ($lessonRequest) use ($request) {
            return $lessonRequest->isSecure() === $request->isSecure() && !$lessonRequest->query->all();
        }), 15)->willReturn($expected);
        $this->assertSame($expected, $this->replay->get($this->app, $request, 15));
        $this->assertSame('mobile', $request->query->get('device'));
    }
}
