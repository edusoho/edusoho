<?php

namespace Tests\Unit\OrderFacade\Service;

use Biz\OrderFacade\Service\Impl\WeChatAppVirtualPaymentSyncServiceImpl;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;

class WeChatAppVirtualPaymentSyncServiceTest extends TestCase
{
    public function testOrderCreateStopsAtMaxAttempts()
    {
        $payService = new FakeVirtualPaymentSyncPayService([
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ], [
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ]);
        $schedulerService = new FakeVirtualPaymentSyncSchedulerService();
        $service = $this->createService($payService, $schedulerService);

        $result = $service->syncFromScheduledJob('T202606240001', 12, 'order_create');

        $this->assertEquals('waiting', $result['syncStatus']);
        $this->assertFalse($result['isPaid']);
        $this->assertEquals(0, $result['nextRetrySeconds']);
        $this->assertNull($schedulerService->registeredJob);
    }

    public function testClientSuccessStartsIndependentRetryAfterOrderCreateExhausted()
    {
        $payService = new FakeVirtualPaymentSyncPayService([
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ], [
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ]);
        $schedulerService = new FakeVirtualPaymentSyncSchedulerService();
        $service = $this->createService($payService, $schedulerService);

        $service->syncFromScheduledJob('T202606240001', 12, 'order_create');
        $result = $service->syncFromClientSuccess('T202606240001');

        $this->assertEquals('waiting', $result['syncStatus']);
        $this->assertFalse($result['isPaid']);
        $this->assertEquals(30, $result['nextRetrySeconds']);
        $this->assertEquals('WeChatAppVirtualPaymentOrderSyncJob_client_success_T202606240001_1', $schedulerService->registeredJob['name']);
        $this->assertEquals([
            'tradeSn' => 'T202606240001',
            'attempt' => 1,
            'reason' => 'client_success',
        ], $schedulerService->registeredJob['args']);
    }

    public function testScheduleUsesReasonSpecificJobNamesAndSkipsDuplicates()
    {
        $schedulerService = new FakeVirtualPaymentSyncSchedulerService();
        $service = $this->createService(new FakeVirtualPaymentSyncPayService([], []), $schedulerService);

        $service->schedule('T202606240001', 1, 'order_create');
        $orderCreateJob = $schedulerService->registeredJob;
        $service->schedule('T202606240001', 1, 'client_success');
        $clientSuccessJob = $schedulerService->registeredJob;
        $service->schedule('T202606240001', 1, 'client_success');

        $this->assertEquals('WeChatAppVirtualPaymentOrderSyncJob_order_create_T202606240001_1', $orderCreateJob['name']);
        $this->assertEquals('WeChatAppVirtualPaymentOrderSyncJob_client_success_T202606240001_1', $clientSuccessJob['name']);
        $this->assertEquals(2, $schedulerService->registerCount);
    }

    public function testScheduleReturnsExistingJobWhenRegisterHitsDuplicateRace()
    {
        $schedulerService = new FakeVirtualPaymentSyncSchedulerService();
        $schedulerService->throwDuplicateOnRegister = true;
        $service = $this->createService(new FakeVirtualPaymentSyncPayService([], []), $schedulerService);

        $job = $service->schedule('T202606240001', 1, 'client_success');

        $this->assertEquals('WeChatAppVirtualPaymentOrderSyncJob_client_success_T202606240001_1', $job['name']);
        $this->assertEquals(1, $schedulerService->registerCount);
    }

    public function testScheduledJobSchedulesNextAttemptWhenPlatformQueryThrows()
    {
        $logger = new FakeVirtualPaymentSyncLogger();
        $payService = new FakeVirtualPaymentSyncPayService([
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ], []);
        $payService->queryException = new \RuntimeException('query_order timeout');
        $schedulerService = new FakeVirtualPaymentSyncSchedulerService();
        $service = $this->createService($payService, $schedulerService, null, $logger);

        $result = $service->syncFromScheduledJob('T202606240001', 3, 'order_create');

        $this->assertEquals('waiting', $result['syncStatus']);
        $this->assertFalse($result['isPaid']);
        $this->assertEquals(30, $result['nextRetrySeconds']);
        $this->assertEquals([
            'tradeSn' => 'T202606240001',
            'attempt' => 4,
            'reason' => 'order_create',
        ], $schedulerService->registeredJob['args']);
        $this->assertEquals('wechat_app_virtual_payment.order_sync_query.exception', $logger->errorLogs[0][0]);
        $this->assertEquals('T202606240001', $logger->errorLogs[0][1]['tradeSn']);
        $this->assertEquals(3, $logger->errorLogs[0][1]['attempt']);
        $this->assertEquals('order_create', $logger->errorLogs[0][1]['reason']);
        $this->assertEquals('query_order timeout', $logger->errorLogs[0][1]['error']);
    }

