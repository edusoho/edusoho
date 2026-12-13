<?php

namespace Codeages\Biz\Pay\Payment;

use Codeages\Biz\Pay\Exception\PayGatewayException;

class WeChatAppVirtualPaymentClient
{
    const API_BASE_URL = 'https://api.weixin.qq.com';
    const URI_START_UPLOAD_GOODS = '/xpay/start_upload_goods';
    const URI_QUERY_UPLOAD_GOODS = '/xpay/query_upload_goods';
    const URI_START_PUBLISH_GOODS = '/xpay/start_publish_goods';
    const URI_QUERY_PUBLISH_GOODS = '/xpay/query_publish_goods';
    const URI_QUERY_ORDER = '/xpay/query_order';
    const URI_NOTIFY_PROVIDE_GOODS = '/xpay/notify_provide_goods';
    const URI_ACCESS_TOKEN = '/cgi-bin/token';
    const DEFAULT_ENV = 0;
    const ENV_SANDBOX = 1;
    const WECHAT_ITEM_STATUS_EXISTING = 1;
    const WECHAT_ITEM_STATUS_SUCCESS = 2;
    const WECHAT_ITEM_STATUS_FAILED = 3;
    const LOCAL_STATUS_UPLOADING = 'uploading';
    const LOCAL_STATUS_UPLOADED = 'uploaded';
    const LOCAL_STATUS_PUBLISHING = 'publishing';
    const LOCAL_STATUS_PUBLISHED = 'published';
    const LOCAL_STATUS_FAILED = 'failed';
    const ACCESS_TOKEN_CACHE_KEY = 'wechat_app.access_token';
    const ACCESS_TOKEN_GRANT_TYPE = 'client_credential';
    const DEFAULT_ACCESS_TOKEN_EXPIRES_IN = 7200;
    const ACCESS_TOKEN_EXPIRES_BUFFER = 300;
    const MIN_ACCESS_TOKEN_CACHE_TTL = 60;
    const CURL_CONNECT_TIMEOUT = 10;
    const CURL_TIMEOUT = 20;
    const HTTP_ERROR_STATUS_CODE = 400;
    const HTTP_HEADER_JSON = 'Content-Type: application/json';
    const VIRTUAL_PAYMENT_LOGGER = 'wechat_app.virtual_payment.logger';
    const LOG_MAX_DEPTH = 5;
    const LOG_MAX_ITEMS = 100;
    const LOG_MAX_STRING_LENGTH = 1000;

    protected $biz;

    protected $config;

    public function __construct($biz = null, array $config = [])
    {
        $this->biz = $biz;
        $this->config = array_merge([
            'appid' => '',
            'secret' => '',
            'offerId' => '',
            'env' => self::DEFAULT_ENV,
            'appKey' => '',
            'formalAppKey' => '',
            'sandboxAppKey' => '',
        ], $config);
    }

    public function startUploadGoods($env, array $uploadItem)
    {
        return $this->requestJson(self::URI_START_UPLOAD_GOODS, [
            'env' => (int) $env,
            'upload_item' => [$uploadItem],
        ]);
    }

    public function queryUploadGoods($env)
    {
        return $this->requestJson(self::URI_QUERY_UPLOAD_GOODS, [
            'env' => (int) $env,
        ]);
    }

    public function startPublishGoods($env, $productId)
    {
        return $this->requestJson(self::URI_START_PUBLISH_GOODS, [
            'env' => (int) $env,
            'publish_item' => [['id' => $productId]],
        ]);
    }

    public function queryPublishGoods($env)
    {
        return $this->requestJson(self::URI_QUERY_PUBLISH_GOODS, [
            'env' => (int) $env,
        ]);
    }

    public function queryOrder($env, $openId, $orderId)
    {
        return $this->requestJson(self::URI_QUERY_ORDER, [
            'env' => (int) $env,
            'openid' => $openId,
            'order_id' => $orderId,
        ]);
    }

    public function notifyProvideGoods($env, $orderId, $wxOrderId = '')
    {
        $body = [
            'env' => (int) $env,
        ];
        if (!empty($wxOrderId)) {
            $body['wx_order_id'] = $wxOrderId;
        } else {
            $body['order_id'] = $orderId;
        }

        return $this->requestJson(self::URI_NOTIFY_PROVIDE_GOODS, $body, false, true);
    }

    public function calcPaySig($uri, $postBody, $appKey = null)
    {
        $appKey = null === $appKey ? $this->getAppKey() : $appKey;
        if (empty($appKey)) {
            throw new PayGatewayException('微信小程序虚拟支付 AppKey 未配置');
        }

        return hash_hmac('sha256', $uri.'&'.$postBody, $appKey);
    }

