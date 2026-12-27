<?php

namespace Codeages\Biz\Order\Status\Order;

use Codeages\Biz\Framework\Service\Exception\AccessDeniedException;
use Codeages\Biz\Pay\Exception\PayGatewayException;

class ClosedOrderStatus extends AbstractOrderStatus
{
    const NAME = 'closed';

    public function getName()
    {
        return self::NAME;
    }

    public function process($data = array())
    {
        $current = $this->getOrderDao()->getBySn($this->order['sn'], ['lock' => true]);
        if (!$current || !in_array($current['status'], ['created', 'paying'], true)) {
            throw new AccessDeniedException('订单状态已变更，无法取消。');
        }
        $pay = $this->getPayService();
        if (in_array('paid', array_column($pay->findTradesByOrderSns([$current['sn']]), 'status'), true)) {
            throw new AccessDeniedException('订单已有付款，无法取消。');
        }
        if (false === $pay->closeTradesByOrderSn($current['sn'])) {
            throw new PayGatewayException('支付宝交易尚未确认关闭，请稍后重试。');
        }
        $closeTime = time();
        $order = $this->getOrderDao()->update($this->order['id'], array(
            'status' => ClosedOrderStatus::NAME,
            'close_time' => $closeTime,
        ));

        $items = $this->getOrderItemDao()->findByOrderId($this->order['id']);
        foreach ($items as $key => $item) {
            $items[$key] = $this->getOrderItemDao()->update($item['id'], array(
                'status' => ClosedOrderStatus::NAME,
                'close_time' => $closeTime
            ));
        }

        $deducts = $this->getOrderItemDeductDao()->findByOrderId($this->order['id']);
        foreach ($deducts as $key => $deduct) {
            $deducts[$key] = $this->getOrderItemDeductDao()->update($deduct['id'], array(
                'status' => ClosedOrderStatus::NAME,
            ));
        }

        return $order;
    }

    protected function getPayService()
    {
        return $this->biz->service('Pay:PayService');
    }
}
