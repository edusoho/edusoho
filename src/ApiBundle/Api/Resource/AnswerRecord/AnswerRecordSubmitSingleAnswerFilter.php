<?php

namespace ApiBundle\Api\Resource\AnswerRecord;

use ApiBundle\Api\Resource\Filter;
use Biz\Question\Traits\QuestionFormulaImgTrait;

class AnswerRecordSubmitSingleAnswerFilter extends Filter
{
    use QuestionFormulaImgTrait;

    protected $publicFields = [
        'response',
        'answer',
        'questionId',
        'itemAnalysis',
        'questionAnalysis',
        'status',
        'manualMarking',
        'reviewedCount',
        'totalCount',
        'isAnswerFinished',
        'aiAnalysisEnable',
    ];

    protected function publicFields(&$result)
    {
        $result = $this->convertFormulaToImg($result);
        $result['itemAnalysis'] = $this->convertAbsoluteUrl($result['itemAnalysis']);
        $result['questionAnalysis'] = $this->convertAbsoluteUrl($result['questionAnalysis']);
    }

    public function filterSubmittedQuestions(array &$questions)
    {
        // 续答的 analysis 尚未转换公式，其他字段保持题库组件返回的原值。
        foreach ($questions as &$question) {
            if (!empty($question['analysis']) && false !== strpos($question['analysis'], 'data-img')) {
                $question['analysis'] = $this->convertAbsoluteUrl($this->convertFormulaToImg($question['analysis']));
            }
        }
    }
}
