<?php

namespace Tests\Unit\Registration;

use Biz\Registration\RegistrationSettings;
use PHPUnit\Framework\TestCase;

class RegistrationSettingsTest extends TestCase
{
    public function testDefaultsContainThreeTypes()
    {
        $settings = RegistrationSettings::defaults();

        $this->assertFalse($settings['enabled']);
        $this->assertSame(['jobs', 'events', 'study'], array_keys($settings['types']));
        $this->assertSame('职业发展', $settings['types']['jobs']['name']['zh']);
    }

    public function testFillDefaultsSeedsMissingKeysWithoutOverwritingStoredValues()
    {
        $settings = RegistrationSettings::fillDefaults([
            'enabled' => true,
            'max_video_size_mb' => 512,
            'custom_key' => 'kept',
        ]);

        $this->assertTrue($settings['enabled']);
        $this->assertSame(512, $settings['max_video_size_mb']);
        $this->assertSame('kept', $settings['custom_key']);
        $this->assertArrayHasKey('types', $settings);
        $this->assertSame(24, $settings['export_retention_hours']);
    }

    public function testFillDefaultsDoesNotRestoreRemovedTypes()
    {
        $types = [
            'custom' => [
                'name' => ['zh' => '自定义', 'en' => 'Custom'],
                'description' => ['zh' => '', 'en' => ''],
                'enabled' => true,
                'seq' => 10,
            ],
        ];

        $settings = RegistrationSettings::fillDefaults(['types' => $types]);

        $this->assertSame($types, $settings['types']);
        $this->assertArrayNotHasKey('jobs', $settings['types']);
    }
}
