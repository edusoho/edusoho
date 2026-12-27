<?php

namespace ApiBundle\Api\Resource\Order;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Exception\ErrorCode;
use ApiBundle\Api\Resource\AbstractResource;
use ApiBundle\Security\Authentication\Token\ApiToken;
use ApiBundle\Security\Firewall\XAuthTokenAuthenticationListener;
use AppBundle\Common\MathToolkit;
use Biz\Common\BizSms;
use Biz\Common\CommonException;
use Biz\Order\OrderException;
use Biz\OrderFacade\AlipayBrowserPayment;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;

class OrderAlipayPayment extends AbstractResource
{
    public function search(ApiRequest $request, $sn)
    {
        $order = $this->getOwnedOrder($sn);
        $status = $this->getPaymentStatus($order);

        return [
            'sn' => $order['sn'],
            'title' => $order['title'],
            'payAmount' => $order['pay_amount'],
            'status' => $status,
            'loginMethod' => 'pending' === $status ? $this->getBrowserLoginMethod() : null,
        ];
    }

    public function add(ApiRequest $request, $sn)
    {
        $order = $this->getOwnedOrder($sn);
        $status = $this->getPaymentStatus($order);
        if ('pending' !== $status) {
            return ['status' => $status];
        }
        $handoff = $request->request->get('handoff');
        if (null !== $handoff) {
            if (!in_array($handoff, ['h5', 'web'], true)) {
                throw CommonException::ERROR_PARAMETER();
            }
            $this->assertHandoffAuthentication($request, $handoff);
        }

        $connection = $this->biz['db'];
        $connection->beginTransaction();
        try {
            $order = $this->getOwnedOrder($order['sn'], true);
            $status = $this->getPaymentStatus($order);
            $result = 'pending' === $status ? $this->startPayment($request, $order, $handoff) : ['status' => $status];
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    private function getOwnedOrder($sn, $lock = false)
    {
        $order = $this->service('Order:OrderService')->getOrderBySn($sn, $lock);
        $user = $this->getCurrentUser();
        if (!$order || !$user->isLogin() || $order['user_id'] != $user->getId()) {
            throw OrderException::BEYOND_AUTHORITY();
        }

        return $order;
    }

    private function getPaymentStatus(array $order)
    {
        if (in_array($order['status'], ['paid', 'success', 'finished', 'fail'], true)) {
            return 'paid';
        }
        if (!in_array($order['status'], ['created', 'paying'], true)) {
            return 'closed';
        }
        if ($order['created_time'] < time() - $this->biz['order.final_options']['closed_expired_time']) {
            return 'expired';
        }

        $payment = $this->service('System:SettingService')->get('payment', []);

        return empty($payment['alipay_enabled']) ? 'unavailable' : 'pending';
    }

    private function getBrowserLoginMethod()
    {
        $user = $this->service('User:UserService')->getUser($this->getCurrentUser()->getId());
        if (!empty($user['password'])) {
            return 'password';
        }

        $sms = $this->service('Sms:SmsService');
        if (!$sms->isOpen(BizSms::SMS_LOGIN)) {
            return 'unavailable';
        }
        if (!empty($user['verifiedMobile'])) {
            return 'sms';
        }

        $bindMode = $this->service('System:SettingService')->node('login_bind.mobile_bind_mode', 'constraint');

        return 'closed' !== $bindMode && $sms->isOpen(BizSms::SMS_BIND_TYPE) ? 'bind_mobile' : 'unavailable';
    }

    private function assertHandoffAuthentication(ApiRequest $request, $handoff)
    {
        $auth = $this->container->get('security.token_storage')->getToken();
        if ('h5' === $handoff && $auth instanceof ApiToken && XAuthTokenAuthenticationListener::class === $auth->getAuthClass()) {
            return;
        }

        $token = $request->headers ? $request->headers->get('X-CSRF-Token', '') : '';
        if (!$this->container->get('security.csrf.token_manager')->isTokenValid(new CsrfToken('site', $token))) {
            throw new AccessDeniedHttpException('exception.form.expire', null, ErrorCode::CSRF_TOKEN_INVALID);
        }
    }

    private function startPayment(ApiRequest $request, array $order, $handoff)
    {
        $coinAmount = 'web' === $handoff ? $request->request->get('coinAmount', 0) : 0;
        if (!is_numeric($coinAmount) || !is_finite((float) $coinAmount) || $coinAmount < 0) {
            throw CommonException::ERROR_PARAMETER();
        }
        $items = $this->service('Order:OrderService')->findOrderItemsByOrderId($order['id']);
        if (!$items) {
            throw OrderException::NOTFOUND_ORDER_ITEMS();
        }
        $orderFacade = $this->service('OrderFacade:OrderFacadeService');
        if ($handoff) {
            $successUrl = $this->generateUrl(AlipayBrowserPayment::RESULT_ROUTE, [], UrlGeneratorInterface::ABSOLUTE_URL);
        } else {
            $product = $orderFacade->getOrderProductByOrderItem(reset($items));
            $successUrl = $request->getHttpRequest()->getSchemeAndHttpHost().'/h5/index.html#/pay_center?'.http_build_query([
                'targetType' => $product->targetType,
                'targetId' => $product->targetId,
                'payWay' => 'Alipay_LegacyH5',
            ]);
        }
        $coinCents = round(MathToolkit::simple($coinAmount, 100));
        $cashCents = $order['pay_amount'];
        if ($coinCents > 0) {
            $rate = $this->biz['payment.final_options']['coin_rate'] ?? 1;
            $rate = $rate ?: 1;
            $cashCents = floor((round($order['pay_amount'] * $rate) - $coinCents) / $rate);
        }
        $payService = $this->service('Pay:PayService');
        $trades = $payService->findTradesByOrderSns([$order['sn']]);
        if (in_array('paid', array_column($trades, 'status'), true)) {
            return ['status' => 'paid'];
        }
        foreach ($trades as $trade) {
            if ('paying' === $trade['status'] && 'alipay' === $trade['platform'] && 'Wap' === $trade['platform_type']
                && $trade['user_id'] == $order['user_id'] && $trade['amount'] == $order['pay_amount']
                && $trade['coin_amount'] == $coinCents && $trade['cash_amount'] == $cashCents
                && ((bool) $handoff === AlipayBrowserPayment::usesResultPage($trade))
                && !empty($trade['platform_created_result']['url'])) {
                if ($handoff && !$payService->closeCompetingTradesForAlipay($order['sn'], $trade['trade_sn'])) {
                    throw new ServiceUnavailableHttpException(null, '同一订单的其他付款尚未确认关闭，请稍后重试。');
                }
                return $this->paymentResponse($order, $trade, $handoff);
            }
        }

        $params = [
            'gateway' => 'Alipay_LegacyH5',
            'type' => 'purchase',
            'orderSn' => $order['sn'],
            'app_pay' => 'Y',
            'success_url' => $successUrl,
        ];
        if ($coinCents > 0) {
            $params['coinAmount'] = $coinAmount;
            $params['payPassword'] = $request->request->get('payPassword');
        }
        $trade = $this->invokeResource(new ApiRequest('/api/trades', 'POST', [], $params, $request->headers, $request->getHttpRequest(), [
            'alipayBrowserHandoff' => (bool) $handoff,
        ]));
        if (!empty($trade['isPaid']) || 'paid' === ($trade['status'] ?? null)) {
            return ['status' => 'paid'];
        }

        $createdTrade = $payService->getTradeByTradeSn($trade['tradeSn']);
        $createdTrade['trade_sn'] = $trade['tradeSn'];

        return $this->paymentResponse($order, $createdTrade, $handoff);
    }

    private function paymentResponse(array $order, array $createdTrade, $handoff)
    {
        if (empty($createdTrade['platform_created_result']['url'])) {
            throw new ServiceUnavailableHttpException(null, '暂时无法发起支付宝付款，请稍后重试。');
        }
        if ($handoff) {
            if (!AlipayBrowserPayment::isGatewayUrl($createdTrade['platform_created_result']['url'])) {
                throw new ServiceUnavailableHttpException(null, '暂时无法打开支付宝收银台，请稍后重试。');
            }
            $token = $this->service('User:TokenService')->makeToken(AlipayBrowserPayment::TOKEN_TYPE, [
                'secure' => true,
                'duration' => max(1, min(AlipayBrowserPayment::TOKEN_TTL, $order['created_time'] + $this->biz['order.final_options']['closed_expired_time'] - time())),
                'userId' => $order['user_id'],
                'data' => ['tradeSn' => $createdTrade['trade_sn'], 'entry' => $handoff],
            ]);

            return ['status' => 'pending', 'handoffUrl' => $this->generateUrl('cashier_alipay_browser_handoff', ['token' => $token['token']])];
        }

        return ['status' => 'pending', 'payUrl' => $createdTrade['platform_created_result']['url']];
    }
}
