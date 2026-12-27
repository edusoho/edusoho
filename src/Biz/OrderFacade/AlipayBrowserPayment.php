<?php

namespace Biz\OrderFacade;

use Codeages\Biz\Pay\Payment\AlipayGateway;

class AlipayBrowserPayment
{
    const TOKEN_TYPE = 'alipay_browser_payment';
    const LEGACY_TOKEN_TYPE = 'alipay_h5_payment_redirect';
    const TOKEN_TTL = 600;
    const RESULT_ROUTE = 'cashier_alipay_browser_result';

    public static function usesResultPage($trade)
    {
        return AlipayGateway::isBrowserHandoffTrade($trade);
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
