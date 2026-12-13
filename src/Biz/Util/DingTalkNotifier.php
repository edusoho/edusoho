<?php

namespace Biz\Util;

class DingTalkNotifier
{
    private $apiUrl = 'https://oapi.dingtalk.com/robot/send';

    public function send($accessToken, $title, $markdown)
    {
        // @see https://open.dingtalk.com/document/development/custom-robots-send-group-messages
        $url = $this->apiUrl . '?access_token=' . $accessToken;
        $body = [
            "msgtype" => "markdown",
            "markdown" => [
                "title" => $title,
                "text" => $markdown,
            ]
        ];

        $payload = json_encode($body, JSON_UNESCAPED_UNICODE);
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json; charset=utf-8']);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($curl);
        $errno = curl_errno($curl);
        $error = curl_error($curl);
        curl_close($curl);

        if (0 !== $errno || false === $response) {
            $message = 0 !== $errno
                ? sprintf('DingTalk request failed: [%d] %s', $errno, $error)
                : 'DingTalk request failed: empty response';
            throw new \RuntimeException($message);
        }

        $result = json_decode($response, true);
        if (!is_array($result)) {
            throw new \RuntimeException('DingTalk send failed: invalid JSON response');
        }
        if (!isset($result['errmsg']) || 'ok' !== $result['errmsg']) {
            $errcode = isset($result['errcode']) ? $result['errcode'] : '';
            $errmsg = isset($result['errmsg']) ? $result['errmsg'] : '';
            throw new \RuntimeException(sprintf('DingTalk send failed: [%s] %s', $errcode, $errmsg));
        }

        return $result;
    }
}