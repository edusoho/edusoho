<?php

namespace Tests\Unit\AppBundle\Handler;

use AppBundle\Handler\LogoutSuccessHandler;
use Biz\System\Service\SettingService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Http\HttpUtils;

class LogoutSuccessHandlerTest extends TestCase
{
    public function testNotificationUsesConfiguredSiteUrlAndSharedSecret()
    {
        $handler = $this->createHandler(['url' => 'http://edusoho.local:8088/']);
        $handler->setIntegrationOptions(true, 'test-secret');
        $handler->expects($this->once())->method('sendIntegrationNotification')->with(
            'http://edusoho.local:8088/api/v1/public/integration/edusoho/session-revoked',
            $this->callback(function ($timestamp) { return ctype_digit($timestamp); }),
            $this->callback(function ($signature) { return 64 === strlen($signature); }),
            'session/123'
        )->willReturnCallback(function ($url, $timestamp, $signature) {
            $this->assertSame(hash_hmac('sha256', $timestamp."\n".'session/123', 'test-secret'), $signature);
        });
        $this->notify($handler, 'session/123');
    }

    /**
     * @dataProvider skippedNotifications
     */
    public function testNotificationIsSkipped($enabled, $sessionId, $site)
    {
        $handler = $this->createHandler($site);
        $handler->setIntegrationOptions($enabled, 'test-secret');
        $handler->expects($this->never())->method('sendIntegrationNotification');
        $this->notify($handler, $sessionId);
    }

    public function skippedNotifications()
    {
        return [
            [false, 'session', ['url' => 'https://school.example.com']],
            [true, null, ['url' => 'https://school.example.com']],
            [true, 'session', []],
            [true, 'session', ['url' => '']],
            [true, 'session', ['url' => 'edusoho.local']],
            [true, 'session', ['url' => 'file:///tmp/test']],
        ];
    }

    private function createHandler($site)
    {
        $settings = $this->createMock(SettingService::class);
        $settings->method('get')->with('site', [])->willReturn($site);
        $handler = $this->getMockBuilder(LogoutSuccessHandler::class)
            ->setConstructorArgs([new HttpUtils()])
            ->setMethods(['getSettingService', 'sendIntegrationNotification'])
            ->getMock();
        $handler->method('getSettingService')->willReturn($settings);

        return $handler;
    }

    private function notify($handler, $sessionId)
    {
        $method = new \ReflectionMethod(LogoutSuccessHandler::class, 'notifyIntegratedSystem');
        $method->setAccessible(true);
        $method->invoke($handler, $sessionId);
    }
}
