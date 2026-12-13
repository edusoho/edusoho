<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Course;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Course\CourseTrialTask;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class CourseTrialTaskTest extends TestCase
{
    public function testFreePreviewableTaskHasPriorityOverTrialVideo()
    {
        $freeTask = ['id' => 2, 'type' => 'audio', 'activityId' => 2, 'isFree' => 1];
        $trialTask = ['id' => 1, 'type' => 'video', 'activityId' => 1, 'isFree' => 0];
        $resource = $this->buildResource([$freeTask], [$trialTask], [
            1 => $this->buildActivity('cloud'),
        ]);

        $result = $resource->get(new ApiRequest('', 'GET'), 3, 'first');

        $this->assertEquals(2, $result['id']);
    }

    public function testUnsupportedFreeTaskIsSkipped()
    {
        $unsupported = ['id' => 1, 'type' => 'testpaper', 'activityId' => 1, 'isFree' => 1];
        $freeDocument = ['id' => 2, 'type' => 'doc', 'activityId' => 2, 'isFree' => 1];
        $resource = $this->buildResource([$unsupported, $freeDocument], [], []);

        $result = $resource->get(new ApiRequest('', 'GET'), 3, 'first');

        $this->assertEquals(2, $result['id']);
    }

    public function testFirstCloudVideoIsSelectedForTrial()
    {
        $localVideo = ['id' => 1, 'type' => 'video', 'activityId' => 1, 'isFree' => 0];
        $cloudVideo = ['id' => 2, 'type' => 'video', 'activityId' => 2, 'isFree' => 0];
        $resource = $this->buildResource([], [$localVideo, $cloudVideo], [
            1 => $this->buildActivity('local'),
            2 => $this->buildActivity('cloud'),
        ]);

        $result = $resource->get(new ApiRequest('', 'GET'), 3, 'first');

        $this->assertEquals(2, $result['id']);
    }

    public function testReturnsNullWithoutPreviewableTask()
    {
        $unsupported = ['id' => 1, 'type' => 'testpaper', 'activityId' => 1, 'isFree' => 1];
        $localVideo = ['id' => 2, 'type' => 'video', 'activityId' => 2, 'isFree' => 0];
        $resource = $this->buildResource([$unsupported], [$localVideo], [
            2 => $this->buildActivity('local'),
        ]);

        $result = $resource->get(new ApiRequest('', 'GET'), 3, 'first');

        $this->assertNull($result);
    }

    private function buildResource(array $freeTasks, array $videoTasks, array $activities)
    {
        $courseService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getCourse'])
            ->getMock();
        $courseService->method('getCourse')->with(3)->willReturn([
            'id' => 3,
            'tryLookable' => 1,
            'tryLookLength' => 1,
        ]);

        $taskService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['searchTasks'])
            ->getMock();
        $taskService->method('searchTasks')->willReturnCallback(function ($conditions) use ($freeTasks, $videoTasks) {
            return isset($conditions['isFree']) ? $freeTasks : $videoTasks;
        });

        $activityService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getActivity'])
            ->getMock();
        $activityService->method('getActivity')->willReturnCallback(function ($activityId) use ($activities) {
            return isset($activities[$activityId]) ? $activities[$activityId] : null;
        });

        $services = [
            'Course:CourseService' => $courseService,
            'Task:TaskService' => $taskService,
            'Activity:ActivityService' => $activityService,
        ];

        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service'])
            ->getMock();
        $biz->method('service')->willReturnCallback(function ($alias) use ($services) {
            return $services[$alias];
        });

        return new CourseTrialTask(
            $this->getMockBuilder(ContainerInterface::class)->getMock(),
            $biz
        );
    }

    private function buildActivity($storage)
    {
        return [
            'ext' => [
                'file' => [
                    'storage' => $storage,
                ],
            ],
        ];
    }
}
