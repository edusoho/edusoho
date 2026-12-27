<?php

namespace ApiBundle\Api\Resource\Homework;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use ApiBundle\Api\Resource\Assessment\AssessmentFilter;
use AppBundle\Common\ArrayToolkit;
use Biz\Activity\Constant\ActivityMediaType;
use Biz\Activity\Service\ActivityService;
use Biz\Activity\Service\HomeworkActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\Course\CourseException;
use Biz\Course\Service\CourseService;
use Biz\Task\Service\TaskService;
use Biz\Task\TaskException;
use Biz\Testpaper\HomeworkException;
use Biz\Testpaper\Service\AnswerRecordAccessService;
use Biz\Testpaper\Wrapper\AssessmentResponseWrapper;
use Biz\Testpaper\Wrapper\TestpaperWrapper;
use Codeages\Biz\ItemBank\Answer\Constant\AnswerRecordStatus;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;

class HomeworkResult extends AbstractResource
{
    public function add(ApiRequest $request, $homeworkId)
    {
        $user = $this->getCurrentUser();

        $targetType = $request->request->get('targetType');
        $targetId = $request->request->get('targetId');

        $homework = $this->getAssessmentService()->getAssessment($homeworkId);
        if (empty($homework) || '0' != $homework['displayable']) {
            throw HomeworkException::NOTFOUND_HOMEWORK();
        }

        $task = $this->getTaskService()->getTask($targetId);
        if (!$task) {
            throw TaskException::NOTFOUND_TASK();
        }

        $course = $this->getCourseService()->getCourse($task['courseId']);
        if (empty($course)) {
            throw CourseException::NOTFOUND_COURSE();
        }

        if (!$this->getCourseService()->canTakeCourse($course)) {
            throw CourseException::FORBIDDEN_TAKE_COURSE();
        }

        $activity = $this->getActivityService()->getActivity($task['activityId'], true);

        $homeworkRecord = $this->getAnswerRecordService()->getLatestAnswerRecordByAnswerSceneIdAndUserId($activity['ext']['answerSceneId'], $user['id']);

        if (empty($homeworkRecord) || AnswerRecordStatus::FINISHED == $homeworkRecord['status']) {
            if ('draft' == $homework['status']) {
                throw HomeworkException::DRAFT_HOMEWORK();
            }
            if ('closed' == $homework['status']) {
                throw HomeworkException::CLOSED_HOMEWORK();
            }

            $homeworkRecord = $this->getAnswerService()->startAnswer($activity['ext']['answerSceneId'], $homework['id'], $user['id']);
        } elseif (AnswerRecordStatus::REVIEWING == $homeworkRecord['status']) {
            throw HomeworkException::REVIEWING_HOMEWORK();
        } else {
            $homeworkRecord = $this->getAnswerService()->continueAnswer($homeworkRecord['id']);
        }
        $homework = $this->getAssessmentService()->showAssessment($homeworkRecord['assessment_id']);

        $testpaperWrapper = new TestpaperWrapper();
        $scene = $this->getAnswerSceneService()->get($homeworkRecord['answer_scene_id']);
        $questionReports = $this->getAnswerQuestionReportService()->findByAnswerRecordId($homeworkRecord['id']);
        $answerReport = $this->getAnswerReportService()->getSimple($homeworkRecord['answer_report_id']);
        $homeworkResult = $testpaperWrapper->wrapTestpaperResult($homeworkRecord, $homework, $scene, $answerReport);
        $homeworkResult['items'] = array_values($testpaperWrapper->wrapTestpaperItems($homework, $questionReports));
        $homeworkResult['courseId'] = $course['id'];

        return $homeworkResult;
    }

