<?php

namespace AppBundle\Common;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;

/**
 * Bounded, unauthenticated GET. Each redirect gets a new DNS check and handle.
 */
class SafeHttpClient
{
    const MAX_BYTES = 10485760;
    const MAX_REDIRECTS = 3;

    public function get($url, $followRedirects = false, $userAgent = '', $timeout = 10)
    {
        $deadline = microtime(true) + min(10, $timeout);
        $budget = self::MAX_BYTES;
        for ($hop = 0;; ++$hop) {
            $options = SafeUrl::curlOptions($url);
            $remaining = (int) (($deadline - microtime(true)) * 1000);
            if ($remaining <= 0 || $budget <= 0) {
                throw new \RuntimeException('Download limit exceeded');
            }

            $response = $this->send($options + [
                CURLOPT_CONNECTTIMEOUT_MS => min($remaining, 3000),
                CURLOPT_TIMEOUT_MS => $remaining,
                CURLOPT_USERAGENT => $userAgent,
                CURLOPT_ENCODING => '',
            ], $budget);
            $budget -= strlen($response['content']);
            if ($budget < 0) {
                throw new \RuntimeException('Response too large');
            }

            if (200 === $response['code'] && '' !== $response['content']) {
                return $response['content'];
            }

            if (!$followRedirects || !$this->canFollowRedirect($response, $hop)) {
                throw new \RuntimeException('Unexpected HTTP response');
            }

            $url = (string) UriResolver::resolve(new Uri($url), new Uri($response['location']));
        }
    }

    private function canFollowRedirect(array $response, $hop)
    {
        if ($hop >= self::MAX_REDIRECTS || empty($response['location'])) {
            return false;
        }

        return in_array($response['code'], [301, 302, 303, 307, 308], true);
    }

    protected function send(array $options, $budget)
    {
        $content = '';
        $options[CURLOPT_WRITEFUNCTION] = static function ($handle, $chunk) use (&$content, $budget) {
            if (strlen($content) + strlen($chunk) > $budget) {
                return 0;
            }
            $content .= $chunk;

            return strlen($chunk);
        };

        $handle = curl_init();
        try {
            if (!curl_setopt_array($handle, $options) || false === curl_exec($handle)) {
                throw new \RuntimeException('Download failed');
            }

            return [
                'code' => curl_getinfo($handle, CURLINFO_HTTP_CODE),
                'location' => curl_getinfo($handle, CURLINFO_REDIRECT_URL),
                'content' => $content,
            ];
        } finally {
            curl_close($handle);
        }
    }
}
