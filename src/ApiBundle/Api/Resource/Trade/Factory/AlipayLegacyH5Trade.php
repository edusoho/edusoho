<?php

namespace ApiBundle\Api\Resource\Trade\Factory;

use Biz\OrderFacade\AlipayBrowserPayment;
use Codeages\Biz\Pay\Payment\AlipayGateway;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class AlipayLegacyH5Trade extends BaseTrade
{
    protected $payment = 'alipay';

    protected $platformType = 'Wap';

    public function getCustomFields($params)
    {
        if (!empty($params['browser_handoff'])) {
            return [
                'attach' => [],
                AlipayGateway::HANDOFF_ISSUANCE => AlipayGateway::HANDOFF_UNISSUED,
                'return_url' => $this->generateUrl(AlipayBrowserPayment::RESULT_ROUTE, [], UrlGeneratorInterface::ABSOLUTE_URL),
            ];
        }

        return [
            'return_url' => $this->generateUrl('cashier_pay_return_for_h5', ['payment' => 'alipay'], UrlGeneratorInterface::ABSOLUTE_URL),
        ];
    }

    public function getCustomResponse($trade)
    {
        if (AlipayBrowserPayment::usesResultPage($trade)) {
            return [];
        }
        $token = $this->biz->service('User:TokenService')->makeToken(AlipayBrowserPayment::LEGACY_TOKEN_TYPE, [
            'secure' => true,
            'duration' => AlipayBrowserPayment::TOKEN_TTL,
            'userId' => $trade['user_id'],
            'data' => ['tradeSn' => $trade['trade_sn']],
        ]);

        return ['payUrl' => $this->generateUrl('cashier_redirect_for_h5', ['token' => $token['token']])];
    }
}
