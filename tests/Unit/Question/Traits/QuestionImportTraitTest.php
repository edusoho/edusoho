<?php

namespace Tests\Unit\Question\Traits;

use Biz\Question\Traits\QuestionImportTrait;

class QuestionImportTraitTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @dataProvider formulaEncodingProvider
     */
    public function testCacheMissSendsDecodedFormulaToConverter($attribute, $expectedFormula)
    {
        $subject = new QuestionImportTraitStub();
        $input = json_encode(['analysis' => '<span data-tex="'.$attribute.'"></span>'], JSON_UNESCAPED_SLASHES);

        try {
            $subject->replaceFormulas($input);
            $this->fail('Expected an uncached formula to reach the converter.');
        } catch (FormulaConversionRequested $request) {
            $this->assertSame([$expectedFormula], $request->formulas);
        }
    }

    public function formulaEncodingProvider()
    {
        $formula = '4\% + 1.25 \times (10\% - 4\%) = 11.5\% < 12\%';

        return [
            'raw less-than' => [$formula, $formula],
            'one HTML layer' => ['4\% + 1.25 \times (10\% - 4\%) = 11.5\% &lt; 12\%', $formula],
            'two HTML layers from editor' => ['4\% + 1.25 \times (10\% - 4\%) = 11.5\% &amp;lt; 12\%', $formula],
            'native LaTeX comparison' => ['x \lt y', 'x \lt y'],
            'escaped ampersand and quoted text' => ['\text{&amp;quot;A \&amp;amp; B&amp;quot;} &amp;gt; 0', '\text{"A \& B"} > 0'],
            'trailing LaTeX space' => ['x \ ', 'x \ '],
            'ordinary trailing spaces' => ['x + y  ', 'x + y  '],
            'at most two HTML layers' => ['x &amp;amp;lt; y', 'x &lt; y'],
        ];
    }

    public function testCacheMissPreservesFormulaOrderAndDeduplicatesDecodedFormulas()
    {
        $subject = new QuestionImportTraitStub();
        $input = json_encode(['analysis' => '<span data-tex="a &amp;lt; b"></span><span data-tex="c &gt; d"></span><span data-tex="a &lt; b"></span>'], JSON_UNESCAPED_SLASHES);

        try {
            $subject->replaceFormulas($input);
            $this->fail('Expected uncached formulas to reach the converter.');
        } catch (FormulaConversionRequested $request) {
            $this->assertSame(['a < b', 'c > d'], $request->formulas);
        }
    }

    /**
     * @dataProvider displayModeProvider
     */
    public function testCacheHitKeepsEncodedAttributeAndSurroundingContent($span, $expectedSpan)
    {
        $subject = new QuestionImportTraitStub([$this->formulaRecord('x < y', 'public://question/less.png')]);
        $input = [
            'analysis' => '<p>正文 &amp;lt; "引号" '.$span.' 尾部 &amp;amp;</p>',
            'title' => '保持 &amp;lt; 和 "引号"',
        ];

        $result = json_decode($this->replaceCachedFormulas($subject, json_encode($input, JSON_UNESCAPED_SLASHES)), true);

        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertSame([
            'analysis' => '<p>正文 &amp;lt; "引号" '.$expectedSpan.' 尾部 &amp;amp;</p>',
            'title' => '保持 &amp;lt; 和 "引号"',
        ], $result);
    }

    public function displayModeProvider()
    {
        return [
            'inline' => [
                '<span data-tex="x &amp;lt; y"></span>',
                '<span data-tex="x &amp;lt; y" data-img="/files/question/less.png"></span>',
            ],
            'display before formula' => [
                '<span data-display="" data-tex="x &amp;lt; y"></span>',
                '<span data-display data-tex="x &amp;lt; y" data-img="/files/question/less.png"></span>',
            ],
            'display after formula' => [
                '<span data-tex="x &amp;lt; y" data-display=""></span>',
                '<span data-tex="x &amp;lt; y" data-display data-img="/files/question/less.png"></span>',
            ],
        ];
    }

    public function testCacheHitMapsMultipleFormulaEncodingsToTheirOwnImages()
    {
        $subject = new QuestionImportTraitStub([
            $this->formulaRecord('a < b', 'public://question/less.png'),
            $this->formulaRecord('c > d', 'public://question/greater.png'),
        ]);
        $input = json_encode(['analysis' => '<span data-tex="a &amp;lt; b"></span><span data-tex="c &gt; d"></span><span data-tex="a &lt; b"></span>'], JSON_UNESCAPED_SLASHES);

        $result = json_decode($this->replaceCachedFormulas($subject, $input), true);

        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertSame('<span data-tex="a &amp;lt; b" data-img="/files/question/less.png"></span><span data-tex="c &gt; d" data-img="/files/question/greater.png"></span><span data-tex="a &lt; b" data-img="/files/question/less.png"></span>', $result['analysis']);
    }

    public function testCacheHitDoesNotDecodeQuotesIntoHtmlAttributes()
    {
        $subject = new QuestionImportTraitStub([
            $this->formulaRecord('\text{" onmouseover="example}', 'public://question/quoted.png'),
        ]);
        $input = json_encode(['analysis' => '<span data-tex="\text{&amp;quot; onmouseover=&amp;quot;example}"></span>'], JSON_UNESCAPED_SLASHES);

        $result = json_decode($this->replaceCachedFormulas($subject, $input), true);

        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertSame('<span data-tex="\text{&amp;quot; onmouseover=&amp;quot;example}" data-img="/files/question/quoted.png"></span>', $result['analysis']);
    }

    public function testContentWithoutFormulaIsUnchanged()
    {
        $input = json_encode(['analysis' => '<p>&amp;lt; "正文" \text{a}</p>'], JSON_UNESCAPED_SLASHES);

        $this->assertSame($input, (new QuestionImportTraitStub())->replaceFormulas($input));
    }

    private function formulaRecord($formula, $image)
    {
        return ['id' => 1, 'formula' => $formula, 'formula_hash' => md5($formula), 'img' => $image, 'created_time' => 1];
    }

    private function replaceCachedFormulas($subject, $input)
    {
        try {
            return $subject->replaceFormulas($input);
        } catch (FormulaConversionRequested $request) {
            $this->fail('A cached formula was not matched after decoding: '.json_encode($request->formulas));
        }
    }
}

class QuestionImportTraitStub
{
    use QuestionImportTrait;

    private $records;

    public function __construct(array $records = [])
    {
        $this->records = $records;
    }

    public function replaceFormulas($json)
    {
        return $this->replaceFormulaToLocalImg($json);
    }

    protected function getQuestionService()
    {
        return new class($this->records) {
            private $records;

            public function __construct($records)
            {
                $this->records = array_column($records, null, 'formula');
            }

            public function findQuestionFormulaImgRecordsByFormulas(array $formulas)
            {
                $result = [];
                foreach ($formulas as $formula) {
                    if (isset($this->records[$formula])) {
                        $result[] = $this->records[$formula];
                    }
                }

                return $result;
            }
        };
    }

    protected function getQuestionParseClient()
    {
        return new class() {
            public function convertLatex2Img($formulas)
            {
                throw new FormulaConversionRequested($formulas);
            }
        };
    }

    public function get($name)
    {
        return new class() {
            public function getFpath($uri)
            {
                return str_replace('public://', '/files/', $uri);
            }
        };
    }
}

class FormulaConversionRequested extends \RuntimeException
{
    public $formulas;

    public function __construct(array $formulas)
    {
        parent::__construct('Uncached formulas reached the conversion boundary.');
        $this->formulas = $formulas;
    }
}
