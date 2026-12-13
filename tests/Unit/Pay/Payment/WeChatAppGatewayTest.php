<?php

namespace Tests\Unit\Pay\Payment;

use Codeages\Biz\Pay\Exception\PayGatewayException;
use Codeages\Biz\Pay\Payment\WeChatAppGateway;
use Codeages\Biz\Pay\Payment\WeChatAppVirtualPaymentClient;
use PHPUnit\Framework\TestCase;

class WeChatAppGatewayTest extends TestCase
{
    public function testCreateTradeReturnsVirtualPaymentPayData()
    {
        $gateway = $this->createGateway();
        $data = $this->createTradeData();
        unset($data['session_key']);

        $result = $gateway->createTrade($data);

        $this->assertArrayHasKey('signData', $result);
        $this->assertArrayHasKey('paySig', $result);
        $this->assertArrayHasKey('signature', $result);
        $this->assertEquals('short_series_goods', $result['mode']);

        $signData = json_decode($result['signData'], true);
        $this->assertArrayNotHasKey('activitySellingPrice', $signData);
        $this->assertEquals([
            'offerId' => '145001',
            'buyQuantity' => 1,
            'env' => 1,
            'currencyType' => 'CNY',
            'productId' => 'es_vg_1_course_123_9900',
            'goodsPrice' => 9900,
            'outTradeNo' => 'T202606170001',
            'attach' => '{"user_id":12}',
        ], $signData);
        $this->assertEquals(hash_hmac('sha256', 'requestVirtualPayment&'.$result['signData'], 'sandbox-key'), $result['paySig']);
        $this->assertEquals(hash_hmac('sha256', $result['signData'], 'SESSIONKEY'), $result['signature']);
    }

    public function testCreateTradeDoesNotRequireNotifyUrl()
    {
        $gateway = $this->createGateway();
        $data = $this->createTradeData();
        unset($data['session_key']);
        unset($data['notify_url']);

        $result = $gateway->createTrade($data);

        $this->assertEquals('short_series_goods', $result['mode']);
    }

    public function testCreateTradeUsesActivitySellingPriceWhenDiscounted()
    {
        $gateway = $this->createGateway();
        $data = $this->createTradeData();
        $data['amount'] = 8800;
        unset($data['session_key']);

        $result = $gateway->createTrade($data);
        $signData = json_decode($result['signData'], true);

        $this->assertEquals(9900, $signData['goodsPrice']);
        $this->assertEquals(8800, $signData['activitySellingPrice']);
        $this->assertEquals(9900, $data['virtual_goods_price']);
    }

    public function testCreateTradeRejectsOrderAmountGreaterThanVirtualGoodsPrice()
    {
        $gateway = $this->createGateway();
        $data = $this->createTradeData();
        $data['amount'] = 10000;
        unset($data['session_key']);

        $this->expectException(PayGatewayException::class);
        $this->expectExceptionMessage('订单金额不能大于虚拟商品原价');

        $gateway->createTrade($data);
    }

    public function testCreateTradeRequiresSessionKey()
    {
        $gateway = $this->createGateway(null, null, function () {
            return null;
        });
        $data = $this->createTradeData();
        unset($data['session_key']);

        $this->expectException(PayGatewayException::class);
        $this->expectExceptionMessage('session_key');

        $gateway->createTrade($data);
    }

    public function testCreateTradeUsesStableCodeWhenSessionKeyExpired()
    {
        $gateway = $this->createGateway(null, null, function () {
            return null;
        });
        $data = $this->createTradeData();
        unset($data['session_key']);

        try {
            $gateway->createTrade($data);
            $this->fail('Expected PayGatewayException when session_key is missing.');
        } catch (PayGatewayException $e) {
            $this->assertEquals(15007, $e->getCode());
            $this->assertContains('session_key', $e->getMessage());
        }
    }

