<?php

namespace Tests\Unit\Api\Setting;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Setting\Setting;
use Biz\BaseTestCase;
use Symfony\Component\DependencyInjection\Container;

class SettingTest extends BaseTestCase
{
    /**
     * @dataProvider videoQualityLabelSettings
     */
    public function testGetCourseExposesVideoQualityLabelWithShowByDefault(array $videoSetting, $expected)
    {
        $api = new Setting(new Container(), $this->getBiz());
        $settings = $this->mockBiz('System:SettingService');
        $settings->shouldReceive('get')->with('course', [])->andReturn([]);
        $settings->shouldReceive('get')->with('videoEffectiveTimeStatistics', [])->andReturn($videoSetting);

        $result = $api->get(new ApiRequest('', '', []), 'course');

        $this->assertSame($expected, $result['video_quality_label_enabled']);
    }

    public function videoQualityLabelSettings()
    {
        return [
            'legacy setting shows labels' => [[], 1],
            'enabled shows labels' => [['video_quality_label_enabled' => '1'], 1],
            'disabled hides labels' => [['video_quality_label_enabled' => '0'], 0],
        ];
    }

    public function testGetRegister()
    {
        $api = new Setting(new Container(), $this->getBiz());

        $apiRequest = new ApiRequest('', '', array());
        $result = $api->get($apiRequest, 'register');

        $this->assertArraySubset(array('mode' => 'closed'), $result);

        $actual = array(
            array('register_mode' => 'email', 'email_enabled' => 'closed', 'register_protective' => 'none'),
            array('register_mode' => 'email', 'email_enabled' => 'opened', 'register_protective' => 'low'),
            array('register_mode' => 'mobile', 'email_enabled' => 'closed', 'register_protective' => 'middle'),
            array('register_mode' => 'mobile', 'email_enabled' => 'opened', 'register_protective' => 'high'),
        );
        $expected = array(
            array('mode' => 'email', 'emailVerifyEnabled' => false, 'captchaEnabled' => false, 'level' => 'none'),
            array('mode' => 'email', 'emailVerifyEnabled' => true, 'captchaEnabled' => true, 'level' => 'low'),
            array('mode' => 'mobile', 'emailVerifyEnabled' => false, 'captchaEnabled' => true, 'level' => 'middle'),
            array('mode' => 'mobile', 'emailVerifyEnabled' => true, 'captchaEnabled' => true, 'level' => 'high'),
        );

        foreach ($actual as $key => $act) {
            $this->mockBiz('System:SettingService', array(
                array('functionName' => 'get', 'returnValue' => $act),
            ));

            $result = $api->get($apiRequest, 'register');
            $this->assertEquals($expected[$key], $result);
        }
    }
}
