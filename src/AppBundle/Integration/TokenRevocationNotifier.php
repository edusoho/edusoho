<?php

namespace AppBundle\Integration;

use Topxia\Service\Common\ServiceKernel;

class TokenRevocationNotifier
{
    public static function signaturePayload($timestamp, $tokenHash)
    {
        return "TOKEN_REVOKED\n".$timestamp."\n".$tokenHash;
    }

    public function notify($plainToken)
    {
        if (!is_string($plainToken) || '' === $plainToken) {
            return;
        }
        try {
            $kernel = ServiceKernel::instance();
            if (!$kernel->getParameter('lms_integration_enabled')) {
                return;
            }
            $secret = $kernel->getParameter('secret');
            $site = $kernel->createService('System:SettingService')->get('site', []);
            $siteUrl = isset($site['url']) ? rtrim(trim($site['url']), '/') : '';
            $parts = parse_url($siteUrl);
            if ('' === $secret || empty($parts['host']) || !isset($parts['scheme']) || !in_array($parts['scheme'], ['http', 'https'], true)) {
                return;
            }
            $tokenHash = hash('sha256', $plainToken);
            $timestamp = (string) round(microtime(true) * 1000);
            $signature = hash_hmac('sha256', self::signaturePayload($timestamp, $tokenHash), $secret);
            $curl = curl_init($siteUrl.'/api/v1/public/integration/edusoho/token-revoked');
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode(['tokenHash' => $tokenHash]));
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_CONNECTTIMEOUT_MS, 1000);
            curl_setopt($curl, CURLOPT_TIMEOUT_MS, 3000);
            curl_setopt($curl, CURLOPT_NOSIGNAL, true);
            curl_setopt($curl, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'X-Integration-Timestamp: '.$timestamp,
                'X-Integration-Signature: '.$signature,
            ]);
            curl_exec($curl);
            curl_close($curl);
        } catch (\Throwable $exception) {
            // Deletion must not wait on or roll back for a failed notification.
        }
    }
}
