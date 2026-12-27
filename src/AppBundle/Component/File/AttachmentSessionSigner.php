<?php

namespace AppBundle\Component\File;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Bind an attachment URL to the current session without expiring mid-transfer.
 * The payload is visible. Callers must reauthorize the resource on every request.
 */
final class AttachmentSessionSigner
{
    const KEY = '_attachment_stream_key';

    public static function sign(SessionInterface $session, $purpose, $userId, array $data)
    {
        if (!$session->has(self::KEY)) {
            $session->set(self::KEY, bin2hex(random_bytes(32)));
        }
        $json = json_encode($data);
        if (false === $json) {
            throw new \InvalidArgumentException('Invalid attachment context');
        }
        $body = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');

        return $body.'.'.self::signature($session, $purpose, $userId, $body);
    }

    public static function verify(SessionInterface $session, $purpose, $userId, $token)
    {
        if (!is_string($token) || !$session->has(self::KEY)) {
            return null;
        }
        $parts = explode('.', $token, 2);
        if (2 !== count($parts) || !hash_equals(self::signature($session, $purpose, $userId, $parts[0]), $parts[1])) {
            return null;
        }
        $data = json_decode(base64_decode(strtr($parts[0], '-_', '+/'), true), true);

        return is_array($data) ? $data : null;
    }

    private static function signature(SessionInterface $session, $purpose, $userId, $body)
    {
        return hash_hmac('sha256', $purpose.':'.$userId.':'.$body, $session->get(self::KEY));
    }
}