    public function testClientSuccessSchedulesFirstAttemptWhenPlatformQueryThrows()
    {
        $payService = new FakeVirtualPaymentSyncPayService([
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ], []);
        $payService->queryException = new \RuntimeException('query_order timeout');
        $schedulerService = new FakeVirtualPaymentSyncSchedulerService();
        $service = $this->createService($payService, $schedulerService);

        $result = $service->syncFromClientSuccess('T202606240001');

        $this->assertEquals('waiting', $result['syncStatus']);
        $this->assertFalse($result['isPaid']);
        $this->assertEquals(30, $result['nextRetrySeconds']);
        $this->assertEquals([
            'tradeSn' => 'T202606240001',
            'attempt' => 1,
            'reason' => 'client_success',
        ], $schedulerService->registeredJob['args']);
    }

    public function testClientSuccessKeepsWaitingWhenPlatformQueryDoesNotMarkTradePaid()
    {
        $payService = new FakeVirtualPaymentSyncPayService([
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ], [
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
            'platform_trade' => null,
        ]);
        $schedulerService = new FakeVirtualPaymentSyncSchedulerService();
        $service = $this->createService($payService, $schedulerService);

        $result = $service->syncFromClientSuccess('T202606240001');

        $this->assertEquals(['T202606240001'], $payService->queriedTradeSns);
        $this->assertEquals('waiting', $result['syncStatus']);
        $this->assertFalse($result['isPaid']);
        $this->assertEquals(30, $result['nextRetrySeconds']);
        $this->assertEquals([
            'tradeSn' => 'T202606240001',
            'attempt' => 1,
            'reason' => 'client_success',
        ], $schedulerService->registeredJob['args']);
    }

    public function testSyncUsesTradeScopedLock()
    {
        $payService = new FakeVirtualPaymentSyncPayService([
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ], [
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ]);
        $schedulerService = new FakeVirtualPaymentSyncSchedulerService();
        $lock = new FakeVirtualPaymentSyncLock();
        $service = $this->createService($payService, $schedulerService, $lock);

        $service->syncFromClientSuccess('T202606240001');

        $this->assertEquals(['wechat_app_virtual_payment_sync_T202606240001'], $lock->lockedNames);
        $this->assertEquals(['wechat_app_virtual_payment_sync_T202606240001'], $lock->releasedNames);
    }

    public function testPaidTradeDoesNotScheduleRetry()
    {
        $payService = new FakeVirtualPaymentSyncPayService([
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'created',
        ], [
            'trade_sn' => 'T202606240001',
            'platform' => 'wechat_app',
            'status' => 'paid',
        ]);
        $schedulerService = new FakeVirtualPaymentSyncSchedulerService();
        $service = $this->createService($payService, $schedulerService);

        $result = $service->syncFromClientSuccess('T202606240001');

        $this->assertEquals('paid', $result['syncStatus']);
        $this->assertTrue($result['isPaid']);
        $this->assertEquals(0, $result['nextRetrySeconds']);
        $this->assertNull($schedulerService->registeredJob);
    }

    private function createService($payService, $schedulerService, $lock = null, $logger = null)
    {
        $biz = new Biz();
        $biz['@Pay:PayService'] = $payService;
        $biz['@Scheduler:SchedulerService'] = $schedulerService;
        $biz['lock'] = $lock ?: new FakeVirtualPaymentSyncLock();
        $biz['logger'] = $logger ?: new FakeVirtualPaymentSyncLogger();

        return new WeChatAppVirtualPaymentSyncServiceImpl($biz);
    }
}

class FakeVirtualPaymentSyncPayService
{
    public $queriedTradeSns = [];
    public $queryException;
    private $trade;
    private $syncedTrade;

    public function __construct(array $trade, array $syncedTrade)
    {
        $this->trade = $trade;
        $this->syncedTrade = $syncedTrade;
    }

    public function getTradeByTradeSn($tradeSn)
    {
        return $this->trade;
    }

    public function queryTradeFromPlatform($tradeSn)
    {
        $this->queriedTradeSns[] = $tradeSn;
        if ($this->queryException) {
            throw $this->queryException;
        }

        return $this->syncedTrade;
    }
}

class FakeVirtualPaymentSyncSchedulerService
{
    public $registeredJob;
    public $registerCount = 0;
    public $throwDuplicateOnRegister = false;
    private $jobs = [];

    public function getJobByName($name)
    {
        return empty($this->jobs[$name]) ? null : $this->jobs[$name];
    }

    public function register(array $job)
    {
        ++$this->registerCount;
        $this->registeredJob = $job;
        $this->jobs[$job['name']] = $job;
        if ($this->throwDuplicateOnRegister) {
            throw new \RuntimeException('Duplicate job name.');
        }

        return ['id' => $this->registerCount] + $job;
    }
}

class FakeVirtualPaymentSyncLock
{
    public $lockedNames = [];
    public $releasedNames = [];

    public function get($name, $timeout)
    {
        $this->lockedNames[] = $name;

        return true;
    }

    public function release($name)
    {
        $this->releasedNames[] = $name;

        return true;
    }
}

class FakeVirtualPaymentSyncLogger
{
    public $errorLogs = [];

    public function error($message, array $context = [])
    {
        $this->errorLogs[] = [$message, $context];
    }
}
