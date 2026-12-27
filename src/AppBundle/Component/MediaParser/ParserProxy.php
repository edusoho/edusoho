<?php

namespace AppBundle\Component\MediaParser;

use AppBundle\Common\SafeHttpClient;
use AppBundle\Common\SafeUrl;
use AppBundle\Component\MediaParser\ItemParser\AbstractItemParser;
use Topxia\Service\Common\ServiceKernel;

class ParserProxy
{
    private $mockedParser = null;
    private $client;

    public function __construct(SafeHttpClient $client = null)
    {
        $this->client = $client;
    }

    public function getParsers()
    {
        return [
            'youku' => 'YoukuVideo',
            'qqvideo' => 'QQVideo',
            'NeteaseOpenCourse' => 'NeteaseOpenCourse',
            'bilibili' => 'BiLiBiLiVideo',
            'iqiyi' => 'IQiYiVideo',
        ];
    }

    public function parseBuiltInItem($url)
    {
        return $this->parseItem($url, []);
    }

    public function parseItem($url, array $extensions = null)
    {
        foreach ($this->getParsers() as $parserName) {
            /** @var AbstractItemParser $parser */
            $parser = $this->createParser("{$parserName}ItemParser");
            if ($parser->detect($url)) {
                return $parser->parse($url);
            }
        }

        if (null === $extensions) {
            $kernel = ServiceKernel::instance();
            $config = $kernel->hasParameter('media_parser') ? $kernel->getParameter('media_parser') : [];
            $extensions = $config['item'] ?? [];
            if (!is_array($extensions)) {
                throw ParserException::UPDATE_EXTENSION();
            }
        }

        $legacy = false;
        $host = $this->httpsHost($url);
        foreach ($extensions as $extension) {
            $class = $extension['class'] ?? '';
            $hosts = $extension['hosts'] ?? [];
            if (!$hosts || !is_array($hosts) || !is_subclass_of($class, MediaPageParser::class)) {
                $legacy = true;
                continue;
            }
            if (!$host || !in_array($host, $hosts, true)) {
                continue;
            }

            // Extensions receive the page bytes. Never delegate fetching to a legacy parser.
            try {
                $page = ($this->client ?? new SafeHttpClient())->get($url, false);
                $item = (new $class())->parsePage($url, $page);
            } catch (\Exception $e) {
                throw ParserException::PARSER_NOT_SUPPORT();
            }
            $player = $this->httpsHost($item['files'][0]['url'] ?? '');
            if (!$player || !in_array($player, $hosts, true)) {
                throw ParserException::PARSER_NOT_SUPPORT();
            }

            return $item;
        }

        if ($legacy) {
            throw ParserException::UPDATE_EXTENSION();
        }

        throw ParserException::PARSER_NOT_SUPPORT();
    }

    private function httpsHost($url)
    {
        try {
            $parts = SafeUrl::parse($url);

            return 'https' === $parts['scheme'] ? $parts['host'] : null;
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }

    public function prepareMediaUri($video)
    {
        if ('self' == $video['mediaSource']) {
            return $video;
        }

        $parsers = $this->getParsers();
        if (empty($parsers[$video['mediaSource']])) {
            throw ParserException::PARSER_NOT_SUPPORT();
        }
        $parser = $this->createParser($parsers[$video['mediaSource']].'ItemParser');

        return $parser->prepareMediaUri($video);
    }

    public function prepareYoukuMediaUri($video)
    {
        if ('youku' == $video['mediaSource']) {
            return $this->prepareMediaUri($video);
        }

        return $video;
    }

    public function prepareMediaUriForMobile($video, $httpSchema = '')
    {
        if ('youku' == $video['mediaSource']) {
            $parser = $this->createParser('YoukuVideoItemParser');
        } elseif ('qq' == $video['mediaSource']) {
            $parser = $this->createParser('QQVideoItemParser');
        } else {
            return $video;
        }

        return $parser->prepareMediaUriForMobile($video, $httpSchema);
    }

    private function createParser($parserName)
    {
        if (empty($this->mockedParser)) {
            $class = __NAMESPACE__.'\\ItemParser\\'.$parserName;

            return new $class($this->client);
        }

        return $this->mockedParser;
    }
}
