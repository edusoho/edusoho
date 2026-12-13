<?php

namespace Tests\Unit\Registration;

use Biz\Registration\LangText;
use PHPUnit\Framework\TestCase;

class LangTextTest extends TestCase
{
    public function testNormalizeAndResolve()
    {
        $text = LangText::normalize(['en' => ' English ', 'zh' => ' 中文 ']);

        $this->assertSame(['zh' => '中文', 'en' => 'English'], $text);
        $this->assertSame('English', LangText::get($text, 'en_US'));
        $this->assertSame('中文', LangText::get($text, 'ru'));
        $this->assertSame('中文', LangText::get(['zh' => '中文', 'en' => ''], 'en'));
    }

    public function testIsComplete()
    {
        $this->assertTrue(LangText::isComplete(['zh' => '中文', 'en' => 'English']));
        $this->assertFalse(LangText::isComplete(['zh' => '中文']));
    }

    /**
     * @expectedException \InvalidArgumentException
     */
    public function testNormalizeRejectsInvalidValue()
    {
        LangText::normalize(['zh' => null, 'en' => 'English']);
    }
}
