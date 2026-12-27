<?php

namespace Tests\Unit\AppBundle\Controller\AdminV2\System;

use AppBundle\Controller\AdminV2\System\VideoTaskSettingController;
use Biz\System\Service\CacheService;
use Biz\System\Service\SettingService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class VideoQualityLabelSettingTest extends TestCase
{
    /**
     * @dataProvider savedValues
     */
    public function testSaveNormalizesQualityLabelWithoutSchedulingStatisticsRefresh($submitted, $expected)
    {
        $controller = $this->controller([
            'statistical_dimension' => 'page',
            'play_rule' => 'no_action',
            'video_quality_label_enabled' => '1',
        ]);

        $controller->videoEffectiveLearningTimeSettingAction(Request::create('/settings/video', 'POST', [
            'statistical_dimension' => 'page',
            'play_rule' => 'no_action',
            'video_quality_label_enabled' => $submitted,
        ]));

        $this->assertSame('page', $controller->saved['statistical_dimension']);
        $this->assertSame($expected, $controller->saved['video_quality_label_enabled']);
        $this->assertSame($expected, $controller->view['effectiveTimeSetting']['video_quality_label_enabled']);
        $this->assertNull($controller->registeredJob);
    }

    public function savedValues()
    {
        return [
            'show' => ['1', '1'],
            'hide' => ['0', '0'],
        ];
    }

    public function testMissingFieldKeepsCurrentQualityLabelSetting()
    {
        $controller = $this->controller([
            'statistical_dimension' => 'page',
            'play_rule' => 'no_action',
            'video_quality_label_enabled' => '0',
        ]);

        $controller->videoEffectiveLearningTimeSettingAction(Request::create('/settings/video', 'POST', [
            'statistical_dimension' => 'page',
            'play_rule' => 'no_action',
        ]));

        $this->assertSame('0', $controller->saved['video_quality_label_enabled']);
        $this->assertSame('0', $controller->view['effectiveTimeSetting']['video_quality_label_enabled']);
        $this->assertNull($controller->registeredJob);
    }

    public function testMissingLegacySettingDefaultsToShow()
    {
        $controller = $this->controller([
            'statistical_dimension' => 'page',
            'play_rule' => 'no_action',
        ]);

        $controller->videoEffectiveLearningTimeSettingAction(Request::create('/settings/video'));

        $this->assertSame('1', $controller->view['effectiveTimeSetting']['video_quality_label_enabled']);
        $this->assertNull($controller->saved);
    }

    public function testStatisticsDimensionChangeStillSchedulesRefresh()
    {
        $controller = $this->controller([
            'statistical_dimension' => 'page',
            'play_rule' => 'no_action',
            'video_quality_label_enabled' => '1',
        ]);

        $controller->videoEffectiveLearningTimeSettingAction(Request::create('/settings/video', 'POST', [
            'statistical_dimension' => 'playing',
            'play_rule' => 'no_action',
            'video_quality_label_enabled' => '0',
        ]));

        $this->assertSame('0', $controller->saved['video_quality_label_enabled']);
        $this->assertNotNull($controller->registeredJob);
    }

    private function controller(array $storedSetting)
    {
        $controller = new VideoQualityLabelSettingController();
        $controller->storedSetting = $storedSetting;
        $container = new ContainerBuilder();
        $controller->setContainer($container);

        return $controller;
    }
}

class VideoQualityLabelSettingController extends VideoTaskSettingController
{
    public $storedSetting;
    public $saved;
    public $view;
    public $registeredJob;

    protected function getSettingService()
    {
        $controller = $this;

        return new class($controller) implements SettingService {
            private $controller;

            public function __construct($controller)
            {
                $this->controller = $controller;
            }

            public function get($name, $default = [])
            {
                return $this->controller->storedSetting;
            }

            public function set($name, $value)
            {
                $this->controller->saved = $value;
            }

            public function setByNamespace($namespace, $name, $value)
            {
            }

            public function node($name, $default = null)
            {
                return $default;
            }

            public function delete($name)
            {
            }

            public function deleteByNamespaceAndName($namespace, $name)
            {
            }

            public function isReservationOpen()
            {
                return false;
            }

            public function notifyCloudSmsUpdate(array $params)
            {
            }
        };
    }

    protected function getSchedulerService()
    {
        $controller = $this;

        return new class($controller) {
            private $controller;

            public function __construct($controller)
            {
                $this->controller = $controller;
            }

            public function register($job)
            {
                $this->controller->registeredJob = $job;

                return $job;
            }
        };
    }

    protected function getCacheService()
    {
        return new class() implements CacheService {
            public function set($name, $value, $expiredTime = 0)
            {
                return true;
            }

            public function get($name)
            {
                return null;
            }

            public function gets(array $names)
            {
                return [];
            }

            public function clear($name = null)
            {
            }
        };
    }

    public function render($view, array $parameters = [], Response $response = null)
    {
        $this->view = $parameters;

        return new Response();
    }
}
