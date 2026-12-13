<?php

namespace Tests\Unit\AppBundle\Controller\Cashier;

use AppBundle\Controller\Cashier\AlipayController;
use Codeages\Biz\Order\Service\OrderService;
use Codeages\Biz\Pay\Service\PayService;
use Doctrine\DBAL\Connection;
use Omnipay\Common\Exception\InvalidRequestException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class AlipayNotificationTest extends TestCase
{
    /** @dataProvider notifications */
    public function testNotificationValidatesTheAlipayTradeBeforeAcknowledging($changes, $expected, $verify, $validSignature)
    {
        $data = $changes + ['out_trade_no' => 'T1', 'trade_no' => 'P1', 'total_fee' => '12.99', 'seller_id' => 'merchant-id'];
        $payService = $this->createMock(PayService::class);
        $payService->method('getTradeByTradeSn')->willReturnMap([
            ['T1', ['platform' => 'alipay', 'platform_type' => 'Wap', 'cash_amount' => 1299]],
            ['Other', ['platform' => 'wechat', 'platform_type' => 'Wap', 'cash_amount' => 1299]],
        ]);
        $notify = $payService->expects($verify ? $this->once() : $this->never())->method('notifyPaid');
        if ($verify) {
            $notify->with('alipay', $data + ['platform_type' => 'Wap']);
            if ($validSignature) {
                $notify->willReturn('success');
            } else {
                $notify->willThrowException(new InvalidRequestException('Bad signature'));
            }
        }
        $controller = $this->getMockBuilder(AlipayController::class)->setMethods(['getPayService', 'getBiz'])->getMock();
        $controller->method('getPayService')->willReturn($payService);
        $controller->method('getBiz')->willReturn(['payment.platforms' => ['alipay' => ['partner' => 'merchant-id']]]);

        $response = $controller->notifyAction(Request::create('/callback/alipay/notify', 'POST', $data), 'alipay');

        $this->assertSame($expected, $response->getContent());
        $this->assertSame('text/plain', $response->headers->get('Content-Type'));
    }

    public function notifications()
    {
        return [
            'signed WAP' => [[], 'success', true, true],
            'invalid signature' => [[], 'fail', true, false],
            'incorrect amount' => [['total_fee' => '12.98'], 'fail', false, false],
            'incorrect merchant' => [['seller_id' => 'other-merchant'], 'fail', false, false],
            'incorrect channel' => [['out_trade_no' => 'Other'], 'fail', false, false],
            'unknown trade' => [['out_trade_no' => 'Unknown'], 'fail', false, false],
            'unexpected app result' => [['result' => 'app result'], 'fail', false, false],
        ];
    }

    /** @dataProvider settledOrders */
    public function testBrowserNotificationRequiresSettlementOfTheOriginalOrder($orderTradeSn, $expected)
    {
        $localTrade = [
            'platform' => 'alipay', 'platform_type' => 'Wap', 'cash_amount' => 1299, 'amount' => 1299,
            'user_id' => 12, 'order_sn' => 'O1',
            'platform_created_params' => ['return_url' => 'https://school.example/pay/center/alipay/result'],
        ];
        $initial = ['user_id' => 12, 'pay_amount' => 1299, 'trade_sn' => ''];
        $orders = $this->createMock(OrderService::class);
        $orders->expects($this->exactly(2))->method('getOrderBySn')->with('O1', true)
            ->willReturnOnConsecutiveCalls($initial, ['trade_sn' => $orderTradeSn] + $initial);
        $payService = $this->createMock(PayService::class);
        $payService->method('getTradeByTradeSn')->with('T1')->willReturn($localTrade);
        $payService->expects($this->once())->method('notifyPaid')->willReturn('success');
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('beginTransaction');
        $connection->expects('success' === $expected ? $this->once() : $this->never())->method('commit');
        $connection->expects('fail' === $expected ? $this->once() : $this->never())->method('rollBack');
        $controller = $this->getMockBuilder(AlipayController::class)->setMethods(['getPayService', 'getBiz', 'createService'])->getMock();
        $controller->method('getPayService')->willReturn($payService);
        $controller->method('createService')->with('Order:OrderService')->willReturn($orders);
        $controller->method('getBiz')->willReturn(['db' => $connection, 'payment.platforms' => ['alipay' => ['partner' => 'merchant-id']]]);
        $request = Request::create('/callback/alipay/notify', 'POST', [
            'out_trade_no' => 'T1', 'trade_no' => 'P1', 'total_fee' => '12.99', 'seller_id' => 'merchant-id',
        ]);

        $this->assertSame($expected, $controller->notifyAction($request, 'alipay')->getContent());
    }

    public function settledOrders()
    {
        return [['T1', 'success'], ['', 'fail']];
    }
}