    public function update(ApiRequest $request, $homeworkId, $homeworkResultId)
    {
        $user = $this->getCurrentUser();

        $data = $request->request->all();
        $homeworkRecord = $this->getAnswerRecordService()->get($homeworkResultId);

        $wrapper = new AssessmentResponseWrapper();
        $assessment = $this->getAssessmentService()->showAssessment($homeworkRecord['assessment_id']);
        $assessmentResponse = $wrapper->wrap($data, $assessment, $homeworkRecord);
        $homeworkRecord = $this->getAnswerService()->submitAnswer($assessmentResponse);
        $scene = $this->getAnswerSceneService()->get($homeworkRecord['answer_scene_id']);

        if ($homeworkRecord['user_id'] != $user['id']) {
            $homeworkActivity = $this->getHomeworkActivityService()->getByAnswerSceneId($scene['id']);
            $activity = $this->getActivityService()->getByMediaIdAndMediaType($homeworkActivity['id'], 'homework');
            $course = $this->getCourseService()->tryManageCourse($activity['fromCourseId']);
        }

        if (empty($course) && $homeworkRecord['user_id'] != $user['id']) {
            throw HomeworkException::FORBIDDEN_ACCESS_HOMEWORK();
        }

        $testpaperWrapper = new TestpaperWrapper();
        $answerReport = $this->getAnswerReportService()->getSimple($homeworkRecord['answer_report_id']);

        return $testpaperWrapper->wrapTestpaperResult($homeworkRecord, $assessment, $scene, $answerReport);
    }

    public function get(ApiRequest $request, $homeworkId, $homeworkResultId)
    {
        $record = $this->getAnswerRecordAccessService()->getRecordForView($homeworkResultId);
        if (empty($record)) {
            throw HomeworkException::NOTFOUND_RESULT();
        }

        $scene = $this->getAuthorizedHomeworkScene($homeworkId, $record);
        $report = empty($record['answer_report_id']) ? [] : $this->getAnswerReportService()->getSimple($record['answer_report_id']);
        if ($report && !$this->getAnswerRecordAccessService()->isReportForRecord($record, $report)) {
            throw HomeworkException::FORBIDDEN_ACCESS_HOMEWORK();
        }

        $homework = $this->getAssessmentService()->showAssessment($record['assessment_id']);
        if (empty($homework)) {
            throw HomeworkException::NOTFOUND_HOMEWORK();
        }

        $showAnswers = $this->getAnswerRecordAccessService()->canViewAnswers($record);
        if (!$showAnswers) {
            // 在包装题干之前清空未公布的答案，填空题包装时会把答案填入题干。
            $homework = (new AssessmentFilter())->hideAnswers($homework);
        }
        $testpaperWrapper = new TestpaperWrapper();
        $questionReports = $this->getAnswerQuestionReportService()->findByAnswerRecordId($record['id']);
        $homeworkResult = $testpaperWrapper->wrapTestpaperResult($record, $homework, $scene, $report);
        $items = array_values($testpaperWrapper->wrapTestpaperItems($homework, $questionReports));
        if ($showAnswers) {
            $items = $testpaperWrapper->wrapAIAnalysis($scene['id'], $items);
        }
        $homeworkResult['items'] = $this->fillItems($items, $questionReports);
        $homeworkResult['rightRate'] = $this->getRightRate($homeworkResult['items']);

        return $homeworkResult;
    }

    private function getAuthorizedHomeworkScene($homeworkId, array $record)
    {
        $sceneId = $record['answer_scene_id'];
        $homework = $this->getHomeworkActivityService()->getByAnswerSceneId($sceneId);
        $activity = $this->getActivityService()->getActivityByAnswerSceneId($sceneId);
        if (!$this->matchesHomeworkActivity($homework, $activity, $sceneId)
            || !$this->matchesAssessment($homeworkId, $homework['assessmentId'], $record['assessment_id'])) {
            throw HomeworkException::FORBIDDEN_ACCESS_HOMEWORK();
        }

        // 批阅人已按实际课程、班级及批阅角色授权。本人查看还需保留原有课程准入检查。
        if ($this->getCurrentUser()->getId() == $record['user_id'] && !$this->getCourseService()->canTakeCourse($activity['fromCourseId'])) {
            throw CourseException::FORBIDDEN_TAKE_COURSE();
        }
        $scene = $this->getAnswerSceneService()->get($sceneId);
        if (!$scene) {
            throw HomeworkException::NOTFOUND_RESULT();
        }

        return $scene;
    }

