<?php

namespace Tests\Unit\AI\Constant;

use Biz\AI\Constant\AICompanionAssistantConfig;
use PHPUnit\Framework\TestCase;

class AICompanionAssistantConfigTest extends TestCase
{
    /**
     * @dataProvider nameProvider
     */
    public function testGetName($setting, $expected)
    {
        $this->assertSame($expected, AICompanionAssistantConfig::getName($setting));
    }

    public function nameProvider()
    {
        return [
            [[], '小知老师'],
            [['assistantName' => '   '], '小知老师'],
            [['assistantName' => '  校园助手  '], '校园助手'],
            [['assistantName' => str_repeat('名', 20)], str_repeat('名', 20)],
            [['assistantName' => str_repeat('名', 21)], '小知老师'],
        ];
    }
}
