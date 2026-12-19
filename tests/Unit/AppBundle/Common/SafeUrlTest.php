<?php

namespace Tests\Unit\AppBundle\Common;

use AppBundle\Common\SafeUrl;

class SafeUrlTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @dataProvider invalidUrls
     * @expectedException \InvalidArgumentException
     */
    public function testRejectsInvalidDestinationBeforeLookup($url)
    {
        SafeUrl::parse($url);
    }

    public function invalidUrls()
    {
        return [
            [null], [[]], [''], ['//images.example.com/a'], ['ftp://images.example.com/'],
            ['http://name@images.example.com'], ['https://images.example.com:8080/'],
            ['http://localhost/'], ['http://2130706433/'], ['http://0177.0.0.1/'],
            ['http://0x7f000001/'], ['https://images.example.com\\path'],
        ];
    }

    /**
     * @dataProvider privateAddresses
     * @expectedException \InvalidArgumentException
     */
    public function testRejectsWholeDnsAnswerIfOneAddressIsNotPublic($ip)
    {
        StubSafeUrl::$addresses = ['93.184.216.34', $ip];
        StubSafeUrl::curlOptions('https://images.example.com/file');
    }

    public function privateAddresses()
    {
        return [
            ['127.0.0.1'], ['0.0.0.0'], ['169.254.1.1'], ['100.100.100.200'], ['10.1.2.3'],
            ['192.168.1.2'], ['172.16.1.2'], ['224.0.0.1'], ['::'], ['::1'], ['fe80::1'],
            ['fc00::1'], ['::ffff:93.184.216.34'], ['2001:db8::1'], ['invalid'],
        ];
    }

    /**
     * @expectedException \InvalidArgumentException
     */
    public function testCannotConnectWhenDnsFails()
    {
        StubSafeUrl::$addresses = [];
        StubSafeUrl::curlOptions('https://images.example.com/');
    }

    public function testPinsExactAnswerAndChecksAgainOnNextRequest()
    {
        StubSafeUrl::$addresses = ['93.184.216.34'];
        $url = 'https://images.example.com/asset?version=42';
        $options = StubSafeUrl::curlOptions($url);
        $this->assertSame(['images.example.com:443:93.184.216.34'], $options[CURLOPT_RESOLVE]);
        $this->assertSame($url, $options[CURLOPT_URL]);
        $this->assertFalse($options[CURLOPT_FOLLOWLOCATION]);
        $this->assertSame('', $options[CURLOPT_PROXY]);
        StubSafeUrl::$addresses = ['2606:4700:4700::1111'];
        $second = StubSafeUrl::curlOptions($url);
        $this->assertSame(['images.example.com:443:[2606:4700:4700::1111]'], $second[CURLOPT_RESOLVE]);
        $this->assertSame(['images.example.com:443:93.184.216.34'], $options[CURLOPT_RESOLVE]);
    }

    public function testDeveloperMockOnlyTakesLocalPaths()
    {
        $this->assertSame('/api/courses?limit=5', SafeUrl::requireLocalPath('/api/courses?limit=5'));
        foreach (['//images.example.com/', 'https://images.example.com/', '/\\outside', 'relative', null] as $path) {
            try {
                SafeUrl::requireLocalPath($path);
                $this->fail('Expected a local path');
            } catch (\InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testPublicLiteralNeedsNoLookup()
    {
        StubSafeUrl::$addresses = [];
        $this->assertArrayNotHasKey(CURLOPT_RESOLVE, StubSafeUrl::curlOptions('http://93.184.216.34/'));
        $this->assertArrayNotHasKey(CURLOPT_RESOLVE, StubSafeUrl::curlOptions('https://[2606:4700:4700::1111]/'));
    }
}

class StubSafeUrl extends SafeUrl
{
    public static $addresses;

    protected static function lookup($host)
    {
        return self::$addresses;
    }
}