    public function testQueryTradeMapsPaidWechatOrder()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'platform_created_params' => [
                'open_id' => 'OPENID',
                'virtual_goods_price' => 9900,
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'wx_order_id' => 'WX202606170001',
                'status' => 2,
                'paid_time' => 1800000000,
                'paid_fee' => 9900,
            ],
        ];
        $gateway = $this->createGateway($payService, $client);

        $result = $gateway->queryTrade('T202606170001');

        $this->assertEquals([1, 'OPENID', 'T202606170001'], $client->queryOrderArgs);
        $this->assertEquals('paid', $result['status']);
        $this->assertEquals('WX202606170001', $result['cash_flow']);
        $this->assertEquals(1800000000, $result['paid_time']);
        $this->assertEquals(9900, $result['pay_amount']);
        $this->assertEquals('CNY', $result['cash_type']);
        $this->assertEquals('T202606170001', $result['trade_sn']);
        $this->assertEquals([1, 'T202606170001'], $client->notifyProvideGoodsArgs);
    }

    public function testQueryTradeReturnsNullWhenProvideGoodsNotifyFails()
    {
        $logger = new FakeWechatAppGatewayLogger();
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'platform_created_params' => [
                'open_id' => 'OPENID',
                'virtual_goods_price' => 9900,
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'status' => 2,
                'paid_fee' => 9900,
            ],
        ];
        $client->notifyProvideGoodsResponse = [
            'errcode' => 268490001,
            'errmsg' => 'notify failed',
        ];
        $gateway = $this->createGateway($payService, $client, null, $logger);

        $this->assertNull($gateway->queryTrade('T202606170001'));
        $this->assertEquals([1, 'T202606170001'], $client->notifyProvideGoodsArgs);
        $this->assertEquals('wechat_virtual_payment.provide_goods_notify.failed', $logger->errorLogs[0][0]);
        $this->assertEquals('T202606170001', $logger->errorLogs[0][1]['tradeSn']);
        $this->assertEquals(268490001, $logger->errorLogs[0][1]['response']['errcode']);
    }

    public function testQueryTradeReturnsNullWhenProvideGoodsNotifyThrows()
    {
        $logger = new FakeWechatAppGatewayLogger();
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'platform_created_params' => [
                'open_id' => 'OPENID',
                'virtual_goods_price' => 9900,
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'status' => 2,
                'paid_fee' => 9900,
            ],
        ];
        $client->notifyProvideGoodsException = new PayGatewayException('notify timeout');
        $gateway = $this->createGateway($payService, $client, null, $logger);

        $this->assertNull($gateway->queryTrade('T202606170001'));
        $this->assertEquals([1, 'T202606170001'], $client->notifyProvideGoodsArgs);
        $this->assertEquals('wechat_virtual_payment.provide_goods_notify.exception', $logger->errorLogs[0][0]);
        $this->assertEquals('T202606170001', $logger->errorLogs[0][1]['tradeSn']);
        $this->assertEquals(PayGatewayException::class, $logger->errorLogs[0][1]['exception']);
        $this->assertEquals('notify timeout', $logger->errorLogs[0][1]['error']);
    }

    public function testQueryTradeDoesNotNotifyWhenWechatOrderAlreadyDelivered()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'platform_created_params' => [
                'open_id' => 'OPENID',
                'virtual_goods_price' => 9900,
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'wx_order_id' => 'WX202606170001',
                'status' => 3,
                'paid_fee' => 9900,
            ],
        ];
        $gateway = $this->createGateway($payService, $client);

        $result = $gateway->queryTrade('T202606170001');

        $this->assertEquals('paid', $result['status']);
        $this->assertNull($client->notifyProvideGoodsArgs);
    }

    public function testQueryTradeDoesNotNotifyWhenWechatOrderAlreadySettled()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'platform_created_params' => [
                'open_id' => 'OPENID',
                'virtual_goods_price' => 9900,
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'wx_order_id' => 'WX202606170001',
                'status' => 4,
                'paid_fee' => 9900,
            ],
        ];
        $gateway = $this->createGateway($payService, $client);

        $result = $gateway->queryTrade('T202606170001');

        $this->assertEquals('paid', $result['status']);
        $this->assertNull($client->notifyProvideGoodsArgs);
    }

    public function testQueryTradeFallsBackToCashAmountWhenWechatPaidFeeMissing()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'cash_amount' => 8800,
            'platform_created_params' => [
                'open_id' => 'OPENID',
                'virtual_goods_price' => 9900,
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'wx_order_id' => 'WX202606170001',
                'status' => 2,
            ],
        ];
        $gateway = $this->createGateway($payService, $client);

        $result = $gateway->queryTrade('T202606170001');

        $this->assertEquals(8800, $result['pay_amount']);
    }

    public function testQueryTradeReturnsNullForUnpaidWechatOrder()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'platform_created_params' => ['open_id' => 'OPENID'],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => ['order_id' => 'T202606170001', 'status' => 1],
        ];
        $gateway = $this->createGateway($payService, $client);

        $this->assertNull($gateway->queryTrade('T202606170001'));
    }

    public function testConverterNotifyQueriesPlatformBeforeConvertingGoodsDeliverNotify()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'platform_created_params' => [
                'open_id' => 'OPENID',
                'virtual_goods_price' => 9900,
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'wx_order_id' => 'WX_FROM_QUERY',
                'transaction_id' => 'TX_FROM_QUERY',
                'status' => 2,
                'paid_time' => 1800000010,
                'paid_fee' => 9900,
            ],
        ];
        $gateway = $this->createGateway($payService, $client);

        list($data, $response) = $gateway->converterNotify(json_encode([
            'Event' => 'xpay_goods_deliver_notify',
            'OutTradeNo' => 'T202606170001',
            'WxOrderId' => 'WX202606170001',
            'WeChatPayInfo' => [
                'TransactionId' => 'TX_FROM_NOTIFY_SHOULD_NOT_BE_TRUSTED',
                'PaidTime' => 1800000000,
            ],
            'GoodsInfo' => [
                'ActualPrice' => 9900,
                'OrigPrice' => 10000,
                'Attach' => '{"user_id":12}',
            ],
        ]));

        $this->assertEquals([1, 'OPENID', 'T202606170001'], $client->queryOrderArgs);
        $this->assertNull($client->notifyProvideGoodsArgs);
        $this->assertEquals('paid', $data['status']);
        $this->assertEquals('TX_FROM_QUERY', $data['cash_flow']);
        $this->assertEquals(1800000010, $data['paid_time']);
        $this->assertEquals(9900, $data['pay_amount']);
        $this->assertEquals('CNY', $data['cash_type']);
        $this->assertEquals('T202606170001', $data['trade_sn']);
        $this->assertEquals('{"ErrCode":0,"ErrMsg":"success"}', $response);
    }

    public function testConverterNotifyReturnsFailureWhenPlatformQueryIsNotPaid()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'platform_created_params' => ['open_id' => 'OPENID'],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'status' => 1,
            ],
        ];
        $gateway = $this->createGateway($payService, $client);

        list($data, $response) = $gateway->converterNotify(json_encode([
            'Event' => 'xpay_goods_deliver_notify',
            'OutTradeNo' => 'T202606170001',
            'WeChatPayInfo' => [
                'TransactionId' => 'TX_FROM_NOTIFY_SHOULD_NOT_BE_TRUSTED',
                'PaidTime' => 1800000000,
            ],
            'GoodsInfo' => [
                'ActualPrice' => 9900,
                'Attach' => '{"user_id":12}',
            ],
        ]));

        $this->assertEquals([1, 'OPENID', 'T202606170001'], $client->queryOrderArgs);
        $this->assertEquals('failure', $data['status']);
        $this->assertEquals('T202606170001', $data['trade_sn']);
        $this->assertEquals('{"ErrCode":1,"ErrMsg":"failure"}', $response);
    }

    public function testConverterNotifyReturnsFailureForInvalidNotify()
    {
        $gateway = $this->createGateway();

        list($data, $response) = $gateway->converterNotify('{"Event":"unsupported"}');

        $this->assertEquals('failure', $data['status']);
        $this->assertEquals('{"ErrCode":1,"ErrMsg":"failure"}', $response);
    }

    public function testRefundIsFused()
    {
        $gateway = $this->createGateway();

        $this->expectException(PayGatewayException::class);
        $this->expectExceptionMessage('微信小程序虚拟支付暂不支持退款');

        $gateway->applyRefund(['trade_sn' => 'T202606170001']);
    }

    public function testConverterRefundNotifyQueriesPlatformBeforeConvertingRefundedTrade()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'cash_amount' => 9900,
            'platform_created_params' => [
                'open_id' => 'OPENID',
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'wx_order_id' => 'WX_PAY_ORDER',
                'transaction_id' => 'TX_PAY_ORDER',
                'status' => 5,
                'refund_fee' => 9900,
                'paid_time' => 1800000099,
                'wxpay_order_id' => 'WX_PAY_FLOW',
            ],
        ];
        $gateway = $this->createGateway($payService, $client);

        list($data, $response) = $gateway->converterRefundNotify(json_encode([
            'Event' => 'xpay_refund_notify',
            'OutTradeNo' => 'T202606170001',
            'RefundOrderId' => 'REFUND_NOTIFY_SHOULD_NOT_BE_TRUSTED',
        ]));

        $this->assertEquals([1, 'OPENID', 'T202606170001'], $client->queryOrderArgs);
        $this->assertEquals('refunded', $data['status']);
        $this->assertEquals('TX_PAY_ORDER', $data['cash_flow']);
        $this->assertEquals(1800000099, $data['refund_time']);
        $this->assertEquals(9900, $data['pay_amount']);
        $this->assertEquals('T202606170001', $data['trade_sn']);
        $this->assertEquals('WX_PAY_ORDER', $data['refund_sn']);
        $this->assertEquals('{"ErrCode":0,"ErrMsg":"success"}', $response);
    }

    public function testConverterRefundNotifyUsesMchOrderIdWhenOutTradeNoIsMissing()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'cash_amount' => 9900,
            'platform_created_params' => [
                'open_id' => 'OPENID',
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'wx_order_id' => 'WX_PAY_ORDER',
                'transaction_id' => 'TX_PAY_ORDER',
                'status' => 5,
                'refund_fee' => 9900,
                'paid_time' => 1800000099,
            ],
        ];
        $gateway = $this->createGateway($payService, $client);

        list($data, $response) = $gateway->converterRefundNotify(json_encode([
            'Event' => 'xpay_refund_notify',
            'MchOrderId' => 'T202606170001',
            'WxOrderId' => 'WX_NOTIFY_ORDER',
            'MchRefundId' => 'R202606170001',
            'WxRefundId' => 'WX_REFUND',
        ]));

        $this->assertEquals([1, 'OPENID', 'T202606170001'], $client->queryOrderArgs);
        $this->assertEquals('refunded', $data['status']);
        $this->assertEquals('T202606170001', $data['trade_sn']);
        $this->assertEquals('{"ErrCode":0,"ErrMsg":"success"}', $response);
    }

    public function testConverterRefundNotifyReturnsFailureWhenPlatformQueryIsNotRefunded()
    {
        $payService = new FakeWechatAppGatewayPayService([
            'trade_sn' => 'T202606170001',
            'platform_created_params' => [
                'open_id' => 'OPENID',
            ],
        ]);
        $client = new FakeWechatAppVirtualPaymentClient();
        $client->queryOrderResponse = [
            'errcode' => 0,
            'order' => [
                'order_id' => 'T202606170001',
                'status' => 2,
            ],
        ];
        $gateway = $this->createGateway($payService, $client);

        list($data, $response) = $gateway->converterRefundNotify(json_encode([
            'Event' => 'xpay_refund_notify',
            'OutTradeNo' => 'T202606170001',
        ]));

        $this->assertEquals([1, 'OPENID', 'T202606170001'], $client->queryOrderArgs);
        $this->assertEquals('failure', $data['status']);
        $this->assertEquals('T202606170001', $data['trade_sn']);
        $this->assertEquals('{"ErrCode":1,"ErrMsg":"failure"}', $response);
    }

    private function createGateway($payService = null, $client = null, $sessionKeyProvider = null, $logger = null)
    {
        if (null === $sessionKeyProvider) {
            $sessionKeyProvider = function ($openId) {
                return 'OPENID' === $openId ? 'SESSIONKEY' : null;
            };
        }
        $biz = new FakeWechatAppGatewayBiz([
            'payment.platforms' => [
                'wechat_app' => [
                    'appid' => 'wx-appid',
                    'secret' => 'wx-secret',
                    'offerId' => '145001',
                    'env' => 1,
                    'formalAppKey' => 'formal-key',
                    'sandboxAppKey' => 'sandbox-key',
                    'sessionKeyProvider' => $sessionKeyProvider,
                ],
            ],
        ]);
        if (!empty($logger)) {
            $biz['wechat_app.virtual_payment.logger'] = $logger;
        }
        $biz->services['Pay:PayService'] = $payService ?: new FakeWechatAppGatewayPayService([]);

        return new TestableWeChatAppGateway($biz, $client ?: new FakeWechatAppVirtualPaymentClient());
    }

    private function createTradeData()
    {
        return [
            'platform_type' => 'Js',
            'goods_title' => '课程订单',
            'goods_detail' => '',
            'attach' => ['user_id' => 12],
            'trade_sn' => 'T202606170001',
            'amount' => 9900,
            'notify_url' => 'https://example.com/callback/wechat_app/virtual_payment/notify',
            'create_ip' => '127.0.0.1',
            'open_id' => 'OPENID',
            'virtual_product_id' => 'es_vg_1_course_123_9900',
            'virtual_goods_price' => 9900,
            'session_key' => 'SESSIONKEY',
        ];
    }
}

