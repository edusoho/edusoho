<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Trade\Factory;

use ApiBundle\Api\Resource\Trade\Factory\WeChatPayMiniAppTrade;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class WeChatPayMiniAppTradeTest extends TestCase
{
    public function testCreatePassesPublishedVirtualGoodsToPayServiceWithoutSessionKey()
    {
        $payService = new FakeMiniAppTradePayService();
        $virtualGoodsService = new FakeMiniAppTradeVirtualGoodsService([
            'productId' => 'es_vg_0_course_123_9900',
            'price' => 9900,
        ]);
        $trade = $this->createTrade($payService, $virtualGoodsService);

        $trade->create([
            'type' => 'purchase',
            'userId' => 12,
            'clientIp' => '127.0.0.1',
            'orderSn' => 'ORDER_SN',
            'openid' => 'OPENID',
        ]);

        $fields = $payService->createdTradeFields;
        $this->assertEquals('wechat_app', $fields['platform']);
        $this->assertEquals('Js', $fields['platform_type']);
        $this->assertEquals('OPENID', $fields['open_id']);
        $this->assertArrayNotHasKey('notify_url', $fields);
        $this->assertEquals('es_vg_0_course_123_9900', $fields['virtual_product_id']);
        $this->assertEquals(9900, $fields['virtual_goods_price']);
        $this->assertArrayNotHasKey('session_key', $fields);
        $this->assertEquals([[0, 'course', 123, 9900]], $virtualGoodsService->publishedQueries);
    }

    public function testCreateSchedulesOrderCreateVirtualPaymentSync()
    {
        $payService = new FakeMiniAppTradePayService([
            'trade_sn' => 'T202606170001',
            'status' => 'created',
            'cash_amount' => 9900,
        ]);
        $syncService = new FakeMiniAppTradeVirtualPaymentSyncService();
        $trade = $this->createTrade(
            $payService,
            new FakeMiniAppTradeVirtualGoodsService([
                'productId' => 'vg0c751d94711990d4795caed302',
                'price' => 9900,
            ]),
            null,
            null,
            null,
            null,
            $syncService
        );

        $trade->create([
            'type' => 'purchase',
            'userId' => 12,
            'clientIp' => '127.0.0.1',
            'orderSn' => 'ORDER_SN',
            'openid' => 'OPENID',
        ]);

        $this->assertEquals([
            'T202606170001',
            1,
            'order_create',
            30,
        ], $syncService->scheduled);
    }

    public function testCreateReturnsTradeWhenOrderSyncScheduleFails()
    {
        $logger = new FakeMiniAppTradeLogger();
        $payService = new FakeMiniAppTradePayService([
            'trade_sn' => 'T202606170001',
            'status' => 'created',
            'cash_amount' => 9900,
        ]);
        $syncService = new FakeMiniAppTradeVirtualPaymentSyncService();
        $syncService->throwOnSchedule = true;
        $trade = $this->createTrade(
            $payService,
            new FakeMiniAppTradeVirtualGoodsService([
                'productId' => 'vg0c751d94711990d4795caed302',
                'price' => 9900,
            ]),
            null,
            null,
            null,
            null,
            $syncService,
            $logger
        );

        $createdTrade = $trade->create([
            'type' => 'purchase',
            'userId' => 12,
            'clientIp' => '127.0.0.1',
            'orderSn' => 'ORDER_SN',
            'openid' => 'OPENID',
        ]);

        $this->assertEquals('T202606170001', $createdTrade['trade_sn']);
        $this->assertEquals([
            'T202606170001',
            1,
            'order_create',
            30,
        ], $syncService->scheduled);
        $this->assertEquals('wechat_app_virtual_payment.order_sync_schedule.exception', $logger->errorLogs[0][0]);
        $this->assertEquals('T202606170001', $logger->errorLogs[0][1]['tradeSn']);
        $this->assertEquals('Scheduler unavailable.', $logger->errorLogs[0][1]['error']);
    }

    public function testCreateAlwaysUsesFormalEnvWhenLegacySettingIsSandbox()
    {
        $virtualGoodsService = new FakeMiniAppTradeVirtualGoodsService([
            'productId' => 'es_vg_0_course_123_9900',
            'price' => 9900,
        ]);
        $trade = $this->createTrade(
            new FakeMiniAppTradePayService(),
            $virtualGoodsService,
            new FakeMiniAppTradeSettingService(['virtualPayEnv' => 1])
        );

        $trade->create([
            'type' => 'purchase',
            'userId' => 12,
            'clientIp' => '127.0.0.1',
            'orderSn' => 'ORDER_SN',
            'openid' => 'OPENID',
        ]);

        $this->assertEquals([[0, 'course', 123, 9900]], $virtualGoodsService->publishedQueries);
    }

    public function testCreateRequestsSyncAndThrowsWhenVirtualGoodsIsNotPublished()
    {
        $virtualGoodsService = new FakeMiniAppTradeVirtualGoodsService(null);
        $trade = $this->createTrade(
            new FakeMiniAppTradePayService(),
            $virtualGoodsService
        );

        try {
            $trade->create([
                'type' => 'purchase',
                'userId' => 12,
                'clientIp' => '127.0.0.1',
                'orderSn' => 'ORDER_SN',
                'openid' => 'OPENID',
            ]);
            $this->fail('Expected virtual goods sync exception.');
        } catch (\RuntimeException $e) {
            $this->assertEquals('商品尚未同步到微信小程序虚拟支付平台，请稍后重试', $e->getMessage());
        }

        $this->assertEquals([[0, 'course', 123, 9900, 'order_create']], $virtualGoodsService->syncRequests);
    }

    public function testCreateUsesGoodsSpecsOriginalPriceWhenOrderHasDiscount()
    {
        $payService = new FakeMiniAppTradePayService();
        $virtualGoodsService = new FakeMiniAppTradeVirtualGoodsService([
            'productId' => 'es_vg_0_course_123_9900',
            'price' => 9900,
        ]);
        $trade = $this->createTrade(
            $payService,
            $virtualGoodsService,
            null,
            new FakeMiniAppTradeOrderFacadeService(8800),
            new FakeMiniAppTradeGoodsService('99.00'),
            new FakeMiniAppTradeOrderService(8800)
        );

        $trade->create([
            'type' => 'purchase',
            'userId' => 12,
            'clientIp' => '127.0.0.1',
            'orderSn' => 'ORDER_SN',
            'openid' => 'OPENID',
        ]);

        $this->assertEquals([[0, 'course', 123, 9900]], $virtualGoodsService->publishedQueries);
        $this->assertEquals(8800, $payService->createdTradeFields['amount']);
        $this->assertEquals(9900, $payService->createdTradeFields['virtual_goods_price']);
    }

    private function createTrade($payService, $virtualGoodsService, $settingService = null, $orderFacadeService = null, $goodsService = null, $orderService = null, $syncService = null, $logger = null)
    {
        $trade = new WeChatPayMiniAppTrade();
        $trade->setContainer(new FakeMiniAppTradeContainer());
        $settingService = $settingService ?: new FakeMiniAppTradeSettingService();
        $orderFacadeService = $orderFacadeService ?: new FakeMiniAppTradeOrderFacadeService();
        $goodsService = $goodsService ?: new FakeMiniAppTradeGoodsService('99.00');
        $trade->setBiz(new FakeMiniAppTradeBiz([
            'Pay:PayService' => $payService,
            'Order:OrderService' => $orderService ?: new FakeMiniAppTradeOrderService(),
            'OrderFacade:OrderFacadeService' => $orderFacadeService,
            'Goods:GoodsService' => $goodsService,
            'System:SettingService' => $settingService,
            'WeChatAppPlugin:VirtualGoods:VirtualGoodsService' => $virtualGoodsService,
            'OrderFacade:WeChatAppVirtualPaymentSyncService' => $syncService ?: new FakeMiniAppTradeVirtualPaymentSyncService(),
        ], $logger));

        return $trade;
    }
}

