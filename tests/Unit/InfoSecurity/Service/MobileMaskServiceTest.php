<?php

namespace Tests\Unit\InfoSecurity\Service;

use AppBundle\Controller\MobileMaskController;
use Biz\InfoSecurity\Service\Impl\MobileMaskServiceImpl;
use Biz\System\Service\Impl\SettingServiceImpl;
use Biz\User\CurrentUser;
use Biz\User\UserException;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class MobileMaskServiceTest extends TestCase
{
    /**
     * @dataProvider mobileVisibilityProvider
     */
    public function testMobileVisibility($permissions, $magic, $userId, $expected)
    {
        list($service) = $this->createService($permissions, $magic, $userId);

        $this->assertSame($expected, $service->canViewMobile());
    }

    public function mobileVisibilityProvider()
    {
        return [
            'teacher without configuration' => [['web' => []], [], 42, true],
            'teacher with unrelated configuration' => [['web' => []], ['export_limit' => 1000], 42, true],
            'teacher enabled' => [['web' => []], ['teacher_view_student_mobile' => 1], 42, true],
            'teacher enabled with string' => [['web' => []], ['teacher_view_student_mobile' => '1'], 42, true],
            'teacher disabled' => [['web' => []], ['teacher_view_student_mobile' => 0], 42, false],
            'teacher disabled with string' => [['web' => []], ['teacher_view_student_mobile' => '0'], 42, false],
            'teacher disabled with boolean' => [['web' => []], ['teacher_view_student_mobile' => false], 42, false],
            'admin who is also a teacher' => [['admin_v2' => [], 'web' => []], ['teacher_view_student_mobile' => 0], 42, true],
            'admin without teacher permission' => [['admin_v2' => []], ['teacher_view_student_mobile' => 0], 42, true],
            'legacy admin' => [['admin' => []], ['teacher_view_student_mobile' => 0], 42, true],
            'student' => [[], ['teacher_view_student_mobile' => 1], 42, false],
            'anonymous user' => [[], [], 0, false],
        ];
    }

    public function testRestrictedTeacherOnlyReceivesMaskedMobile()
    {
        list($service) = $this->createService(['web' => []], ['teacher_view_student_mobile' => 0]);

        $this->assertSame('', $service->encryptMobile('13800000000'));
        $this->assertSame('138****0000', $service->maskMobile('13800000000'));
    }

    /**
     * @dataProvider allowedViewerProvider
     */
    public function testAllowedViewerCanRevealMobile($permissions, $magic)
    {
        list($service) = $this->createService($permissions, $magic);
        $service->expects($this->once())
            ->method('createMobileAccessLog')
            ->with('13800000000', '42', '/api/courses/1/members');

        $encryptedMobile = $service->encryptMobile('13800000000');
        $this->assertNotEmpty($encryptedMobile);

        $response = $this->createController($service)->showMobileAction(
            Request::create('/show_mobile', 'POST', ['encryptedMobile' => $encryptedMobile])
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['mobile' => '13800000000'], json_decode($response->getContent(), true));
    }

    public function allowedViewerProvider()
    {
        return [
            'teacher by default' => [['web' => []], []],
            'teacher explicitly enabled' => [['web' => []], ['teacher_view_student_mobile' => 1]],
            'admin with setting disabled' => [['admin_v2' => [], 'web' => []], ['teacher_view_student_mobile' => 0]],
        ];
    }

    public function testDisablingSettingRejectsPreviouslyIssuedMobileToken()
    {
        list($service, $magic) = $this->createService(['web' => []], []);
        $encryptedMobile = $service->encryptMobile('13800000000');
        $this->assertNotEmpty($encryptedMobile);

        $magic['teacher_view_student_mobile'] = 0;
        $service->expects($this->never())->method('createMobileAccessLog');

        $this->expectException(UserException::class);
        $this->expectExceptionCode(UserException::PERMISSION_DENIED);

        $this->createController($service)->showMobileAction(
            Request::create('/show_mobile', 'POST', ['encryptedMobile' => $encryptedMobile])
        );
    }

    private function createService(array $permissions, array $magic, $userId = 42)
    {
        $user = new CurrentUser();
        $user->fromArray(['id' => $userId, 'uuid' => 'mobile-visibility-test-user']);
        $user->setPermissions($permissions);
        $biz = new Biz(['user' => $user]);

        $magic = new \ArrayObject($magic);
        $settingService = $this->getMockBuilder(SettingServiceImpl::class)
            ->setConstructorArgs([$biz])
            ->setMethods(['get'])
            ->getMock();
        $settingService->method('get')->with('magic')->willReturnCallback(function () use ($magic) {
            return $magic->getArrayCopy();
        });

        $service = $this->getMockBuilder(MobileMaskServiceImpl::class)
            ->setConstructorArgs([$biz])
            ->setMethods(['getSettingService', 'getRequest', 'getEncryptKey', 'createMobileAccessLog'])
            ->getMock();
        $service->method('getSettingService')->willReturn($settingService);
        $service->method('getRequest')->willReturn(Request::create('/api/courses/1/members'));
        $service->method('getEncryptKey')->willReturn('mobile-visibility-test-key');

        return [$service, $magic];
    }

    private function createController(MobileMaskServiceImpl $service)
    {
        $controller = $this->getMockBuilder(MobileMaskController::class)
            ->setMethods(['getCurrentUser', 'getMobileMaskService'])
            ->getMock();
        $controller->method('getCurrentUser')->willReturn($service->getCurrentUser());
        $controller->method('getMobileMaskService')->willReturn($service);

        return $controller;
    }
}