    private function matchesHomeworkActivity($homework, $activity, $sceneId)
    {
        if (empty($homework['assessmentId']) || empty($activity['fromCourseId'])) {
            return false;
        }
        if (ActivityMediaType::HOMEWORK !== $activity['mediaType'] || $homework['answerSceneId'] != $sceneId) {
            return false;
        }

        return $activity['mediaId'] == $homework['id'];
    }

    private function matchesAssessment($requestedId, $homeworkAssessmentId, $recordAssessmentId)
    {
        if (!in_array((string) $requestedId, [(string) $homeworkAssessmentId, (string) $recordAssessmentId], true)) {
            return false;
        }
        if ($recordAssessmentId == $homeworkAssessmentId) {
            return true;
        }

        // 题目调整后的历史作答只能匹配这份作业对应的快照。
        $snapshot = $this->getAssessmentService()->getAssessmentSnapshotBySnapshotAssessmentId($recordAssessmentId);

        return $snapshot && $snapshot['snapshot_assessment_id'] == $recordAssessmentId && $snapshot['origin_assessment_id'] == $homeworkAssessmentId;
    }

    protected function getRightRate($items)
    {
        $rightNum = $num = 0;

        foreach ($items as $item) {
            ++$num;

            if (isset($item['testResult']) && 'right' == $item['testResult']['status']) {
                ++$rightNum;
            }

            if ('material' == $item['type'] && !empty($item['subs'])) {
                --$num;
                foreach ($item['subs'] as $subItem) {
                    ++$num;

                    if (isset($subItem['testResult']) && 'right' == $subItem['testResult']['status']) {
                        ++$rightNum;
                    }
                }
            }
        }

        return $num ? intval($rightNum / $num * 100 + 0.5) : 0;
    }

    protected function fillItems($items, $questionReports)
    {
        $questionReports = ArrayToolkit::index($questionReports, 'question_id');
        foreach ($items as &$item) {
            if (isset($item['subs'])) {
                foreach ($item['subs'] as &$sub) {
                    $sub['testResult'] = isset($questionReports[$sub['id']]) ? $sub['testResult'] : null;
                }
            } else {
                $item['testResult'] = isset($questionReports[$item['id']]) ? $item['testResult'] : null;
            }
        }

        return $items;
    }

    /**
     * @return TestpaperActivityService
     */
    protected function getTestpaperActivityService()
    {
        return $this->service('Activity:TestpaperActivityService');
    }

    /**
     * @return ActivityService
     */
    protected function getActivityService()
    {
        return $this->service('Activity:ActivityService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->service('Course:CourseService');
    }

    /**
     * @return TaskService
     */
    protected function getTaskService()
    {
        return $this->service('Task:TaskService');
    }

    /**
     * @return AssessmentService
     */
    protected function getAssessmentService()
    {
        return $this->service('ItemBank:Assessment:AssessmentService');
    }

    /**
     * @return AnswerRecordService
     */
    protected function getAnswerRecordService()
    {
        return $this->service('ItemBank:Answer:AnswerRecordService');
    }

    /**
     * @return AnswerReportService
     */
    protected function getAnswerReportService()
    {
        return $this->service('ItemBank:Answer:AnswerReportService');
    }

    /**
     * @return AnswerQuestionReportService
     */
    protected function getAnswerQuestionReportService()
    {
        return $this->service('ItemBank:Answer:AnswerQuestionReportService');
    }

    /**
     * @return AnswerSceneService
     */
    protected function getAnswerSceneService()
    {
        return $this->service('ItemBank:Answer:AnswerSceneService');
    }

    /**
     * @return AnswerService
     */
    protected function getAnswerService()
    {
        return $this->service('ItemBank:Answer:AnswerService');
    }

    /**
     * @return HomeworkActivityService
     */
    protected function getHomeworkActivityService()
    {
        return $this->service('Activity:HomeworkActivityService');
    }

    /**
     * @return AnswerRecordAccessService
     */
    protected function getAnswerRecordAccessService()
    {
        return $this->service('Testpaper:AnswerRecordAccessService');
    }
}
