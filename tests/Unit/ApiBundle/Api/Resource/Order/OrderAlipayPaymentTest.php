<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Order;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\PathParser;
use ApiBundle\Api\Resource\Order\OrderAlipayPayment;
use ApiBundle\Api\Resource\Trade\Trade;
use ApiBundle\Security\Authentication\Token\ApiToken;
use ApiBundle\Security\Firewall\XAuthTokenAuthenticationListener;
use Biz\Order\OrderException;
use Biz\OrderFacade\Service\OrderFacadeService;
use Biz\Sms\Service\SmsService;
use Biz\System\Service\SettingService;
use Biz\User\CurrentUser;
use Biz\User\Service\TokenService;
use Biz\User\Service\UserService;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\Order\Service\OrderService;
use Codeages\Biz\Pay\Service\PayService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class OrderAlipayPaymentTest extends TestCase
{
    public function testPaymentResourceRouting()
    {
        $parser = new PathParser();
        $get = $parser->parse($this->request('GET'));
        $post = $parser->parse($this->request('POST'));

        $this->assertSame(OrderAlipayPayment::class, $get->getResourceClassName());
        $this->assertSame(['O123'], $get->getSlugs());
        $this->assertSame('search', $get->getResMethod());
        $this->assertSame('add', $post->getResMethod());
    }

    public function testPaidTradeChecksOwnershipBeforeReadingProductOrPaymentStatus()
    {
        $trade = $this->getMockBuilder(Trade::class)
            ->setConstructorArgs([new Container(), $this->biz(['user_id' => 12, 'status' => 'success'], 99)])
            ->setMethods(['getClientIp'])
            ->getMock();

        $this->expectExceptionCode(OrderException::BEYOND_AUTHORITY);
        $trade->add(new ApiRequest('/api/trades', 'POST', [], [
            'gateway' => 'Alipay_LegacyH5', 'type' => 'purchase', 'orderSn' => 'O123',
        ]));
    }

    public function testOtherAccountCannotReadOrPayOrder()
    {
        $resource = new OrderAlipayPayment(new Container(), $this->biz(['user_id' => 12], 99));
        foreach (['search' => 'GET', 'add' => 'POST'] as $method => $httpMethod) {
            try {
                $resource->$method($this->request($httpMethod), 'O123');
                $this->fail('Only the buyer may access the order.');
            } catch (OrderException $e) {
                $this->assertSame(OrderException::BEYOND_AUTHORITY, $e->getCode());
            }
        }
    }

    /** @dataProvider loginMethods */
    public function testDetectsBrowserLoginMethod($user, $smsLogin, $smsBind, $expected)
    {
        $biz = $this->biz([]);
        $users = $this->createMock(UserService::class);
        $users->method('getUser')->with(12)->willReturn($user);
        $biz['@User:UserService'] = $users;
        $sms = $this->createMock(SmsService::class);
        $sms->method('isOpen')->willReturnMap([['sms_login', $smsLogin], ['sms_bind', $smsBind]]);
        $biz['@Sms:SmsService'] = $sms;

        $result = (new OrderAlipayPayment(new Container(), $biz))->search($this->request('GET'), 'O123');

        $this->assertSame($expected, $result['loginMethod']);
        $this->assertSame('O123', $result['sn']);
        $this->assertSame(1299, $result['payAmount']);
    }

    public function loginMethods()
    {
        return [
            'password account' => [['password' => 'stored-hash'], false, false, 'password'],
            'verified mobile' => [['verifiedMobile' => '13800000000'], true, false, 'sms'],
            'bind to existing account' => [[], true, true, 'bind_mobile'],
            'no SMS login' => [[], false, true, 'unavailable'],
            'no SMS binding' => [[], true, false, 'unavailable'],
        ];
    }

    /** @dataProvider terminalOrders */
    public function testTerminalOrdersDoNotCreateTrade($order, $status)
    {
        $resource = new OrderAlipayPayment(new Container(), $this->biz($order));
        $this->assertSame($status, $resource->search($this->request('GET'), 'O123')['status']);
        $this->assertSame(['status' => $status], $resource->add($this->request('POST'), 'O123'));
    }

    public function terminalOrders()
    {
        return [
            'paid' => [['status' => 'success'], 'paid'],
            'closed' => [['status' => 'closed'], 'closed'],
            'expired' => [['created_time' => 1], 'expired'],
        ];
    }

    public function testStartsAlipayForTheServerOrderAndFixedSuccessPage()
    {
        $resource = $this->paymentResource([]);
        $resource->expects($this->once())->method('invokeResource')->with($this->callback(function (ApiRequest $request) {
            return '/api/trades' === $request->getPathInfo() && [
                'gateway' => 'Alipay_LegacyH5',
                'type' => 'purchase',
                'orderSn' => 'O123',
                'app_pay' => 'Y',
                'success_url' => 'https://school.example/h5/index.html#/pay_center?targetType=course&targetId=34&payWay=Alipay_LegacyH5',
            ] === $request->request->all();
        }))->willReturn(['tradeSn' => 'T1', 'status' => 'paying']);

        $this->assertSame(['status' => 'pending', 'payUrl' => 'https://pay.example/new'], $resource->add($this->request('POST'), 'O123'));
    }

    public function testRetryReusesAnUnpaidAlipayTradeFromTheExistingCheckout()
    {
        $resource = $this->paymentResource([$this->pendingTrade()]);
        $resource->expects($this->never())->method('invokeResource');

        $this->assertSame(['status' => 'pending', 'payUrl' => 'https://pay.example/pending'], $resource->add($this->request('POST'), 'O123'));
    }

    public function testPaidTradeTakesPrecedenceOverAnEarlierUnpaidTrade()
    {
        $resource = $this->paymentResource([$this->pendingTrade(), ['status' => 'paid']]);
        $resource->expects($this->never())->method('invokeResource');

        $this->assertSame(['status' => 'paid'], $resource->add($this->request('POST'), 'O123'));
    }

    public function testDoesNotCreateTradeWhenOrderClosesBeforeTheLockedRead()
    {
        $resource = $this->paymentResource([], 'closed');
        $resource->expects($this->never())->method('invokeResource');

        $this->assertSame(['status' => 'closed'], $resource->add($this->request('POST'), 'O123'));
    }

    /** @dataProvider browserHandoffs */
    public function testBrowserHandoffReusesTheTradeAndReturnsOnlyTheLink($entry, array $data, array $funding)
    {
        $trade = $funding + [
            'trade_sn' => 'T1', 'platform_created_result' => ['url' => 'https://mapi.alipay.com/gateway.do'],
            'platform_created_params' => ['return_url' => 'https://school.example/pay/center/alipay/result'],
        ] + $this->pendingTrade();
        $tokens = $this->createMock(TokenService::class);
        $tokens->expects($this->once())->method('makeToken')->with('alipay_browser_payment', [
            'secure' => true, 'duration' => 600, 'userId' => 12, 'data' => ['tradeSn' => 'T1', 'entry' => $entry],
        ])->willReturn(['token' => str_repeat('1', 48)]);
        $resource = $this->paymentResource([$trade], 'created', $tokens, $entry);
        $resource->expects($this->never())->method('invokeResource');
        $resource->method('generateUrl')->willReturnCallback(function ($route) {
            return 'cashier_alipay_browser_handoff' === $route ? '/pay/center/alipay/continue/'.str_repeat('1', 48) : 'https://school.example/pay/center/alipay/result';
        });

        $this->assertSame([
            'status' => 'pending', 'handoffUrl' => '/pay/center/alipay/continue/'.str_repeat('1', 48),
        ], $resource->add($this->request('POST', ['handoff' => $entry] + $data), 'O123'));
    }

    public function browserHandoffs()
    {
        return [
            'H5 login token' => ['h5', [], []],
            'responsive Web session with coin discount' => ['web', ['coinAmount' => '0.01'], ['coin_amount' => 1, 'cash_amount' => 1298]],
        ];
    }

    public function testCreatesTheDirectAlipayTradeForTheOriginalOrder()
    {
        $tokens = $this->createMock(TokenService::class);
        $tokens->expects($this->once())->method('makeToken')->willReturn(['token' => str_repeat('2', 48)]);
        $resource = $this->paymentResource([], 'created', $tokens, 'h5');
        $resource->method('generateUrl')->willReturnMap([
            ['cashier_alipay_browser_result', [], 0, 'https://school.example/pay/center/alipay/result'],
            ['cashier_alipay_browser_handoff', ['token' => str_repeat('2', 48)], 1, '/pay/center/alipay/continue/'.str_repeat('2', 48)],
        ]);
        $resource->expects($this->once())->method('invokeResource')->with($this->callback(function (ApiRequest $request) {
            return 'O123' === $request->request->get('orderSn')
                && 'Alipay_LegacyH5' === $request->request->get('gateway')
                && 'Y' === $request->request->get('app_pay')
                && 'https://school.example/pay/center/alipay/result' === $request->request->get('success_url')
                && true === $request->getAttribute('alipayBrowserHandoff');
        }))->willReturn(['tradeSn' => 'T1', 'status' => 'paying']);

        $this->assertSame([
            'status' => 'pending', 'handoffUrl' => '/pay/center/alipay/continue/'.str_repeat('2', 48),
        ], $resource->add($this->request('POST', ['handoff' => 'h5']), 'O123'));
    }

    public function testSessionAuthenticationAlwaysRequiresCsrfEvenIfH5IsRequested()
    {
        $container = new Container();
        $container->set('security.token_storage', new TokenStorage());
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->expects($this->once())->method('isTokenValid')->willReturn(false);
        $container->set('security.csrf.token_manager', $csrf);
        $resource = new OrderAlipayPayment($container, $this->biz([]));

        $this->expectException(AccessDeniedHttpException::class);
        $resource->add($this->request('POST', ['handoff' => 'h5']), 'O123');
    }

    private function paymentResource(array $trades, $lockedStatus = 'created', TokenService $tokens = null, $entry = null)
    {
        $biz = $this->biz([], 12, $lockedStatus);
        $product = (object) ['targetId' => 34, 'targetType' => 'course'];
        $facade = $this->createMock(OrderFacadeService::class);
        $facade->method('getOrderProductByOrderItem')->with(['target_id' => 45])->willReturn($product);
        $biz['@OrderFacade:OrderFacadeService'] = $facade;
        $pay = $this->createMock(PayService::class);
        $pay->method('findTradesByOrderSns')->with(['O123'])->willReturn($trades);
        $pay->method('closeCompetingTradesForAlipay')->willReturn(true);
        $newGatewayUrl = $tokens ? 'https://mapi.alipay.com/gateway.do' : 'https://pay.example/new';
        $pay->method('getTradeByTradeSn')->with('T1')->willReturn(['platform_created_result' => ['url' => $newGatewayUrl]]);
        $biz['@Pay:PayService'] = $pay;
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('beginTransaction');
        $connection->expects($this->once())->method('commit');
        $biz['db'] = $connection;
        $container = new Container();
        if ($tokens) {
            $biz['@User:TokenService'] = $tokens;
            $biz['payment.final_options'] = ['coin_rate' => 3];
            $storage = new TokenStorage();
            if ('h5' === $entry) {
                $storage->setToken(new ApiToken($biz['user'], $biz['user']->getRoles(), XAuthTokenAuthenticationListener::class));
            } else {
                $csrf = $this->createMock(CsrfTokenManagerInterface::class);
                $csrf->expects($this->once())->method('isTokenValid')->willReturn(true);
                $container->set('security.csrf.token_manager', $csrf);
            }
            $container->set('security.token_storage', $storage);
        }

        return $this->getMockBuilder(OrderAlipayPayment::class)
            ->setConstructorArgs([$container, $biz])
            ->setMethods(['invokeResource', 'generateUrl'])
            ->getMock();
    }

    private function pendingTrade()
    {
        return [
            'status' => 'paying', 'user_id' => 12, 'amount' => 1299, 'cash_amount' => 1299, 'coin_amount' => 0,
            'platform' => 'alipay', 'platform_type' => 'Wap',
            'platform_created_result' => ['url' => 'https://pay.example/pending'],
        ];
    }

    private function request($method, array $data = [])
    {
        return new ApiRequest('/api/orders/O123/alipay_payments', $method, [], $data, new HeaderBag(), Request::create('https://school.example/api/orders/O123/alipay_payments'));
    }

    private function biz(array $fields, $userId = 12, $lockedStatus = null)
    {
        $order = $fields + [
            'id' => 25, 'user_id' => 12, 'sn' => 'O123', 'title' => 'Course',
            'status' => 'created', 'pay_amount' => 1299, 'created_time' => time(),
        ];
        $orders = $this->createMock(OrderService::class);
        $orders->method('getOrderBySn')->with('O123')->willReturnCallback(function ($sn, $lock) use ($order, $lockedStatus) {
            if ($lock && null !== $lockedStatus) {
                $order['status'] = $lockedStatus;
            }

            return $order;
        });
        $orders->method('findOrderItemsByOrderId')->with(25)->willReturn([['target_id' => 45]]);
        $settings = $this->createMock(SettingService::class);
        $settings->method('get')->willReturnMap([['payment', [], ['alipay_enabled' => 1]]]);
        $user = new CurrentUser();
        $user->fromArray(['id' => $userId, 'roles' => ['ROLE_USER']]);
        $biz = new Biz();
        $biz['user'] = $user;
        $biz['order.final_options'] = ['closed_expired_time' => 172800];
        $biz['@Order:OrderService'] = $orders;
        $biz['@System:SettingService'] = $settings;

        return $biz;
    }
}
