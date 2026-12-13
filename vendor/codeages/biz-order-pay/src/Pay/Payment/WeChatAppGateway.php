<?php

namespace Codeages\Biz\Pay\Payment;

use Codeages\Biz\Pay\Exception\PayGatewayException;
use Codeages\Biz\Pay\Status\PaidStatus;
use Codeages\Biz\Pay\Status\RefundedStatus;

class WeChatAppGateway extends AbstractGateway
{
    const MODE_SHORT_SERIES_GOODS = 'short_series_goods';
    const PAYMENT_PLATFORM_KEY = 'wechat_app';
    const PLATFORM_TYPE_JS = 'Js';
    const CURRENCY_CNY = 'CNY';
    const REQUEST_VIRTUAL_PAYMENT_METHOD = 'requestVirtualPayment';
    const BUY_QUANTITY = 1;
    const DEFAULT_ENV = 0;
    const ENV_SANDBOX = 1;
    const WECHAT_ORDER_STATUS_PAID = 2;
    const WECHAT_ORDER_STATUS_DELIVERED = 3;
    const WECHAT_ORDER_STATUS_SETTLED = 4;
    const WECHAT_ORDER_STATUS_REFUNDED = 5;
    const NOTIFY_EVENT_GOODS_DELIVER = 'xpay_goods_deliver_notify';
    const NOTIFY_EVENT_REFUND = 'xpay_refund_notify';
    const NOTIFY_STATUS_FAILURE = 'failure';
    const NOTIFY_RESPONSE_SUCCESS = '{"ErrCode":0,"ErrMsg":"success"}';
    const NOTIFY_RESPONSE_FAILURE = '{"ErrCode":1,"ErrMsg":"failure"}';
    const ERROR_SESSION_KEY_EXPIRED = 15007;

    public function createTrade($data)
    {
        $this->checkRequiredFields($data, [
            'platform_type',
            'goods_title',
            'trade_sn',
            'amount',
            'create_ip',
            'open_id',
            'virtual_product_id',
            'virtual_goods_price',
        ]);

        if (self::PLATFORM_TYPE_JS !== $data['platform_type']) {
            throw new PayGatewayException('微信小程序虚拟支付仅支持 Js 平台类型');
        }

        if ((int) $data['amount'] > (int) $data['virtual_goods_price']) {
            throw new PayGatewayException('微信小程序虚拟支付订单金额不能大于虚拟商品原价');
        }

        $setting = $this->getSetting();
        if (empty($setting['offerId'])) {
            throw new PayGatewayException('微信小程序虚拟支付 offerId 未配置');
        }
        $sessionKey = $this->resolveSessionKey($data, $setting);

        $paymentAmount = (int) $data['amount'];
        $goodsPrice = (int) $data['virtual_goods_price'];
        $signData = [
            'offerId' => (string) $setting['offerId'],
            'buyQuantity' => self::BUY_QUANTITY,
            'env' => (int) $setting['env'],
            'currencyType' => self::CURRENCY_CNY,
            'productId' => $data['virtual_product_id'],
            'goodsPrice' => $goodsPrice,
            'outTradeNo' => $data['trade_sn'],
            'attach' => $this->formatAttach(empty($data['attach']) ? [] : $data['attach']),
        ];
        if ($paymentAmount < $goodsPrice) {
            $signData['activitySellingPrice'] = $paymentAmount;
        }
        $signData = $this->encodeJson($signData);
        $client = $this->createVirtualPaymentClient();

        return [
            'signData' => $signData,
            'paySig' => $client->calcPaySig(self::REQUEST_VIRTUAL_PAYMENT_METHOD, $signData, $this->getAppKey($setting)),
            'signature' => $client->calcSignature($signData, $sessionKey),
            'mode' => self::MODE_SHORT_SERIES_GOODS,
        ];
    }

