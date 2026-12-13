<?php

namespace AppBundle\Controller\Activity;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\Paginator;
use Biz\Activity\Service\ActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\Course\Service\CourseService;
use Biz\Question\Traits\QuestionImportTrait;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Symfony\Component\HttpFoundation\Request;

class TestpaperController extends BaseActivityController implements ActivityActionInterface
{
    use QuestionImportTrait;

    public function showAction(Request $request, $activity, $preview = 0)
    {
        if ($preview) {
            return $this->previewTestpaper($activity['id'], $activity['fromCourseId']);
        }

        $user = $this->getUser();
        $testpaperActivity = $this->getTestpaperActivityService()->getActivity($activity['mediaId']);
        $testpaper = $this->getTestpaperService()->getTestpaperByIdAndType($testpaperActivity['mediaId'], $activity['mediaType']);
        $answerScene = $this->getAnswerSceneService()->get($testpaper['answerSceneId']);

        if (!$testpaper) {
            return $this->render('activity/testpaper/preview.html.twig', [
                'paper' => null,
            ]);
        }

        $testpaperResult = $this->getTestpaperService()->getUserLatelyResultByTestId($user['id'], $testpaperActivity['mediaId'], $activity['fromCourseId'], $activity['id'], $activity['mediaType']);

        if (!$testpaperResult || ('doing' == $testpaperResult['status'] && !$testpaperResult['updateTime']) || 'open' != $testpaper['status']) {
            return $this->render('activity/testpaper/show.html.twig', [
                'activity' => $activity,
                'testpaperActivity' => $testpaperActivity,
                'testpaperResult' => $testpaperResult,
                'testpaper' => $testpaper,
                'courseId' => $activity['fromCourseId'],
                'exam_mode' => $answerScene['exam_mode'],
            ]);
        } elseif ('finished' === $testpaperResult['status']) {
            return $this->forward('AppBundle:Testpaper/Testpaper:showResult', [
                'resultId' => $testpaperResult['id'],
            ]);
        }

        return $this->forward('AppBundle:Testpaper/Testpaper:doTestpaper', [
            'testId' => $testpaperActivity['mediaId'],
            'lessonId' => $activity['id'],
        ]);
    }

    public function previewAction(Request $request, $task)
    {
        return $this->previewTestpaper($task['activityId'], $task['courseId'], $task['assessmentId']);
    }

    public function previewTestpaper($id, $courseId, $assessmentId)
    {
        $activity = $this->getActivityService()->getActivity($id);
        $testpaperActivity = $this->getTestpaperActivityService()->getActivity($activity['mediaId']);
        $assessmentId = empty($assessmentId) ? $testpaperActivity['mediaId'] : $assessmentId;
        $assessment = $this->getAssessmentService()->showAssessment($assessmentId);
        $assessmentChildIds = [];
        if ('random' == $assessment['type']) {
            if ('generating' == $assessment['status']) {
                return $this->createMessageResponse('warning', '试卷生成中，请稍后再试');
            }
            $parentId = 0 == $assessment['parent_id'] ? $assessment['id'] : $assessment['parent_id'];
            $assessmentChildIds = $this->getAssessmentService()->searchAssessments(
                ['parent_id' => $parentId],
                ['id' => 'ASC'],
                0,
                PHP_INT_MAX,
                ['id']
            );

            $assessmentChildIds = array_column($assessmentChildIds, 'id');
            array_unshift($assessmentChildIds, $parentId);
        }

        return $this->render('activity/testpaper/preview.html.twig', [
            'assessment' => $this->addArrayEmphasisStyle($assessment),
            'assessmentChildIds' => $assessmentChildIds,
        ]);
    }

    public function editAction(Request $request, $id, $courseId)
    {
        $course = $this->getCourseService()->getCourse($courseId);

        $activity = $this->getActivityService()->getActivity($id);
        $testpaperActivity = $this->getTestpaperActivityService()->getActivity($activity['mediaId']);

        if ($testpaperActivity) {
            $testpaperActivity['testpaperMediaId'] = $testpaperActivity['mediaId'];
            unset($testpaperActivity['mediaId']);
        }
        $activity = array_merge($activity, $testpaperActivity);

        $testpapers = $this->findCourseTestpapers($course);

        $features = $this->container->hasParameter('enabled_features') ? $this->container->getParameter('enabled_features') : [];

        return $this->render('activity/testpaper/modal.html.twig', [
            'activity' => $activity,
            'testpapers' => $testpapers,
            'features' => $features,
            'courseId' => $activity['fromCourseId'],
            'course' => $course,
        ]);
    }

    public function createAction(Request $request, $courseId)
    {
        $course = $this->getCourseService()->getCourse($courseId);
        $testpapers = $this->findCourseTestpapers($course);

        $features = $this->container->hasParameter('enabled_features') ? $this->container->getParameter('enabled_features') : [];

        return $this->render('activity/testpaper/modal.html.twig', [
            'testpapers' => $testpapers,
            'features' => $features,
            'course' => $course,
        ]);
    }

