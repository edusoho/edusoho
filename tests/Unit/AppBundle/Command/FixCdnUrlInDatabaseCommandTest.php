<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\FixCdnUrlInDatabaseCommand;
use AppBundle\Common\ReflectionUtils;
use Monolog\Handler\NullHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\DependencyInjection\Container;

class FixCdnUrlInDatabaseCommandTest extends TestCase
{
    public function testFormulaImagesKeepTexAndOnlyLoseTheCdnPrefix()
    {
        $command = $this->createCommand();
        $html = '<span data-tex="\frac{a}{b}" data-display data-img="https://example-sb-qn.qiqiuyun.net/files/question/a.png?v=1#x"></span>'
            ."<span data-tex='x' data-img = '//example-sb-qn.qiqiuyun.net/files/question/b.png'></span>"
            .'<img src="http://example-sb-qn.qiqiuyun.net/files/question/c.png">';
        $expected = '<span data-tex="\frac{a}{b}" data-display data-img="/files/question/a.png?v=1#x"></span>'
            ."<span data-tex='x' data-img = '/files/question/b.png'></span>"
            .'<img src="/files/question/c.png">';

        $this->assertSame($expected, ReflectionUtils::invokeMethod($command, 'replaceCdnUrl', [$html]));
        $this->assertFalse(ReflectionUtils::invokeMethod($command, 'replaceCdnUrl', [$expected]));
    }

    public function testFormulaRepairDoesNotReplaceLinksTextOrOtherHosts()
    {
        $command = $this->createCommand();
        $unchanged = '<a href="https://example-sb-qn.qiqiuyun.net/files/a">https://example-sb-qn.qiqiuyun.net</a>'
            .'<span data-tex="a" data-img="https://example-sb-qn.qiqiuyun.net.example.org/files/a.png"></span>'
            .'<span data-tex="b" data-img="https://other.example.org/files/b.png"></span>'
            .'<span data-tex="c" data-img="/files/c.png"></span>';
        $formula = '<span data-tex="x" data-img="https://example-sb-qn.qiqiuyun.net/files/question/x.png"></span>';
        $this->assertFalse(ReflectionUtils::invokeMethod($command, 'replaceCdnUrl', [$unchanged]));
        $this->assertSame(
            $unchanged.'<span data-tex="x" data-img="/files/question/x.png"></span>',
            ReflectionUtils::invokeMethod($command, 'replaceCdnUrl', [$unchanged.$formula])
        );
    }

    public function testFormulaWithComparisonAndLazyImageAreRepairedInOnePass()
    {
        $html = '<span data-tex="x > y" data-img="//example-sb-qn.qiqiuyun.net/files/question/a.png"></span>'
            .'<img src="//example-sb-qn.qiqiuyun.net/files/b.png" data-src="//example-sb-qn.qiqiuyun.net/files/c.png">';
        $expected = '<span data-tex="x > y" data-img="/files/question/a.png"></span>'
            .'<img src="/files/b.png" data-src="/files/c.png">';
        $this->assertSame($expected, ReflectionUtils::invokeMethod($this->createCommand(), 'replaceCdnUrl', [$html]));
    }

    public function testResponsePointsPreserveJsonEncodingAndOtherOptionContent()
    {
        $command = $this->createCommand();
        $options = [
            'https://other.example.org/a',
            '<span data-tex="\sqrt{x}" data-img="//example-sb-qn.qiqiuyun.net/files/question/a.png"></span>',
            '<img src="https://example-sb-qn.qiqiuyun.net/files/b.png">',
        ];
        $expected = [$options[0], '<span data-tex="\sqrt{x}" data-img="/files/question/a.png"></span>', '<img src="/files/b.png">'];
        foreach ([0, JSON_UNESCAPED_SLASHES] as $flags) {
            $result = ReflectionUtils::invokeMethod($command, 'replaceCdnUrl', [json_encode($options, $flags)]);
            $this->assertSame(json_encode($expected, $flags), $result);
            $this->assertFalse(ReflectionUtils::invokeMethod($command, 'replaceCdnUrl', [$result]));
        }
    }

