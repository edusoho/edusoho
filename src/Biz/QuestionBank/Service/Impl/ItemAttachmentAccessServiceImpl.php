<?php

namespace Biz\QuestionBank\Service\Impl;

use Biz\Activity\Constant\ActivityMediaType;
use Biz\Activity\Service\ActivityService;
use Biz\Activity\Service\ExerciseActivityService;
use Biz\Activity\Service\HomeworkActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\BaseService;
use Biz\Course\CourseException;
use Biz\Course\Service\CourseService;
use Biz\QuestionBank\Service\ItemAttachmentAccessService;
use Biz\QuestionBank\Service\QuestionBankService;
use Biz\System\Service\SettingService;
use Biz\Testpaper\Service\AnswerRecordAccessService;
use Codeages\Biz\ItemBank\Answer\Constant\AnswerRecordStatus;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentSectionItemService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Dao\AttachmentDao;
use Codeages\Biz\ItemBank\Item\Service\AttachmentService;
use Codeages\Biz\ItemBank\Item\Service\ItemService;

class ItemAttachmentAccessServiceImpl extends BaseService implements ItemAttachmentAccessService
{
    public function canDelete($id, array $context)
    {
        if (!$this->getCurrentUser()->isLogin() || !$this->validId($id)) {
            return false;
        }
        foreach ($context as $value) {
            if (!$this->validId($value)) {
                return false;
            }
        }

        $file = $this->getAttachmentService()->getAttachment($id);
        if (!$file || empty($file['global_id']) || 'finish' !== $file['status']) {
            return false;
        }
        if (!$this->canRemoveAttachment($file, $context)) {
            return false;
        }

        // 删除服务会一并删除云文件，仍有其他引用时不能执行。
        return 1 === (int) $this->getAttachmentDao()->count(['globalId' => $file['global_id']]);
    }

    private function canRemoveAttachment(array $file, array $context)
    {
        if (empty($file['target_type']) && empty($file['target_id'])) {
            return 1 === count($context) && $this->canReadDraft($file, $context);
        }
        if (AttachmentService::ANSWER_TYPE === $file['target_type']) {
            if (empty($context['answerRecordId']) || $file['created_user_id'] != $this->getCurrentUser()->getId()) {
                return false;
            }
            $record = $this->getSubmissionRecord($file, $context);

            return $this->isUploaderAnswering($record, $file['created_user_id']);
        }
        if (empty($file['target_id']) || !in_array($file['target_type'], [AttachmentService::ITEM_TYPE, AttachmentService::QUESTION_TYPE], true)) {
            return false;
        }
        if (isset($context['answerRecordId'])) {
            return false;
        }

        $item = $this->getAttachmentItem($file);
        if (empty($item['bank_id'])) {
            return false;
        }

        return $this->canManageItemBank($item['bank_id']);
    }

    public function getForRead($id, array $context, $download)
    {
        if (!$this->getCurrentUser()->isLogin() || !$this->validId($id)) {
            return null;
        }
        $preview = $context['coursePreview'] ?? null;
        unset($context['coursePreview']);
        foreach ($context as $value) {
            if (!$this->validId($value)) {
                return null;
            }
        }

        $file = $this->getAttachmentService()->getAttachment($id);
        if (!$file || 'finish' !== $file['status'] || empty($file['global_id'])) {
            return null;
        }
        if (!$this->canRead($file, $context, $preview)) {
            return null;
        }
        if ($download) {
            $setting = $this->getSettingService()->get('question_bank_attachment_setting', []);
            if (isset($setting['enable']) && '1' !== (string) $setting['enable']) {
                return null;
            }
        }

        return $file;
    }

