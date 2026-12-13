<?php

namespace Biz\OrderFacade;

class AlipayBrowserPayment
{
    const TOKEN_TYPE = 'alipay_browser_payment';
    const TOKEN_TTL = 600;
    const RESULT_ROUTE = 'cashier_alipay_browser_result';

    public static function usesResultPage($trade)
    {
        $path = parse_url($trade['platform_created_params']['return_url'] ?? '', PHP_URL_PATH);

        return is_string($path) && '/pay/center/alipay/result' === substr($path, -strlen('/pay/center/alipay/result'));
    }

    public static function isGatewayUrl($url)
    {
        if (!is_string($url)) {
            return false;
        }

        $parts = parse_url($url);

        return 'https' === ($parts['scheme'] ?? '')
            && in_array($parts['host'] ?? '', ['mapi.alipay.com', 'mclient.alipay.com', 'openapi.alipay.com'], true)
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['port']);
    }
}
