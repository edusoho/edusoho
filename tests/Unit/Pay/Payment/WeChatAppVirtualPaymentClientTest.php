<?php

namespace Tests\Unit\Pay\Payment;

use Codeages\Biz\Pay\Payment\WeChatAppVirtualPaymentClient;
use PHPUnit\Framework\TestCase;

class WeChatAppVirtualPaymentClientTest extends TestCase
{
    public function testCalcPaySigWithOfficialSample()
    {
        $client = new WeChatAppVirtualPaymentClient(null, ['appKey' => '12345']);
        $body = '{"openid": "xxx", "user_ip": "127.0.0.1", "env": 0}';

        $this->assertEquals(
            'c37809f27c6d7fd1837ad2500a04512b66b34fd793a39a385fade56dca89a4b5',
            $client->calcPaySig('/xpay/query_user_balance', $body)
        );
    }

    public function testStartUploadGoodsUsesSingleUploadItemBody()
    {
        $client = new TestableWeChatAppVirtualPaymentClient(null, ['appKey' => 'sandbox-key']);
        $client->startUploadGoods(1, [
            'id' => 'es_vg_1_course_1_9900',
            'name' => '课程',
            'price' => 9900,
            'remark' => 'course:1',
            'item_url' => 'https://example.com/course.png',
        ]);

        $this->assertEquals('/xpay/start_upload_goods', $client->lastUri);
        $this->assertEquals([
            'env' => 1,
            'upload_item' => [[
                'id' => 'es_vg_1_course_1_9900',
                'name' => '课程',
                'price' => 9900,
                'remark' => 'course:1',
                'item_url' => 'https://example.com/course.png',
            ]],
        ], json_decode($client->lastBody, true));
        $this->assertNotEmpty($client->lastPaySig);
    }

    public function testQueryUploadGoodsUsesEnvOnlyBody()
    {
        $client = new TestableWeChatAppVirtualPaymentClient(null, ['appKey' => 'sandbox-key']);
        $client->queryUploadGoods(1);

        $this->assertEquals('/xpay/query_upload_goods', $client->lastUri);
        $this->assertEquals(['env' => 1], json_decode($client->lastBody, true));
    }

    public function testStartPublishGoodsUsesSinglePublishItemBody()
    {
        $client = new TestableWeChatAppVirtualPaymentClient(null, ['appKey' => 'sandbox-key']);
        $client->startPublishGoods(1, 'es_vg_1_course_1_9900');

        $this->assertEquals('/xpay/start_publish_goods', $client->lastUri);
        $this->assertEquals([
            'env' => 1,
            'publish_item' => [['id' => 'es_vg_1_course_1_9900']],
        ], json_decode($client->lastBody, true));
    }

    public function testQueryPublishGoodsUsesEnvOnlyBody()
    {
        $client = new TestableWeChatAppVirtualPaymentClient(null, ['appKey' => 'sandbox-key']);
        $client->queryPublishGoods(1);

        $this->assertEquals('/xpay/query_publish_goods', $client->lastUri);
        $this->assertEquals(['env' => 1], json_decode($client->lastBody, true));
    }

    public function testQueryOrderUsesWechatOrderIdBody()
    {
        $client = new TestableWeChatAppVirtualPaymentClient(null, ['appKey' => 'sandbox-key']);
        $client->queryOrder(1, 'OPENID', 'T202606170001');

        $this->assertEquals('/xpay/query_order', $client->lastUri);
        $this->assertEquals([
            'env' => 1,
            'openid' => 'OPENID',
            'order_id' => 'T202606170001',
        ], json_decode($client->lastBody, true));
    }

    public function testNotifyProvideGoodsUsesAccessTokenOnly()
    {
        $client = new AccessTokenWeChatAppVirtualPaymentClient(null, [
            'appid' => 'wx-appid',
            'secret' => 'wx-secret',
            'appKey' => 'sandbox-key',
        ]);

        $client->notifyProvideGoods(1, 'T202606170001');

        $this->assertContains('/xpay/notify_provide_goods?', $client->postUrl);
        $this->assertContains('access_token=ACCESS_TOKEN', $client->postUrl);
        $this->assertNotContains('pay_sig=', $client->postUrl);
        $this->assertEquals([
            'env' => 1,
            'order_id' => 'T202606170001',
        ], json_decode($client->postBody, true));
    }

