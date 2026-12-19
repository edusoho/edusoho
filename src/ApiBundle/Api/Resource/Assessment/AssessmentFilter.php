<?php

namespace ApiBundle\Api\Resource\Assessment;

use ApiBundle\Api\Resource\Filter;
use ApiBundle\Api\Resource\Item\ItemFilter;
use ApiBundle\Api\Resource\User\UserFilter;
use AppBundle\Common\ArrayToolkit;
use Codeages\Biz\ItemBank\Item\Service\AttachmentService;

class AssessmentFilter extends Filter
{
    protected $simpleFields = [
        'id', 'name', 'description', 'question_count', 'total_score', 'assessmentGenerateRule',
    ];

    protected $publicFields = [
        'id',
        'bank_id',
        'displayable',
        'name',
        'description',
        'total_score',
        'status',
        'item_count',
        'question_count',
        'created_user_id',
        'updated_user_id',
        'created_time',
        'updated_time',
        'sections',
        'type',
        'updated_user',
        'num',
    ];

    protected function publicFields(&$assessment)
    {
        $itemFilter = new ItemFilter();
        $assessment['description'] = $this->convertAbsoluteUrl($assessment['description']);
        if (!empty($assessment['sections'])) {
            foreach ($assessment['sections'] as &$section) {
                $itemFilter->filters($section['items']);
            }
        }

        if (!empty($assessment['updated_user'])) {
            $userFilter = new UserFilter();
            $userFilter->setMode(Filter::SIMPLE_MODE);
            $userFilter->filter($assessment['updated_user']);
            $assessment['updated_user'] = ArrayToolkit::parts($assessment['updated_user'], ['id', 'nickname', 'avatar']);
        }
    }

    protected function simpleFields(&$assessment)
    {
        $assessment['description'] = $this->convertAbsoluteUrl($assessment['description']);
    }

    public function hideAnswers($assessment)
    {
        foreach ($assessment['sections'] as &$section) {
            foreach ($section['items'] as &$item) {
                $item['analysis'] = '';
                $item['attachments'] = $this->visibleAttachments($item);
                foreach ($item['questions'] as &$question) {
                    $question['answer'] = [];
                    $question['analysis'] = '';
                    $question['attachments'] = $this->visibleAttachments($question);
                }
            }
        }

        return $assessment;
    }

    private function visibleAttachments($data)
    {
        return array_values(array_filter($data['attachments'] ?? [], function ($attachment) {
            return in_array($attachment['module'] ?? '', [AttachmentService::STEM_MODULE, AttachmentService::MATERIAL_MODULE], true);
        }));
    }
}
