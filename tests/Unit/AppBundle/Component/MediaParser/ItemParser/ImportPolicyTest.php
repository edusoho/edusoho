<?php

namespace Tests\Unit\AppBundle\Component\MediaParser\ItemParser;

use AppBundle\Common\SafeHttpClient;
use AppBundle\Component\MediaParser\ItemParser\BiLiBiLiVideoItemParser;
use AppBundle\Component\MediaParser\ItemParser\IQiYiVideoItemParser;
use AppBundle\Component\MediaParser\ItemParser\NeteaseOpenCourseItemParser;
use AppBundle\Component\MediaParser\ItemParser\QQVideoItemParser;
use AppBundle\Component\MediaParser\ItemParser\YoukuVideoItemParser;
use AppBundle\Component\MediaParser\MediaPageParser;
use AppBundle\Component\MediaParser\ParserException;
use AppBundle\Component\MediaParser\ParserProxy;

class ImportPolicyTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @dataProvider providers
     */
    public function testDetectsExactOriginsAndParsesExpectedPage($class, $page, $fetch, $body, $source, $player)
    {
        $parser = new $class();
        $this->assertTrue($parser->detect($page));
        $host = parse_url($page, PHP_URL_HOST);
        $this->assertFalse($parser->detect(str_replace($host, $host.'.example.com', $page)));
        $this->assertFalse($parser->detect(str_replace($host, 'user@'.$host, $page)));
        $this->assertFalse($parser->detect(str_replace($host, $host.':8000', $page)));
        if ($fetch !== $page) {
            $this->assertFalse($parser->detect($fetch));
        }

        // 只替换网络传输，真实执行平台选择与页面、平台接口的地址校验。
        $client = $this->createMock(SafeHttpClient::class);
        $client->expects($this->once())->method('get')->with($fetch, false, $this->isType('string'))->willReturn($body);
        $item = (new ParserProxy($client))->parseBuiltInItem($page);
        $this->assertSame('video', $item['type']);
        $this->assertSame($source, $item['source']);
        $this->assertSame('示例', $item['name']);
        $this->assertSame($page, $item['page']);
        $this->assertSame('mp4', $item['files'][0]['type']);
        if ('iqiyi' === $source) {
            $this->assertStringStartsWith($player, $item['files'][0]['url']);
        } else {
            $this->assertSame($player, $item['files'][0]['url']);
        }
        $this->assertArrayNotHasKey('content', $item);
    }

    public function providers()
    {
        $youku = 'https://v.youku.com/v_show/id_XNTgxOTA5ODg0.html';
        $bili = 'https://www.bilibili.com/video/BV1sample?p=2';
        $iqiyi = 'https://www.iqiyi.com/v_test.html';

        return [
            [YoukuVideoItemParser::class, $youku, $youku, '<meta property="og:title" content="示例"/>', 'youku',
                'https://player.youku.com/embed/XNTgxOTA5ODg0'],
            [QQVideoItemParser::class, 'https://v.qq.com/cover/demo.html?vid=abc',
                'https://sns.video.qq.com/tvideo/fcgi-bin/video?otype=json&vid=abc', '{"video":{"title":"示例"}}', 'qqvideo',
                'https://v.qq.com/txp/iframe/player.html?vid=abc'],
            [NeteaseOpenCourseItemParser::class, 'https://open.163.com/newview/movie/free?pid=P1&mid=M1',
                'https://c.open.163.com/mob/P1/getMoviesForAndroid.do',
                '{"data":{"videoList":[{"plid":"P1","mid":"M1","title":"示例","mp4SdUrl":"https://cdn.example.com/1.mp4"}]}}',
                'NeteaseOpenCourse', 'https://cdn.example.com/1.mp4'],
            [BiLiBiLiVideoItemParser::class, $bili, $bili,
                '<title>示例_哔哩哔哩_bilibili</title>{"bvid":"BV1sample","aid":12,"cid":34}', 'bilibili',
                'https://player.bilibili.com/player.html?aid=12&bvid=BV1sample&cid=34&page=2'],
            [IQiYiVideoItemParser::class, $iqiyi, $iqiyi, 'window.Q.PageInfo.playPageInfo={"vid":"1","tvId":"2","name":"示例"};', 'iqiyi',
                'https://open.iqiyi.com/developer/player_js/coopPlayerIndex.html?vid=1&tvId=2&'],
        ];
    }

    public function testLegacyQqPageLoadsMetadataAfterPageLookup()
    {
        $page = 'https://v.qq.com/x/page/h0150zpvfq5.html';
        $client = $this->createMock(SafeHttpClient::class);
        $client->expects($this->exactly(2))->method('get')
            ->withConsecutive([$page, false], ['https://sns.video.qq.com/tvideo/fcgi-bin/video?otype=json&vid=h0150zpvfq5', false])
            ->willReturnOnConsecutiveCalls(file_get_contents(__DIR__.'/QQVideoResponse2.md'), file_get_contents(__DIR__.'/QQVideoResponse2_sns.md'));

        $item = (new ParserProxy($client))->parseBuiltInItem($page);
        $this->assertSame('qqvideo:h0150zpvfq5', $item['uuid']);
        $this->assertSame('https://v.qq.com/txp/iframe/player.html?vid=h0150zpvfq5', $item['files'][0]['url']);
        $this->assertNotEmpty($item['name']);
    }

    public function testSupportedEmbeds()
    {
        $proxy = new ParserProxy();
        $qq = $proxy->parseBuiltInItem('<iframe width="640" src="https://v.qq.com/txp/iframe/player.html?vid=demo"></iframe>');
        $this->assertSame('//v.qq.com/txp/iframe/player.html?vid=demo', $qq['files'][0]['url']);
        $youku = $proxy->parseBuiltInItem("<iframe src='//player.youku.com/embed/Example==' allowfullscreen></iframe>");
        $this->assertSame('//player.youku.com/embed/Example==', $youku['files'][0]['url']);
        $this->assertFalse((new QQVideoItemParser())->detect('<iframe src="https://v.qq.com/cover/test"></iframe>'));
        $this->assertFalse((new QQVideoItemParser())->detect('<iframe src="https://player.youku.com/embed/Example"></iframe>'));
    }

    public function testConfiguredParserReceivesDownloadedPageAtTheDeclaredHost()
    {
        $page = 'https://media.example.org/video/example';
        $client = $this->createMock(SafeHttpClient::class);
        $client->expects($this->once())->method('get')->with($page, false)->willReturn('示例视频');
        $item = (new ParserProxy($client))->parseItem($page, $this->extensions());
        $this->assertSame('示例视频', $item['name']);
        $this->assertSame('https://media.example.org/player', $item['files'][0]['url']);
        $this->assertSame($page, $item['page']);
    }

    public function testUnlistedMediaHostDoesNotUseAnExtension()
    {
        $client = $this->createMock(SafeHttpClient::class);
        $client->expects($this->never())->method('get');
        $this->expectException(ParserException::class);
        $this->expectExceptionCode(ParserException::PARSER_NOT_SUPPORT);
        (new ParserProxy($client))->parseItem('https://other.example.org/video/1', $this->extensions());
    }

    public function testLegacyConfigurationDoesNotAffectBuiltInImportsAndShowsUpgradeHint()
    {
        $client = $this->createMock(SafeHttpClient::class);
        $client->expects($this->never())->method('get');
        $config = [['class' => 'LegacyMediaParser']];
        $proxy = new ParserProxy($client);
        $item = $proxy->parseItem('<iframe src="https://player.youku.com/embed/Example"></iframe>', $config);
        $this->assertSame('youku', $item['source']);
        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('exception.parser.update_extension');
        $proxy->parseItem('https://media.example.org/video/1', $config);
    }

    private function extensions()
    {
        return [['class' => FixturePageParser::class, 'hosts' => ['media.example.org']]];
    }
}

class FixturePageParser implements MediaPageParser
{
    public function parsePage($url, $body)
    {
        return [
            'type' => 'video',
            'source' => 'example',
            'name' => $body,
            'page' => $url,
            'files' => [['url' => 'https://media.example.org/player', 'type' => 'mp4']],
        ];
    }
}
