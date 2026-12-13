<?php

namespace ApiBundle\Api\Resource\Trade\Factory;

use Biz\OrderFacade\Service\WeChatAppVirtualPaymentSyncService;
use WeChatAppPlugin\Biz\VirtualGoods\Service\VirtualGoodsService;

class WeChatPayMiniAppTrade extends BaseTrade
{
    const PAYMENT_WECHAT_APP = 'wechat_app';
    const PLATFORM_TYPE_JS = 'Js';
    const TRADE_TYPE_PURCHASE = 'purchase';
    const VIRTUAL_GOODS_SYNC_REASON_ORDER_CREATE = 'order_create';
    const TARGET_TYPE_COURSE = 'course';
    const TARGET_TYPE_CLASSROOM = 'classroom';
    const DEFAULT_VIRTUAL_PAY_ENV = 0;
    const ORDER_SYNC_JOB_DELAY_SECONDS = 30;

    protected $payment = self::PAYMENT_WECHAT_APP;

    protected $platformType = self::PLATFORM_TYPE_JS;

    public function create($params)
    {
        $trade = parent::create($params);
        $this->registerOrderSyncJob($trade);

        return $trade;
    }

    public function getCustomFields($params)
    {
        if (empty($params['openid'])) {
            throw new \RuntimeException('小程序 openid 不能为空');
        }

        $fields = [
            'open_id' => $params['openid'],
        ];

        if (self::TRADE_TYPE_PURCHASE == $params['type'] && !empty($params['orderSn'])) {
            $fields = array_merge($fields, $this->getVirtualPaymentFields($params));
        }

        return $fields;
    }

    protected function filterTradeFields(array $tradeFields)
    {
        unset($tradeFields['notify_url']);

        return $tradeFields;
    }

    protected function getVirtualPaymentFields($params)
    {
        $order = $this->getOrderService()->getOrderBySn($params['orderSn']);
        $orderItem = $this->getVirtualPaymentOrderItem($order['id']);
        $price = $this->getGoodsSpecsPriceCents($orderItem['target_id']);
        $env = $this->getVirtualPayEnv();
        $publishedGoods = $this->getVirtualGoodsService()->getPublishedByTargetAndPrice(
            $env,
            $orderItem['target_type'],
            $orderItem['target_id'],
            $price
        );

        if (empty($publishedGoods)) {
            $this->getVirtualGoodsService()->requestSyncAndPublish(
                $env,
                $orderItem['target_type'],
                $orderItem['target_id'],
                $price,
                self::VIRTUAL_GOODS_SYNC_REASON_ORDER_CREATE
            );

            throw new \RuntimeException('商品尚未同步到微信小程序虚拟支付平台，请稍后重试');
        }

        return [
            'virtual_product_id' => $publishedGoods['productId'],
            'virtual_goods_price' => (int) $publishedGoods['price'],
        ];
    }

    protected function getVirtualPaymentOrderItem($orderId)
    {
        $items = $this->getOrderService()->findOrderItemsByOrderId($orderId);
        foreach ($items as $item) {
            if (in_array($item['target_type'], [self::TARGET_TYPE_COURSE, self::TARGET_TYPE_CLASSROOM], true)) {
                return $item;
            }
        }

        throw new \RuntimeException('当前订单商品不支持微信小程序虚拟支付');
    }

    protected function getVirtualPayEnv()
    {
        return self::DEFAULT_VIRTUAL_PAY_ENV;
    }

    protected function getGoodsSpecsPriceCents($goodsSpecsId)
    {
        $specs = $this->getGoodsService()->getGoodsSpecs($goodsSpecsId);
        if (empty($specs)) {
            throw new \RuntimeException('订单商品规格不存在');
        }

        $price = trim((string) $specs['price']);
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $price)) {
            throw new \RuntimeException('订单商品规格价格不合法');
        }
        $parts = explode('.', $price, 2);
        $yuan = ltrim($parts[0], '0');
        $cent = isset($parts[1]) ? str_pad($parts[1], 2, '0') : '00';
        $cents = ltrim(('' === $yuan ? '0' : $yuan).substr($cent, 0, 2), '0');

        return '' === $cents ? 0 : (int) $cents;
    }

    protected function getGoodsService()
    {
        return $this->biz->service('Goods:GoodsService');
    }

    protected function registerOrderSyncJob(array $trade)
    {
        if (empty($trade['trade_sn']) || empty($trade['cash_amount']) || 'paid' === $trade['status']) {
            return;
        }

        try {
            $this->getWeChatAppVirtualPaymentSyncService()->schedule(
                $trade['trade_sn'],
                1,
                WeChatAppVirtualPaymentSyncService::REASON_ORDER_CREATE,
                self::ORDER_SYNC_JOB_DELAY_SECONDS
            );
        } catch (\Exception $e) {
            $this->logOrderSyncScheduleException($trade['trade_sn'], $e);
            // 支付单已创建成功，兜底轮询注册失败不能反向中断下单流程。
        }
    }

    protected function logOrderSyncScheduleException($tradeSn, \Exception $e)
    {
        try {
            if (empty($this->biz) || !isset($this->biz['logger'])) {
                return;
            }
            $this->biz['logger']->error('wechat_app_virtual_payment.order_sync_schedule.exception', [
                'tradeSn' => $tradeSn,
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);
        } catch (\Exception $loggerException) {
            // 日志不可用时不能反向中断下单流程。
        }
    }

    /**
     * @return VirtualGoodsService
     */
    protected function getVirtualGoodsService()
    {
        return $this->biz->service('WeChatAppPlugin:VirtualGoods:VirtualGoodsService');
    }

    protected function getWeChatAppVirtualPaymentSyncService()
    {
        return $this->biz->service('OrderFacade:WeChatAppVirtualPaymentSyncService');
    }
}
