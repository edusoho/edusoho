<?php

namespace Tests\Unit\AppBundle\Common;

use AppBundle\Common\RemoteImage;
use AppBundle\Common\SafeHttpClient;

class SafeHttpClientTest extends \PHPUnit_Framework_TestCase
{
    const URL = 'https://93.184.216.34/a/asset';

    public function testRedirectCheckedBeforeSecondConnection()
    {
        $client = new FixtureHttpClient([
            ['code' => 302, 'content' => '', 'location' => 'http://127.0.0.1/'],
        ]);
        try {
            $client->get(self::URL, true);
            $this->fail('Unexpected redirect');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame([self::URL], $client->urls);
        }
    }

    public function testRelativeRedirect()
    {
        $client = new FixtureHttpClient([
            ['code' => 302, 'content' => '', 'location' => '../cdn'],
            ['code' => 200, 'content' => 'asset'],
        ]);
        $this->assertSame('asset', $client->get(self::URL, true));
        $this->assertSame([self::URL, 'https://93.184.216.34/cdn'], $client->urls);
    }

    /**
     * @dataProvider failures
     */
    public function testLimits($response, $follow, $timeout, $requests)
    {
        $client = new FixtureHttpClient(array_fill(0, 5, $response));
        try {
            $client->get(self::URL, $follow, '', $timeout);
            $this->fail('Unexpected response');
        } catch (\RuntimeException $e) {
            $this->assertCount($requests, $client->urls);
        }
    }

    public function failures()
    {
        $redirect = ['code' => 302, 'location' => '/images', 'content' => ''];

        return [
            [$redirect, false, 10, 1], [$redirect, true, 10, 4],
            [['code' => 503, 'content' => 'unavailable'], true, 10, 1],
            [['code' => 200, 'content' => ''], true, 10, 1],
            [['code' => 200, 'content' => 'ok'], true, 0, 0],
        ];
    }

    /**
     * @expectedException \RuntimeException
     */
    public function testResponseSizeLimit()
    {
        $client = new FixtureHttpClient([['code' => 200, 'content' => str_repeat('x', SafeHttpClient::MAX_BYTES + 1)]]);
        $client->get(self::URL);
    }

    public function testAnimatedGifPreservesFramesTimingAndLoopWithoutCopyingMetadata()
    {
        $fixture = file_get_contents(__DIR__.'/../../../../app/Resources/static-src/app/img/Jcrop.gif');
        $gif = str_replace("\x21\xff", "\x21\xfe\x07example\x00\x21\xff", $fixture);
        $loader = new RemoteImage(new FixtureHttpClient([['code' => 200, 'content' => $gif.'trailing data']]));
        $path = $loader->download(self::URL);
        try {
            $output = file_get_contents($path);
            $this->assertSame('gif', pathinfo($path, PATHINFO_EXTENSION));
            $this->assertSame(8, substr_count($output, "\x21\xf9\x04"));
            $this->assertSame(7, substr_count($output, "\x21\xf9\x04\x09\x0a\x00\x00\x00"));
            $this->assertSame(1, substr_count($output, "\x21\xf9\x04\x05\x0a\x00\x00\x00"));
            $this->assertContains("NETSCAPE2.0\x03\x01\x00\x00\x00", $output);
            $this->assertNotContains('example', $output);
            $this->assertNotContains('trailing data', $output);
            $image = imagecreatefromgif($path);
            $this->assertSame(8, imagesx($image));
            $this->assertSame(8, imagesy($image));
            imagedestroy($image);
        } finally {
            unlink($path);
        }
    }

    public function testIncompleteAnimationDoesNotSilentlyBecomeAStillImage()
    {
        $fixture = file_get_contents(__DIR__.'/../../../../app/Resources/static-src/app/img/Jcrop.gif');
        $loader = new RemoteImage(new FixtureHttpClient([['code' => 200, 'content' => substr($fixture, 0, -5)]]));
        $this->expectException(\AppBundle\Common\GifReencodeException::class);
        $path = $loader->download(self::URL);
        unlink($path);
    }

    public function testImageIsReencodedAndPreservesTransparency()
    {
        $source = imagecreatetruecolor(2, 1);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        imagesetpixel($source, 1, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
        ob_start();
        imagepng($source);
        $bytes = ob_get_clean();
        imagedestroy($source);

        $loader = new RemoteImage(new FixtureHttpClient([['code' => 200, 'content' => $bytes.'trailing metadata']]));
        $path = $loader->download(self::URL);
        try {
            $this->assertSame('png', pathinfo($path, PATHINFO_EXTENSION));
            $this->assertSame(false, strpos(file_get_contents($path), 'trailing metadata'));
            $image = imagecreatefrompng($path);
            $this->assertSame(127, imagecolorat($image, 1, 0) >> 24);
            imagedestroy($image);
        } finally {
            unlink($path);
        }
    }

    /**
     * @expectedException \RuntimeException
     */
    public function testImageRequiresDecodedPixels()
    {
        $loader = new RemoteImage(new FixtureHttpClient([['code' => 200, 'content' => '<html>no image</html>']]));
        $loader->download(self::URL.'.jpg');
    }

    /**
     * @expectedException \RuntimeException
     */
    public function testImagePixelLimitBeforeDecoding()
    {
        $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 4001, 4000)."\x08\x06\x00\x00\x00";
        $loader = new RemoteImage(new FixtureHttpClient([['code' => 200, 'content' => $header]]));
        $loader->download(self::URL);
    }
}

class FixtureHttpClient extends SafeHttpClient
{
    public $urls = [];
    private $responses;

    public function __construct(array $responses)
    {
        $this->responses = $responses;
    }

    protected function send(array $options, $budget)
    {
        $this->urls[] = $options[CURLOPT_URL];

        return array_shift($this->responses);
    }
}
