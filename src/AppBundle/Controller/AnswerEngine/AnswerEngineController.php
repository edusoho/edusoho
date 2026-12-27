<?php

namespace AppBundle\Controller\AnswerEngine;

use AppBundle\Controller\BaseController;
use Biz\Course\Service\MemberService;
use Biz\Testpaper\Service\AnswerRecordAccessService;
use Biz\User\UserException;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class AnswerEngineController extends BaseController
{
    public function doAction(Request $request, $answerRecordId, $submitGotoUrl, $saveGotoUrl, $showHeader = 0, $showSaveProgressBtn = 1, $returnUrl = '', $contract = [])
    {
        // 修复当课程包含模拟考试，答题会出现两个签署弹窗
        if (!str_contains($request->getUri(), 'module')) {
            $contract['sign'] = 'no';
        }

        return $this->render('answer-engine/answer.html.twig', [
            'answerRecord' => $this->getAnswerRecordService()->get($answerRecordId),
            'submitGotoUrl' => $submitGotoUrl,
            'saveGotoUrl' => $saveGotoUrl,
            'showHeader' => $showHeader,
            'showSaveProgressBtn' => $showSaveProgressBtn,
            'returnUrl' => $returnUrl,
            'contract' => $contract,
        ]);
    }

    public function messageAction($message, $returnUrl, $showHeader = 1)
    {
        return $this->render('answer-engine/message.html.twig', [
            'message' => $message,
            'returnUrl' => $returnUrl,
            'showHeader' => $showHeader,
        ]);
    }

    public function reportAction(Request $request, $answerRecordId, $restartUrl, $answerShow = 'show', $collect = true, $options = [])
    {
        return $this->render('answer-engine/report.html.twig', [
            'answerRecordId' => $answerRecordId,
            'restartUrl' => $restartUrl,
            'answerShow' => $answerShow,
            'collect' => true === $collect ? 1 : 0,
            'showDoAgainBtn' => isset($options['showDoAgainBtn']) ? $options['showDoAgainBtn'] : 1,
            'submitReturnUrl' => isset($options['submitReturnUrl']) ? $options['submitReturnUrl'] : '',
            'returnUrl' => $options['returnUrl'] ?? '',
            'assessmentStatus' => $options['assessmentStatus'] ?? '',
        ]);
    }

    public function assessmentResultAction(Request $request, $answerRecordId)
    {
        return $this->render('answer-engine/assessment-result.html.twig', [
            'answerRecordId' => $answerRecordId,
        ]);
    }

    public function reviewSaveAction(Request $request)
    {
        $reviewReport = json_decode($request->getContent(), true);
        $reportId = $reviewReport['report_id'] ?? null;
        if (!$this->getCurrentUser()->isLogin() || !$this->isValidReportId($reportId)) {
            throw UserException::PERMISSION_DENIED();
        }
        $report = $this->getAnswerReportService()->getSimple($reportId);
        if (empty($report['answer_record_id'])) {
            throw UserException::PERMISSION_DENIED();
        }
        $record = $this->getAnswerRecordService()->get($report['answer_record_id']);
        if (!$record || !$this->getAnswerRecordAccessService()->canReviewRecord($record, $report)) {
            throw UserException::PERMISSION_DENIED();
        }

        $reviewReport = $this->getAnswerService()->review($reviewReport);

        return $this->createJsonResponse($reviewReport);
    }

    private function isValidReportId($id)
    {
        if (!is_int($id) && !is_string($id)) {
            return false;
        }

        return false !== filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    public function reviewAnswerAction(Request $request, $answerRecordId, $successGotoUrl, $successContinueGotoUrl = '', $role = 'teacher', $saveGotoUrl = '')
    {
        $answerRecord = $this->getAnswerRecordService()->get($answerRecordId);
        if (empty($answerRecord['answer_report_id'])) {
            throw UserException::PERMISSION_DENIED();
        }
        $report = $this->getAnswerReportService()->getSimple($answerRecord['answer_report_id']);
        if (!$this->getAnswerRecordAccessService()->canReviewRecord($answerRecord, $report)) {
            throw UserException::PERMISSION_DENIED();
        }
        $activity = $this->getActivityService()->getActivityByAnswerSceneId($answerRecord['answer_scene_id']);

        $goBackUrl = $saveGotoUrl;

        if (!empty($activity)) {
            $goBackUrl = $this->generateUrl('course_manage_testpaper_result_list', ['id' => $activity['fromCourseId'], 'testpaperId' => $answerRecord['assessment_id'], 'activityId' => $activity['id'], 'status' => 'reviewing'], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return $this->render('answer-engine/review.html.twig', [
            'assessment' => $this->getAssessmentService()->showAssessment($answerRecord['assessment_id']),
            'successGotoUrl' => $this->filterRedirectUrl($successGotoUrl),
            'successContinueGotoUrl' => $this->filterRedirectUrl($successContinueGotoUrl),
            'answerRecordId' => $answerRecordId,
            'role' => $role,
            'activity' => $activity,
            'goBackUrl' => $this->filterRedirectUrl($goBackUrl),
        ]);
    }

    public function sceneReportAction(Request $request, $assessmentId, $answerSceneId)
    {
        $answerSceneReport = $this->getAnswerSceneService()->getAnswerSceneReport($answerSceneId);
        $assessment = $this->getAssessmentService()->showAssessment($assessmentId);

        return $this->render('answer-engine/scene-report.html.twig', [
            'answerSceneReport' => $answerSceneReport,
            'assessment' => $assessment,
            'answerScene' => $this->getAnswerSceneService()->get($answerSceneId),
        ]);
    }

    /**
     * @return AnswerService
     */
    protected function getAnswerService()
    {
        return $this->createService('ItemBank:Answer:AnswerService');
    }

    /**
     * @return AnswerRecordService
     */
    protected function getAnswerRecordService()
    {
        return $this->createService('ItemBank:Answer:AnswerRecordService');
    }

    /**
     * @return AssessmentService
     */
    protected function getAssessmentService()
    {
        return $this->createService('ItemBank:Assessment:AssessmentService');
    }

    /**
     * @return AnswerSceneService
     */
    protected function getAnswerSceneService()
    {
        return $this->createService('ItemBank:Answer:AnswerSceneService');
    }

    protected function getActivityService()
    {
        return $this->createService('Activity:ActivityService');
    }

    /**
     * @return \Codeages\Biz\ItemBank\Answer\Service\AnswerReportService
     */
    protected function getAnswerReportService()
    {
        return $this->createService('ItemBank:Answer:AnswerReportService');
    }

    /**
     * @return MemberService
     */
    protected function getCourseMemberService()
    {
        return $this->createService('Course:MemberService');
    }

    /**
     * @return AnswerRecordAccessService
     */
    protected function getAnswerRecordAccessService()
    {
        return $this->createService('Testpaper:AnswerRecordAccessService');
    }
}