    public function queryTrade($tradeSn, $notifyProvided = true)
    {
        $trade = $this->getPayService()->getTradeByTradeSn($tradeSn);
        if (empty($trade) || empty($trade['platform_created_params']['open_id'])) {
            return null;
        }

        $setting = $this->getSetting();
        $response = $this->createVirtualPaymentClient()->queryOrder(
            (int) $setting['env'],
            $trade['platform_created_params']['open_id'],
            $tradeSn
        );
        if (!empty($response['errcode']) || empty($response['order'])) {
            return null;
        }

        $order = $response['order'];
        if (!in_array((int) $order['status'], $this->getPaidWechatOrderStatuses(), true)) {
            return null;
        }
        if ($notifyProvided && !$this->notifyProvidedGoodsIfNeeded((int) $setting['env'], $order, $tradeSn)) {
            return null;
        }

        return [
            'status' => PaidStatus::NAME,
            'cash_flow' => $this->pickFirstNotEmpty($order, ['transaction_id', 'wx_order_id', 'order_id']),
            'paid_time' => empty($order['paid_time']) ? time() : (int) $order['paid_time'],
            'pay_amount' => $this->getQueryOrderPaidAmount($order, $trade),
            'cash_type' => self::CURRENCY_CNY,
            'trade_sn' => empty($order['order_id']) ? $tradeSn : $order['order_id'],
            'attach' => empty($trade['platform_created_params']['attach']) ? [] : $trade['platform_created_params']['attach'],
            'notify_data' => $response,
        ];
    }

    public function converterNotify($data)
    {
        $notify = $this->normalizeNotifyData($data);
        $tradeSn = $this->getNotifyTradeSn($notify);
        if (!$this->isGoodsDeliverNotify($notify) || empty($tradeSn)) {
            return $this->createNotifyFailureResponse($notify);
        }

        $paidData = $this->queryTrade($tradeSn, false);
        if (empty($paidData) || PaidStatus::NAME !== $paidData['status']) {
            return $this->createNotifyFailureResponse($notify);
        }

        return [
            $paidData,
            $this->getNotifySuccessResponse(),
        ];
    }

    public function applyRefund($trade)
    {
        throw new PayGatewayException('微信小程序虚拟支付暂不支持退款');
    }

    public function converterRefundNotify($data)
    {
        $notify = $this->normalizeNotifyData($data);
        $tradeSn = $this->getNotifyTradeSn($notify);
        if (!$this->isRefundNotify($notify) || empty($tradeSn)) {
            return $this->createNotifyFailureResponse($notify);
        }

        $refundedData = $this->queryRefundedTrade($tradeSn);
        if (empty($refundedData) || RefundedStatus::NAME !== $refundedData['status']) {
            return $this->createNotifyFailureResponse($notify);
        }

        return [
            $refundedData,
            $this->getNotifySuccessResponse(),
        ];
    }

    protected function checkRequiredFields(array $data, array $fields)
    {
        foreach ($fields as $field) {
            if (!isset($data[$field]) || '' === $data[$field] || null === $data[$field]) {
                throw new PayGatewayException(sprintf('微信小程序虚拟支付参数缺失：%s', $field));
            }
        }
    }

    protected function encodeJson(array $data)
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (false === $json) {
            throw new PayGatewayException('微信小程序虚拟支付参数 JSON 编码失败');
        }

