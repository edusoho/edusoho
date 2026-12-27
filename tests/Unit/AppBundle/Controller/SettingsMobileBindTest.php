<?php

namespace Tests\Unit\AppBundle\Controller;

use AppBundle\Controller\SettingsController;
use Biz\System\Service\SettingService;
use Biz\User\CurrentUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class SettingsMobileBindTest extends TestCase
{
    /**
     * @dataProvider redirectTargets
     */
    public function testSkippedBindingRedirect($target, $expected)
    {
        $settings = $this->createMock(SettingService::class);
        $settings->method('node')->willReturn('option');
        $user = new CurrentUser();
        $user->fromArray(['id' => 1, 'password' => 'set']);
        $controller = $this->getMockBuilder(SettingsController::class)
            ->setMethods(['getCurrentUser', 'setting', 'getSettingService', 'getTargetPath', 'generateUrl'])
            ->getMock();
        $controller->method('getCurrentUser')->willReturn($user);
        $controller->method('setting')->willReturnMap([['cloud_sms.sms_enabled', null, '1'], ['cloud_sms.sms_bind', null, 'on']]);
        $controller->method('getSettingService')->willReturn($settings);
        $controller->method('getTargetPath')->willReturn($target);
        $controller->method('generateUrl')->willReturnCallback(function ($route) {
            return 'homepage' === $route ? '/' : '/fill/userinfo';
        });
        $cookies = $_COOKIE;
        try {
            $_COOKIE['is_skip_mobile_bind'] = 1;
            $response = $controller->mobileBindAction(Request::create('/settings/mobile_bind'));
            $this->assertSame($expected, $response->getTargetUrl());
        } finally {
            $_COOKIE = $cookies;
        }
    }

    public function redirectTargets()
    {
        return [
            ['http://edusoho.local/fill/userinfo?goto=/settings/mobile_bind', '/'],
            ['/fill/userinfo', '/'],
            ['/course/12?from=/fill/userinfo', '/course/12?from=/fill/userinfo'],
        ];
    }
}