    public function testQuestionPreviewDoesNotWriteAndRealRepairsAnalysis()
    {
        $original = '<span data-tex="x" data-img="https://example-sb-qn.qiqiuyun.net/files/question/a.png"></span>';
        $expected = '<span data-tex="x" data-img="/files/question/a.png"></span>';
        foreach ([false, true] as $real) {
            $db = $this->getMockBuilder(\stdClass::class)->setMethods(['fetchColumn', 'fetchAll', 'update'])->getMock();
            $db->method('fetchColumn')->willReturn(1);
            $db->method('fetchAll')->willReturnCallback(function ($sql) use ($original) {
                return false !== strpos($sql, 'FROM biz_answer_question_report ') ? [] : [['id' => 7, 'analysis' => $original]];
            });
            $db->expects($this->exactly($real ? 2 : 0))->method('update')->withConsecutive(
                ['biz_question', ['analysis' => $expected], ['id' => 7, 'analysis' => $original]],
                ['biz_item', ['analysis' => $expected], ['id' => 7, 'analysis' => $original]]
            )->willReturn(1);

            ReflectionUtils::invokeMethod($this->createCommand($db), 'fixByModule', ['question', $real]);
        }
    }

    public function testAnswerReportsAreIncludedOnceAndCanBeRunAlone()
    {
        $formula = '<span data-tex="x" data-img="//example-sb-qn.qiqiuyun.net/files/x.png"></span>';
        $fixed = '<span data-tex="x" data-img="/files/x.png"></span>';
        $img = '<img src="https://example-sb-qn.qiqiuyun.net/files/a.png">';
        $rows = [
            'biz_answer_question_report' => ['id' => 31, 'response' => json_encode([$formula, 'A']), 'comment' => $img],
            'biz_answer_report' => ['id' => 9, 'comment' => $formula],
        ];
        $expected = [
            'biz_answer_question_report' => ['response' => json_encode([$fixed, 'A']), 'comment' => '<img src="/files/a.png">'],
            'biz_answer_report' => ['comment' => $fixed],
        ];
        foreach ([['answer'], ['answer', '--real'], ['question', '--real'], ['all']] as $arguments) {
            $db = $this->getMockBuilder(\stdClass::class)->setMethods(['fetchColumn', 'fetchAll', 'update', 'transactional', 'fetchAssoc'])->getMock();
            $db->method('fetchColumn')->willReturnCallback(function ($sql) use ($rows) {
                foreach ($rows as $table => $row) {
                    if ("SHOW TABLES LIKE '{$table}'" === $sql) {
                        return $table;
                    }
                }

                return false;
            });
            $db->expects($this->exactly(2))->method('fetchAll')->willReturnCallback(function ($sql) use ($rows) {
                return [false !== strpos($sql, 'FROM biz_answer_report ') ? $rows['biz_answer_report'] : $rows['biz_answer_question_report']];
            });
            $db->method('transactional')->willReturnCallback(function ($callback) use ($db) {
                return $callback($db);
            });
            $db->method('fetchAssoc')->willReturnCallback(function ($sql) use ($expected) {
                return false !== strpos($sql, 'FROM biz_answer_report ') ? $expected['biz_answer_report'] : $expected['biz_answer_question_report'];
            });
            $db->expects($this->exactly(in_array('--real', $arguments, true) ? 2 : 0))->method('update')->withConsecutive(
                ['biz_answer_question_report', $expected['biz_answer_question_report'], $rows['biz_answer_question_report']],
                ['biz_answer_report', $expected['biz_answer_report'], $rows['biz_answer_report']]
            )->willReturn(1);

            $command = $this->createCommand($db);
            $input = new ArgvInput(array_merge(['console'], $arguments), $command->getDefinition());
            $this->assertSame(0, ReflectionUtils::invokeMethod($command, 'execute', [$input, new NullOutput()]));
        }
    }

