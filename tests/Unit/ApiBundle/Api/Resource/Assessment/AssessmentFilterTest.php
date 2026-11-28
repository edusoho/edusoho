<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Assessment;

use ApiBundle\Api\Resource\Assessment\AssessmentFilter;
use ApiBundle\Api\Util\AssetHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class AssessmentFilterTest extends TestCase
{
    public function testUpdatedUserOnlyContainsPublicIdentityFields()
    {
        $this->mockAssetHelper();

        $assessment = [
            'id' => 1,
            'name' => 'Assessment',
            'description' => '',
            'updated_user' => [
                'id' => 2,
                'nickname' => 'admin',
                'title' => 'Administrator',
                'smallAvatar' => '/avatar-small.png',
                'mediumAvatar' => '/avatar-middle.png',
                'largeAvatar' => '/avatar-large.png',
                'uuid' => 'user-uuid',
                'destroyed' => 0,
                'weChatQrCode' => '/wechat.png',
                'showable' => 1,
                'password' => 'password-hash',
                'salt' => 'password-salt',
                'email' => 'admin@example.com',
                'verifiedMobile' => '13800138000',
                'loginIp' => '127.0.0.1',
            ],
        ];

        $filter = new AssessmentFilter();
        $filter->filter($assessment);

        $this->assertSame([
            'id' => 2,
            'nickname' => 'admin',
            'avatar' => [
                'small' => '/avatar-small.png',
                'middle' => '/avatar-middle.png',
                'large' => '/avatar-large.png',
            ],
        ], $assessment['updated_user']);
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
