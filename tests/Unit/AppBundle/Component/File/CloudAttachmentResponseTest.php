<?php

namespace Tests\Unit\AppBundle\Component\File;

use AppBundle\Component\File\CloudAttachmentResponse;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class CloudAttachmentResponseTest extends TestCase
{
    const URL = 'https://play.qiqiuyun.net/sdk_api/download?resNo=demo';

    public function testVideoUsesRangeAndStreamsOnlyTheMedia()
    {
        $mock = new MockHandler([
            new Response(302, ['Location' => 'https://cdn.qiqiuyun.net/demo']),
            new Response(206, ['Content-Length' => '3', 'Content-Range' => 'bytes 1-3/8', 'Set-Cookie' => 'test'], 'abc'),
        ]);
        $request = Request::create('/stream');
        $request->headers->set('Range', 'bytes=1-3');
        $request->headers->set('Cookie', 'test');
        $response = $this->proxy($mock)->create($request, self::URL);

        $this->assertSame(206, $response->getStatusCode());
        $this->assertSame('bytes=1-3', $mock->getLastRequest()->getHeaderLine('Range'));
        $this->assertFalse($mock->getLastRequest()->hasHeader('Cookie'));
        $this->assertFalse($mock->getLastOptions()['allow_redirects']);
        $this->assertTrue($mock->getLastOptions()['stream']);
        $this->assertSame('bytes 1-3/8', $response->headers->get('Content-Range'));
        $this->assertSame('video/mp4', $response->headers->get('Content-Type'));
        $this->assertFalse($response->headers->has('Location'));
        $this->assertFalse($response->headers->has('Set-Cookie'));
        $this->expectOutputString('abc');
        $response->sendContent();
    }

    public function testDownloadForcesAttachmentAndKeepsFilename()
    {
        $mock = new MockHandler([new Response(200, [], 'file')]);
        $response = $this->proxy($mock)->create(Request::create('/download'), self::URL, '作业.pdf');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertContains(rawurlencode('作业.pdf'), $response->headers->get('Content-Disposition'));
        $this->expectOutputString('file');
        $response->sendContent();
    }

    public function testErrorAndUnrecognizedRedirectNeverReachTheBrowser()
    {
        foreach ([new Response(302, ['Location' => 'https://other.example.org/file']), new Response(403, [], 'error')] as $upstream) {
            $mock = new MockHandler([$upstream]);
            $response = $this->proxy($mock)->create(Request::create('/stream'), self::URL);
            $this->assertSame(502, $response->getStatusCode());
            $this->assertSame('', $response->getContent());
            $this->assertFalse($response->headers->has('Location'));
        }
    }

    public function testUnsupportedRangeAndUnknownOriginDoNotConnect()
    {
        $mock = new MockHandler([new Response(200)]);
        $request = Request::create('/stream');
        $this->assertSame(502, $this->proxy($mock)->create($request, 'https://other.example.org')->getStatusCode());
        $request->headers->set('Range', 'bytes=1-5,8-10');
        $this->assertSame(416, $this->proxy($mock)->create($request, self::URL)->getStatusCode());
        $this->assertCount(1, $mock);
    }

    private function proxy(MockHandler $mock)
    {
        return new CloudAttachmentResponse(new Client(['handler' => $mock]));
    }
}
