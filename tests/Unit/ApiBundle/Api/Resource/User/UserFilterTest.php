<?php

namespace Tests\Unit\ApiBundle\Api\Resource\User;

use ApiBundle\Api\Resource\Filter;
use ApiBundle\Api\Resource\User\UserFilter;
use ApiBundle\Api\Util\AssetHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class UserFilterTest extends TestCase
{
    public function testAuthenticatedAssistantIdentityFieldsArePreserved()
    {
        $this->mockAssetHelper();

        $data = [
            'id' => 1,
            'nickname' => 'student',
            'destroyed' => 0,
            'smallAvatar' => '/small.png',
            'mediumAvatar' => '/middle.png',
            'largeAvatar' => '/large.png',
            'aiAgentToken' => 'agent-token',
            'assistantName' => '校园助手',
            'assistantAvatar' => 'https://school.example.com/avatar.png',
        ];

        $filter = new UserFilter();
        $filter->setMode(Filter::AUTHENTICATED_MODE);
        $filter->filter($data);

        $this->assertSame('agent-token', $data['aiAgentToken']);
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
