<?php

namespace Omnipay\Alipay\Requests;

use Omnipay\Alipay\Common\Signer;
use Omnipay\Common\Exception\InvalidRequestException;

class LegacyCloseRequest
{
    protected $url = 'https://mapi.alipay.com/gateway.do';

    public function __construct(array $options = null)
    {
        $this->options = $options;
    }

    public function setParams(array $params)
    {
        $this->params = $params;

        return $this;
    }

    public function send()
    {
        $result = $this->parseResponse($this->postRequest($this->url, $this->convertParams($this->params)));
        if ($result->isSuccessful()) {
            return $result;
        }

        // A previous close can have succeeded even if its response or the local write failed.
        $query = [
            'service' => 'single_trade_query', 'partner' => $this->options['key'],
            '_input_charset' => 'utf-8', 'out_trade_no' => $this->params['out_trade_no'],
        ];
        $query = $this->signParams($query);

        return $this->confirmsClosed($this->postRequest($this->url, $query), $query['out_trade_no']) ? new AlipayResponse(true) : $result;
    }

    private function parseResponse($result)
    {
        $xpath = $this->alipayResponse($result);
        if (!$xpath) {
            return new AlipayResponse(false, 'INVALID_RESPONSE');
        }
        if ('T' !== trim($xpath->evaluate('string(/alipay/is_success)'))) {
            return new AlipayResponse(false, trim($xpath->evaluate('string(/alipay/error)')) ?: 'CLOSE_NOT_CONFIRMED');
        }
        return new AlipayResponse(true);
    }

    private function confirmsClosed($response, $tradeSn)
    {
        $xpath = $this->alipayResponse($response);

        return $xpath && 'T' === trim($xpath->evaluate('string(/alipay/is_success)'))
            && $tradeSn === trim($xpath->evaluate('string(/alipay/response/trade/out_trade_no)'))
            && 'TRADE_CLOSED' === trim($xpath->evaluate('string(/alipay/response/trade/trade_status)'));
    }

    private function alipayResponse($result)
    {
        if (!is_string($result) || '' === trim($result)) {
            return null;
        }
        $doc = new \DOMDocument('1.0', 'UTF-8');
        if (!$doc->loadXML($result, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $doc->doctype || 'alipay' !== $doc->documentElement->nodeName) {
            return null;
        }

        return new \DOMXPath($doc);
    }

    private function postRequest($url, $params)
    {
        $curl = curl_init();

        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_USERAGENT, 'Topxia Payment Client 1.0');
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($curl, CURLOPT_TIMEOUT, 5);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_HEADER, 0);

        if (!empty($params)) {
            $url = $url.(strpos($url, '?') ? '&' : '?').http_build_query($params);
        }

        curl_setopt($curl, CURLOPT_URL, $url);

        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        return 200 === $httpCode ? $response : false;
    }

    private function signParams($params)
    {
        $signer = new Signer($params);
        $signType = strtoupper($this->options['sign_type'] ?? 'MD5');
        if ('RSA' === $signType && !empty($this->options['private_key'])) {
            $params['sign'] = $signer->signWithRSA($this->options['private_key']);
        } elseif ('MD5' === $signType && !empty($this->options['secret'])) {
            $params['sign'] = $signer->signWithMD5($this->options['secret']);
        } else {
            throw new InvalidRequestException('Alipay closing credentials are incomplete.');
        }
        $params['sign_type'] = $signType;

        return $params;
    }

    private function convertParams($params)
    {
        $converted = [];

        $converted['_input_charset'] = 'utf-8';
        $converted['partner'] = $this->options['key'];
        $converted['trade_role'] = 'B';
        $converted['out_order_no'] = $params['out_trade_no'];
        $converted['service'] = 'close_trade';

        return $this->signParams($converted);
    }
}

class AlipayResponse
{
    protected $success;
    protected $failData;

    public function __construct($success, $failData = '')
    {
        $this->success = $success;
        $this->failData = $failData;
    }

    public function isSuccessful()
    {
        return $this->success;
    }

    public function getFailData()
    {
        return $this->failData;
    }
}
