<?php

namespace ApiBundle\Api\Resource\AnswerRecord;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\System\Service\LogService;
use Biz\Testpaper\Service\AnswerRecordAccessService;
use Biz\Testpaper\TestpaperException;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerService;
use Codeages\Biz\ItemBank\Item\AnswerMode\TextAnswerMode;
use Codeages\Biz\ItemBank\Item\Service\ItemService;

class AnswerRecordFillAnswer extends AbstractResource
{
    public function add(ApiRequest $request, $recordId)
    {
        $answerRecord = $this->getAnswerRecordService()->get($recordId);
        if (empty($answerRecord)) {
            return false;
        }
        if (!$this->getAnswerRecordAccessService()->canCorrectResult($answerRecord)) {
            throw TestpaperException::FORBIDDEN_ACCESS_TESTPAPER();
        }
        $answerData = $request->request->all();
        if (!$this->isFillQuestionForRecord($answerRecord, $answerData)) {
            return false;
        }

        $result = $this->getAnswerService()->reviseFillAnswer($recordId, $answerData);
        if ($result) {
            $this->getLogService()->info('course', 'revise-fill-answer', '修改了学员填空题得分', [
                'answerRecordId' => $recordId,
                'userId' => $this->getCurrentUser()->getId(),
                'data' => $answerData,
            ]);
        }

        return (bool) $result;
    }

    private function isFillQuestionForRecord(array $record, array $data)
    {
        if (!$this->isValidCorrection($data)) {
            return false;
        }
        if (!$this->hasQuestionReport($record, $data)) {
            return false;
        }

        $question = $this->getItemService()->getQuestionIncludeDeleted($data['question_id']);
        if (!$question || TextAnswerMode::NAME !== $question['answer_mode']) {
            return false;
        }

        return !array_diff_key($data['answer'], $question['answer']);
    }

    private function isValidCorrection(array $data)
    {
        if (empty($data['answer']) || !is_array($data['answer'])) {
            return false;
        }

        foreach (['question_id', 'item_id'] as $key) {
            $id = $data[$key] ?? null;
            if (!is_scalar($id) || !ctype_digit((string) $id)) {
                return false;
            }
        }

        return true;
    }

    private function hasQuestionReport(array $record, array $data)
    {
        $report = $this->getAnswerQuestionReportService()->getByAnswerRecordIdAndQuestionId($record['id'], $data['question_id']);
        if (!$report || $report['item_id'] != $data['item_id']) {
            return false;
        }

        return $report['assessment_id'] == $record['assessment_id'];
    }

    /**
     * @return AnswerQuestionReportService
     */
    protected function getAnswerQuestionReportService()
    {
        return $this->service('ItemBank:Answer:AnswerQuestionReportService');
    }

    /**
     * @return ItemService
     */
    protected function getItemService()
    {
        return $this->service('ItemBank:Item:ItemService');
    }

    /**
     * @return LogService
     */
    protected function getLogService()
    {
        return $this->service('System:LogService');
    }

    /**
     * @return AnswerService
     */
    protected function getAnswerService()
    {
        return $this->service('ItemBank:Answer:AnswerService');
    }

    /**
     * @return AnswerRecordAccessService
     */
    protected function getAnswerRecordAccessService()
    {
        return $this->service('Testpaper:AnswerRecordAccessService');
    }

    protected function getAnswerRecordService()
    {
        return $this->service('ItemBank:Answer:AnswerRecordService');
    }
}
