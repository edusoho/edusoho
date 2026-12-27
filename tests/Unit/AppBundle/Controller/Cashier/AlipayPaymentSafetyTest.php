<?php

namespace Tests\Unit\AppBundle\Controller\Cashier;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\PayCenter\PayCenter;
use Biz\Order\OrderException;
use Biz\OrderFacade\Service\OrderFacadeService;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\Framework\Targetlog\Service\TargetlogService;
use Codeages\Biz\Order\Dao\OrderDao;
use Codeages\Biz\Order\Service\Impl\WorkflowServiceImpl;
use Codeages\Biz\Order\Service\OrderService;
use Codeages\Biz\Pay\Dao\PayTradeDao;
use Codeages\Biz\Pay\Exception\PayGatewayException;
use Codeages\Biz\Pay\Payment\AlipayGateway;
use Codeages\Biz\Pay\Service\Impl\PayServiceImpl;
use Codeages\Biz\Pay\Service\PayService;
use Codeages\Biz\Pay\Status\PayTradeContext;
use Doctrine\DBAL\Connection;
use Omnipay\Alipay\Common\Signer;
use Omnipay\Alipay\LegacyWapGateway;
use Omnipay\Alipay\Requests\LegacyCloseRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;

class AlipayPaymentSafetyTest extends TestCase
{
    public function testLegacyPayCenterRejectsAnotherBuyersTradeBeforeLoadingThePaymentForm()
    {
        $user = new CurrentUser();
        $user->fromArray(['id' => 12, 'roles' => ['ROLE_USER']]);
        $pay = $this->createMock(PayService::class);
        $pay->method('getTradeByTradeSn')->with('T1')->willReturn(['user_id' => 13, 'status' => 'paying', 'platform' => 'alipay']);
        $pay->expects($this->never())->method('getCreateTradeResultByTradeSnFromPlatform');
        $orders = $this->createMock(OrderFacadeService::class);
        $orders->method('isOrderPaid')->willReturn(false);
        $biz = new Biz();
        $biz['user'] = $user;
        $biz['@Pay:PayService'] = $pay;
        $biz['@OrderFacade:OrderFacadeService'] = $orders;

        $this->expectExceptionCode(OrderException::BEYOND_AUTHORITY);
        (new PayCenter(new Container(), $biz))->add(new ApiRequest('/api/pay_centers', 'POST', [], ['orderId' => 'T1']));
    }

    /** @dataProvider closeResponses */
    public function testAlipayCloseRequiresExplicitGatewaySuccess($xml, $successful)
    {
        $request = new LegacyCloseRequest();
        $parse = new \ReflectionMethod($request, 'parseResponse');
        $parse->setAccessible(true);

        $this->assertSame($successful, $parse->invoke($request, $xml)->isSuccessful());
    }

    public function closeResponses()
    {
        return [
            ['<alipay><is_success>T</is_success></alipay>', true],
            ['<alipay><is_success>F</is_success><error>TRADE_NOT_EXIST</error></alipay>', false],
            ['<alipay/>', false],
            ['<alipay><response><is_success>T</is_success></response></alipay>', false],
            ['', false],
        ];
    }

    public function testCloseRetryOnlyAcceptsAQueryConfirmingTheSameTradeIsClosed()
    {
        $request = new LegacyCloseRequest();
        $confirm = new \ReflectionMethod($request, 'confirmsClosed');
        $confirm->setAccessible(true);
        $response = '<alipay><is_success>T</is_success><response><trade><out_trade_no>T1</out_trade_no><trade_status>TRADE_CLOSED</trade_status></trade></response></alipay>';

        $this->assertTrue($confirm->invoke($request, $response, 'T1'));
        $this->assertFalse($confirm->invoke($request, $response, 'T2'));
        $this->assertFalse($confirm->invoke($request, str_replace('TRADE_CLOSED', 'WAIT_BUYER_PAY', $response), 'T1'));
    }