    public function testQuestionOnlyRepairsRichTextReferenceAnswers()
    {
        $original = json_encode(['<img src="https://example-sb-qn.qiqiuyun.net/files/a.png">']);
        $fixed = json_encode(['<img src="/files/a.png">']);
        $db = $this->getMockBuilder(\stdClass::class)->setMethods(['fetchColumn', 'fetchAll', 'update'])->getMock();
        $db->method('fetchColumn')->willReturn(1);
        $db->method('fetchAll')->willReturnCallback(function ($sql) use ($original) {
            return false !== strpos($sql, "FROM biz_question WHERE answer_mode = 'rich_text'")
                ? [['id' => 7, 'answer' => $original]] : [];
        });
        $db->expects($this->once())->method('update')->with(
            'biz_question', ['answer' => $fixed], ['id' => 7, 'answer' => $original]
        )->willReturn(1);

        ReflectionUtils::invokeMethod($this->createCommand($db), 'fixByModule', ['question', true]);
    }

    private function createCommand($db = null)
    {
        $container = new Container();
        $container->set('biz', new \ArrayObject(['db' => $db]));
        $command = new FixCdnUrlInDatabaseCommand();
        $command->setContainer($container);
        ReflectionUtils::setProperty($command, 'logger', new Logger('test', [new NullHandler()]));

        return $command;
    }

    public function testQuestionModuleRepairsMaterialAndRecalculatesItsHash()
    {
        $material = '<p>材料</p><img src="https://example-sb-qn.qiqiuyun.net/files/question/sample.png">';
        $repaired = '<p>材料</p><img src="/files/question/sample.png">';
        $row = ['id' => 1, 'material' => $material, 'material_hash' => md5($material)];
        $db = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['fetchColumn', 'fetchAll', 'update'])
            ->getMock();
        $db->method('fetchColumn')->willReturnCallback(function ($sql) {
            return [
                "SHOW TABLES LIKE 'biz_item'" => 'biz_item',
                'SELECT COUNT(id) FROM biz_item' => 1,
            ][$sql] ?? false;
        });
        $db->method('fetchAll')->with($this->stringContains('FROM biz_item '))->willReturn([$row]);
        $db->expects($this->once())->method('update')->with(
            'biz_item',
            ['material' => $repaired, 'material_hash' => md5($repaired)],
            $row
        )->willReturn(1);

        ReflectionUtils::invokeMethod($this->createCommand($db), 'fixByModule', ['question', true]);
    }

    public function testAppDiscoveryIsIncludedInAllModules()
    {
        $this->assertContains(FixCdnUrlInDatabaseCommand::APP_DISCOVERY_MODULE, FixCdnUrlInDatabaseCommand::ALL_MODULE);
    }

    public function testAppDiscoverySettingNamesIncludeAllPortals()
    {
        $this->assertSame([
            'h5_draft_discovery',
            'h5_published_discovery',
            'apps_draft_discovery',
            'apps_published_discovery',
            'miniprogram_draft_discovery',
            'miniprogram_published_discovery',
        ], FixCdnUrlInDatabaseCommand::APP_DISCOVERY_SETTING_NAMES);
    }

    public function testReplaceCdnUrlInSerializedSetting()
    {
        $setting = [
            'graphic_navigation-1' => [
                'data' => [
                    [
                        'image' => [
                            'uri' => 'https://example-sb-qn.qiqiuyun.net/files/system/navigation.png',
                            'url' => '//example-sb-qn.qiqiuyun.net/assets/img/default/hot_course.png',
                        ],
                        'link' => [
                            'url' => 'https://example.com/course',
                        ],
                    ],
                ],
            ],
        ];

        $result = ReflectionUtils::invokeMethod(
            new FixCdnUrlInDatabaseCommand(),
            'replaceCdnUrlInSerializedSetting',
            [serialize($setting)]
        );

        $this->assertSame('/files/system/navigation.png', unserialize($result)['graphic_navigation-1']['data'][0]['image']['uri']);
        $this->assertSame('/assets/img/default/hot_course.png', unserialize($result)['graphic_navigation-1']['data'][0]['image']['url']);
        $this->assertSame('https://example.com/course', unserialize($result)['graphic_navigation-1']['data'][0]['link']['url']);
    }

    public function testReplaceCdnUrlInSerializedSettingReturnsFalseWithoutCdnUrl()
    {
        $setting = ['uri' => '/files/system/navigation.png'];

        $result = ReflectionUtils::invokeMethod(
            new FixCdnUrlInDatabaseCommand(),
            'replaceCdnUrlInSerializedSetting',
            [serialize($setting)]
        );

        $this->assertFalse($result);
    }
}
