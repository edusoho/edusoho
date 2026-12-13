<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Trade;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Trade\TradeWechatAppVirtualPaymentSync;
use Biz\Common\CommonException;
use Biz\User\UserException;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\ParameterBag;

class TradeWechatAppVirtualPaymentSyncTest extends TestCase
{
    public function testAddReturnsPaidWhenWechatOrderIsSynced()
    {
        $resource = $this->createResource(
            new FakeTradeSyncPayService([
                'trade_sn' => 'T202606240001',
                'platform' => 'wechat_app',
                'user_id' => 12,
                'status' => 'paying',
            ]),
            new FakeTradeSyncService([
                'isPaid' => true,
                'syncStatus' => 'paid',
                'nextRetrySeconds' => 0,
            ])
        );

        $result = $resource->add($this->createRequest(), 'T202606240001');

        $this->assertTrue($result['isPaid']);
        $this->assertEquals('paid', $result['syncStatus']);
        $this->assertEquals(0, $result['nextRetrySeconds']);
        $this->assertEquals('/cashier_pay_success', $result['paidSuccessUrl']);
        $this->assertEquals('/cashier_pay_success_for_h5', $result['paidSuccessUrlH5']);
    }

    public function testAddSchedulesClientSuccessRetryWhenWechatOrderIsDelayed()
    {
        $syncService = new FakeTradeSyncService([
            'isPaid' => false,
            'syncStatus' => 'waiting',
            'nextRetrySeconds' => 30,
        ]);
        $resource = $this->createResource(
            new FakeTradeSyncPayService([
                'trade_sn' => 'T202606240001',
                'platform' => 'wechat_app',
                'user_id' => 12,
                'status' => 'paying',
            ]),
            $syncService
        );

        $result = $resource->add($this->createRequest(), 'T202606240001');

        $this->assertEquals('T202606240001', $syncService->syncedTradeSn);
        $this->assertFalse($result['isPaid']);
        $this->assertEquals('waiting', $result['syncStatus']);
        $this->assertEquals(30, $result['nextRetrySeconds']);
    }

    public function testAddRejectsOtherUsersTrade()
    {
        $resource = $this->createResource(
            new FakeTradeSyncPayService([
                'trade_sn' => 'T202606240001',
                'platform' => 'wechat_app',
                'user_id' => 99,
                'status' => 'paying',
            ]),
            new FakeTradeSyncService([])
        );

        $this->expectException(UserException::class);

        $resource->add($this->createRequest(), 'T202606240001');
    }

    public function testAddRejectsNonWechatAppTrade()
    {
        $resource = $this->createResource(
            new FakeTradeSyncPayService([
                'trade_sn' => 'T202606240001',
                'platform' => 'wechat',
                'user_id' => 12,
                'status' => 'paying',
            ]),
            new FakeTradeSyncService([])
        );

        $this->expectException(CommonException::class);

        $resource->add($this->createRequest(), 'T202606240001');
    }

    private function createResource($payService, $syncService)
    {
        $biz = new Biz();
        $biz['user'] = new FakeTradeSyncCurrentUser(12);
        $biz['@Pay:PayService'] = $payService;
        $biz['@OrderFacade:WeChatAppVirtualPaymentSyncService'] = $syncService;

        return new TradeWechatAppVirtualPaymentSync(new FakeTradeSyncContainer(), $biz);
    }

    private function createRequest()
    {
        return new ApiRequest('/api/trades/T202606240001/wechat_app_virtual_payment_syncs', 'POST', new ParameterBag(), new ParameterBag());
    }
}

class FakeTradeSyncPayService
{
    private $trade;

    public function __construct(array $trade)
    {
        $this->trade = $trade;
    }

    public function getTradeByTradeSn($tradeSn)
    {
        return $this->trade;
    }
}

class FakeTradeSyncService
{
    public $syncedTradeSn;
    private $result;

    public function __construct(array $result)
    {
        $this->result = $result;
    }

    public function syncFromClientSuccess($tradeSn)
    {
        $this->syncedTradeSn = $tradeSn;

        return $this->result;
    }
}

class FakeTradeSyncCurrentUser
{
    private $id;

    public function __construct($id)
    {
        $this->id = $id;
    }

    public function getId()
    {
        return $this->id;
    }
}

class FakeTradeSyncContainer implements ContainerInterface
{
    public function set($id, $service) {}

    public function get($id, $invalidBehavior = self::EXCEPTION_ON_INVALID_REFERENCE)
    {
        if ('router' === $id) {
            return new FakeTradeSyncRouter();
        }

        return null;
    }

    public function has($id) { return 'router' === $id; }

    public function initialized($id) { return false; }

    public function getParameter($name) {}

    public function hasParameter($name) { return false; }

    public function setParameter($name, $value) {}
}

class FakeTradeSyncRouter
{
    public function generate($route, $parameters = [], $referenceType = null)
    {
        return '/'.$route;
    }
}
