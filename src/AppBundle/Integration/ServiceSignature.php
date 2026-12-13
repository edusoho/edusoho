<?php

namespace AppBundle\Integration;

class ServiceSignature
{
    const MAX_AGE_MS = 60000;

    public static function sessionPayload($timestamp, $sessionId)
    {
        return $timestamp."\n".$sessionId;
    }

    public static function tokenAssertionPayload($timestamp, $sourceToken)
    {
        return "TOKEN_ASSERTION\n".$timestamp."\n".hash('sha256', $sourceToken);
    }

    public static function isValid($secret, $timestamp, $signature, $payload)
    {
        if (empty($timestamp) || abs(round(microtime(true) * 1000) - (int) $timestamp) > self::MAX_AGE_MS) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', (string) $payload, $secret), (string) $signature);
    }
}