    public function calcSignature($postBody, $sessionKey)
    {
        if (empty($sessionKey)) {
            throw new PayGatewayException('微信小程序 session_key 未配置');
        }

        return hash_hmac('sha256', $postBody, $sessionKey);
    }

    public function mapUploadStatus($status)
    {
        return $this->mapWechatItemStatus($status, self::LOCAL_STATUS_UPLOADING, self::LOCAL_STATUS_UPLOADED);
    }

    public function mapPublishStatus($status)
    {
        return $this->mapWechatItemStatus($status, self::LOCAL_STATUS_PUBLISHING, self::LOCAL_STATUS_PUBLISHED);
    }

    protected function mapWechatItemStatus($status, $processingStatus, $successStatus)
    {
        $status = (int) $status;
        if (in_array($status, [self::WECHAT_ITEM_STATUS_EXISTING, self::WECHAT_ITEM_STATUS_SUCCESS], true)) {
            return $successStatus;
        }
        if (self::WECHAT_ITEM_STATUS_FAILED === $status) {
            return self::LOCAL_STATUS_FAILED;
        }

        return $processingStatus;
    }

    protected function requestJson($uri, array $body, $withPaySig = true, $emptyResponseAsSuccess = false)
    {
        $bodyString = $this->encodeBody($body);
        try {
            $query = [
                'access_token' => $this->getAccessToken(),
            ];
            if ($withPaySig) {
                $query['pay_sig'] = $this->calcPaySig($uri, $bodyString);
            }
            $url = self::API_BASE_URL.$uri.'?'.http_build_query($query);

            $response = $this->postJson($url, $bodyString);
            if ($emptyResponseAsSuccess && '' === trim((string) $response)) {
                $decoded = ['errcode' => 0, 'errmsg' => 'ok'];
                $this->logDebug($uri, $decoded, $bodyString);

                return $decoded;
            }
            $decoded = json_decode($response, true);
            if (!is_array($decoded)) {
                throw new PayGatewayException('微信小程序虚拟支付接口返回 JSON 解析失败');
            }

            if (!empty($decoded['errcode'])) {
                $this->logError($uri, $decoded, $bodyString);
            } else {
                $this->logDebug($uri, $decoded, $bodyString);
            }

            return $decoded;
        } catch (\Exception $e) {
            $this->logException($uri, $e, $bodyString);

            throw $e;
        }
    }

    protected function encodeBody(array $body)
    {
        $bodyString = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (false === $bodyString) {
            throw new PayGatewayException('微信小程序虚拟支付请求 JSON 编码失败');
        }

        return $bodyString;
    }

    protected function getAccessToken()
    {
        $cacheKey = $this->getAccessTokenCacheKey();
        $cached = $this->getCache($cacheKey);
        if (is_array($cached) && !empty($cached['access_token']) && (empty($cached['expiredTime']) || $cached['expiredTime'] > time())) {
            return $cached['access_token'];
        }

        $token = $this->fetchAccessTokenFromWeChat();
        if (empty($token['access_token'])) {
            $message = empty($token['errmsg']) ? '微信 access_token 获取失败' : $token['errmsg'];
            throw new PayGatewayException($message);
        }

        $expiresIn = empty($token['expires_in']) ? self::DEFAULT_ACCESS_TOKEN_EXPIRES_IN : (int) $token['expires_in'];
        $cached = [
            'access_token' => $token['access_token'],
            'expiredTime' => time() + max(self::MIN_ACCESS_TOKEN_CACHE_TTL, $expiresIn - self::ACCESS_TOKEN_EXPIRES_BUFFER),
        ];
        $this->setCache($cacheKey, $cached, $cached['expiredTime']);

        return $cached['access_token'];
    }

    protected function fetchAccessTokenFromWeChat()
    {
        if (empty($this->config['appid']) || empty($this->config['secret'])) {
            throw new PayGatewayException('微信小程序 appid 或 secret 未配置');
        }

        $url = self::API_BASE_URL.self::URI_ACCESS_TOKEN.'?'.http_build_query([
            'grant_type' => self::ACCESS_TOKEN_GRANT_TYPE,
            'appid' => $this->config['appid'],
            'secret' => $this->config['secret'],
        ]);

        $response = $this->get($url);
        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            throw new PayGatewayException('微信 access_token 返回 JSON 解析失败');
        }

