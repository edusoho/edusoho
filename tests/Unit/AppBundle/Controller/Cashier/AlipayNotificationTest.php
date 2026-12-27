<?php

namespace Tests\Unit\AppBundle\Controller\Cashier;

use AppBundle\Controller\Cashier\AlipayController;
use Codeages\Biz\Pay\Service\PayService;
use Omnipay\Common\Exception\InvalidRequestException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class AlipayNotificationTest extends TestCase
{
    /** @dataProvider notifications */
    public function testNotificationValidatesTheAlipayTradeBeforeAcknowledging($changes, $expected, $verify, $validSignature)
    {
        $data = $changes + ['out_trade_no' => 'T1', 'trade_no' => 'P1', 'total_fee' => '12.99', 'seller_id' => 'merchant-id', 'trade_status' => 'TRADE_SUCCESS'];
        $payService = $this->createMock(PayService::class);
        $payService->method('getTradeByTradeSn')->willReturnMap([
            ['T1', ['platform' => 'alipay', 'platform_type' => 'Wap', 'cash_amount' => 1299]],
            ['Other', ['platform' => 'wechat', 'platform_type' => 'Wap', 'cash_amount' => 1299]],
        ]);
        $notify = $payService->expects($verify ? $this->once() : $this->never())->method('notifyPaid');
        if ($verify) {
            $notify->with('alipay', $data + ['platform_type' => 'Wap'], true);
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
            'different amount delegated to settlement for reconciliation' => [['total_fee' => '12.98'], 'success', true, true],
            'invalid amount' => [['total_fee' => '12.999'], 'fail', false, false],
            'unpaid notification' => [['trade_status' => 'WAIT_BUYER_PAY'], 'fail', false, false],
            'incorrect merchant' => [['seller_id' => 'other-merchant'], 'fail', false, false],
            'incorrect channel' => [['out_trade_no' => 'Other'], 'fail', false, false],
            'unknown trade' => [['out_trade_no' => 'Unknown'], 'fail', false, false],
            'unexpected app result' => [['result' => 'app result'], 'fail', false, false],
        ];
    }

}
