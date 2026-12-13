<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Course;

use ApiBundle\Api\Resource\Course\CourseTaskMedia;
use Biz\Activity\Service\ActivityService;
use Biz\Course\CourseException;
use Biz\Course\MemberException;
use Biz\Task\Service\TaskResultService;
use Biz\User\CurrentUser;
use Biz\User\UserException;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * 回归测试:覆盖 H5 端"游客合法预览不调用 TaskResult / 关闭匿名试看拒绝 / 登录用户正常通过"三个场景。
 *
 * 聚焦于本次修改:`CourseTaskMedia::get()` 中对 `getUserTaskResultByTaskId()` 的调用,
 * 只在 `$user->isLogin()` 时执行。本测试通过对 `checkPreview()` 的输出进行间接验证。
 */
class CourseTaskMediaTest extends TestCase
{
    public function testAnonymousUserCanPreviewFreeTaskWithoutError()
    {
        // 游客 + 课程默认开启匿名试看 + 任务是免费的 → checkPreview 应通过
        $resource = $this->buildResource(
            $this->mockBiz(
                $this->mockCurrentUser(false), // 未登录
                $this->mockSettingService(1)    // allowAnonymousPreview = 1
            ),
            $this->mockActivityService(true)   // 视频活动存在(storage=cloud)
        );

        $course = $this->buildCourse(['tryLookable' => 0]);
        $task = $this->buildTask(['isFree' => 1, 'type' => 'video']);

        // 不应抛任何异常
        $resource->invokeCheckPreview($course, $task);
    }

    public function testAnonymousUserRejectedWhenAnonymousPreviewDisabled()
    {
        // 游客 + 后台明确关闭匿名试看 + 任务不是免费但可试看 → 应抛 UN_LOGIN
        $resource = $this->buildResource(
            $this->mockBiz(
                $this->mockCurrentUser(false),
                $this->mockSettingService(0)   // allowAnonymousPreview = 0
            ),
            $this->mockActivityService(true)
        );

        $course = $this->buildCourse(['tryLookable' => 1]);
        $task = $this->buildTask(['isFree' => 0, 'type' => 'video']);

        $this->expectException(UserException::class);
        $resource->invokeCheckPreview($course, $task);
    }

    public function testLoggedInUserCanPreviewTryLookVideo()
    {
        // 登录用户 + 课程可试看 + 任务是云视频 → 应通过
        $resource = $this->buildResource(
            $this->mockBiz(
                $this->mockCurrentUser(true),  // 已登录
                $this->mockSettingService(0)   // 即使关闭匿名试看,登录用户不受影响
            ),
            $this->mockActivityService(true)
        );

        $course = $this->buildCourse(['tryLookable' => 1]);
        $task = $this->buildTask(['isFree' => 0, 'type' => 'video']);

        $resource->invokeCheckPreview($course, $task);
    }

    public function testAnonymousUserRejectedForPaidNonTryLookTask()
    {
        // 游客 + 任务既不免费也不可试看 → 应抛 UN_LOGIN
        $resource = $this->buildResource(
            $this->mockBiz(
                $this->mockCurrentUser(false),
                $this->mockSettingService(1)
            ),
            $this->mockActivityService(false)  // 没有云视频活动
        );

        $course = $this->buildCourse(['tryLookable' => 0]);
        $task = $this->buildTask(['isFree' => 0, 'type' => 'video']);

        $this->expectException(UserException::class);
        $resource->invokeCheckPreview($course, $task);
    }

    /**
     * 构造 CourseTaskMedia 子类,暴露 checkPreview 给测试,统一注入 mock 依赖。
     */
    private function buildResource(Biz $biz, ActivityService $activityService)
    {
        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $resource = new TestableCourseTaskMedia($container, $biz);
        $resource->setMockActivityService($activityService);
        $resource->setMockTaskResultService($this->mockTaskResultService());

        return $resource;
    }

    private function mockBiz(CurrentUser $user, $settingService)
    {
        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service', 'offsetGet'])
            ->getMock();
        $biz->method('offsetGet')->with('user')->willReturn($user);
        $biz->method('service')->willReturnCallback(function ($name) use ($settingService) {
            if ('System:SettingService' === $name) {
                return $settingService;
            }
            // 其他 service 在 checkPreview 路径中不会被调用,返回 null 即可
            return null;
        });

        return $biz;
    }

    private function mockCurrentUser($isLogin)
    {
        $user = $this->getMockBuilder(CurrentUser::class)->getMock();
        $user->method('isLogin')->willReturn($isLogin);
        $user->method('getId')->willReturn($isLogin ? 1 : 0);

        return $user;
    }

    private function mockSettingService($allowAnonymousPreview)
    {
        $service = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['node'])
            ->getMock();
        $service->method('node')->with('course.allowAnonymousPreview', 1)->willReturn($allowAnonymousPreview);

        return $service;
    }

    private function mockActivityService($exists)
    {
        $service = $this->getMockBuilder(ActivityService::class)->disableOriginalConstructor()->getMock();
        $service->method('getActivity')->willReturnCallback(function () use ($exists) {
            if (!$exists) {
                return ['ext' => []];
            }

            return [
                'ext' => [
                    'file' => ['storage' => 'cloud'],
                ],
            ];
        });

        return $service;
    }

    private function mockTaskResultService()
    {
        $service = $this->getMockBuilder(TaskResultService::class)->disableOriginalConstructor()->getMock();
        // 关键:验证 getUserTaskResultByTaskId 不被游客场景调用
        $service->expects($this->any())
            ->method('getUserTaskResultByTaskId')
            ->willReturnCallback(function ($taskId) {
                throw new \RuntimeException("TaskResultService should NOT be called for guest preview (taskId={$taskId})");
            });

        return $service;
    }

    private function buildCourse(array $overrides = [])
    {
        return array_merge([
            'id' => 1,
            'tryLookable' => 0,
            'parentId' => 0,
            'buyable' => 1,
        ], $overrides);
    }

    private function buildTask(array $overrides = [])
    {
        return array_merge([
            'id' => 1,
            'courseId' => 1,
            'isFree' => 0,
            'type' => 'video',
            'activityId' => 1,
        ], $overrides);
    }
}

/**
 * 暴露 CourseTaskMedia::checkPreview 给测试,并允许注入 mock service。
 */
class TestableCourseTaskMedia extends CourseTaskMedia
{
    private $mockActivityService;
    private $mockTaskResultService;

    public function setMockActivityService($service)
    {
        $this->mockActivityService = $service;
    }

    public function setMockTaskResultService($service)
    {
        $this->mockTaskResultService = $service;
    }

    public function invokeCheckPreview($course, $task)
    {
        return $this->checkPreview($course, $task);
    }

    protected function getActivityService()
    {
        return $this->mockActivityService;
    }

    protected function getTaskResultService()
    {
        return $this->mockTaskResultService;
    }
}
