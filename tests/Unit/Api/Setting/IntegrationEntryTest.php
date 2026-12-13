<?php

namespace Tests\Unit\Api\Setting;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Setting\Setting;
use Biz\System\Service\SettingService;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;

class IntegrationEntryTest extends TestCase
{
    /**
     * @dataProvider integrationModes
     */
    public function testSiteSettingsExposeOnlyTheEntryConfiguration($configured, $enabled, $expected, $name = null, $expectedName = '')
    {
        $container = new Container();
        if ($configured) {
            $container->setParameter('lms_integration_enabled', $enabled);
        }
        $container->setParameter('secret', 'must-not-be-exposed');
        $settings = $this->createMock(SettingService::class);
        $settings->method('get')->willReturnCallback(function ($key) use ($name) {
            return 'magic' === $key
                ? ['lms_learning_entry_name' => $name, 'private_magic_key' => 'must-not-be-exposed']
                : ['name' => 'School', 'slogan' => '', 'analytics' => ''];
        });
        $api = $this->getMockBuilder(Setting::class)
            ->setConstructorArgs([$container, $this->createMock(Biz::class)])
            ->setMethods(['getSettingService'])
            ->getMock();
        $api->method('getSettingService')->willReturn($settings);
        $request = new ApiRequest('', 'GET', [], [], null, Request::create('https://school.example.com'));

        $result = $api->getSite($request);

        $this->assertSame($expected, $result['lmsIntegrationEnabled']);
        $this->assertSame($expectedName, $result['lmsLearningEntryName']);
        $this->assertArrayNotHasKey('private_magic_key', $result);
        $this->assertSame('https://school.example.com', $result['url']);
        $this->assertArrayNotHasKey('secret', $result);
    }

    public function testLmsNamesTakePriorityAndEnglishDoesNotReuseChinese()
    {
        $legacy = ['lms_learning_entry_name' => '灵犀学习端'];
        $toolkit = \AppBundle\Common\LmsLearningEntryToolkit::class;
        $this->assertSame('灵犀学习端', $toolkit::resolveName([], $legacy));
        $this->assertSame('', $toolkit::resolveName([], $legacy, 'en'));
        $this->assertSame('', $toolkit::resolveName(['learning_entry_name' => ''], $legacy));
        $lms = [
            'learning_entry_name' => ' 中文中心 ',
            'learning_entry_name_en' => ' Learning Center ',
            'console_entry_name' => ' 灵犀管理后台 ',
            'console_entry_name_en' => ' Lingxi Console ',
        ];
        $this->assertSame('中文中心', $toolkit::resolveName($lms, $legacy, 'zh_CN'));
        $this->assertSame('Learning Center', $toolkit::resolveName($lms, $legacy, 'en_US'));
        $this->assertSame('灵犀管理后台', $toolkit::resolveConsoleName($lms, 'zh_CN'));
        $this->assertSame('Lingxi Console', $toolkit::resolveConsoleName($lms, 'en_US'));
        $this->assertSame('', $toolkit::resolveConsoleName([], 'zh_CN'));
        $this->assertSame('', $toolkit::resolveConsoleName(['console_entry_name' => '灵犀管理后台'], 'en_US'));
    }

    public function integrationModes()
    {
        return [
            [false, null, false], [true, false, false], [true, true, true],
            [true, true, true, '  企业学习中心  ', '企业学习中心'],
            [true, true, true, '　　', ''],
            [true, true, true, ['invalid'], ''],
            [true, true, true, str_repeat('学', 25), str_repeat('学', 20)],
            [true, true, true, '<b>学习</b>', '<b>学习</b>'],
        ];
    }
}