    public function testCloseCanBeSignedWithOnlyTheConfiguredRsaKey()
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $privateKey);
        $gateway = new LegacyWapGateway();
        $gateway->setPartner('merchant');
        $gateway->setSignType('RSA');
        $gateway->setPrivateKey($privateKey);
        $request = $gateway->close(['out_trade_no' => 'T1']);
        $convert = new \ReflectionMethod($request, 'convertParams');
        $convert->setAccessible(true);
        $signed = $convert->invoke($request, ['out_trade_no' => 'T1']);

        $this->assertSame('RSA', $signed['sign_type']);
        $this->assertSame(1, openssl_verify((new Signer($signed))->getContentToSign(), base64_decode($signed['sign']), openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA1));
    }

    public function testAlipayCloseFailureKeepsTheLocalTradePayable()
    {
        $trade = ['id' => 1, 'trade_sn' => 'T1', 'order_sn' => 'O1', 'status' => 'paying', 'platform' => 'alipay', 'cash_amount' => 1299];
        $dao = $this->createMock(PayTradeDao::class);
        $dao->method('findByOrderSn')->with('O1')->willReturn([$trade]);
        $pay = $this->getMockBuilder(PayServiceImpl::class)->disableOriginalConstructor()
            ->setMethods(['getPayTradeDao', 'getTradeContext', 'closeByPayment', 'isCloseByPayment', 'notifyClosed'])->getMock();
        $pay->method('getPayTradeDao')->willReturn($dao);
        $pay->method('isCloseByPayment')->willReturn(true);
        $pay->expects($this->once())->method('closeByPayment')->with($trade)->willReturn(null);
        $pay->expects($this->never())->method('getTradeContext');
        $pay->expects($this->never())->method('notifyClosed');

        $pay->closeTradesByOrderSn('O1');
    }

    public function testUnissuedHandoffClosesLocallyWithoutCallingAlipay()
    {
        $trade = ['id' => 1, 'trade_sn' => 'T1', 'order_sn' => 'O1', 'status' => 'paying', 'platform' => 'alipay', 'cash_amount' => 1299,
            'platform_created_params' => [AlipayGateway::HANDOFF_ISSUANCE => AlipayGateway::HANDOFF_UNISSUED],
        ];
        $dao = $this->createMock(PayTradeDao::class);
        $dao->method('findByOrderSn')->with('O1')->willReturn([$trade]);
        $context = $this->getMockBuilder(PayTradeContext::class)->disableOriginalConstructor()->setMethods(['closing'])->getMock();
        $context->expects($this->once())->method('closing');
        $pay = $this->getMockBuilder(PayServiceImpl::class)->disableOriginalConstructor()
            ->setMethods(['getPayTradeDao', 'getTradeContext', 'closeByPayment', 'notifyClosed'])->getMock();
        $pay->method('getPayTradeDao')->willReturn($dao);
        $pay->method('getTradeContext')->with(1)->willReturn($context);
        $pay->expects($this->never())->method('closeByPayment');
        $pay->expects($this->once())->method('notifyClosed')->with(['sn' => 'T1']);

        $this->assertTrue($pay->closeTradesByOrderSn('O1'));
    }

    public function testTheExternalRedirectIsRecordedBeforeTheSignedUrlIsReturned()
    {
        $url = 'https://mapi.alipay.com/gateway.do';
        $trade = ['id' => 1, 'trade_sn' => 'T1', 'order_sn' => 'O1', 'type' => 'purchase', 'status' => 'paying',
            'platform' => 'alipay', 'platform_type' => 'Wap', 'user_id' => 12, 'amount' => 1299,
            'platform_created_params' => [AlipayGateway::HANDOFF_ISSUANCE => AlipayGateway::HANDOFF_UNISSUED],
            'platform_created_result' => ['url' => $url],
        ];
        $dao = $this->createMock(PayTradeDao::class);
        $dao->method('getByTradeSn')->with('T1')->willReturn($trade);
        $dao->method('get')->with(1, ['lock' => true])->willReturn($trade);
        $dao->expects($this->once())->method('update')->with(1, ['platform_created_params' => [AlipayGateway::HANDOFF_ISSUANCE => AlipayGateway::HANDOFF_ISSUED]]);
        $pay = $this->getMockBuilder(PayServiceImpl::class)->setConstructorArgs([$this->pendingOrderBiz()])->setMethods(['getPayTradeDao'])->getMock();
        $pay->method('getPayTradeDao')->willReturn($dao);

        $this->assertSame($url, $pay->issueAlipayBrowserUrl('T1', 12, time() + 600));
    }

    public function testReplacementTradeIsNotCreatedWhenThePreviousTradeCannotBeClosed()
    {
        $trade = ['id' => 1, 'trade_sn' => 'T1', 'order_sn' => 'O1', 'status' => 'paying', 'platform' => 'alipay', 'cash_amount' => 1299];
        $dao = $this->createMock(PayTradeDao::class);
        $dao->method('findByOrderSn')->with('O1')->willReturn([$trade]);
        $dao->method('get')->with(1, ['lock' => true])->willReturn($trade);
        $biz = $this->pendingOrderBiz();
        $pay = $this->getMockBuilder(PayServiceImpl::class)->setConstructorArgs([$biz])
            ->setMethods(['getPayTradeDao', 'createPayTrade', 'closeByPayment'])->getMock();
        $pay->method('getPayTradeDao')->willReturn($dao);
        $pay->expects($this->once())->method('closeByPayment')->with($trade)->willReturn(null);
        $pay->expects($this->never())->method('createPayTrade');

        $this->expectException(PayGatewayException::class);
        $pay->createTrade(['type' => 'purchase', 'order_sn' => 'O1', 'platform' => 'wechat', 'amount' => 1299]);
    }

    public function testReplacementCreatesOnlyAfterClosingThePreviousTrade()
    {
        $previous = ['id' => 1, 'trade_sn' => 'T1', 'order_sn' => 'O1', 'status' => 'paying', 'platform' => 'alipay', 'cash_amount' => 1299];
        $replacement = ['trade_sn' => 'T2', 'coin_amount' => 0, 'cash_amount' => 1299];
        $dao = $this->createMock(PayTradeDao::class);
        $dao->method('findByOrderSn')->willReturn([$previous]);
        $dao->method('get')->with(1, ['lock' => true])->willReturn($previous);
        $context = $this->getMockBuilder(PayTradeContext::class)->disableOriginalConstructor()->setMethods(['closing'])->getMock();
        $context->expects($this->once())->method('closing');
        $payment = $this->getMockBuilder(PayServiceImpl::class)->setConstructorArgs([$this->pendingOrderBiz()])
            ->setMethods(['getPayTradeDao', 'createPayTrade', 'closeByPayment', 'getTradeContext', 'notifyClosed'])->getMock();
        $payment->method('getPayTradeDao')->willReturn($dao);
        $payment->expects($this->once())->method('closeByPayment')->with($previous)->willReturn(new class() {
            public function isSuccessful()
            {
                return true;
            }
        });
        $payment->method('getTradeContext')->with(1)->willReturn($context);
        $closed = false;
        $payment->expects($this->once())->method('notifyClosed')->with(['sn' => 'T1'])->willReturnCallback(function () use (&$closed) {
            $closed = true;
        });
        $payment->expects($this->once())->method('createPayTrade')->willReturnCallback(function () use (&$closed, $replacement) {
            $this->assertTrue($closed);

            return $replacement;
        });

        $this->assertSame($replacement, $payment->createTrade(['type' => 'purchase', 'order_sn' => 'O1', 'platform' => 'wechat', 'amount' => 1299], false));
    }

    /** @dataProvider unsettledPayments */
    public function testVerifiedUnsettledPaymentIsRecordedWithoutUpdatingTheOrder($orderStatus, $paidAmount, $recordExists)
    {
        $trade = ['id' => 1, 'trade_sn' => 'T1', 'order_sn' => 'O1', 'type' => 'purchase', 'status' => 'paying', 'platform' => 'alipay', 'user_id' => 12, 'amount' => 1299, 'cash_amount' => 1299];
        $dao = $this->createMock(PayTradeDao::class);
        $dao->method('getByTradeSn')->with('T1')->willReturn($trade);
        $dao->method('get')->with(1, ['lock' => true])->willReturn($trade);
        $gateway = $this->createMock(AlipayGateway::class);
        $gateway->method('converterNotify')->willReturn([
            ['trade_sn' => 'T1', 'cash_flow' => 'P1', 'status' => 'paid', 'pay_amount' => $paidAmount], 'success',
        ]);
        $logs = $this->createMock(TargetlogService::class);
        $logs->method('countLogs')->with(['target_type' => 'trade.alipay_reconciliation', 'target_id' => 'P1'])->willReturn((int) $recordExists);
        $logs->expects($recordExists ? $this->never() : $this->once())->method('log')->with(TargetlogService::ERROR, 'trade.alipay_reconciliation', 'P1', $this->isType('string'), $this->callback(function ($context) use ($paidAmount) {
            return $context['trade_sn'] === 'T1' && $context['order_sn'] === 'O1' && $context['paid_amount'] === $paidAmount;
        }));
        $pay = $this->getMockBuilder(PayServiceImpl::class)->setConstructorArgs([$this->pendingOrderBiz($orderStatus)])
            ->setMethods(['getPayTradeDao', 'getPayment', 'getTargetlogService', 'updateTradeToPaidAndTransferAmount'])->getMock();
        $pay->method('getPayTradeDao')->willReturn($dao);
        $pay->method('getPayment')->with('alipay')->willReturn($gateway);
        $pay->method('getTargetlogService')->willReturn($logs);
        $pay->expects($this->never())->method('updateTradeToPaidAndTransferAmount');

        $this->assertSame('success', $pay->notifyPaid('alipay', []));
    }

    public function unsettledPayments()
    {
        return [
            'closed order' => ['closed', 1299, false],
            'verified amount mismatch' => ['created', 1298, false],
            'duplicate notification already recorded' => ['closed', 1299, true],
        ];
    }

    public function testMatchingPaymentAndItsReplaySettleTheOriginalOrderOnlyOnce()
    {
        $trade = ['id' => 1, 'trade_sn' => 'T1', 'order_sn' => 'O1', 'type' => 'purchase', 'status' => 'paying', 'platform' => 'alipay', 'user_id' => 12, 'amount' => 1299, 'cash_amount' => 1299,
            'platform_created_params' => [AlipayGateway::HANDOFF_ISSUANCE => AlipayGateway::HANDOFF_ISSUED],
        ];
        $paidTrade = ['status' => 'paid', 'platform_sn' => 'P1'] + $trade;
        $dao = $this->createMock(PayTradeDao::class);
        $dao->method('getByTradeSn')->with('T1')->willReturnOnConsecutiveCalls($trade, $trade, $paidTrade);
        $dao->method('get')->with(1, ['lock' => true])->willReturnOnConsecutiveCalls($trade, $paidTrade);
        $dao->method('findByOrderSn')->willReturn([$trade]);
        $gateway = $this->createMock(AlipayGateway::class);
        $gateway->method('converterNotify')->willReturn([
            ['trade_sn' => 'T1', 'cash_flow' => 'P1', 'status' => 'paid', 'pay_amount' => 1299], 'success',
        ]);
        $biz = $this->pendingOrderBiz();
        $orders = $this->createMock(OrderService::class);
        $pendingOrder = ['sn' => 'O1', 'status' => 'created', 'user_id' => 12, 'pay_amount' => 1299, 'trade_sn' => ''];
        $paidOrder = ['status' => 'paid', 'trade_sn' => 'T1'] + $pendingOrder;
        $orders->expects($this->exactly(3))->method('getOrderBySn')->with('O1', true)->willReturnOnConsecutiveCalls($pendingOrder, $paidOrder, $paidOrder);
        $biz['@Order:OrderService'] = $orders;
        $pay = $this->getMockBuilder(PayServiceImpl::class)->setConstructorArgs([$biz])
            ->setMethods(['getPayTradeDao', 'getPayment', 'getTargetlogService', 'updateTradeToPaidAndTransferAmount'])->getMock();
        $pay->method('getPayTradeDao')->willReturn($dao);
        $pay->method('getPayment')->willReturn($gateway);
        $pay->expects($this->never())->method('getTargetlogService');
        $pay->expects($this->once())->method('updateTradeToPaidAndTransferAmount')->willReturn($paidTrade);

        $this->assertSame('fail', $pay->notifyPaid('alipay', []));
        $this->assertSame('success', $pay->notifyPaid('alipay', [], true));
        $this->assertSame('success', $pay->notifyPaid('alipay', [], true));
    }

    public function testExpiryKeepsAnUnconfirmedCloseInReconciliationAndContinuesWithOtherOrders()
    {
        $dao = $this->createMock(OrderDao::class);
        $dao->method('search')->willReturn([['id' => 2, 'sn' => 'O2'], ['id' => 1, 'sn' => 'O1']]);
        $logs = $this->createMock(TargetlogService::class);
        $logs->method('searchLogs')->willReturn([]);
        $logs->expects($this->once())->method('log')->with(TargetlogService::WARNING, 'order.alipay_close_pending', 'O2', $this->isType('string'), $this->arrayHasKey('order_id'));
        $biz = $this->pendingOrderBiz();
        $biz['@Targetlog:TargetlogService'] = $logs;
        $biz['logger'] = new NullLogger();
        $workflow = $this->getMockBuilder(WorkflowServiceImpl::class)->setConstructorArgs([$biz])->setMethods(['getOrderDao', 'close'])->getMock();
        $workflow->method('getOrderDao')->willReturn($dao);
        $workflow->expects($this->exactly(2))->method('close')->withConsecutive([2], [1])->willReturnCallback(function ($orderId) {
            if (2 === $orderId) {
                throw new PayGatewayException('Alipay has not confirmed closure');
            }
        });

        $workflow->closeExpiredOrders();
    }

    private function pendingOrderBiz($status = 'created')
    {
        $orders = $this->createMock(OrderService::class);
        $orders->method('getOrderBySn')->with('O1', true)->willReturn(['sn' => 'O1', 'status' => $status, 'user_id' => 12, 'pay_amount' => 1299, 'created_time' => time()]);
        $biz = new Biz();
        $biz['db'] = $this->createMock(Connection::class);
        $biz['user'] = ['id' => 12];
        $biz['order.final_options'] = ['closed_expired_time' => 172800];
        $biz['@Order:OrderService'] = $orders;

        return $biz;
    }
}