    public function testRequestJsonFetchesAccessTokenAndAddsPaySig()
    {
        $client = new AccessTokenWeChatAppVirtualPaymentClient(null, [
            'appid' => 'wx-appid',
            'secret' => 'wx-secret',
            'appKey' => 'sandbox-key',
        ]);

        $client->startUploadGoods(1, [
            'id' => 'es_vg_1_course_1_9900',
            'name' => '课程',
            'price' => 9900,
            'remark' => 'course:1',
            'item_url' => 'https://example.com/course.png',
        ]);

        $this->assertContains('/cgi-bin/token?', $client->tokenFetchUrl);
        $this->assertContains('appid=wx-appid', $client->tokenFetchUrl);
        $this->assertContains('secret=wx-secret', $client->tokenFetchUrl);
        $this->assertContains('access_token=ACCESS_TOKEN', $client->postUrl);
        $this->assertContains('pay_sig=', $client->postUrl);
        $this->assertEquals(1, $client->tokenFetchTimes);
    }

    public function testAccessTokenUsesWechatAppAccessTokenCacheKey()
    {
        $cacheService = new FakeWechatAppVirtualPaymentCacheService();
        $biz = new FakeWechatAppVirtualPaymentClientBiz($cacheService);
        $client = new AccessTokenWeChatAppVirtualPaymentClient($biz, [
            'appid' => 'wx-appid',
            'secret' => 'wx-secret',
            'appKey' => 'sandbox-key',
        ]);

        $client->startUploadGoods(1, [
            'id' => 'es_vg_1_course_1_9900',
            'name' => '课程',
            'price' => 9900,
            'remark' => 'course:1',
            'item_url' => 'https://example.com/course.png',
        ]);

        $this->assertEquals('wechat_app.access_token', $cacheService->getName);
        $this->assertEquals('wechat_app.access_token', $cacheService->setName);
    }

    public function testSuccessfulRequestWritesSanitizedLogThroughDedicatedLogger()
    {
        $cacheService = new FakeWechatAppVirtualPaymentCacheService();
        $logger = new FakeWechatAppVirtualPaymentLogger();
        $biz = new FakeWechatAppVirtualPaymentClientBiz($cacheService, $logger);
        $client = new AccessTokenWeChatAppVirtualPaymentClient($biz, [
            'appid' => 'wx-appid',
            'secret' => 'wx-secret',
            'appKey' => 'sandbox-key',
        ]);

        $client->queryUploadGoods(1);

        $this->assertCount(1, $logger->infoLogs);
        $this->assertEquals('wechat_virtual_payment.api.succeeded', $logger->infoLogs[0][0]);
        $this->assertEquals('/xpay/query_upload_goods', $logger->infoLogs[0][1]['uri']);
        $this->assertEquals(['env' => 1], $logger->infoLogs[0][1]['request']);
        $this->assertEquals(['errcode' => 0, 'errmsg' => 'ok'], $logger->infoLogs[0][1]['response']);
    }

    public function testQueryOrderLogRedactsOpenId()
    {
        $cacheService = new FakeWechatAppVirtualPaymentCacheService();
        $logger = new FakeWechatAppVirtualPaymentLogger();
        $biz = new FakeWechatAppVirtualPaymentClientBiz($cacheService, $logger);
        $client = new AccessTokenWeChatAppVirtualPaymentClient($biz, [
            'appid' => 'wx-appid',
            'secret' => 'wx-secret',
            'appKey' => 'formal-key',
        ]);

        $client->queryOrder(0, 'OPENID', 'T202606170001');

        $this->assertEquals('[REDACTED]', $logger->infoLogs[0][1]['request']['openid']);
        $this->assertNotContains('OPENID', json_encode($logger->infoLogs));
    }

