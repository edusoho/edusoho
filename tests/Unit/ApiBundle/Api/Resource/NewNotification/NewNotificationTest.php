<?php

namespace Tests\Unit\ApiBundle\Api\Resource\NewNotification;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\NewNotification\NewNotification;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Templating\EngineInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class NewNotificationTest extends TestCase
{
    public function testSearchSupportsAnonymousUserWithoutNotificationCounter()
    {
        $currentUser = new CurrentUser();
        $currentUser->fromArray([
            'id' => 0,
            'nickname' => 'guest',
            'email' => 'guest@example.com',
            'roles' => [],
        ]);

        $notificationService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['searchNotifications'])
            ->getMock();
        $notificationService->expects($this->once())
            ->method('searchNotifications')
            ->with(['userId' => 0, 'isRead' => 0], ['createdTime' => 'DESC'], 0, 0)
            ->willReturn([]);

        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service', 'offsetGet'])
            ->getMock();
        $biz->method('service')->with('User:NotificationService')->willReturn($notificationService);
        $biz->method('offsetGet')->with('user')->willReturn($currentUser);

        $templating = $this->getMockBuilder(EngineInterface::class)->getMock();
        $templating->expects($this->once())
            ->method('render')
            ->with('ApiBundle:newNotification:user-inform-notification.html.twig', ['notifications' => []])
            ->willReturn('');

        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $container->method('get')->with('templating')->willReturn($templating);

        $resource = new NewNotification($container, $biz);

        $this->assertSame('', $resource->search(new ApiRequest('/api/newNotifications', 'GET')));
    }
}
