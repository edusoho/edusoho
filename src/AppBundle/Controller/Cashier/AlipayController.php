<?php

namespace AppBundle\Controller\Cashier;

use Biz\OrderFacade\AlipayBrowserPayment;
use Omnipay\Common\Exception\InvalidRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class AlipayController extends PaymentController
{
    public function notifyAction(Request $request, $payment)
    {
        $data = $request->request->all();
        $tradeSn = $data['out_trade_no'] ?? '';
        $totalFee = $data['total_fee'] ?? '';
        if (!is_string($tradeSn) || '' === $tradeSn || !is_string($totalFee) || !preg_match('/\A\d{1,12}(?:\.\d{1,2})?\z/', $totalFee)
            || empty($data['trade_no']) || isset($data['result'])) {
            return $this->notificationResponse('fail');
        }

        $trade = $this->getPayService()->getTradeByTradeSn($tradeSn);
        $platformType = $trade['platform_type'] ?? 'Web';
        if (!$trade || 'alipay' !== $trade['platform'] || !in_array($platformType, ['Web', 'Wap'], true)
            || (int) round($totalFee * 100) !== (int) $trade['cash_amount']) {
            return $this->notificationResponse('fail');
        }

        $partner = $this->getBiz()['payment.platforms']['alipay']['partner'] ?? '';
        if (isset($data['seller_id']) ? (string) $partner !== $data['seller_id'] : empty($data['notify_id'])) {
            return $this->notificationResponse('fail');
        }

        $data['platform_type'] = $platformType;
        try {
            $result = AlipayBrowserPayment::usesResultPage($trade)
                ? $this->settleBrowserPayment($payment, $data, $trade)
                : $this->getPayService()->notifyPaid($payment, $data);

            return $this->notificationResponse($result);
        } catch (InvalidRequestException $e) {
            return $this->notificationResponse('fail');
        }
    }

    private function settleBrowserPayment($payment, array $data, array $trade)
    {
        $connection = $this->getBiz()['db'];
        $orders = $this->createService('Order:OrderService');
        $connection->beginTransaction();
        try {
            $order = $orders->getOrderBySn($trade['order_sn'], true);
            if (!$order || $order['user_id'] != $trade['user_id'] || $order['pay_amount'] != $trade['amount']) {
                $connection->rollBack();

                return 'fail';
            }

            $result = $this->getPayService()->notifyPaid($payment, $data);
            if ('success' === $result) {
                $order = $orders->getOrderBySn($trade['order_sn'], true);
                if (($order['trade_sn'] ?? null) !== $data['out_trade_no']) {
                    $connection->rollBack();

                    return 'fail';
                }
            }
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    private function notificationResponse($result)
    {
        return new Response($result, 200, ['Content-Type' => 'text/plain']);
    }

    public function returnAction(Request $request, $payment)
    {
        $data = $request->query->all();
        if ($this->isBrowserPayment($data)) {
            return $this->redirectToRoute(AlipayBrowserPayment::RESULT_ROUTE);
        }
        $data['platform_type'] = 'Web';
        $this->getPayService()->notifyPaid($payment, $data);

        return $this->redirect($this->generateUrl('cashier_pay_success', array('trade_sn' => $data['out_trade_no']), UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function returnForH5Action(Request $request, $payment)
    {
        $data = $request->query->all();
        if ($this->isBrowserPayment($data)) {
            return $this->redirectToRoute(AlipayBrowserPayment::RESULT_ROUTE);
        }
        $data['platform_type'] = 'Wap';
        $this->getPayService()->notifyPaid($payment, $data);

        return $this->redirect($this->generateUrl('cashier_pay_success_for_h5', array('trade_sn' => $data['out_trade_no']), UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function returnForAppAction(Request $request)
    {
        $data = $request->query->all();
        $data['platform_type'] = 'Wap';

        try {
            if ($this->isBrowserPayment($data)) {
                return $this->redirectToRoute(AlipayBrowserPayment::RESULT_ROUTE);
            }
            $this->getPayService()->notifyPaid('alipay', $data);

            return new Response("<script type='text/javascript'>window.location='objc://alipayCallback?1';</script>");
        } catch (\Exception $e) {
            return new Response("<script type='text/javascript'>window.location='objc://alipayCallback?0';</script>");
        }
    }

    private function isBrowserPayment(array $data)
    {
        $tradeSn = $data['out_trade_no'] ?? null;

        return is_string($tradeSn) && '' !== $tradeSn && AlipayBrowserPayment::usesResultPage($this->getPayService()->getTradeByTradeSn($tradeSn));
    }
}
