<?php

namespace AppBundle\Component\MediaParser;

use AppBundle\Common\SafeHttpClient;
use AppBundle\Common\SafeUrl;

abstract class AbstractParser
{
    protected $mockedSender = null;

    protected $userAgent = '';

    protected $apiHosts = [];

    private $client;

    public function __construct(SafeHttpClient $client = null)
    {
        $this->client = $client;
    }

    public function parse($url)
    {
        $parsedInfo = $this->getDefaultParsedInfo();
        $parsedInfo['type'] = 'video';
        if (is_string($url) && 0 === strpos($url, '<iframe')) {
            $src = $this->playerUrl($url);
            if (!$src) {
                throw ParserException::PARSER_NOT_SUPPORT();
            }
            $parsedInfo['files'] = [['url' => substr($src, strpos($src, '//'))]];

            return $parsedInfo;
        }

        return $this->parseForWebUrl($parsedInfo, $url);
    }

    public function detect($url)
    {
        if (is_string($url) && 0 === strpos($url, '<iframe')) {
            return null !== $this->playerUrl($url);
        }

        try {
            $parts = SafeUrl::parse($url);
        } catch (\InvalidArgumentException $e) {
            return false;
        }

        foreach ($this->getUrlPrefixes() as $prefix) {
            if ($this->matchesUrlPrefix($parts, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function matchesUrlPrefix(array $parts, $prefix)
    {
        $expected = parse_url($prefix);
        if (!isset($expected['host']) || $parts['host'] !== $expected['host']) {
            return false;
        }
        if ($parts['scheme'] !== $expected['scheme']) {
            return false;
        }

        return !isset($expected['path']) || 0 === strpos($parts['path'] ?? '', $expected['path']);
    }

    private function playerUrl($html)
    {
        if (strlen($html) > 8192 || !preg_match('~^<iframe(?:\s[^<>]*?)?\ssrc\s*=\s*(["\'])([^<>"\']+)\1[^<>]*>\s*</iframe>\s*$~D', $html, $match)) {
            return null;
        }

        $url = html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');
        if (0 === strpos($url, '//')) {
            $url = 'https:'.$url;
        }
        if (0 === strpos($url, '<') || !$this->detect($url)) {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $path = parse_url($url, PHP_URL_PATH);
        if (('player.youku.com' === $host && preg_match('~^/embed/[\w=-]+$~D', $path))
            || ('v.qq.com' === $host && '/txp/iframe/player.html' === $path)) {
            return $url;
        }

        return null;
    }

    public function prepareMediaUri($video)
    {
        if ($this->detect($video['mediaUri'])) {
            $video = $this->convertMediaUri($video);
            $video['mediaSource'] = 'iframe';
        }

        return $video;
    }

    public function prepareMediaUriForMobile($video, $httpSchema)
    {
        $result = $this->prepareMediaUri($video);
        $defaultParsedInfo = $this->getDefaultParsedInfo();
        $result['mediaSource'] = $defaultParsedInfo['source'];
        $result['mediaUri'] = $httpSchema.':'.$result['mediaUri'];
        $result['hlsEncryption'] = true;

        return $result;
    }

    abstract protected function parseForWebUrl($parsedInfo, $url);

    /**
     * 用平台页面的协议、完整主机名与可选路径前缀识别解析器。
     */
    abstract protected function getUrlPrefixes();

    abstract protected function convertMediaUri($video);

    abstract protected function getDefaultParsedInfo();

    protected function fetchUrl($url)
    {
        if (!empty($this->mockedSender)) {
            return $this->mockedSender->fetchUrl($url);
        }

        try {
            $target = SafeUrl::parse($url);
            // Internal provider APIs may only be chosen by the parser, never as input pages.
            if (!$this->detect($url) && ('https' !== $target['scheme'] || !in_array($target['host'], $this->apiHosts, true))) {
                throw ParserException::PARSER_NOT_SUPPORT();
            }
            $body = ($this->client ?? new SafeHttpClient())->get($url, false, $this->userAgent);

            return ['code' => 200, 'content' => $body];
        } catch (\Exception $e) {
            return ['code' => 0, 'content' => ''];
        }
    }
}
