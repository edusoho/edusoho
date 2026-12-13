<?php

namespace Tests\Unit\ApiBundle\Api\Resource\ItemBankExercise;

use ApiBundle\Api\Resource\ItemBankExercise\ItemBankExerciseFilter;
use ApiBundle\Api\Util\AssetHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class ItemBankExerciseFilterTest extends TestCase
{
    public function testUpdatedUserOnlyContainsPublicIdentityFields()
    {
        $this->mockAssetHelper();

        $data = [
            'id' => 1,
            'title' => 'Exercise',
            'cover' => [
                'small' => '/small.png',
                'middle' => '/middle.png',
                'large' => '/large.png',
            ],
            'price' => 100,
            'originPrice' => 200,
            'updatedUser' => [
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
                'roles' => ['ROLE_SUPER_ADMIN'],
                'currentIp' => '127.0.0.1',
                'loginTime' => 1234567890,
            ],
            'assistantName' => '校园助手',
            'assistantAvatar' => 'https://school.example.com/avatar.png',
        ];

        $filter = new ItemBankExerciseFilter();
        $filter->filter($data);

        $this->assertSame([
            'id' => 2,
            'nickname' => 'admin',
            'avatar' => [
                'small' => '/avatar-small.png',
                'middle' => '/avatar-middle.png',
                'large' => '/avatar-large.png',
            ],
        ], $data['updatedUser']);
        $this->assertArrayNotHasKey('password', $data['updatedUser']);
        $this->assertArrayNotHasKey('salt', $data['updatedUser']);
        $this->assertArrayNotHasKey('email', $data['updatedUser']);
        $this->assertArrayNotHasKey('verifiedMobile', $data['updatedUser']);
        $this->assertSame('校园助手', $data['assistantName']);
        $this->assertSame('https://school.example.com/avatar.png', $data['assistantAvatar']);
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
