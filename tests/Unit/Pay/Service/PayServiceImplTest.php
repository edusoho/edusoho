<?php

namespace Tests\Unit\Pay\Service;

use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\Pay\Service\Impl\PayServiceImpl;
use PHPUnit\Framework\TestCase;

class PayServiceImplTest extends TestCase
{
    public function testNotifyRefundedDoesNotUpdateTradeWhenConverterReturnsFailure()
    {
        $gateway = new FakeRefundNotifyGateway([
            [
                'status' => 'failure',
                'trade_sn' => 'T202606170001',
                'notify_data' => [],
            ],
            'failure',
        ]);
        $service = new TestablePayServiceImpl(new Biz(), $gateway);

        $response = $service->notifyRefunded('wechat_app', 'raw notify');

        $this->assertEquals('failure', $response);
        $this->assertFalse($service->refundedCalled);
    }

    public function testNotifyRefundedUpdatesTradeWhenConverterReturnsRefunded()
    {
        $gateway = new FakeRefundNotifyGateway([
            [
                'status' => 'refunded',
                'trade_sn' => 'T202606170001',
                'notify_data' => [],
            ],
            'success',
        ]);
        $service = new TestablePayServiceImpl(new Biz(), $gateway);

        $response = $service->notifyRefunded('wechat_app', 'raw notify');

        $this->assertEquals('success', $response);
        $this->assertTrue($service->refundedCalled);
        $this->assertEquals('T202606170001', $service->refundedTradeSn);
        $this->assertEquals('raw notify', $service->refundedData);
    }

    public function testUpdateTradeToRefundedReleasesLockWhenTradeAlreadyRefunded()
    {
        $biz = new Biz();
        $biz['lock'] = new FakeLock();

        $service = new AlreadyRefundedPayServiceImpl($biz, new FakePayTradeDao([
            'trade_sn' => 'T202606250001',
            'order_sn' => 'O202606250001',
            'status' => 'refunded',
        ]));

        $trade = $service->exposeUpdateTradeToRefunded('T202606250001', []);

        $this->assertEquals('T202606250001', $trade['trade_sn']);
        $this->assertTrue($biz['lock']->released);
    }
}

class TestablePayServiceImpl extends PayServiceImpl
{
    public $refundedCalled = false;
    public $refundedTradeSn;
    public $refundedData;
    private $paymentGateway;

    public function __construct(Biz $biz, $paymentGateway)
    {
        parent::__construct($biz);
        $this->paymentGateway = $paymentGateway;
    }

    protected function getPayment($payment)
    {
        return $this->paymentGateway;
    }

    protected function updateTradeToRefunded($tradeSn, $data)
    {
        $this->refundedCalled = true;
        $this->refundedTradeSn = $tradeSn;
        $this->refundedData = $data;

        return [];
    }
}

class FakeRefundNotifyGateway
{
    private $return;

    public function __construct(array $return)
    {
        $this->return = $return;
    }

    public function converterRefundNotify($data)
    {
        return $this->return;
    }
}

class AlreadyRefundedPayServiceImpl extends PayServiceImpl
{
    private $payTradeDao;

    public function __construct(Biz $biz, $payTradeDao)
    {
        parent::__construct($biz);
        $this->payTradeDao = $payTradeDao;
    }

    public function exposeUpdateTradeToRefunded($tradeSn, $data)
    {
        return parent::updateTradeToRefunded($tradeSn, $data);
    }

    protected function getPayTradeDao()
    {
        return $this->payTradeDao;
    }
}

class FakePayTradeDao
{
    private $trade;

    public function __construct(array $trade)
    {
        $this->trade = $trade;
    }

    public function getByTradeSn($tradeSn)
    {
        return $this->trade;
    }
}

class FakeLock
{
    public $released = false;

    public function get($key)
    {
    }

    public function release($key)
    {
        $this->released = true;
    }
}