class TestableWeChatAppGateway extends WeChatAppGateway
{
    private $client;

    public function __construct($biz, $client)
    {
        parent::__construct($biz);
        $this->client = $client;
    }

    protected function createVirtualPaymentClient()
    {
        return $this->client;
    }
}

class FakeWechatAppVirtualPaymentClient extends WeChatAppVirtualPaymentClient
{
    public $queryOrderArgs;
    public $queryOrderResponse = [];
    public $notifyProvideGoodsArgs;
    public $notifyProvideGoodsResponse = ['errcode' => 0, 'errmsg' => 'ok'];
    public $notifyProvideGoodsException;

    public function __construct()
    {
    }

    public function queryOrder($env, $openId, $outTradeNo)
    {
        $this->queryOrderArgs = [(int) $env, $openId, $outTradeNo];

        return $this->queryOrderResponse;
    }

    public function notifyProvideGoods($env, $orderId, $wxOrderId = '')
    {
        $this->notifyProvideGoodsArgs = [(int) $env, $orderId];
        if ($this->notifyProvideGoodsException) {
            throw $this->notifyProvideGoodsException;
        }

        return $this->notifyProvideGoodsResponse;
    }

    public function calcPaySig($uri, $postBody, $appKey = null)
    {
        return hash_hmac('sha256', $uri.'&'.$postBody, $appKey ?: 'sandbox-key');
    }

    public function calcSignature($postBody, $sessionKey)
    {
        return hash_hmac('sha256', $postBody, $sessionKey);
    }
}

class FakeWechatAppGatewayBiz extends \ArrayObject
{
    public $services = [];

    public function service($alias)
    {
        return $this->services[$alias];
    }
}

class FakeWechatAppGatewayPayService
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

class FakeWechatAppGatewayLogger
{
    public $errorLogs = [];

    public function error($message, array $context = [])
    {
        $this->errorLogs[] = [$message, $context];
    }
}
