<?php

namespace ApiBundle\Api\Resource\AnswerRecord;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\Testpaper\Service\AnswerRecordAccessService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;

class AnswerRecordSubmitList extends AbstractResource
{
    public function search(ApiRequest $request, $recordId)
    {
        $answerRecord = $this->getAnswerRecordAccessService()->getRecordForView($recordId);
        if (empty($answerRecord)) {
            return (object) [];
        }

        return $this->getAnswerReportService()->search(
            [
                'user_id' => $answerRecord['user_id'],
                'assessment_id' => $answerRecord['assessment_id'],
                'answer_scene_id' => $answerRecord['answer_scene_id'],
                'exclude_id' => $request->query->get('hasSelf', 0) ? -1 : $answerRecord['answer_report_id'],
            ],
            ['id' => 'ASC'],
            0,
            PHP_INT_MAX
        );
    }

    /**
     * @return AnswerReportService
     */
    protected function getAnswerReportService()
    {
        return $this->service('ItemBank:Answer:AnswerReportService');
    }

    /**
     * @return AnswerRecordAccessService
     */
    protected function getAnswerRecordAccessService()
    {
        return $this->service('Testpaper:AnswerRecordAccessService');
    }
}
