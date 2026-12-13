<?php

namespace Tests\Unit\AppBundle\Controller;

use AppBundle\Controller\MemberOperationRecordController;
use Biz\Classroom\Service\ClassroomService;
use Biz\Course\Service\CourseService;
use Biz\InfoSecurity\Service\Impl\MobileMaskServiceImpl;
use Biz\MemberOperation\Service\MemberOperationService;
use Biz\User\Service\UserService;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\Order\Service\OrderService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Translation\TranslatorInterface;

class MemberOperationRecordMobileTest extends TestCase
{
    /**
     * @dataProvider mobileVisibilityProvider
     */
    public function testExitRecordExportRespectsMobileVisibility($targetType, $canViewMobile, $mobile, $expected)
    {
        $controller = $this->createController($canViewMobile, $mobile);
        $method = new \ReflectionMethod(MemberOperationRecordController::class, 'getExportData');
        $method->setAccessible(true);

        list($title, $rows, $count) = $method->invoke($controller, 1, $targetType, 0, 20, 1000);

        $this->assertSame('学员名称,手机号,邮箱,退出日期,退出类型,退出原因,是否退款', $title);
        $this->assertCount(1, $rows);
        $this->assertSame(1, $count);
        $fields = str_getcsv($rows[0]);
        $this->assertSame('student', $fields[0]);
        $this->assertSame($expected, $fields[1]);
        $this->assertSame('student@example.test', $fields[2]);
        if (!$canViewMobile && !empty($mobile)) {
            $this->assertNotContains($mobile, $rows[0]);
        }
    }

    public function mobileVisibilityProvider()
    {
        return [
            'course restricted teacher' => ['course', false, '13800138000', '138****8000'],
            'course allowed viewer' => ['course', true, '13800138000', '13800138000'],
            'course empty mobile' => ['course', false, '', '-'],
            'classroom restricted teacher' => ['classroom', false, '13800138000', '138****8000'],
            'classroom allowed viewer' => ['classroom', true, '13800138000', '13800138000'],
        ];
    }

    private function createController($canViewMobile, $mobile)
    {
        $mobileMaskService = $this->getMockBuilder(MobileMaskServiceImpl::class)
            ->disableOriginalConstructor()
            ->setMethods(['canViewMobile'])
            ->getMock();
        $mobileMaskService->method('canViewMobile')->willReturn($canViewMobile);
        $services = [
            'Course:CourseService' => $this->mockService(CourseService::class, ['tryManageCourse' => ['id' => 1]]),
            'Classroom:ClassroomService' => $this->mockService(ClassroomService::class, [
                'tryManageClassroom' => ['id' => 1],
                'getClassroom' => ['id' => 1],
            ]),
            'MemberOperation:MemberOperationService' => $this->mockService(MemberOperationService::class, [
                'countRecords' => 1,
                'searchRecords' => [[
                    'user_id' => 2,
                    'operator_id' => 2,
                    'order_id' => 3,
                    'operate_time' => 1,
                    'reason_type' => 'exit',
                    'reason' => 'exit-reason',
                    'refund_id' => 0,
                ]],
            ]),
            'User:UserService' => $this->mockService(UserService::class, [
                'findUsersByIds' => [['id' => 2, 'nickname' => 'student', 'email' => 'student@example.test']],
                'findUserProfilesByIds' => [['id' => 2, 'mobile' => $mobile]],
            ]),
            'Order:OrderService' => $this->mockService(OrderService::class, [
                'findOrdersByIds' => [['id' => 3, 'pay_amount' => 0]],
            ]),
            'InfoSecurity:MobileMaskService' => $mobileMaskService,
        ];
        $biz = $this->getMockBuilder(Biz::class)->disableOriginalConstructor()->setMethods(['service'])->getMock();
        $biz->method('service')->willReturnCallback(function ($alias) use ($services) {
            return $services[$alias];
        });
        $translator = $this->getMockBuilder(TranslatorInterface::class)->getMock();
        $translator->method('trans')->willReturnArgument(0);
        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $container->method('get')->willReturnMap([['biz', 1, $biz], ['translator', 1, $translator]]);
        $controller = new MemberOperationRecordController();
        $controller->setContainer($container);

        return $controller;
    }

    private function mockService($class, array $responses)
    {
        $service = $this->getMockBuilder($class)->getMock();
        foreach ($responses as $method => $response) {
            $service->method($method)->willReturn($response);
        }

        return $service;
    }
}
