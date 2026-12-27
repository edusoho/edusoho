<?php

namespace ApiBundle\Api\Resource\PayCenter;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\Common\CommonException;
use Biz\Order\OrderException;
use Biz\OrderFacade\AlipayBrowserPayment;
use Codeages\Biz\Pay\Service\PayService;
use Biz\OrderFacade\Service\OrderFacadeService;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class PayCenter extends AbstractResource
{
    public function add(ApiRequest $request)
    {
        $params = $request->request->all();
        if (empty($params['orderId']) || (!is_string($params['orderId']) && !is_int($params['orderId']))) {
            throw CommonException::ERROR_PARAMETER_MISSING();
        }

        $userId = $this->getCurrentUser()->getId();
        $trade = $this->getPayService()->getTradeByTradeSn($params['orderId']);
        // 旧客户端也会传入已完成的订单 ID。
        if (!$trade && ctype_digit((string) $params['orderId']) && strlen((string) $params['orderId']) <= 10) {
            $order = $this->service('Order:OrderService')->getOrder($params['orderId']);
            if (!$order || $order['user_id'] != $userId || !$this->getOrderFacadeService()->isOrderPaid($order['id'])) {
                throw OrderException::BEYOND_AUTHORITY();
            }
            return array(
                'id' => $params['orderId'],
                'status' => 'paid',
                'trade_sn' => '',
                'paymentForm' => array(),
                'paymentHtml' => '',
            );
        }

        if (!$trade || $trade['user_id'] != $userId || AlipayBrowserPayment::usesResultPage($trade)) {
            throw OrderException::BEYOND_AUTHORITY();
        }

        if ($trade['status'] === 'paid') {
            $trade['paymentForm'] = array();
            $trade['paymentHtml'] = '';
            $trade['paymentUrl'] = '';
        } elseif (in_array($trade['status'], ['created', 'paying'], true)) {
            if ($trade['platform'] == 'wechat' && $trade['platform_type'] == 'Mweb') {
                $trade['paymentForm'] = array();
                $trade['paymentHtml'] = '';
                $trade['paymentUrl'] = $this->generateUrl('cashier_wechat_mweb_app_trade', array('tradeSn' => $params['orderId']), UrlGeneratorInterface::ABSOLUTE_URL);
            } else {
                $platformCreatedResult = $this->getPayService()->getCreateTradeResultByTradeSnFromPlatform($params['orderId']);
                $form = $this->makePayForm($platformCreatedResult);
                $trade['paymentForm'] = $form;
                $trade['paymentHtml'] = $this->renderView('ApiBundle:cashier:submit-pay.html.twig',
                    array('form' => $form));
                $trade['paymentUrl'] = '';
            }
        } else {
            throw CommonException::ERROR_PARAMETER();
        }

        return $trade;
    }

    private function makePayForm($platformCreatedResult)
    {
        $form = array();
        $urlParts = explode('?', $platformCreatedResult['url']);
        $form['action'] = $urlParts[0].'?_input_charset=UTF-8';
        $form['method'] = 'post';
        $form['params'] = $platformCreatedResult['data'];

        return $form;
    }

    /**
     * @return PayService
     */
    private function getPayService()
    {
        return $this->service('Pay:PayService');
    }

    /**
     * @return OrderFacadeService
     */
    private function getOrderFacadeService()
    {
        return $this->service('OrderFacade:OrderFacadeService');
    }
}