    public function finishConditionAction(Request $request, $activity)
    {
        $testpaperActivity = $this->getTestpaperActivityService()->getActivity($activity['mediaId']);

        return $this->render('activity/testpaper/finish-condition.html.twig', [
            'testpaperActivity' => $testpaperActivity,
        ]);
    }

    public function learnDataDetailAction(Request $request, $task)
    {
        $activity = $this->getActivityService()->getActivity($task['activityId'], true);

        $memberStatus = $request->query->get('memberStatus', 'all');
        $rosterOnly = $request->query->has('memberStatus');
        $studentData = $this->createService('Course:StudentLearningDataService');

        $paginator = new Paginator(
            $request,
            $studentData->countTaskResults($task, $memberStatus, $rosterOnly),
            20
        );

        $taskResults = $studentData->searchTaskResults(
            $task,
            $memberStatus,
            $paginator->getOffsetCount(),
            $paginator->getPerPageCount(),
            $rosterOnly
        );

        $userIds = ArrayToolkit::column($taskResults, 'userId');
        $users = $this->getUserService()->findUsersByIds($userIds);
        $testpaperResults = $this->getTestpaperResults($activity, $userIds);

        return $this->render('activity/testpaper/learn-data-detail-modal.html.twig', [
            'task' => $task,
            'taskResults' => $taskResults,
            'memberStatus' => $memberStatus,
            'users' => $users,
            'testpaperResults' => $testpaperResults,
            'paginator' => $paginator,
        ]);
    }

    protected function getTestpaperResults($activity, $userIds)
    {
        $testpaperResults = [];
        $answerRecords = $this->getAnswerRecords($activity['ext']['answerScene']['id'], $userIds);

        foreach ($answerRecords as $userId => $userAnswerRecords) {
            $userFirstRecord = $userAnswerRecords[0];
            $scores = ArrayToolkit::column($userAnswerRecords, 'score');
            $testpaperResults[$userId] = [
                'usedTime' => round($userFirstRecord['used_time'] / 60, 1),
                'firstScore' => $userFirstRecord['score'],
                'maxScore' => max($scores),
            ];
        }

        return $testpaperResults;
    }

    protected function getAnswerRecords($answerSceneId, $userIds)
    {
        if (!$userIds) {
            return [];
        }
        $answerReports = $this->getAnswerReportService()->search(
            ['answer_scene_id' => $answerSceneId, 'user_ids' => $userIds],
            [],
            0,
            $this->getAnswerReportService()->count(['answer_scene_id' => $answerSceneId, 'user_ids' => $userIds]),
            ['score', 'user_id', 'answer_record_id']
        );
        $answerReports = ArrayToolkit::index($answerReports, 'answer_record_id');

        $conditions = [
            'answer_scene_id' => $answerSceneId,
            'user_ids' => $userIds,
            'status' => 'finished',
        ];
        $answerRecords = $this->getAnswerRecordService()->search(
            $conditions,
            [],
            0,
            $this->getAnswerRecordService()->count($conditions),
            ['user_id', 'used_time', 'id']
        );
        foreach ($answerRecords as &$answerRecord) {
            $answerRecord['score'] = $answerReports[$answerRecord['id']]['score'] ?? 0;
        }
        $answerRecords = ArrayToolkit::group($answerRecords, 'user_id');

        return $answerRecords;
    }

    protected function findCourseTestpapers($course)
    {
        $courseSet = $this->getCourseSetService()->getCourseSet($course['courseSetId']);
        $conditions = [
            'courseSetId' => $course['courseSetId'],
            'status' => 'open',
            'type' => 'testpaper',
        ];

        if ($courseSet['parentId'] > 0 && $courseSet['locked']) {
            $conditions['copyIdGT'] = 0;
        }

        $testpapers = $this->getTestpaperService()->searchTestpapers(
            $conditions,
            ['createdTime' => 'DESC'],
            0,
            PHP_INT_MAX
        );

        return $testpapers;
    }

    /**
     * @return ActivityService
     */
    protected function getActivityService()
    {
        return $this->createService('Activity:ActivityService');
    }

    /**
     * @return TestpaperService
     */
    protected function getTestpaperService()
    {
        return $this->createService('Testpaper:TestpaperService');
    }

    /**
     * @return AnswerSceneService
     */
    protected function getAnswerSceneService()
    {
        return $this->createService('ItemBank:Answer:AnswerSceneService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }

    protected function getCourseSetService()
    {
        return $this->createService('Course:CourseSetService');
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
     * @return AnswerRecordService
     */
    protected function getAnswerRecordService()
    {
        return $this->createService('ItemBank:Answer:AnswerRecordService');
    }

    /**
     * @return AnswerReportService
     */
    protected function getAnswerReportService()
    {
        return $this->createService('ItemBank:Answer:AnswerReportService');
    }
}