class FakeMiniAppTradeContainer
{
    public function get($id)
    {
        return new FakeMiniAppTradeRouter();
    }
}

class FakeMiniAppTradeRouter
{
    public function generate($route, $parameters = [], $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH)
    {
        return 'https://example.com/'.$route;
    }
}

class FakeMiniAppTradeBiz extends \ArrayObject
{
    private $services;

    public function __construct(array $services, $logger = null)
    {
        parent::__construct(null === $logger ? [] : ['logger' => $logger]);
        $this->services = $services;
    }

    public function service($alias)
    {
        return $this->services[$alias];
    }
}

class FakeMiniAppTradePayService
{
    public $createdTradeFields;
    private $trade;

    public function __construct(array $trade = [])
    {
        $this->trade = array_merge([
            'trade_sn' => 'T202606170001',
            'status' => 'created',
        ], $trade);
    }

    public function createTrade($fields)
    {
        $this->createdTradeFields = $fields;

        return $this->trade;
    }
}

class FakeMiniAppTradeVirtualPaymentSyncService
{
    public $scheduled;
    public $throwOnSchedule = false;

    public function schedule($tradeSn, $attempt, $reason, $delay = 30)
    {
        $this->scheduled = [$tradeSn, $attempt, $reason, $delay];
        if ($this->throwOnSchedule) {
            throw new \RuntimeException('Scheduler unavailable.');
        }

        return ['scheduled' => true];
    }
}