    private function validId($id)
    {
        return (is_string($id) || is_int($id)) && false !== filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    private function getAttachmentItem(array $file, $record = null)
    {
        // 历史答卷可以引用已归档的题目，后续必须核实它在该次试卷内。
        if (AttachmentService::QUESTION_TYPE === $file['target_type']) {
            $questionId = $file['target_id'];
            $question = $record ? $this->getItemService()->getQuestionIncludeDeleted($questionId) : $this->getItemService()->getQuestion($questionId);
            if (empty($question['item_id'])) {
                return null;
            }
            $itemId = $question['item_id'];
        } elseif (AttachmentService::ITEM_TYPE === $file['target_type']) {
            $itemId = $file['target_id'];
        } else {
            return null;
        }

        return $record ? $this->getItemService()->getItemIncludeDeleted($itemId) : $this->getItemService()->getItem($itemId);
    }

    private function canRead(array $file, array $context, $preview)
    {
        if (null !== $preview && ($context || !in_array($file['target_type'], [AttachmentService::ITEM_TYPE, AttachmentService::QUESTION_TYPE], true))) {
            return false;
        }
        if (empty($file['target_id']) && empty($file['target_type'])) {
            return $this->canReadDraft($file, $context);
        }
        if (empty($file['target_id'])) {
            return false;
        }
        if (AttachmentService::ANSWER_TYPE === $file['target_type']) {
            return (bool) $this->getSubmissionRecord($file, $context);
        }
        if (!in_array($file['module'], [AttachmentService::MATERIAL_MODULE, AttachmentService::STEM_MODULE, AttachmentService::ANALYSIS_MODULE], true)) {
            return false;
        }

        $record = null;
        if (isset($context['answerRecordId'])) {
            $record = $this->getVisibleRecord($context['answerRecordId']);
            if (!$record || (isset($context['answerSceneId']) && $record['answer_scene_id'] != $context['answerSceneId'])) {
                return false;
            }
        }
        $item = $this->getAttachmentItem($file, $record);
        $itemId = $item['id'] ?? null;
        $questionId = AttachmentService::QUESTION_TYPE === $file['target_type'] ? $file['target_id'] : null;
        if (empty($item['bank_id'])) {
            return false;
        }
        // 答题时以实际下发的卷和题目为准，不能通过题库身份扩大本次答题的可见范围。
        if ($record) {
            if (!$this->inAssessment($record['assessment_id'], $itemId, $questionId)) {
                return false;
            }

            return AttachmentService::ANALYSIS_MODULE !== $file['module']
                || $this->getAnswerRecordAccessService()->canViewAnswers($record);
        }

        if (null !== $preview) {
            return $this->canReadCoursePreview($preview, $file, $item, $questionId);
        }

        if (isset($context['answerSceneId'])) {
            return $this->canReadScene($context['answerSceneId'], $itemId, $questionId);
        }

        return $this->canManageItemBank($item['bank_id']);
    }

    private function canManageItemBank($bankId)
    {
        $bank = $this->getQuestionBankService()->getQuestionBankByItemBankId($bankId);

        return !empty($bank['id']) && $this->getQuestionBankService()->canManageBank($bank['id']);
    }

    private function canReadCoursePreview(array $preview, array $file, array $item, $questionId)
    {
        if (!$this->matchesPreviewAttachment($preview, $file, $item['id'], $questionId)) {
            return false;
        }

        $activity = $this->getActivityService()->getActivity($preview['activityId']);
        if (!$this->matchesPreviewActivity($preview, $activity)) {
            return false;
        }
        if (!$this->getCourseService()->hasCourseManagerRole($activity['fromCourseId'])) {
            return false;
        }

        // A range request needs the current media binding, not a full preview of the activity.
        if (ActivityMediaType::EXERCISE === $activity['mediaType']) {
            $exercise = $this->getExerciseActivityService()->getActivity($activity['mediaId']);

            return !empty($preview['draw']) && $item['bank_id'] == ($exercise['drawCondition']['range']['bank_id'] ?? null)
                && $preview['draw'] === hash('sha256', json_encode($exercise['drawCondition']));
        }

        $assessmentId = $preview['assessmentId'];
        if (ActivityMediaType::HOMEWORK === $activity['mediaType']) {
            $homework = $this->getHomeworkActivityService()->get($activity['mediaId']);
            $matches = !empty($homework['assessmentId']) && $assessmentId == $homework['assessmentId'];
        } elseif (ActivityMediaType::TESTPAPER === $activity['mediaType']) {
            $exam = $this->getTestpaperActivityService()->getActivity($activity['mediaId']);
            $matches = !empty($exam['mediaId']) && $this->matchesTestpaper($exam['mediaId'], $assessmentId);
        } else {
            return false;
        }

        return $matches && $this->inAssessment($assessmentId, $item['id'], $questionId);
    }

    private function matchesPreviewAttachment(array $preview, array $file, $itemId, $questionId)
    {
        if ($preview['fileId'] != $file['id'] || $preview['module'] !== $file['module']) {
            return false;
        }

        return $preview['itemId'] == $itemId && ($preview['questionId'] ?? null) == $questionId;
    }

    private function matchesPreviewActivity(array $preview, $activity)
    {
        if (empty($activity['fromCourseId']) || $activity['fromCourseId'] != $preview['courseId']) {
            return false;
        }

        return $activity['mediaType'] === $preview['mediaType'] && $activity['mediaId'] == $preview['mediaId'];
    }

    private function matchesTestpaper($assignedId, $assessmentId)
    {
        if ($assignedId == $assessmentId) {
            return true;
        }
        $assigned = $this->getAssessmentService()->getAssessment($assignedId);
        if (!$assigned || 'random' !== $assigned['type']) {
            return false;
        }
        $selected = $this->getAssessmentService()->getAssessment($assessmentId);

        return $selected && 'random' === $selected['type']
            && ($assigned['parent_id'] ?: $assigned['id']) == ($selected['parent_id'] ?: $selected['id']);
    }

    private function isUploaderAnswering($record, $uploaderId)
    {
        if (!$record || $record['user_id'] != $uploaderId) {
            return false;
        }

        return AnswerRecordStatus::DOING === $record['status'];
    }

    private function canReadDraft(array $file, array $context)
    {
        if ($file['created_user_id'] != $this->getCurrentUser()->getId()) {
            return false;
        }
        if (isset($context['answerRecordId'])) {
            $record = $this->getVisibleRecord($context['answerRecordId']);

            return $this->isUploaderAnswering($record, $file['created_user_id']);
        }
        $bank = null;
        if (isset($context['itemBankId'])) {
            $bank = $this->getQuestionBankService()->getQuestionBankByItemBankId($context['itemBankId']);
        } elseif (isset($context['bankId'])) {
            $bank = $this->getQuestionBankService()->getQuestionBank($context['bankId']);
        }

        return !empty($bank['id']) && $this->getQuestionBankService()->canManageBank($bank['id']);
    }

    private function getSubmissionRecord(array $file, array $context)
    {
        if (AttachmentService::ANSWER_MODULE !== $file['module']) {
            return null;
        }
        // 作答文件挂在逐题报告上，不能把 target_id 当成答题记录 ID。
        $reports = $this->getAnswerQuestionReportService()->findByIds([$file['target_id']]);
        $report = $reports[$file['target_id']] ?? null;
        if (empty($report['answer_record_id'])) {
            return null;
        }
        if (isset($context['answerRecordId']) && $context['answerRecordId'] != $report['answer_record_id']) {
            return null;
        }
        $record = $this->getVisibleRecord($report['answer_record_id']);
        if (!$record || $record['assessment_id'] != $report['assessment_id']) {
            return null;
        }

        if (isset($context['answerSceneId']) && $context['answerSceneId'] != $record['answer_scene_id']) {
            return null;
        }

        return $record;
    }

    private function getVisibleRecord($recordId)
    {
        $record = $this->getAnswerRecordService()->get($recordId);

        return $record && $this->getAnswerRecordAccessService()->canViewRecord($record) ? $record : null;
    }

    private function inAssessment($assessmentId, $itemId, $questionId)
    {
        $section = $this->getAssessmentSectionItemService()->getItemByAssessmentIdAndItemId($assessmentId, $itemId);

        return $section && (null === $questionId
            || in_array((int) $questionId, array_map('intval', array_column($section['question_scores'] ?? [], 'question_id')), true));
    }

    private function canReadScene($sceneId, $itemId, $questionId)
    {
        $activity = $this->getActivityService()->getActivityByAnswerSceneId($sceneId);
        if (empty($activity['fromCourseId'])) {
            return false;
        }
        try {
            $this->getCourseService()->tryManageCourse($activity['fromCourseId']);
        } catch (CourseException $e) {
            return false;
        }
        $loaded = $this->getActivityService()->getActivity($activity['id'], true);
        $ext = $loaded['ext'] ?? [];
        $assessmentId = $ext['testpaper']['id'] ?? $ext['assessment']['id'] ?? null;

        return $assessmentId && $sceneId == ($ext['answerSceneId'] ?? null)
            && $this->inAssessment($assessmentId, $itemId, $questionId);
    }

    /**
     * @return AttachmentDao
     */
    protected function getAttachmentDao()
    {
        return $this->createDao('ItemBank:Item:AttachmentDao');
    }

    /**
     * @return AttachmentService
     */
    protected function getAttachmentService()
    {
        return $this->createService('ItemBank:Item:AttachmentService');
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    /**
     * @return ItemService
     */
    protected function getItemService()
    {
        return $this->createService('ItemBank:Item:ItemService');
    }

    /**
     * @return AnswerRecordAccessService
     */
    protected function getAnswerRecordAccessService()
    {
        return $this->createService('Testpaper:AnswerRecordAccessService');
    }

    /**
     * @return QuestionBankService
     */
    protected function getQuestionBankService()
    {
        return $this->createService('QuestionBank:QuestionBankService');
    }

    /**
     * @return ActivityService
     */
    protected function getActivityService()
    {
        return $this->createService('Activity:ActivityService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }

    /**
     * @return ExerciseActivityService
     */
    protected function getExerciseActivityService()
    {
        return $this->createService('Activity:ExerciseActivityService');
    }

    /**
     * @return HomeworkActivityService
     */
    protected function getHomeworkActivityService()
    {
        return $this->createService('Activity:HomeworkActivityService');
    }

    /**
     * @return TestpaperActivityService
     */
    protected function getTestpaperActivityService()
    {
        return $this->createService('Activity:TestpaperActivityService');
    }

    /**
     * @return AssessmentService
     */
    protected function getAssessmentService()
    {
        return $this->createService('ItemBank:Assessment:AssessmentService');
    }

    /**
     * @return AnswerQuestionReportService
     */
    protected function getAnswerQuestionReportService()
    {
        return $this->createService('ItemBank:Answer:AnswerQuestionReportService');
    }

    /**
     * @return AnswerRecordService
     */
    protected function getAnswerRecordService()
    {
        return $this->createService('ItemBank:Answer:AnswerRecordService');
    }

    /**
     * @return AssessmentSectionItemService
     */
    protected function getAssessmentSectionItemService()
    {
        return $this->createService('ItemBank:Assessment:AssessmentSectionItemService');
    }
}
