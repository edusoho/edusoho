<?php

namespace AppBundle\Common;

use Topxia\Service\Common\ServiceKernel;

class AppVersionLimitToolkit
{
    public static function shouldLimit($userAgent)
    {
        $app = DeviceToolkit::parseAppUserAgent($userAgent);
        if (!in_array($app['client'], ['ios', 'android'], true)) {
            return false;
        }

        if (empty($app['version'])) {
            return false;
        }

        $setting = self::getSettingService()->get('magic', []);
        if (empty($setting['enable_app_version_limit'])) {
            return false;
        }

        $minimumVersion = self::getMinimumVersion($app['client'], $setting);
        if (empty($minimumVersion)) {
            return false;
        }

        return version_compare($app['version'], $minimumVersion, '<');
    }

    private static function getMinimumVersion($client, array $setting)
    {
        if ('ios' === $client) {
            return empty($setting['ios_app_min_version']) ? null : $setting['ios_app_min_version'];
        }

        if ('android' === $client) {
            return empty($setting['android_app_min_version']) ? null : $setting['android_app_min_version'];
        }

        return null;
    }

    private static function getSettingService()
    {
        return ServiceKernel::instance()->createService('System:SettingService');
    }
}
