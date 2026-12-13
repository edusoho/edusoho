<?php

namespace Tests\Unit\AppBundle\Common;

use AppBundle\Common\WeChatAppVirtualGoodsSyncCrontabInitializer;
use PHPUnit\Framework\TestCase;
use TiBeN\CrontabManager\CrontabJob;
use TiBeN\CrontabManager\CrontabRepository;

class WeChatAppVirtualGoodsSyncCrontabInitializerTest extends TestCase
{
    public function testBuildsWorkerCrontabLineFromCurrentApplicationPath()
    {
        $line = WeChatAppVirtualGoodsSyncCrontabInitializer::getCrontabLine(1, '/srv/edusoho/app', 'prod');

        $this->assertEquals(
            '* * * * * /srv/edusoho/app/console wechat-app:virtual-goods:sync-worker --env=prod --wechat-env=1 --time-limit=600 --sleep=3 >> /srv/edusoho/app/logs/wechat_virtual_goods_sync_worker_1.log 2>&1',
            $line
        );
    }

    public function testInitReplacesExistingWorkerCrontabForSameWechatEnv()
    {
        $oldJob = CrontabJob::createFromCrontabLine(
            '* * * * * /srv/edusoho/app/console wechat-app:virtual-goods:sync-worker --env=prod --wechat-env=1 --time-limit=60 --sleep=3'
        );
        $repository = $this->getMockBuilder(CrontabRepository::class)
            ->disableOriginalConstructor()
            ->getMock();
        $repository->expects($this->once())->method('findJobByRegex')
            ->with($this->callback(function ($regex) use ($oldJob) {
                return 1 === preg_match($regex, $oldJob->formatCrontabLine());
            }))
            ->willReturn([$oldJob]);
        $repository->expects($this->once())->method('removeJob')->with($oldJob);
        $repository->expects($this->once())->method('addJob')->with($this->callback(function (CrontabJob $job) {
            return '* * * * * /srv/edusoho/app/console wechat-app:virtual-goods:sync-worker --env=prod --wechat-env=1 --time-limit=600 --sleep=3 >> /srv/edusoho/app/logs/wechat_virtual_goods_sync_worker_1.log 2>&1 #EduSoho WeChat virtual goods worker env=1' === $job->formatCrontabLine();
        }));
        $repository->expects($this->once())->method('persist');

        WeChatAppVirtualGoodsSyncCrontabInitializer::init(1, $repository, '/srv/edusoho/app', 'prod');
    }
}