class FakeMiniAppTradeOrderService
{
    private $payAmount;

    public function __construct($payAmount = 9900)
    {
        $this->payAmount = $payAmount;
    }

    public function getOrderBySn($sn)
    {
        return [
            'id' => 9,
            'sn' => $sn,
            'pay_amount' => $this->payAmount,
            'title' => '课程订单',
        ];
    }

    public function findOrderItemsByOrderId($orderId)
    {
        return [[
            'order_id' => $orderId,
            'target_type' => 'course',
            'target_id' => 123,
            'pay_amount' => $this->payAmount,
        ]];
    }
}

class FakeMiniAppTradeOrderFacadeService
{
    private $cashAmount;

    public function __construct($cashAmount = null)
    {
        $this->cashAmount = $cashAmount;
    }

    public function getTradePayCashAmount($order, $coinAmount = 0)
    {
        if (null !== $this->cashAmount) {
            return $this->cashAmount / 100;
        }

        return $order['pay_amount'] / 100;
    }
}

class FakeMiniAppTradeGoodsService
{
    private $price;

    public function __construct($price)
    {
        $this->price = $price;
    }

    public function getGoodsSpecs($id)
    {
        return [
            'id' => (int) $id,
            'price' => $this->price,
        ];
    }
}

class FakeMiniAppTradeSettingService
{
    private $wechatAppSetting;

    public function __construct(array $wechatAppSetting = [])
    {
        $this->wechatAppSetting = $wechatAppSetting;
    }

    public function get($name, $default = [])
    {
        if ('wechat_app' === $name) {
            return array_merge($default, $this->wechatAppSetting);
        }

        return $default;
    }
}

class FakeMiniAppTradeVirtualGoodsService
{
    public $publishedQueries = [];
    public $syncRequests = [];

    private $published;

    public function __construct($published)
    {
        $this->published = $published;
    }

    public function getPublishedByTargetAndPrice($env, $targetType, $targetId, $price)
    {
        $this->publishedQueries[] = [(int) $env, $targetType, (int) $targetId, (int) $price];

        return $this->published;
    }

    public function requestSyncAndPublish($env, $targetType, $targetId, $price, $reason = 'manual')
    {
        $this->syncRequests[] = [(int) $env, $targetType, (int) $targetId, (int) $price, $reason];

        return ['accepted' => true];
    }
}

class FakeMiniAppTradeLogger
{
    public $errorLogs = [];

    public function error($message, array $context = [])
    {
        $this->errorLogs[] = [$message, $context];
    }
}
