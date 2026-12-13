<?php

namespace Codeages\Biz\ItemBank\Assessment\Event;

use Codeages\Biz\Framework\Event\Event;
use Codeages\Biz\Framework\Event\EventSubscriber;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentSectionItemService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Service\ItemService;
use Codeages\Biz\ItemBank\Item\Type\MaterialItem;

class AssessmentEventSubscriber extends EventSubscriber
{
    public static function getSubscribedEvents()
    {
        return [
            'item.update' => 'onItemUpdate',
            'item.delete' => 'onItemDelete',
            'item.batchDelete' => 'onItemBatchDelete',
            'assessment.before_update' => 'onAssessmentBeforeUpdate',
        ];
    }

    public function onItemUpdate(Event $event)
    {
        $item = $event->getSubject();
        if (MaterialItem::TYPE != $item['type']) {
            return;
        }
        $originItem = $event->getArgument('originItem');
        $questions = $this->getItemService()->searchQuestions(['item_id' => $item['id']], [], 0, PHP_INT_MAX, ['id']);
        $deletedQuestionIds = array_diff(array_column($originItem['questions'], 'id'), array_column($questions, 'id'));
        if (empty($deletedQuestionIds)) {
            return;
        }
        $assessments = $this->getAssessmentService()->searchAssessments(['bank_id' => $item['bank_id'], 'displayable' => 1], [], 0, PHP_INT_MAX, ['id']);
        if (empty($assessments)) {
            return;
        }
        $sectionItems = $this->getAssessmentSectionItemService()->searchAssessmentSectionItems(
            ['assessmentIds' => array_column($assessments, 'id'), 'item_ids' => [$item['id']]],
            [],
            0,
            PHP_INT_MAX
        );
        $sectionItems = array_filter($sectionItems, function ($sectionItem) use ($deletedQuestionIds) {
            return !empty(array_intersect(array_column($sectionItem['score_rule'], 'question_id'), $deletedQuestionIds));
        });
        if (empty($sectionItems)) {
            return;
        }
        $assessmentIds = array_values(array_unique(array_column($sectionItems, 'assessment_id')));
        $assessmentSnapshots = $this->getAssessmentService()->createAssessmentSnapshotsIncludeSectionsAndItems($assessmentIds);
        $this->getAnswerRecordService()->replaceAssessmentsWithSnapshotAssessments($assessmentSnapshots);
        $this->getAnswerReportService()->replaceAssessmentsWithSnapshotAssessments($assessmentSnapshots);
        $this->getAssessmentService()->deleteAssessmentQuestions($sectionItems, $deletedQuestionIds);
    }

    public function onItemDelete(Event $event)
    {
        $item = $event->getSubject();
        $this->processOnItemsDelete($item['bank_id'], [$item]);
    }

    public function onItemBatchDelete(Event $event)
    {
        $deleteItems = $event->getSubject();
        $this->processOnItemsDelete(current($deleteItems)['bank_id'], $deleteItems);
    }

    private function processOnItemsDelete($bankId, $deleteItems)
    {
        $assessments = $this->getAssessmentService()->searchAssessments(['bank_id' => $bankId, 'displayable' => 1], [], 0, PHP_INT_MAX, ['id']);
        if (empty($assessments)) {
            return;
        }
        $toDeleteSectionItems = $this->getAssessmentSectionItemService()->searchAssessmentSectionItems(
            ['assessmentIds' => array_column($assessments, 'id'), 'item_ids' => array_column($deleteItems, 'id')],
            [],
            0,
            PHP_INT_MAX,
            ['id', 'assessment_id', 'section_id', 'score', 'question_count']
        );
        if (empty($toDeleteSectionItems)) {
            return;
        }
        $assessmentSnapshots = $this->getAssessmentService()->createAssessmentSnapshotsIncludeSectionsAndItems(array_column($toDeleteSectionItems, 'assessment_id'));
        $this->getAnswerRecordService()->replaceAssessmentsWithSnapshotAssessments($assessmentSnapshots);
        $this->getAnswerReportService()->replaceAssessmentsWithSnapshotAssessments($assessmentSnapshots);
        $this->getAssessmentService()->modifyAssessmentsAndSectionsWithToDeleteSectionItems($toDeleteSectionItems);
        $this->getAssessmentSectionItemService()->deleteAssessmentSectionItems($toDeleteSectionItems);
    }

    public function onAssessmentBeforeUpdate(Event $event)
    {
        $answerRecord = $this->getAnswerRecordService()->countByAssessmentId($event->getSubject());
        if (empty($answerRecord)) {
            return;
        }
        $assessmentSnapshots = $this->getAssessmentService()->createAssessmentSnapshotsIncludeSectionsAndItems([$event->getSubject()]);
        $this->getAnswerRecordService()->replaceAssessmentsWithSnapshotAssessments($assessmentSnapshots);
        $this->getAnswerReportService()->replaceAssessmentsWithSnapshotAssessments($assessmentSnapshots);
    }

    /**
     * @return AssessmentService
     */
    private function getAssessmentService()
    {
        return $this->getBiz()->service('ItemBank:Assessment:AssessmentService');
    }

    /**
     * @return AssessmentSectionItemService
     */
    private function getAssessmentSectionItemService()
    {
        return $this->getBiz()->service('ItemBank:Assessment:AssessmentSectionItemService');
    }

    /**
     * @return AnswerRecordService
     */
    private function getAnswerRecordService()
    {
        return $this->getBiz()->service('ItemBank:Answer:AnswerRecordService');
    }

    /**
     * @return AnswerReportService
     */
    private function getAnswerReportService()
    {
        return $this->getBiz()->service('ItemBank:Answer:AnswerReportService');
    }

    /**
     * @return ItemService
     */
    private function getItemService()
    {
        return $this->getBiz()->service('ItemBank:Item:ItemService');
    }
}
