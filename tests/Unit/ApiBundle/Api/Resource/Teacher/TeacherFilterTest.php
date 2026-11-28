<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Teacher;

use ApiBundle\Api\Resource\Teacher\TeacherFilter;
use ApiBundle\Api\Util\AssetHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class TeacherFilterTest extends TestCase
{
    public function testFilterDoesNotRestoreRemovedSensitiveFields()
    {
        $this->mockAssetHelper();
        $teacher = [
            'id' => 1,
            'nickname' => 'teacher',
            'smallAvatar' => '/avatar-small.png',
            'mediumAvatar' => '/avatar-middle.png',
            'largeAvatar' => '/avatar-large.png',
            'destroyed' => 0,
            'weChatQrCode' => '',
            'promotedTime' => 0,
        ];

        $filter = new TeacherFilter();
        $filter->filter($teacher);

        $this->assertArrayNotHasKey('email', $teacher);
        $this->assertArrayNotHasKey('verifiedMobile', $teacher);
        $this->assertArrayNotHasKey('lastPasswordFailTime', $teacher);
        $this->assertArrayNotHasKey('approvalTime', $teacher);
    }

    private function mockAssetHelper()
    {
        $webExtension = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getFurl'])
            ->getMock();
        $webExtension->method('getFurl')->willReturnArgument(0);

        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $container->method('get')->with('web.twig.extension')->willReturn($webExtension);
        AssetHelper::setContainer($container);
    }
}
