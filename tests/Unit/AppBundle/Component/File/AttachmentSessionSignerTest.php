<?php

namespace Tests\Unit\AppBundle\Component\File;

use AppBundle\Component\File\AttachmentSessionSigner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class AttachmentSessionSignerTest extends TestCase
{
    public function testSessionAndPurposeStayBoundAcrossRepeatedRanges()
    {
        $session = new Session(new MockArraySessionStorage());
        $context = ['fileId' => 12, 'useId' => 34, 'admin' => false];
        $token = AttachmentSessionSigner::sign($session, 'video', 6, $context);
        AttachmentSessionSigner::sign($session, 'download', 6, ['id' => 7]);
        $this->assertSame($context, AttachmentSessionSigner::verify($session, 'video', '6', $token));
        $this->assertNull(AttachmentSessionSigner::verify($session, 'download', 6, $token));
        $this->assertNull(AttachmentSessionSigner::verify($session, 'video', 7, $token));
        $this->assertNull(AttachmentSessionSigner::verify($session, 'video', 6, $token.'x'));
        $this->assertNull(AttachmentSessionSigner::verify($session, 'video', 6, null));
        $this->assertSame($context, AttachmentSessionSigner::verify($session, 'video', 6, $token));
        $session->clear();
        $this->assertNull(AttachmentSessionSigner::verify($session, 'video', 6, $token));
        AttachmentSessionSigner::sign($session, 'video', 6, $context);
        $this->assertNull(AttachmentSessionSigner::verify($session, 'video', 6, $token));
    }
}