        return $json;
    }

    protected function formatAttach($attach)
    {
        if (is_string($attach)) {
            return $attach;
        }

        return $this->encodeJson($attach);
    }

    protected function decodeAttach($attach)
    {
        if (empty($attach)) {
            return [];
        }
        if (is_array($attach)) {
            return $attach;
        }

        $decoded = json_decode($attach, true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function normalizeNotifyData($data)
    {
        if (is_array($data)) {
            return $data;
        }

        $decoded = json_decode($data, true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function isGoodsDeliverNotify(array $data)
    {
        $event = isset($data['Event']) ? $data['Event'] : (isset($data['event']) ? $data['event'] : '');

        return self::NOTIFY_EVENT_GOODS_DELIVER === $event;
    }

    protected function isRefundNotify(array $data)
    {
        $event = isset($data['Event']) ? $data['Event'] : (isset($data['event']) ? $data['event'] : '');

        return self::NOTIFY_EVENT_REFUND === $event;
    }

    protected function createNotifyFailureResponse(array $notify)
    {
        return [
            [
                'status' => self::NOTIFY_STATUS_FAILURE,
                'trade_sn' => $this->getNotifyTradeSn($notify),
                'notify_data' => $notify,
            ],
            self::NOTIFY_RESPONSE_FAILURE,
        ];
    }

    protected function getNotifyTradeSn(array $notify)
    {
        return $this->pickFirstNotEmpty($notify, ['OutTradeNo', 'out_trade_no', 'order_id', 'MchOrderId', 'mch_order_id']);
    }

    protected function getNotifySuccessResponse()
    {
        return self::NOTIFY_RESPONSE_SUCCESS;
    }

    protected function getQueryOrderPaidAmount(array $order, array $trade)
    {
        if (isset($order['paid_fee'])) {
            return (int) $order['paid_fee'];
        }
        if (isset($order['order_fee'])) {
            return (int) $order['order_fee'];
        }
        if (!empty($trade['cash_amount'])) {
            return (int) $trade['cash_amount'];
        }
        if (!empty($trade['platform_created_params']['virtual_goods_price'])) {
            return (int) $trade['platform_created_params']['virtual_goods_price'];
        }

        return 0;
    }

    protected function queryRefundedTrade($tradeSn)
    {
        $trade = $this->getPayService()->getTradeByTradeSn($tradeSn);
        if (empty($trade) || empty($trade['platform_created_params']['open_id'])) {
            return null;
        }

        $setting = $this->getSetting();
        $response = $this->createVirtualPaymentClient()->queryOrder(
            (int) $setting['env'],
            $trade['platform_created_params']['open_id'],
            $tradeSn
        );
        if (!empty($response['errcode']) || empty($response['order'])) {
            return null;
        }

        $order = $response['order'];
        if (self::WECHAT_ORDER_STATUS_REFUNDED !== (int) $order['status']) {
            return null;
        }

        return [
            'status' => RefundedStatus::NAME,
            'cash_flow' => $this->pickFirstNotEmpty($order, ['transaction_id', 'wxpay_order_id', 'wx_order_id', 'order_id']),
            'refund_time' => empty($order['paid_time']) ? time() : (int) $order['paid_time'],
            'pay_amount' => $this->getQueryOrderRefundAmount($order, $trade),
            'trade_sn' => empty($order['order_id']) ? $tradeSn : $order['order_id'],
            'refund_sn' => $this->pickFirstNotEmpty($order, ['refund_order_id', 'wx_order_id', 'order_id']),
            'notify_data' => $response,
        ];
    }

    protected function getQueryOrderRefundAmount(array $order, array $trade)
    {
        if (isset($order['refund_fee'])) {
            return (int) $order['refund_fee'];
        }

        return empty($trade['cash_amount']) ? 0 : (int) $trade['cash_amount'];
    }

    protected function getPaidWechatOrderStatuses()
    {
        return [
            self::WECHAT_ORDER_STATUS_PAID,
            self::WECHAT_ORDER_STATUS_DELIVERED,
            self::WECHAT_ORDER_STATUS_SETTLED,
        ];
    }

    protected function notifyProvidedGoodsIfNeeded($env, array $order, $tradeSn)
    {
        if (self::WECHAT_ORDER_STATUS_PAID !== (int) $order['status']) {
            return true;
        }

        try {
            $response = $this->createVirtualPaymentClient()->notifyProvideGoods(
                $env,
                empty($order['order_id']) ? $tradeSn : $order['order_id'],
                empty($order['wx_order_id']) ? '' : $order['wx_order_id']
            );
        } catch (\Exception $e) {
            $this->logProvideGoodsNotifyException($tradeSn, $order, $e);

            return false;
        }

        if (!empty($response['errcode'])) {
            $this->logProvideGoodsNotifyFailed($tradeSn, $order, $response);

            return false;
        }

        return true;
    }

    protected function logProvideGoodsNotifyFailed($tradeSn, array $order, array $response)
    {
        $this->writeVirtualPaymentLog('error', 'wechat_virtual_payment.provide_goods_notify.failed', [
            'tradeSn' => $tradeSn,
            'orderId' => empty($order['order_id']) ? $tradeSn : $order['order_id'],
            'wxOrderId' => empty($order['wx_order_id']) ? '' : $order['wx_order_id'],
            'response' => $response,
        ]);
    }

    protected function logProvideGoodsNotifyException($tradeSn, array $order, \Exception $e)
    {
        $this->writeVirtualPaymentLog('error', 'wechat_virtual_payment.provide_goods_notify.exception', [
            'tradeSn' => $tradeSn,
            'orderId' => empty($order['order_id']) ? $tradeSn : $order['order_id'],
            'wxOrderId' => empty($order['wx_order_id']) ? '' : $order['wx_order_id'],
            'exception' => get_class($e),
            'error' => substr($e->getMessage(), 0, WeChatAppVirtualPaymentClient::LOG_MAX_STRING_LENGTH),
        ]);
    }

    protected function writeVirtualPaymentLog($level, $message, array $context)
    {
        try {
            if (empty($this->biz) || !isset($this->biz[WeChatAppVirtualPaymentClient::VIRTUAL_PAYMENT_LOGGER])) {
                return;
            }
            $logger = $this->biz[WeChatAppVirtualPaymentClient::VIRTUAL_PAYMENT_LOGGER];
            if (empty($logger)) {
                return;
            }
            $logger->{$level}($message, $context);
        } catch (\Exception $e) {
            // 日志不可用时不能影响虚拟支付订单同步。
        }
    }

    protected function pickFirstNotEmpty(array $data, array $keys)
    {
        foreach ($keys as $key) {
            if (!empty($data[$key])) {
                return $data[$key];
            }
        }

        return '';
    }

    protected function getPayService()
    {
        return $this->biz->service('Pay:PayService');
    }

    protected function createVirtualPaymentClient()
    {
        return new WeChatAppVirtualPaymentClient($this->biz, $this->getSetting());
    }

    protected function getAppKey(array $setting)
    {
        if (self::ENV_SANDBOX === (int) $setting['env']) {
            return $setting['sandboxAppKey'];
        }

        return $setting['formalAppKey'];
    }

    protected function resolveSessionKey(array $data, array $setting)
    {
        if (!empty($data['session_key'])) {
            return $data['session_key'];
        }

        if (!empty($setting['sessionKeyProvider']) && is_callable($setting['sessionKeyProvider'])) {
            $sessionKey = call_user_func($setting['sessionKeyProvider'], $data['open_id']);
            if (!empty($sessionKey)) {
                return $sessionKey;
            }
        }

        throw new PayGatewayException('微信小程序 session_key 未配置或已过期，请重新登录后再支付', self::ERROR_SESSION_KEY_EXPIRED);
    }

    protected function getSetting()
    {
        $config = $this->biz['payment.platforms'][self::PAYMENT_PLATFORM_KEY];

        return [
            'appid' => empty($config['appid']) ? '' : $config['appid'],
            'secret' => empty($config['secret']) ? '' : $config['secret'],
            'offerId' => empty($config['offerId']) ? '' : $config['offerId'],
            'env' => isset($config['env']) ? (int) $config['env'] : self::DEFAULT_ENV,
            'formalAppKey' => empty($config['formalAppKey']) ? '' : $config['formalAppKey'],
            'sandboxAppKey' => empty($config['sandboxAppKey']) ? '' : $config['sandboxAppKey'],
            'sessionKeyProvider' => empty($config['sessionKeyProvider']) ? null : $config['sessionKeyProvider'],
        ];
    }
}
