<?php

namespace Biz\Registration;

final class RegistrationSettings
{
    public static function defaults()
    {
        return [
            'enabled' => false,
            'max_video_size_mb' => 200,
            'export_attachment_limit_bytes' => 2147483648,
            'export_retention_hours' => 24,
            'export_job_timeout_seconds' => 21600,
            'profile_field_map' => ['nationality' => ''],
            'types' => [
                'jobs' => [
                    'name' => ['zh' => '职业发展', 'en' => 'Career Development'],
                    'description' => ['zh' => '职业发展相关报名', 'en' => 'Career development registrations'],
                    'enabled' => true,
                    'seq' => 10,
                ],
                'events' => [
                    'name' => ['zh' => '活动中心', 'en' => 'Events'],
                    'description' => ['zh' => '活动相关报名', 'en' => 'Event registrations'],
                    'enabled' => true,
                    'seq' => 20,
                ],
                'study' => [
                    'name' => ['zh' => '来华留学', 'en' => 'Study in China'],
                    'description' => ['zh' => '来华留学相关报名', 'en' => 'Study in China registrations'],
                    'enabled' => true,
                    'seq' => 30,
                ],
            ],
        ];
    }

    public static function fillDefaults(array $settings)
    {
        $defaults = self::defaults();
        if (array_key_exists('types', $settings)) {
            unset($defaults['types']);
        }

        return array_replace($defaults, $settings);
    }
}
