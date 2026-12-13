<?php

namespace Tests\Unit\AppBundle\Integration;

use AppBundle\Integration\TokenRevocationNotifier;
use PHPUnit\Framework\TestCase;

class TokenRevocationNotifierTest extends TestCase
{
    public function testSignaturePayloadIsThreeLinesWithoutATrailingNewline()
    {
        $hash = hash('sha256', 'source-token');
        $payload = TokenRevocationNotifier::signaturePayload('1700000000000', $hash);

        $this->assertSame("TOKEN_REVOKED\n1700000000000\n".$hash, $payload);
        $this->assertNotSame("\n", substr($payload, -1));
        $this->assertSame(
            hash_hmac('sha256', $payload, 'test-secret'),
            hash_hmac('sha256', "TOKEN_REVOKED\n1700000000000\n".$hash, 'test-secret')
        );
    }
}