        return $decoded;
    }

    protected function postJson($url, $bodyString)
    {
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $bodyString);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, self::CURL_CONNECT_TIMEOUT);
        curl_setopt($curl, CURLOPT_TIMEOUT, self::CURL_TIMEOUT);
        curl_setopt($curl, CURLOPT_HTTPHEADER, [self::HTTP_HEADER_JSON]);

        return $this->executeCurl($curl);
    }

    protected function get($url)
    {
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, self::CURL_CONNECT_TIMEOUT);
        curl_setopt($curl, CURLOPT_TIMEOUT, self::CURL_TIMEOUT);

        return $this->executeCurl($curl);
    }

    protected function executeCurl($curl)
    {
        $response = curl_exec($curl);
        if (false === $response) {
            $error = curl_error($curl);
            curl_close($curl);
            throw new PayGatewayException('微信小程序虚拟支付接口请求失败：'.$error);
        }

        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($httpCode >= self::HTTP_ERROR_STATUS_CODE) {
            throw new PayGatewayException('微信小程序虚拟支付接口 HTTP 状态异常：'.$httpCode);
        }

        return $response;
    }

    protected function getAppKey()
    {
        if (!empty($this->config['appKey'])) {
            return $this->config['appKey'];
        }

        return self::ENV_SANDBOX === (int) $this->config['env'] ? $this->config['sandboxAppKey'] : $this->config['formalAppKey'];
    }

    protected function getAccessTokenCacheKey()
    {
        return self::ACCESS_TOKEN_CACHE_KEY;
    }

    protected function getCache($name)
    {
        if (empty($this->biz)) {
            return null;
        }

        try {
            return $this->biz->service('System:CacheService')->get($name);
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function setCache($name, $data, $expiredTime)
    {
        if (empty($this->biz)) {
            return;
        }

        try {
            $this->biz->service('System:CacheService')->set($name, $data, $expiredTime);
        } catch (\Exception $e) {
        }
    }

    protected function logError($uri, array $response, $requestBody)
    {
        $this->writeVirtualPaymentLog('error', 'wechat_virtual_payment.api.failed', [
            'uri' => $uri,
            'response' => $this->sanitizeLogData($response),
            'request' => $this->sanitizeRequestBody($requestBody),
        ]);
    }

    protected function logDebug($uri, array $response, $requestBody)
    {
        $this->writeVirtualPaymentLog('info', 'wechat_virtual_payment.api.succeeded', [
            'uri' => $uri,
            'response' => $this->sanitizeLogData($response),
            'request' => $this->sanitizeRequestBody($requestBody),
        ]);
    }

    protected function logException($uri, \Exception $e, $requestBody)
    {
        $this->writeVirtualPaymentLog('error', 'wechat_virtual_payment.api.exception', [
            'uri' => $uri,
            'exception' => get_class($e),
            'error' => substr($e->getMessage(), 0, self::LOG_MAX_STRING_LENGTH),
            'request' => $this->sanitizeRequestBody($requestBody),
        ]);
    }

    protected function writeVirtualPaymentLog($level, $message, array $context)
    {
        try {
            $logger = $this->getVirtualPaymentLogger();
            if (empty($logger)) {
                return;
            }
            $logger->{$level}($message, $context);
        } catch (\Exception $e) {
            // 日志不可用时不能影响虚拟支付接口调用。
        }
    }

    protected function getVirtualPaymentLogger()
    {
        if (empty($this->biz) || !isset($this->biz[self::VIRTUAL_PAYMENT_LOGGER])) {
            return null;
        }

        return $this->biz[self::VIRTUAL_PAYMENT_LOGGER];
    }

    protected function sanitizeRequestBody($requestBody)
    {
        $decoded = json_decode($requestBody, true);
        if (!is_array($decoded)) {
            return [
                'bodyLength' => strlen((string) $requestBody),
                'bodySha256' => hash('sha256', (string) $requestBody),
            ];
        }

        return $this->sanitizeLogData($decoded);
    }

    protected function sanitizeLogData($data, $depth = 0)
    {
        if ($depth >= self::LOG_MAX_DEPTH) {
            return '[TRUNCATED]';
        }
        if (!is_array($data)) {
            if (is_string($data) && strlen($data) > self::LOG_MAX_STRING_LENGTH) {
                return substr($data, 0, self::LOG_MAX_STRING_LENGTH).'...[TRUNCATED]';
            }

            return $data;
        }

        $sanitized = [];
        $count = 0;
        foreach ($data as $key => $value) {
            if (++$count > self::LOG_MAX_ITEMS) {
                $sanitized['_truncated'] = true;
                break;
            }
            if ($this->isSensitiveLogKey($key)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }
            $sanitized[$key] = $this->sanitizeLogData($value, $depth + 1);
        }

        return $sanitized;
    }

    protected function isSensitiveLogKey($key)
    {
        $key = strtolower(str_replace(['_', '-'], '', (string) $key));

        return in_array($key, [
            'openid',
            'sessionkey',
            'accesstoken',
            'paysig',
            'signature',
            'appkey',
            'appsecret',
            'secret',
            'authorization',
        ], true);
    }
}
