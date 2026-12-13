<?php

namespace AppBundle\Common;

use AppBundle\System;
use TiBeN\CrontabManager\CrontabAdapter;
use TiBeN\CrontabManager\CrontabJob;
use TiBeN\CrontabManager\CrontabRepository;
use Topxia\Service\Common\ServiceKernel;

class WeChatAppVirtualGoodsSyncCrontabInitializer
{
    const TIME_LIMIT = 600;
    const SLEEP_SECONDS = 3;

    public static function init($wechatEnv, CrontabRepository $repository = null, $rootDir = null, $runtimeEnvironment = null)
    {
        $wechatEnv = self::normalizeWechatEnv($wechatEnv);
        if (!self::isSupported()) {
            throw new \RuntimeException('当前服务器不支持自动初始化 crontab，请联系运维人员处理。');
        }

        $repository = $repository ?: new CrontabRepository(new CrontabAdapter());
        foreach (self::findCrontabJobs($wechatEnv, $repository, $rootDir) as $job) {
            $repository->removeJob($job);
        }

        $job = CrontabJob::createFromCrontabLine(self::getCrontabLine($wechatEnv, $rootDir, $runtimeEnvironment));
        $job->comments = sprintf('EduSoho WeChat virtual goods worker env=%d', $wechatEnv);
        $repository->addJob($job);
        $repository->persist();
    }

    public static function isConfigured($wechatEnv)
    {
        if (!self::isSupported()) {
            return false;
        }

        return !empty(self::findCrontabJobs($wechatEnv));
    }

    public static function isSupported()
    {
        return in_array(System::getOS(), [System::OS_LINUX, System::OS_OSX], true);
    }

    public static function findCrontabJobs($wechatEnv, CrontabRepository $repository = null, $rootDir = null)
    {
        $repository = $repository ?: new CrontabRepository(new CrontabAdapter());

        return $repository->findJobByRegex(self::getCrontabJobRegex($wechatEnv, $rootDir));
    }

    public static function getCrontabJobRegex($wechatEnv, $rootDir = null)
    {
        $wechatEnv = self::normalizeWechatEnv($wechatEnv);
        $rootDir = self::resolveRootDir($rootDir);
        $commandIdentity = $rootDir.'/console wechat-app:virtual-goods:sync-worker';

        return '/'.preg_quote($commandIdentity, '/').'[^\r\n]*--wechat-env(?:=|\s+)'.$wechatEnv.'(?!\d)/';
    }

    public static function getCrontabLine($wechatEnv, $rootDir = null, $runtimeEnvironment = null)
    {
        $wechatEnv = self::normalizeWechatEnv($wechatEnv);
        $rootDir = self::resolveRootDir($rootDir);
        $logPath = sprintf('%s/logs/wechat_virtual_goods_sync_worker_%d.log', $rootDir, $wechatEnv);

        return sprintf(
            '* * * * * %s >> %s 2>&1',
            self::getCrontabJobCommand($wechatEnv, $rootDir, $runtimeEnvironment),
            $logPath
        );
    }

    public static function getCrontabJobCommand($wechatEnv, $rootDir = null, $runtimeEnvironment = null)
    {
        $wechatEnv = self::normalizeWechatEnv($wechatEnv);
        $rootDir = self::resolveRootDir($rootDir);
        $runtimeEnvironment = null === $runtimeEnvironment ? ServiceKernel::instance()->getEnvironment() : $runtimeEnvironment;
        $runtimeEnvironment = empty($runtimeEnvironment) ? 'prod' : $runtimeEnvironment;

        return sprintf(
            '%s/console wechat-app:virtual-goods:sync-worker --env=%s --wechat-env=%d --time-limit=%d --sleep=%d',
            $rootDir,
            $runtimeEnvironment,
            $wechatEnv,
            self::TIME_LIMIT,
            self::SLEEP_SECONDS
        );
    }

    private static function resolveRootDir($rootDir)
    {
        $rootDir = null === $rootDir ? ServiceKernel::instance()->getParameter('kernel.root_dir') : $rootDir;

        return rtrim($rootDir, '/');
    }

    private static function normalizeWechatEnv($wechatEnv)
    {
        $wechatEnv = (int) $wechatEnv;
        if (!in_array($wechatEnv, [0, 1], true)) {
            throw new \InvalidArgumentException('微信虚拟支付环境必须是 0 或 1。');
        }

        return $wechatEnv;
    }
}
