<?php

namespace Tests\Unit\AppBundle\Controller\Cashier;

use AppBundle\Controller\Cashier\CashierH5Controller;
use Biz\User\Service\TokenService;
use Codeages\Biz\Order\Service\OrderService;
use Codeages\Biz\Pay\Service\PayService;
use Biz\User\CurrentUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class CashierAlipayHandoffTest extends TestCase
{
    /** @dataProvider browserHandoffStates */
    public function testBrowserHandoffOnlyOpensTheExistingPayableTrade($userAgent, $tradeStatus, $expected, array $orderChanges = [], $url = 'https://mapi.alipay.com/gateway.do?signed=1')
    {
        $token = str_repeat('a', 48);
        $expiresAt = time() + 600;
        $tokens = $this->createMock(TokenService::class);
        $tokens->expects($this->once())->method('verifyToken')->with('alipay_browser_payment', $token)
            ->willReturn(['userId' => 12, 'expiredTime' => $expiresAt, 'data' => ['tradeSn' => 'T123', 'entry' => 'h5']]);
        $orders = $this->createMock(OrderService::class);
        $orders->method('getOrderBySn')->with('O123')->willReturn($orderChanges + ['user_id' => 12, 'status' => 'created', 'pay_amount' => 100, 'created_time' => time()]);
        $payments = $this->createMock(PayService::class);
        $payments->method('getTradeByTradeSn')->with('T123')->willReturn([
            'user_id' => 12, 'order_sn' => 'O123', 'platform' => 'alipay', 'platform_type' => 'Wap',
            'status' => $tradeStatus, 'amount' => 100, 'platform_created_result' => ['url' => $url],
        ]);
        $payments->expects('redirect' === $expected ? $this->once() : $this->never())->method('issueAlipayBrowserUrl')->with('T123', 12, $expiresAt)->willReturn($url);
        $controller = $this->getMockBuilder(CashierH5Controller::class)->setMethods(['createService', 'render', 'getBiz', 'getCurrentUser'])->getMock();
        $controller->expects($this->never())->method('getCurrentUser');
        $controller->method('getBiz')->willReturn(['order.final_options' => ['closed_expired_time' => 172800]]);
        $controller->method('createService')->willReturnMap([
            ['User:TokenService', $tokens], ['Pay:PayService', $payments], ['Order:OrderService', $orders],
        ]);
        $controller->method('render')->willReturnCallback(function ($template, $context) {
            return new Response($context['state']);
        });
        $request = Request::create('/pay/center/alipay/continue/'.$token, 'GET', [], [], [], ['HTTP_USER_AGENT' => $userAgent]);
        $response = $controller->alipayBrowserAction($request, $token);

        $this->assertSame($expected === 'redirect' ? $url : null, $response->headers->get('Location'));
        if ($expected !== 'redirect') {
            $this->assertSame($expected, $response->getContent());
        }
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
    }

    public function browserHandoffStates()
    {
        return [
            ['MicroMessenger', 'paying', 'guide'],
            ['Safari', 'paying', 'redirect'],
            ['Chrome/131.0 Android', 'paying', 'redirect'],
            ['Safari', 'paid', 'paid'],
            ['Safari', 'closed', 'unavailable'],
            ['Safari', 'paying', 'unavailable', ['pay_amount' => 99]],
            ['Safari', 'paying', 'unavailable', ['user_id' => 13]],
            ['Safari', 'paying', 'unavailable', ['created_time' => 1]],
            ['Safari', 'paying', 'unavailable', [], 'https://mapi.alipay.com.example.com/'],
        ];
    }

    public function testLegacyCashierDoesNotOpenFromATradeNumberAlone()
    {
        $controller = $this->getMockBuilder(CashierH5Controller::class)->setMethods(['redirectToRoute', 'createService'])->getMock();
        $controller->expects($this->never())->method('createService');
        $controller->expects($this->once())->method('redirectToRoute')->with('cashier_alipay_browser_result')->willReturn(new Response());

        $controller->redirectAction(Request::create('/h5cashier/redirect', 'GET', ['tradeSn' => 'T123']));
    }

    public function testResponsiveWeChatShowsTheGuideWithoutLookingAtTheAccount()
    {
        $controller = $this->getMockBuilder(CashierH5Controller::class)
            ->setMethods(['render', 'getCurrentUser'])
            ->getMock();
        $controller->expects($this->never())->method('getCurrentUser');
        $controller->expects($this->once())->method('render')->with('cashier/alipay-handoff.html.twig', [])->willReturn(new Response('Open in browser'));

        $request = Request::create('/pay/center/alipay_web/O123', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Android micromessenger/8.0']);
        $this->assertSame('Open in browser', $controller->alipayHandoffAction($request, 'O123', true)->getContent());
    }

    /**
     * @dataProvider browserLoginForms
     */
    public function testResponsiveHandoffSendsSignedOutBrowserToWebLoginWithTheOriginalOrder($method, $action)
    {
        $controller = $this->createWebController(0);
        $controller->expects($this->once())->method('forward')
            ->with('AppBundle:Login:'.$action, ['alipayOrderSn' => 'O123'], ['goto' => '/cashier/standard?sn=O123&payment=alipay'])
            ->willReturn(new Response('Web login'));
        $response = $controller->alipayHandoffAction(Request::create('/pay/center/alipay_web/O123', 'GET', ['login' => $method]), 'O123', true);

        $this->assertSame('Web login', $response->getContent());
    }

    public function browserLoginForms()
    {
        return [
            ['password', 'index'],
            ['sms', 'sms'],
        ];
    }

    public function testResponsiveHandoffReturnsSignedInBrowserToItsWebCashier()
    {
        $controller = $this->createWebController(12);
        $controller->expects($this->never())->method('forward');
        $response = $controller->alipayHandoffAction(Request::create('/pay/center/alipay_web/O123'), 'O123', true);

        $this->assertSame('/cashier/standard?sn=O123&payment=alipay', $response->headers->get('Location'));
    }

    private function createWebController($userId)
    {
        $controller = $this->getMockBuilder(CashierH5Controller::class)
            ->setMethods(['generateUrl', 'getCurrentUser', 'forward'])
            ->getMock();
        $user = new CurrentUser();
        $user->fromArray(['id' => $userId]);
        $controller->method('getCurrentUser')->willReturn($user);
        $controller->expects($this->once())->method('generateUrl')
            ->with('cashier_show', ['sn' => 'O123', 'payment' => 'alipay'])
            ->willReturn('/cashier/standard?sn=O123&payment=alipay');

        return $controller;
    }
}