    public function testRequestExceptionWritesDedicatedErrorLogAndRethrows()
    {
        $logger = new FakeWechatAppVirtualPaymentLogger();
        $biz = new FakeWechatAppVirtualPaymentClientBiz(new FakeWechatAppVirtualPaymentCacheService(), $logger);
        $client = new FailedRequestWeChatAppVirtualPaymentClient($biz, [
            'appid' => 'wx-appid',
            'secret' => 'wx-secret',
            'appKey' => 'formal-key',
        ]);

        try {
            $client->queryUploadGoods(0);
            $this->fail('Expected request exception.');
        } catch (\RuntimeException $e) {
            $this->assertEquals('network timeout', $e->getMessage());
        }

        $this->assertEquals('wechat_virtual_payment.api.exception', $logger->errorLogs[0][0]);
        $this->assertEquals('/xpay/query_upload_goods', $logger->errorLogs[0][1]['uri']);
    }

    public function testVendorClientDoesNotDependOnWeChatAppPlugin()
    {
        $reflection = new \ReflectionClass(WeChatAppVirtualPaymentClient::class);
        $source = file_get_contents($reflection->getFileName());

        $this->assertFalse(false !== strpos($source, 'WeChatAppPlugin'));
    }

    public function testMapWechatItemStatuses()
    {
        $client = new WeChatAppVirtualPaymentClient(null, []);

        $this->assertEquals('uploaded', $client->mapUploadStatus(2));
        $this->assertEquals('uploaded', $client->mapUploadStatus(1));
        $this->assertEquals('failed', $client->mapUploadStatus(3));
        $this->assertEquals('uploading', $client->mapUploadStatus(0));

        $this->assertEquals('published', $client->mapPublishStatus(2));
        $this->assertEquals('published', $client->mapPublishStatus(1));
        $this->assertEquals('failed', $client->mapPublishStatus(3));
        $this->assertEquals('publishing', $client->mapPublishStatus(0));
    }
}

class AccessTokenWeChatAppVirtualPaymentClient extends WeChatAppVirtualPaymentClient
{
    public $tokenFetchUrl;
    public $postUrl;
    public $postBody;
    public $tokenFetchTimes = 0;

    protected function get($url)
    {
        ++$this->tokenFetchTimes;
        $this->tokenFetchUrl = $url;

        return '{"access_token":"ACCESS_TOKEN","expires_in":7200}';
    }

    protected function postJson($url, $bodyString)
    {
        $this->postUrl = $url;
        $this->postBody = $bodyString;

        return '{"errcode":0,"errmsg":"ok"}';
    }
}

class TestableWeChatAppVirtualPaymentClient extends WeChatAppVirtualPaymentClient
{
    public $lastUri;
    public $lastBody;
    public $lastPaySig;

    protected function getAccessToken()
    {
        return 'ACCESS_TOKEN';
    }

    protected function requestJson($uri, array $body, $withPaySig = true, $emptyResponseAsSuccess = false)
    {
        $this->lastUri = $uri;
        $this->lastBody = $this->encodeBody($body);
        $this->lastPaySig = $withPaySig ? $this->calcPaySig($uri, $this->lastBody) : '';

        return ['errcode' => 0, 'errmsg' => 'ok'];
    }
}

class FailedRequestWeChatAppVirtualPaymentClient extends AccessTokenWeChatAppVirtualPaymentClient
{
    protected function postJson($url, $bodyString)
    {
        throw new \RuntimeException('network timeout');
    }
}

class FakeWechatAppVirtualPaymentClientBiz extends \ArrayObject
{
    private $cacheService;

    public function __construct($cacheService, $logger = null)
    {
        parent::__construct(null === $logger ? [] : ['wechat_app.virtual_payment.logger' => $logger]);
        $this->cacheService = $cacheService;
    }

    public function service($alias)
    {
        if ('System:CacheService' === $alias) {
            return $this->cacheService;
        }

        throw new \RuntimeException('Unknown service '.$alias);
    }
}

class FakeWechatAppVirtualPaymentLogger
{
    public $infoLogs = [];
    public $errorLogs = [];

    public function info($message, array $context = [])
    {
        $this->infoLogs[] = [$message, $context];
    }

    public function error($message, array $context = [])
    {
        $this->errorLogs[] = [$message, $context];
    }
}

class FakeWechatAppVirtualPaymentCacheService
{
    public $getName;
    public $setName;

    public function get($name)
    {
        $this->getName = $name;

        return null;
    }

    public function set($name, $data, $expiredTime)
    {
        $this->setName = $name;
    }
}
