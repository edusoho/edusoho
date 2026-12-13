<?php

namespace Tests\Unit\AppBundle\Common;

use AppBundle\Common\AppVersionLimitToolkit;
use Codeages\Biz\Framework\Context\Biz;
use Topxia\Service\Common\ServiceKernel;

class AppVersionLimitToolkitTest extends \PHPUnit_Framework_TestCase
{
    public function testShouldLimitWhenAndroidVersionLowerThanMinimum()
    {
        $this->mockMagicSetting([
            'enable_app_version_limit' => 1,
            'android_app_min_version' => '4.15.15',
            'ios_app_min_version' => '4.15.7',
        ]);

        $this->assertTrue(AppVersionLimitToolkit::shouldLimit('ZhiXiang-App/4.15.14 (Android 36; 23116PN5BC)'));
    }

    public function testShouldLimitWhenIosVersionLowerThanMinimum()
    {
        $this->mockMagicSetting([
            'enable_app_version_limit' => 1,
            'android_app_min_version' => '4.15.14',
            'ios_app_min_version' => '4.15.8',
        ]);

        $this->assertTrue(AppVersionLimitToolkit::shouldLimit('EduSoho/4.15.7 (iPhone; iOS 26.5; Scale/3.00)'));
    }

    public function testShouldNotLimitWhenSettingDisabled()
    {
        $this->mockMagicSetting([
            'enable_app_version_limit' => 0,
            'android_app_min_version' => '4.15.15',
        ]);

        $this->assertFalse(AppVersionLimitToolkit::shouldLimit('ZhiXiang-App/4.15.14 (Android 36; 23116PN5BC)'));
    }

    public function testShouldNotLimitWhenVersionEqualsMinimum()
    {
        $this->mockMagicSetting([
            'enable_app_version_limit' => 1,
            'android_app_min_version' => '4.15.14',
        ]);

        $this->assertFalse(AppVersionLimitToolkit::shouldLimit('ZhiXiang-App/4.15.14 (Android 36; 23116PN5BC)'));
    }

    public function testShouldNotLimitWhenMinimumVersionsAreEmpty()
    {
        $this->mockMagicSetting([
            'enable_app_version_limit' => 1,
        ], 2);

        $this->assertFalse(AppVersionLimitToolkit::shouldLimit('EduSoho/4.15.7 (iPhone; iOS 26.5; Scale/3.00)'));
        $this->assertFalse(AppVersionLimitToolkit::shouldLimit('ZhiXiang-App/4.15.14 (Android 36; 23116PN5BC)'));
    }

    public function testShouldOnlyLimitIosWhenOnlyIosMinimumVersionIsSet()
    {
        $this->mockMagicSetting([
            'enable_app_version_limit' => 1,
            'ios_app_min_version' => '4.15.8',
        ], 2);

        $this->assertTrue(AppVersionLimitToolkit::shouldLimit('EduSoho/4.15.7 (iPhone; iOS 26.5; Scale/3.00)'));
        $this->assertFalse(AppVersionLimitToolkit::shouldLimit('ZhiXiang-App/4.15.14 (Android 36; 23116PN5BC)'));
    }

    public function testShouldNotLimitWhenAppVersionMissing()
    {
        $this->mockMagicSettingNeverCalled();

        $this->assertFalse(AppVersionLimitToolkit::shouldLimit('EduSoho (iPhone; iOS 26.5; Scale/3.00)'));
    }

    public function testShouldNotLimitWhenUserAgentIsNotApp()
    {
        $this->mockMagicSettingNeverCalled();

        $this->assertFalse(AppVersionLimitToolkit::shouldLimit('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)'));
    }

    private function mockMagicSetting(array $setting, $times = 1)
    {
        $settingService = $this->getMockBuilder(\stdClass::class)->setMethods(['get'])->getMock();
        $settingService->expects($this->exactly($times))->method('get')->with('magic', [])->willReturn($setting);
        $this->setSettingService($settingService);
    }

    private function mockMagicSettingNeverCalled()
    {
        $settingService = $this->getMockBuilder(\stdClass::class)->setMethods(['get'])->getMock();
        $settingService->expects($this->never())->method('get');
        $this->setSettingService($settingService);
    }

    private function setSettingService($settingService)
    {
        $biz = new Biz();
        $biz['autoloader'] = new class($settingService) {
            private $settingService;

            public function __construct($settingService)
            {
                $this->settingService = $settingService;
            }

            public function autoload($type, $alias)
            {
                return $this->settingService;
            }
        };

        $serviceKernel = ServiceKernel::create('test', true)->setBiz($biz);

        $reflection = new \ReflectionObject($serviceKernel);
        $pool = $reflection->getProperty('pool');
        $pool->setAccessible(true);
        $pool->setValue($serviceKernel, []);
    }
}
