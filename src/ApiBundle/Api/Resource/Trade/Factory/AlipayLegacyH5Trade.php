<?php

namespace ApiBundle\Api\Resource\Trade\Factory;

use Biz\OrderFacade\AlipayBrowserPayment;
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
                'return_url' => $this->generateUrl(AlipayBrowserPayment::RESULT_ROUTE, [], UrlGeneratorInterface::ABSOLUTE_URL),
            ];
        }

        return [
            'return_url' => $this->generateUrl('cashier_pay_return_for_h5', ['payment' => 'alipay'], UrlGeneratorInterface::ABSOLUTE_URL),
        ];
    }

    public function getCustomResponse($trade)
    {
        return array(
            'payUrl' => $this->generateUrl('cashier_redirect_for_h5', array('tradeSn' => $trade['trade_sn'])),
        );
    }
}
