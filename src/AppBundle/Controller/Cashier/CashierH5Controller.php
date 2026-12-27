<?php

namespace AppBundle\Controller\Cashier;

use AppBundle\Common\DeviceToolkit;
use AppBundle\Controller\BaseController;
use Biz\OrderFacade\AlipayBrowserPayment;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

class CashierH5Controller extends BaseController
{
    public function alipayBrowserAction(Request $request, $token)
    {
        $reference = $this->createService('User:TokenService')->verifyToken(AlipayBrowserPayment::TOKEN_TYPE, $token);
        $trade = empty($reference['data']['tradeSn']) ? [] : $this->getPayService()->getTradeByTradeSn($reference['data']['tradeSn']);
        $state = 'unavailable';
        $entry = $reference['data']['entry'] ?? null;
        $response = null;

        if ($trade && 'alipay' === $trade['platform'] && 'Wap' === $trade['platform_type'] && $trade['user_id'] == $reference['userId']) {
            $order = $this->getOrderService()->getOrderBySn($trade['order_sn']);
            if ($order && $order['user_id'] == $reference['userId']) {
                if ('paid' === $trade['status'] || in_array($order['status'], ['paid', 'success', 'finished', 'fail'], true)) {
                    $state = 'paid';
                } elseif ('paying' === $trade['status'] && in_array($order['status'], ['created', 'paying'], true)
                    && $order['created_time'] + $this->getBiz()['order.final_options']['closed_expired_time'] > time()
                    && $order['pay_amount'] == $trade['amount'] && AlipayBrowserPayment::isGatewayUrl($trade['platform_created_result']['url'] ?? null)) {
                    if ($request->isMethod('HEAD') || DeviceToolkit::isMicroMessenger($request->headers->get('User-Agent', ''))) {
                        $state = 'guide';
                    } else {
                        $url = $this->getPayService()->issueAlipayBrowserUrl($reference['data']['tradeSn'], $reference['userId'], $reference['expiredTime']);
                        if (AlipayBrowserPayment::isGatewayUrl($url)) {
                            $response = $this->redirect($url);
                        }
                    }
                }
            }
        }

        $response = $response ?: $this->render('cashier/alipay-browser-handoff.html.twig', ['state' => $state, 'entry' => $entry]);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    public function alipayBrowserResultAction()
    {
        return $this->render('cashier/alipay-browser-handoff.html.twig', ['state' => 'result', 'entry' => null]);
    }

    public function alipayHandoffAction(Request $request, $sn, $webCheckout = false)
    {
        $h5Url = '/h5/index.html#/alipay_continue?'.http_build_query(['sn' => $sn]);
        if (DeviceToolkit::isMicroMessenger($request->headers->get('User-Agent', ''))) {
            return $this->render('cashier/alipay-handoff.html.twig', $webCheckout ? [] : ['mobileBindingUrl' => $h5Url]);
        }

        if ($webCheckout) {
            $cashierUrl = $this->generateUrl('cashier_show', ['sn' => $sn, 'payment' => 'alipay']);
            $user = $this->getCurrentUser();

            if ($user && $user->isLogin()) {
                return $this->redirect($cashierUrl);
            }

            $loginAction = 'sms' === $request->query->get('login') ? 'sms' : 'index';

            return $this->forward('AppBundle:Login:'.$loginAction, ['alipayOrderSn' => $sn], ['goto' => $cashierUrl]);
        }

        return $this->redirect($h5Url);
    }

    public function redirectAction(Request $request)
    {
        $token = $request->query->get('token');
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{48}\z/', $token)) {
            return $this->redirectToRoute(AlipayBrowserPayment::RESULT_ROUTE);
        }
        $reference = $this->createService('User:TokenService')->verifyToken(AlipayBrowserPayment::LEGACY_TOKEN_TYPE, $token);
        $trade = empty($reference['data']['tradeSn']) ? null : $this->getPayService()->getTradeByTradeSn($reference['data']['tradeSn']);
        $url = $trade['platform_created_result']['url'] ?? null;
        if (!$trade || 'paying' !== $trade['status'] || 'alipay' !== $trade['platform'] || 'Wap' !== $trade['platform_type']
            || $trade['user_id'] != $reference['userId'] || AlipayBrowserPayment::usesResultPage($trade) || !AlipayBrowserPayment::isGatewayUrl($url)) {
            return $this->redirectToRoute(AlipayBrowserPayment::RESULT_ROUTE);
        }
        $order = empty($trade['order_sn']) ? null : $this->getOrderService()->getOrderBySn($trade['order_sn']);
        if ('purchase' === $trade['type'] && (!$order || $order['user_id'] != $reference['userId'] || $order['pay_amount'] != $trade['amount']
            || !in_array($order['status'], ['created', 'paying'], true))) {
            return $this->redirectToRoute(AlipayBrowserPayment::RESULT_ROUTE);
        }

        return new RedirectResponse($url, 302, ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }

    public function successAction(Request $request)
    {
        $tradeSn = $request->query->get('trade_sn');
        $trade = $this->getPayService()->getTradeByTradeSn($tradeSn);
        if (AlipayBrowserPayment::usesResultPage($trade)) {
            return $this->redirectToRoute(AlipayBrowserPayment::RESULT_ROUTE);
        }

        return $this->forward("AppBundle:Cashier/CashierH5:{$trade['type']}Success", [
            'trade' => $trade,
        ]);
    }

    public function rechargeSuccessAction($trade)
    {
        return $this->redirect($this->generateUrl('my_coin'));
    }

    public function purchaseSuccessAction($trade)
    {
        $order = $this->getOrderService()->getOrderBySn($trade['order_sn']);

        $items = $this->getOrderService()->findOrderItemsByOrderId($order['id']);
        $item1 = reset($items);

        $params = [
            'targetId' => $item1['target_id'],
            'num' => $item1['num'],
            'unit' => $item1['unit'],
        ];
        $product = $this->getOrderFacadeService()->getOrderProduct($item1['target_type'], $params);
        $redirectUrl = !empty($trade['platform_created_params']['success_url']) ? $trade['platform_created_params']['success_url'] : $this->generateUrl($product->successUrl[0], $product->successUrl[1]);

        return $this->redirect($redirectUrl);
    }

    private function getPayService()
    {
        return $this->createService('Pay:PayService');
    }

    private function getOrderService()
    {
        return $this->createService('Order:OrderService');
    }

    private function getOrderFacadeService()
    {
        return $this->createService('OrderFacade:OrderFacadeService');
    }
}
