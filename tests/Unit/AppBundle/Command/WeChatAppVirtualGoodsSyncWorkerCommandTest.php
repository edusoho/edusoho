<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\WeChatAppVirtualGoodsSyncWorkerCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class WeChatAppVirtualGoodsSyncWorkerCommandTest extends TestCase
{
    public function testExecuteRunsVirtualGoodsWorkerWithOptions()
    {
        $service = new FakeVirtualGoodsWorkerServiceForCommand();
        $command = new TestableWeChatAppVirtualGoodsSyncWorkerCommand($service);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            '--wechat-env' => '1',
            '--time-limit' => '300',
            '--sleep' => '2',
            '--batch-id' => 'batch-1',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertSame([1, [
            'timeLimit' => 300,
            'sleep' => 2,
            'batchId' => 'batch-1',
        ]], $service->workerRuns[0]);
        $this->assertContains('processed: 2', $tester->getDisplay());
    }

    public function testExecuteReturnsZeroWhenAnotherWorkerOwnsTheLock()
    {
        $service = new FakeVirtualGoodsWorkerServiceForCommand();
        $service->workerResult = [
            'acquired' => false,
            'message' => '已有同步执行器运行中',
        ];
        $command = new TestableWeChatAppVirtualGoodsSyncWorkerCommand($service);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute(['--wechat-env' => '0']);

        $this->assertSame(0, $exitCode);
        $this->assertContains('已有同步执行器运行中', $tester->getDisplay());
    }
}

class TestableWeChatAppVirtualGoodsSyncWorkerCommand extends WeChatAppVirtualGoodsSyncWorkerCommand
{
    private $service;

    public function __construct(FakeVirtualGoodsWorkerServiceForCommand $service)
    {
        parent::__construct();
        $this->service = $service;
    }

    protected function initServiceKernel()
    {
    }

    protected function getVirtualGoodsService()
    {
        return $this->service;
    }
}

class FakeVirtualGoodsWorkerServiceForCommand
{
    public $workerRuns = [];

    public $workerResult = [
        'acquired' => true,
        'processed' => 2,
        'message' => '同步执行完成',
    ];

    public function runSyncWorker($env, array $options = [])
    {
        $this->workerRuns[] = [(int) $env, $options];

        return $this->workerResult;
    }
}
