<?php

namespace ApiBundle\Api\Resource\Trade;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\Common\CommonException;
use Biz\OrderFacade\Service\WeChatAppVirtualPaymentSyncService;
use Biz\User\UserException;
use Codeages\Biz\Pay\Service\PayService;

class TradeWechatAppVirtualPaymentSync extends AbstractResource
{
    public function add(ApiRequest $request, $tradeSn)
    {
        $trade = $this->getPayService()->getTradeByTradeSn($tradeSn);
        $this->validateTrade($trade);

        $result = $this->getWeChatAppVirtualPaymentSyncService()->syncFromClientSuccess($tradeSn);

        return [
            'tradeSn' => $tradeSn,
            'isPaid' => (bool) $result['isPaid'],
            'syncStatus' => $result['syncStatus'],
            'nextRetrySeconds' => (int) $result['nextRetrySeconds'],
            'paidSuccessUrl' => $this->generateUrl('cashier_pay_success', ['trade_sn' => $tradeSn]),
            'paidSuccessUrlH5' => $this->generateUrl('cashier_pay_success_for_h5', ['trade_sn' => $tradeSn]),
        ];
    }

    protected function validateTrade($trade)
    {
        if (empty($trade) || WeChatAppVirtualPaymentSyncService::PAYMENT_WECHAT_APP !== $trade['platform']) {
            throw CommonException::ERROR_PARAMETER();
        }

        if ((int) $this->getCurrentUser()->getId() !== (int) $trade['user_id']) {
            throw UserException::PERMISSION_DENIED();
        }
    }

    /**
     * @return PayService
     */
    protected function getPayService()
    {
        return $this->service('Pay:PayService');
    }

    /**
     * @return WeChatAppVirtualPaymentSyncService
     */
    protected function getWeChatAppVirtualPaymentSyncService()
    {
        return $this->service('OrderFacade:WeChatAppVirtualPaymentSyncService');
    }
}
