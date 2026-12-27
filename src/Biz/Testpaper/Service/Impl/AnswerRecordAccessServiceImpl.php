<?php

namespace Biz\Testpaper\Service\Impl;

use Biz\Activity\Constant\ActivityMediaType;
use Biz\Activity\Service\ActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\Activity\Type\Testpaper;
use Biz\BaseService;
use Biz\Classroom\Service\ClassroomService;
use Biz\Common\CommonException;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MemberService as CourseMemberService;
use Biz\Review\Service\ReviewService;
use Biz\System\Service\SettingService;
use Biz\Testpaper\Service\AnswerRecordAccessService;
use Biz\Testpaper\TestpaperException;
use Codeages\Biz\ItemBank\Answer\Constant\AnswerRecordStatus;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;

class AnswerRecordAccessServiceImpl extends BaseService implements AnswerRecordAccessService
{
    const READS_PER_MINUTE = 120;

    public function getRecordForView($recordId)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin()) {
            throw TestpaperException::FORBIDDEN_ACCESS_TESTPAPER();
        }

        $limiter = $this->getViewRateLimiter();
        if (0 === $limiter->check($user->getId())) {
            throw CommonException::FORBIDDEN_FREQUENT_OPERATION();
        }

        $record = $this->getAnswerRecordService()->get($recordId);
        if (!$record || !$this->canViewRecord($record)) {
            $this->getLogger()->warning('answer_record.view_denied', [
                'userId' => $user->getId(),
                'recordId' => (int) $recordId,
                'reason' => $record ? 'forbidden' : 'not_found',
            ]);
            if ($record) {
                throw TestpaperException::FORBIDDEN_ACCESS_TESTPAPER();
            }
        }

        return $record;
    }

    public function isReportForRecord(array $record, $report)
    {
        if (empty($report)) {
            return false;
        }
        if ($report['answer_record_id'] != $record['id']) {
            return false;
        }
        if ($report['user_id'] != $record['user_id']) {
            return false;
        }
        if ($report['answer_scene_id'] != $record['answer_scene_id']) {
            return false;
        }

        return $report['assessment_id'] == $record['assessment_id'];
    }

    public function canCorrectResult(array $record)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin() || $user->getId() == $record['user_id']) {
            return false;
        }
        if (AnswerRecordStatus::FINISHED !== $record['status'] || empty($record['answer_report_id'])) {
            return false;
        }
        $report = $this->getAnswerReportService()->getSimple($record['answer_report_id']);
        if (!$this->isReportForRecord($record, $report)) {
            return false;
        }

        return $this->canReviewScene($record['answer_scene_id'], [ActivityMediaType::TESTPAPER, ActivityMediaType::HOMEWORK]);
    }

    public function canViewRecord(array $record)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin() || empty($record['user_id'])) {
            return false;
        }
        if (empty($record['answer_scene_id']) || empty($record['assessment_id'])) {
            return false;
        }
        if ($user->getId() == $record['user_id']) {
            return true;
        }
        if (!in_array($record['status'], [AnswerRecordStatus::REVIEWING, AnswerRecordStatus::FINISHED], true)) {
            return false;
        }

        return $this->canReviewScene($record['answer_scene_id']);
    }

    private function canReviewScene($sceneId, array $allowedTypes = [])
    {
        $user = $this->getCurrentUser();
        // 复制课程可共用同一份试卷，必须按实际答题场次查课程。
        $activity = $this->getActivityService()->getActivityByAnswerSceneId($sceneId);
        if (empty($activity['fromCourseId'])) {
            return false;
        }
        if ($allowedTypes && !in_array($activity['mediaType'], $allowedTypes, true)) {
            return false;
        }
        $course = $this->getCourseService()->getCourse($activity['fromCourseId']);
        if (empty($course)) {
            return false;
        }
        if ($this->canManageCourseContent()) {
            return true;
        }
        $member = $this->getCourseMemberService()->getCourseMember($course['id'], $user->getId());
        $roles = ActivityMediaType::EXERCISE === $activity['mediaType'] ? ['teacher'] : ['teacher', 'assistant'];
        if ($member && empty($member['locked']) && in_array($member['role'], $roles, true)) {
            return true;
        }
        if (empty($course['parentId'])) {
            // 普通计划调整授课教师后，仍有教师资格的创建者可以继续批阅考试和作业。
            return !$member && in_array($activity['mediaType'], [ActivityMediaType::TESTPAPER, ActivityMediaType::HOMEWORK], true)
                && $this->isReviewingCreator($course);
        }

        return $this->canReviewInClassroom($course['id']);
    }

    public function canReviewRecord(array $record, $report)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin() || AnswerRecordStatus::REVIEWING !== $record['status']) {
            return false;
        }
        if (empty($report['id']) || $report['id'] != $record['answer_report_id']) {
            return false;
        }
        if (!$this->isReportForRecord($record, $report)) {
            return false;
        }
        if ($user->getId() == $record['user_id']) {
            return $this->getReviewService()->canReviewBySelf($report['id'], $user->getId());
        }

        return $this->canReviewScene($record['answer_scene_id']);
    }

    private function canManageCourseContent()
    {
        $user = $this->getCurrentUser();
        if ($user->isSuperAdmin()) {
            return true;
        }
        if (!$user->isAdmin()) {
            return false;
        }

        return $user->hasPermission('admin_v2_course_content_manage') || $user->hasPermission('admin_course_content_manage');
    }

    private function canReviewInClassroom($courseId)
    {
        $classroom = $this->getClassroomService()->getClassroomByCourseId($courseId);
        if (empty($classroom)) {
            return false;
        }
        $member = $this->getClassroomService()->getClassroomMember($classroom['id'], $this->getCurrentUser()->getId());

        return $member && empty($member['locked']) && array_intersect($member['role'], ['teacher', 'assistant', 'headTeacher']);
    }

    private function isReviewingCreator(array $course)
    {
        $user = $this->getCurrentUser();
        if (!$user->getPermissions() || !$user->isTeacher()) {
            return false;
        }
        if (($course['creator'] ?? null) == $user->getId()) {
            return true;
        }
        if (empty($course['courseSetId'])) {
            return false;
        }
        $courseSet = $this->getCourseSetService()->getCourseSet($course['courseSetId']);

        return ($courseSet['creator'] ?? null) == $user->getId();
    }

    public function canViewAnswers(array $record)
    {
        if (!$this->canViewRecord($record)) {
            return false;
        }
        if ($record['user_id'] != $this->getCurrentUser()->getId()) {
            return true;
        }

        $sceneId = $record['answer_scene_id'];
        $exam = $this->getTestpaperActivityService()->getActivityByAnswerSceneId($sceneId);
        if (!$exam) {
            // 题库练习和错题本可能没有课程活动，保留逐题查看解析的原有行为。
            $activity = $this->getActivityService()->getActivityByAnswerSceneId($sceneId);

            return empty($activity) || ActivityMediaType::EXERCISE === $activity['mediaType']
                || in_array($record['status'], [AnswerRecordStatus::REVIEWING, AnswerRecordStatus::FINISHED], true);
        }

        return $this->isTestpaperAnswerPublished($record, $exam);
    }

    public function isTestpaperAnswerPublished(array $record, array $exam)
    {
        if (!in_array($record['status'], [AnswerRecordStatus::REVIEWING, AnswerRecordStatus::FINISHED], true)) {
            return false;
        }
        $sceneId = $record['answer_scene_id'];
        $setting = $this->getSettingService()->get('questions', []);
        $mode = empty($setting['testpaper_answers_show_mode']) ? 'submitted' : $setting['testpaper_answers_show_mode'];
        if ('reviewed' === $mode) {
            return AnswerRecordStatus::FINISHED === $record['status']
                && !$this->getAnswerRecordService()->count(['answer_scene_id' => $sceneId, 'statusNeq' => AnswerRecordStatus::FINISHED]);
        }
        if ('submitted' !== $mode) {
            return false;
        }
        if (Testpaper::ANSWER_MODE_PASSED != $exam['answerMode']) {
            return true;
        }
        $scene = $this->getAnswerSceneService()->get($sceneId);
        if (!empty($scene['do_times'])) {
            return true;
        }
        if (AnswerRecordStatus::FINISHED !== $record['status'] || empty($record['answer_report_id'])) {
            return false;
        }
        $report = $this->getAnswerReportService()->getSimple($record['answer_report_id']);

        if (!isset($scene['pass_score'], $report['score']) || $report['answer_record_id'] != $record['id']) {
            return false;
        }

        return $report['score'] >= $scene['pass_score'];
    }

    /**
     * @return AnswerRecordService
     */
    protected function getAnswerRecordService()
    {
        return $this->createService('ItemBank:Answer:AnswerRecordService');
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
     * @return CourseMemberService
     */
    protected function getCourseMemberService()
    {
        return $this->createService('Course:MemberService');
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

    /**
     * @return CourseSetService
     */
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
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    /**
     * @return AnswerSceneService
     */
    protected function getAnswerSceneService()
    {
        return $this->createService('ItemBank:Answer:AnswerSceneService');
    }

    /**
     * @return ReviewService
     */
    protected function getReviewService()
    {
        return $this->createService('Review:ReviewService');
    }

    protected function getViewRateLimiter()
    {
        $factory = $this->biz['ratelimiter.factory'];

        return $factory('answer_record.view', self::READS_PER_MINUTE, 60);
    }

    /**
     * @return AnswerReportService
     */
    protected function getAnswerReportService()
    {
        return $this->createService('ItemBank:Answer:AnswerReportService');
    }
}
