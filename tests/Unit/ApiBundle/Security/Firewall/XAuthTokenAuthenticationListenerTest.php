<?php

namespace Tests\Unit\ApiBundle\Security\Firewall;

use ApiBundle\Security\Firewall\XAuthTokenAuthenticationListener;
use Biz\Common\CommonException;
use Codeages\Biz\Framework\Context\Biz;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Topxia\Service\Common\ServiceKernel;

class XAuthTokenAuthenticationListenerTest extends \PHPUnit_Framework_TestCase
{
    public function testHandleWithLowAppVersionDeletesTokenAndThrowsException()
    {
        $request = Request::create('/api/courses', 'GET', [], [], [], [
            'HTTP_X_AUTH_TOKEN' => 'test-token',
            'HTTP_USER_AGENT' => 'ZhiXiang-App/4.15.14 (Android 36; 23116PN5BC)',
        ]);

        $tokenStorage = $this->getMockBuilder(\stdClass::class)->setMethods(['getToken'])->getMock();
        $tokenStorage->method('getToken')->willReturn(null);

        $userService = $this->getMockBuilder(\stdClass::class)->setMethods(['getToken', 'deleteToken', 'getUser'])->getMock();
        $userService->method('getToken')->with('mobile_login', 'test-token')->willReturn([
            'userId' => 1,
            'token' => 'test-token',
        ]);
        $userService->expects($this->once())->method('deleteToken')->with('mobile_login', 'test-token')->willReturn(true);
        $userService->method('getUser')->willReturn([
            'id' => 1,
            'roles' => ['ROLE_USER'],
            'passwordUpgraded' => 1,
        ]);

        $settingService = $this->getMockBuilder(\stdClass::class)->setMethods(['get'])->getMock();
        $settingService->method('get')->with('magic', [])->willReturn([
            'enable_app_version_limit' => 1,
            'android_app_min_version' => '4.15.15',
        ]);

        $kernelBiz = new Biz();
        $kernelBiz['autoloader'] = new class($settingService) {
            private $settingService;

            public function __construct($settingService)
            {
                $this->settingService = $settingService;
            }

            public function autoload($type, $alias)
            {
                return $this->settingService;
            }
        };
        ServiceKernel::create('test', true)->setBiz($kernelBiz);

        $biz = $this->getMockBuilder(\stdClass::class)->setMethods(['service'])->getMock();
        $biz->method('service')->willReturnMap([
            ['User:UserService', $userService],
        ]);

        $container = $this->getMockBuilder('Symfony\Component\DependencyInjection\ContainerInterface')->getMock();
        $container->method('get')->willReturnMap([
            ['security.token_storage', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $tokenStorage],
            ['biz', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $biz],
        ]);

        $listener = new XAuthTokenAuthenticationListener($container);

        try {
            $listener->handle($request);
            $this->fail('Expected app version too low exception.');
        } catch (CommonException $e) {
            $this->assertEquals(4030319, $e->getCode());
        }
    }
}
