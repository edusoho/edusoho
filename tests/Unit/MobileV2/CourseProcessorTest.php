<?php

namespace Tests\Unit\MobileV2;

use Biz\Card\Service\CardService;
use Biz\Coupon\Service\CouponBatchService;
use Biz\Coupon\Service\Impl\CouponServiceImpl;
use Biz\Coupon\Type\CourseCoupon;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\CourseSetService;
use Biz\System\Service\LogService;
use Biz\System\Service\SettingService;
use Biz\Task\Service\TaskResultService;
use Biz\Task\Service\TaskService;
use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use Codeages\Biz\Framework\Context\Biz;
use Symfony\Component\HttpFoundation\Request;
use Topxia\MobileBundleV2\Controller\MobileBaseController;
use Topxia\MobileBundleV2\Processor\Impl\CourseProcessorImpl;

class CourseProcessorTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @dataProvider protectedActionProvider
     */
    public function testProtectedActionsRejectUnauthenticatedRequestsBeforeReadingData($action, array $parameters)
    {
        $controller = $this->createController();
        $this->expectNoProtectedReads($controller);
        $processor = $this->createProcessor($controller, null, $parameters);

        $this->assertSame([
            'error' => ['name' => 'not_login', 'message' => '您尚未登录！'],
        ], $processor->$action());
    }

    public function protectedActionProvider()
    {
        return [
            ['getLearningCourseWithoutToken', ['userId' => 17]],
            ['coupon', ['code' => 'PRIVATE-COUPON', 'type' => 'course', 'courseId' => 101]],
        ];
    }

    /**
     * @dataProvider otherUserProvider
     */
    public function testLearningCoursesRejectUserIdSubstitutionBeforeReadingData(array $roles, $requestedUserId)
    {
        $controller = $this->createController();
        $this->expectNoProtectedReads($controller);
        $processor = $this->createProcessor($controller, $this->createUser($roles), ['userId' => $requestedUserId]);

        $this->assertSame([
            'error' => ['name' => 'access_denied', 'message' => '无权查看其他用户的学习课程'],
        ], $processor->getLearningCourseWithoutToken());
    }

    public function otherUserProvider()
    {
        return [
            'another student' => [['ROLE_USER'], '18'],
            'teacher without a cross-user grant' => [['ROLE_USER', 'ROLE_TEACHER'], '18'],
            'administrator without a cross-user grant' => [['ROLE_USER', 'ROLE_ADMIN'], '18'],
            'invalid numeric suffix' => [['ROLE_USER'], '17another-user'],
            'array parameter' => [['ROLE_USER'], ['17']],
        ];
    }

    public function testLearningCoursesKeepTheMissingUserIdError()
    {
        $controller = $this->createController();
        $this->expectNoProtectedReads($controller);
        $processor = $this->createProcessor($controller, $this->createUser(), []);

        $this->assertSame([
            'error' => ['name' => 'userId', 'message' => 'userId参数错误'],
        ], $processor->getLearningCourseWithoutToken());
    }

    public function testLearningCoursesReturnOwnCoursesWithPaginationAndLastLessonTitles()
    {
        $user = $this->createUser();
        $userService = $this->getMockBuilder(UserService::class)->getMock();
        $userService->expects($this->once())->method('getUser')->with($this->identicalTo(17))
            ->willReturn(['id' => 17, 'destroyed' => 0]);
        $courseSetService = $this->getMockBuilder(CourseSetService::class)->getMock();
        $courseSetService->expects($this->once())->method('countUserLearnCourseSets')->with($this->identicalTo(17))->willReturn(5);
        $courseSetService->expects($this->once())->method('searchUserLearnCourseSets')->with($this->identicalTo(17), 2, 2)
            ->willReturn([['id' => 21], ['id' => 22]]);
        $courses = [['id' => 101, 'courseSetId' => 21], ['id' => 102, 'courseSetId' => 22]];
        $courseService = $this->getMockBuilder(CourseService::class)->getMock();
        $courseService->expects($this->once())->method('getDefaultCoursesByCourseSetIds')->with([21, 22])->willReturn($courses);
        $taskResultService = $this->getMockBuilder(TaskResultService::class)->getMock();
        $taskResultService->expects($this->once())->method('countTaskResults')->with(['userId' => 17])->willReturn(3);
        $taskResultService->expects($this->once())->method('searchTaskResults')
            ->with(['userId' => 17], ['finishedTime' => 'ASC'], 0, 3)
            ->willReturn([['courseTaskId' => 1001], ['courseTaskId' => 1002], ['courseTaskId' => 1003]]);
        $taskService = $this->getMockBuilder(TaskService::class)->getMock();
        $taskService->expects($this->once())->method('findTasksByIds')->with([1001, 1002, 1003])->willReturn([
            ['id' => 1001, 'courseId' => 101, 'title' => 'Earlier lesson'],
            ['id' => 1002, 'courseId' => 101, 'title' => 'Latest lesson'],
            ['id' => 1003, 'courseId' => 102, 'title' => 'Another course lesson'],
        ]);
        $controller = $this->createController();
        $controller->method('getService')->willReturnMap([
            ['User:UserService', $userService],
            ['Course:CourseSetService', $courseSetService],
            ['Course:CourseService', $courseService],
        ]);
        $controller->method('getTaskResultService')->willReturn($taskResultService);
        $controller->method('getTaskService')->willReturn($taskService);
        $courses[0]['lastLessonTitle'] = 'Latest lesson';
        $courses[1]['lastLessonTitle'] = 'Another course lesson';
        $controller->expects($this->once())->method('filterCourses')->with($courses)->willReturnArgument(0);
        $processor = $this->createProcessor($controller, $user, ['userId' => '17', 'start' => 2, 'limit' => 2]);

        $this->assertSame(['start' => 2, 'limit' => 2, 'total' => 5, 'data' => $courses], $processor->getLearningCourseWithoutToken());
    }

    public function testCouponReturnsExistingResponseForAnOwnedCoupon()
    {
        $processor = $this->createCouponProcessor(['status' => 'receive', 'userId' => 17]);

        $this->assertSame([
            'useable' => 'yes',
            'afterAmount' => '90.00',
            'decreaseAmount' => 10.0,
            'type' => 'minus',
            'rate' => 10,
        ], $processor->coupon());
    }

    public function testCouponClaimsAnUnusedCouponForTheAuthenticatedUser()
    {
        $processor = $this->createCouponProcessor([], 101, true);
        $processor->request->query->set('userId', 18);

        $this->assertSame('yes', $processor->coupon()['useable']);
    }

    public function testCouponRejectsAnotherUsersCodeWithoutChangingItsState()
    {
        $processor = $this->createCouponProcessor(['code' => 'OTHER-USERS-COUPON', 'userId' => 18]);

        $this->assertSame([
            'error' => ['name' => 'error', 'message' => '优惠码已使用!'],
        ], $processor->coupon());
    }

    public function testCouponRejectsACourseOutsideItsAllowedCourseSetWithoutClaiming()
    {
        $processor = $this->createCouponProcessor([], 102);

        $this->assertSame([
            'error' => ['name' => 'error', 'message' => '优惠码已使用!'],
        ], $processor->coupon());
    }

    private function createCouponProcessor(array $couponFields, $courseId = 101, $expectClaim = false)
    {
        $user = $this->createUser();
        $coupon = array_merge([
            'id' => 31,
            'code' => 'COURSE-COUPON',
            'status' => 'unused',
            'userId' => 0,
            'deadline' => time() + 86400,
            'targetType' => 'course',
            'targetId' => 21,
            'targetIds' => [21],
            'type' => 'minus',
            'rate' => 10,
            'batchId' => 41,
        ], $couponFields);
        $courseService = $this->getMockBuilder(CourseService::class)->getMock();
        $courseService->method('getCourse')->with($courseId)->willReturn([
            'id' => $courseId, 'courseSetId' => 101 == $courseId ? 21 : 22, 'price' => 100,
        ]);
        $settingService = $this->getMockBuilder(SettingService::class)->getMock();
        $settingService->method('get')->with('coin')->willReturn([]);
        $batchService = $this->getMockBuilder(CouponBatchService::class)->getMock();
        $batchService->expects($expectClaim ? $this->once() : $this->never())->method('updateUnreceivedNumByBatchId')->with(41);
        $cardService = $this->getMockBuilder(CardService::class)->getMock();
        $cardService->expects($expectClaim ? $this->once() : $this->never())->method('addCard')->with([
            'cardType' => 'coupon', 'cardId' => 31, 'deadline' => $coupon['deadline'], 'userId' => 17,
        ]);
        $logService = $this->getMockBuilder(LogService::class)->getMock();
        $logService->expects($expectClaim ? $this->once() : $this->never())->method('info');
        $biz = $this->getMockBuilder(Biz::class)->setMethods(['service'])->getMock();
        $biz['user'] = $user;
        $biz->method('service')->willReturnMap([
            ['Course:CourseService', $courseService],
            ['System:SettingService', $settingService],
            ['Coupon:CouponBatchService', $batchService],
            ['Card:CardService', $cardService],
            ['System:LogService', $logService],
        ]);
        $courseCoupon = new CourseCoupon();
        $courseCoupon->setBiz($biz);
        $biz['coupon_factory'] = $biz->protect(function ($type) use ($courseCoupon) {
            $this->assertSame('course', $type);

            return $courseCoupon;
        });
        $couponService = $this->getMockBuilder(CouponServiceImpl::class)->setConstructorArgs([$biz])
            ->setMethods(['getCouponByCode', 'updateCoupon'])->getMock();
        $couponService->expects($this->once())->method('getCouponByCode')->with($coupon['code'])->willReturn($coupon);
        $couponService->expects($expectClaim ? $this->once() : $this->never())->method('updateCoupon')
            ->with(31, $this->callback(function ($fields) {
                return 17 === $fields['userId'] && 'receive' === $fields['status'] && $fields['receiveTime'] > 0;
            }))->willReturn(array_merge($coupon, ['userId' => 17, 'status' => 'receive']));
        $controller = $this->createController();
        $controller->method('getCourseService')->willReturn($courseService);
        $controller->method('getService')->with('Coupon:CouponService')->willReturn($couponService);

        return $this->createProcessor($controller, $user, [
            'code' => $coupon['code'], 'type' => 'course', 'courseId' => $courseId,
        ]);
    }

    private function createController()
    {
        return $this->getMockBuilder(MobileBaseController::class)->setMethods([
            'getService', 'getCourseService', 'getTaskResultService', 'getTaskService', 'filterCourses',
        ])->getMock();
    }

    private function expectNoProtectedReads($controller)
    {
        foreach (['getService', 'getCourseService', 'getTaskResultService', 'getTaskService', 'filterCourses'] as $method) {
            $controller->expects($this->never())->method($method);
        }
    }

    private function createProcessor($controller, $user, array $parameters)
    {
        $processor = $this->getMockBuilder(CourseProcessorImpl::class)->disableOriginalConstructor()
            ->setMethods(['getAuthenticatedUser'])->getMock();
        $processor->expects($this->once())->method('getAuthenticatedUser')->willReturn($user);
        $processor->controller = $controller;
        $processor->request = Request::create('/mapi_v2/Course', 'GET', $parameters);

        return $processor;
    }

    private function createUser(array $roles = ['ROLE_USER'])
    {
        $user = new CurrentUser();

        return $user->fromArray(['id' => 17, 'roles' => $roles, 'locked' => 0, 'destroyed' => 0]);
    }
}
