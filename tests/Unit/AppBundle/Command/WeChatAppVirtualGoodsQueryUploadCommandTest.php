<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\WeChatAppVirtualGoodsQueryUploadCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class WeChatAppVirtualGoodsQueryUploadCommandTest extends TestCase
{
    public function testExecuteQueriesUploadGoodsTask()
    {
        $service = new FakeVirtualGoodsQueryUploadServiceForCommand();
        $service->result = [
            'errcode' => 0,
            'errmsg' => 'OK',
            'upload_item' => [[
                'id' => 'vg1c1234567890abcdef123456',
                'status' => 2,
                'errcode' => 0,
                'errmsg' => 'OK',
            ]],
        ];

        $command = new TestableWeChatAppVirtualGoodsQueryUploadCommand($service);
        $tester = new CommandTester($command);
        $exitCode = $tester->execute([
            '--wechat-env' => '1',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertSame([1], $service->queryRequests);
        $this->assertContains('wechatEnv: 1', $tester->getDisplay());
        $this->assertContains('id: vg1c1234567890abcdef123456', $tester->getDisplay());
        $this->assertContains('"upload_item"', $tester->getDisplay());
    }

    public function testExecuteFiltersUploadItemByProductId()
    {
        $service = new FakeVirtualGoodsQueryUploadServiceForCommand();
        $service->result = [
            'errcode' => 0,
            'errmsg' => 'OK',
            'upload_item' => [
                ['id' => 'vg1caaaaaaaaaaaaaaaaaaaaaaaa', 'status' => 2],
                ['id' => 'vg1cbbbbbbbbbbbbbbbbbbbbbbbb', 'status' => 3, 'errmsg' => 'failed'],
            ],
        ];

        $command = new TestableWeChatAppVirtualGoodsQueryUploadCommand($service);
        $tester = new CommandTester($command);
        $exitCode = $tester->execute([
            '--wechat-env' => '1',
            '--product-id' => 'vg1cbbbbbbbbbbbbbbbbbbbbbbbb',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertContains('id: vg1cbbbbbbbbbbbbbbbbbbbbbbbb', $tester->getDisplay());
        $this->assertNotContains('id: vg1caaaaaaaaaaaaaaaaaaaaaaaa', $tester->getDisplay());
    }
}

class TestableWeChatAppVirtualGoodsQueryUploadCommand extends WeChatAppVirtualGoodsQueryUploadCommand
{
    private $service;

    public function __construct(FakeVirtualGoodsQueryUploadServiceForCommand $service)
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

class FakeVirtualGoodsQueryUploadServiceForCommand
{
    public $result = [];

    public $queryRequests = [];

    public function queryUploadGoods($env)
    {
        $this->queryRequests[] = $env;

        return $this->result;
    }
}
