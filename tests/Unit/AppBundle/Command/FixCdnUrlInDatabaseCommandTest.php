<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\FixCdnUrlInDatabaseCommand;
use AppBundle\Common\ReflectionUtils;
use Monolog\Handler\NullHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;

class FixCdnUrlInDatabaseCommandTest extends TestCase
{
    public function testQuestionModuleRepairsMaterialAndRecalculatesItsHash()
    {
        $material = '<p>材料</p><img src="https://example-sb-qn.qiqiuyun.net/files/question/sample.png">';
        $repaired = '<p>材料</p><img src="/files/question/sample.png">';
        $row = ['id' => 1, 'material' => $material, 'material_hash' => md5($material)];
        $db = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['fetchColumn', 'fetchAll', 'update'])
            ->getMock();
        $db->method('fetchColumn')->willReturnCallback(function ($sql) {
            return [
                "SHOW TABLES LIKE 'biz_item'" => 'biz_item',
                'SELECT COUNT(id) FROM biz_item' => 1,
            ][$sql] ?? false;
        });
        $db->method('fetchAll')->with($this->stringContains('FROM biz_item '))->willReturn([$row]);
        $db->expects($this->once())->method('update')->with(
            'biz_item',
            ['material' => $repaired, 'material_hash' => md5($repaired)],
            $row
        )->willReturn(1);

        $container = new Container();
        $container->set('biz', new \ArrayObject(['db' => $db]));
        $command = new FixCdnUrlInDatabaseCommand();
        $command->setContainer($container);
        ReflectionUtils::setProperty($command, 'logger', new Logger('test', [new NullHandler()]));

        ReflectionUtils::invokeMethod($command, 'fixByModule', ['question', true]);
    }

    public function testAppDiscoveryIsIncludedInAllModules()
    {
        $this->assertContains(FixCdnUrlInDatabaseCommand::APP_DISCOVERY_MODULE, FixCdnUrlInDatabaseCommand::ALL_MODULE);
    }

    public function testAppDiscoverySettingNamesIncludeAllPortals()
    {
        $this->assertSame([
            'h5_draft_discovery',
            'h5_published_discovery',
            'apps_draft_discovery',
            'apps_published_discovery',
            'miniprogram_draft_discovery',
            'miniprogram_published_discovery',
        ], FixCdnUrlInDatabaseCommand::APP_DISCOVERY_SETTING_NAMES);
    }

    public function testReplaceCdnUrlInSerializedSetting()
    {
        $setting = [
            'graphic_navigation-1' => [
                'data' => [
                    [
                        'image' => [
                            'uri' => 'https://example-sb-qn.qiqiuyun.net/files/system/navigation.png',
                            'url' => '//example-sb-qn.qiqiuyun.net/assets/img/default/hot_course.png',
                        ],
                        'link' => [
                            'url' => 'https://example.com/course',
                        ],
                    ],
                ],
            ],
        ];

        $result = ReflectionUtils::invokeMethod(
            new FixCdnUrlInDatabaseCommand(),
            'replaceCdnUrlInSerializedSetting',
            [serialize($setting)]
        );

        $this->assertSame('/files/system/navigation.png', unserialize($result)['graphic_navigation-1']['data'][0]['image']['uri']);
        $this->assertSame('/assets/img/default/hot_course.png', unserialize($result)['graphic_navigation-1']['data'][0]['image']['url']);
        $this->assertSame('https://example.com/course', unserialize($result)['graphic_navigation-1']['data'][0]['link']['url']);
    }

    public function testReplaceCdnUrlInSerializedSettingReturnsFalseWithoutCdnUrl()
    {
        $setting = ['uri' => '/files/system/navigation.png'];

        $result = ReflectionUtils::invokeMethod(
            new FixCdnUrlInDatabaseCommand(),
            'replaceCdnUrlInSerializedSetting',
            [serialize($setting)]
        );

        $this->assertFalse($result);
    }
}
