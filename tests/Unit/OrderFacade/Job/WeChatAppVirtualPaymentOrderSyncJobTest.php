<?php

namespace Tests\Unit\OrderFacade\Job;

use Biz\OrderFacade\Job\WeChatAppVirtualPaymentOrderSyncJob;
use PHPUnit\Framework\TestCase;

class WeChatAppVirtualPaymentOrderSyncJobTest extends TestCase
{
    public function testExecuteDelegatesToVirtualPaymentSyncService()
    {
        $syncService = new FakeVirtualPaymentOrderSyncService();
        $job = new WeChatAppVirtualPaymentOrderSyncJob([
            'args' => [
                'tradeSn' => 'T202606240001',
                'attempt' => 1,
                'reason' => 'client_success',
            ],
        ], new FakeVirtualPaymentOrderSyncBiz($syncService));

        $job->execute();

        $this->assertEquals(['T202606240001', 1, 'client_success'], $syncService->syncArgs);
    }

    public function testExecuteDefaultsMissingReasonToOrderCreate()
    {
        $syncService = new FakeVirtualPaymentOrderSyncService();
        $job = new WeChatAppVirtualPaymentOrderSyncJob([
            'args' => [
                'tradeSn' => 'T202606240001',
                'attempt' => 1,
            ],
        ], new FakeVirtualPaymentOrderSyncBiz($syncService));

        $job->execute();

        $this->assertEquals(['T202606240001', 1, 'order_create'], $syncService->syncArgs);
    }
}

class FakeVirtualPaymentOrderSyncBiz extends \ArrayObject
{
    private $syncService;

    public function __construct($syncService)
    {
        parent::__construct([]);
        $this->syncService = $syncService;
    }

    public function service($alias)
    {
        if ('OrderFacade:WeChatAppVirtualPaymentSyncService' === $alias) {
            return $this->syncService;
        }

        throw new \RuntimeException('Unknown service '.$alias);
    }
}

class FakeVirtualPaymentOrderSyncService
{
    public $syncArgs;

    public function syncFromScheduledJob($tradeSn, $attempt, $reason)
    {
        $this->syncArgs = [$tradeSn, $attempt, $reason];

        return ['isPaid' => false];
    }
}
