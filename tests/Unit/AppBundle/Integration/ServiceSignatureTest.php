<?php

namespace Tests\Unit\AppBundle\Integration;

use AppBundle\Integration\ServiceSignature;
use PHPUnit\Framework\TestCase;

class ServiceSignatureTest extends TestCase
{
    public function testSessionPayloadIsTimestampAndSessionId()
    {
        $this->assertSame("1700000000000\nsession/123", ServiceSignature::sessionPayload('1700000000000', 'session/123'));
    }

    public function testTokenAssertionPayloadHashesTheSourceToken()
    {
        $sourceToken = 'source-token';
        $payload = ServiceSignature::tokenAssertionPayload('1700000000000', $sourceToken);

        $this->assertSame("TOKEN_ASSERTION\n1700000000000\n".hash('sha256', $sourceToken), $payload);
    }

    public function testAcceptsAFreshMatchingSignature()
    {
        $timestamp = (string) round(microtime(true) * 1000);
        $payload = ServiceSignature::sessionPayload($timestamp, 'session/123');
        $signature = hash_hmac('sha256', $payload, 'test-secret');

        $this->assertTrue(ServiceSignature::isValid('test-secret', $timestamp, $signature, $payload));
    }

    public function testRejectsAnEmptyTimestampOrExpiredWindow()
    {
        $payload = ServiceSignature::sessionPayload('1', 'session/123');
        $signature = hash_hmac('sha256', $payload, 'test-secret');

        $this->assertFalse(ServiceSignature::isValid('test-secret', '', $signature, $payload));
        $this->assertFalse(ServiceSignature::isValid('test-secret', '1', $signature, $payload));
    }

    public function testRejectsAMismatchedSignatureInsideTheWindow()
    {
        $timestamp = (string) round(microtime(true) * 1000);
        $payload = ServiceSignature::tokenAssertionPayload($timestamp, 'source-token');

        $this->assertFalse(ServiceSignature::isValid('test-secret', $timestamp, 'not-the-signature', $payload));
    }
}
