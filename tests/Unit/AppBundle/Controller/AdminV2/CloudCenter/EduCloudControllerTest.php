<?php

namespace Tests\Unit\AppBundle\Controller\AdminV2\CloudCenter;

use AppBundle\Controller\AdminV2\CloudCenter\EduCloudController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Translation\TranslatorInterface;

class EduCloudControllerTest extends TestCase
{
    public function testNormalizeCloudVideoUaBlacklistRemovesBlankAndDuplicateItems()
    {
        $blacklist = " Chrome\r\n\r\nchrome\n  Safari  \n";

        $this->assertSame(['Chrome', 'Safari'], $this->normalizeBlacklist($blacklist));
    }

    public function testNormalizeCloudVideoUaBlacklistAcceptsInputLimits()
    {
        $items = [];
        for ($index = 0; $index < 100; ++$index) {
            $items[] = str_repeat('a', 197).sprintf('%03d', $index);
        }

        $this->assertCount(100, $this->normalizeBlacklist(implode("\n", $items)));
    }

    public function testNormalizeCloudVideoUaBlacklistRejectsTooManyItems()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('admin.edu_cloud.edu_video.ua_blacklist_too_many');

        $this->normalizeBlacklist(implode("\n", range(1, 101)));
    }

    public function testNormalizeCloudVideoUaBlacklistRejectsLongItem()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('admin.edu_cloud.edu_video.ua_blacklist_item_too_long');

        $this->normalizeBlacklist(str_repeat('a', 201));
    }

    private function normalizeBlacklist($blacklist)
    {
        $translator = $this->getMockBuilder(TranslatorInterface::class)->getMock();
        $translator->method('trans')->willReturnArgument(0);

        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $container->method('get')->with('translator')->willReturn($translator);

        $controller = new EduCloudController();
        $controller->setContainer($container);

        $method = new \ReflectionMethod($controller, 'normalizeCloudVideoUaBlacklist');
        $method->setAccessible(true);

        return $method->invoke($controller, $blacklist);
    }
}
