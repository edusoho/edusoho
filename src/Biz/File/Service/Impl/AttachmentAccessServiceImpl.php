<?php

namespace Biz\File\Service\Impl;

use Biz\Article\Service\ArticleService;
use Biz\BaseService;
use Biz\Classroom\Service\ClassroomService;
use Biz\Course\Dao\CourseMaterialDao;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\MemberService as CourseMemberService;
use Biz\Course\Service\ThreadService as CourseThreadService;
use Biz\File\Dao\FileUsedDao;
use Biz\File\Dao\UploadFileDao;
use Biz\File\Service\AttachmentAccessService;
use Biz\Group\Service\GroupService;
use Biz\Group\Service\ThreadService as GroupThreadService;
use Biz\QuestionBank\Dao\QuestionBankDao;
use Biz\QuestionBank\Service\QuestionBankService;
use Biz\System\Service\SettingService;
use Biz\Thread\Service\ThreadService;

class AttachmentAccessServiceImpl extends BaseService implements AttachmentAccessService
{
    public function getVideoForPreview($fileId, $useId = null, $admin = false)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin() || !$this->validId($fileId)) {
            return null;
        }
        if (null !== $useId && !$this->validId($useId)) {
            return null;
        }
        $conditions = ['fileId' => (int) $fileId, 'type' => 'attachment'];
        if (null !== $useId) {
            $conditions['id'] = (int) $useId;
        }
        // Old links only carry a file id. Never guess between several references.
        $uses = $this->getFileUsedDao()->search($conditions, ['id' => 'DESC'], 0, 2);
        if (1 !== count($uses)) {
            return null;
        }
        $use = reset($uses);
        $file = $this->getUploadFileDao()->get($fileId);
        if (!$this->isCloudVideo($file)) {
            return null;
        }

        if ($admin) {
            $permission = 'attachment' === $file['targetType'] ? 'cloud_attachment' : 'cloud_file';
            if (!$user->hasPermission('admin_v2_'.$permission) && !$user->hasPermission('admin_'.$permission)) {
                return null;
            }
        } elseif ('attachment' !== $file['targetType']) {
            return null;
        }

        if (in_array($use['targetType'], ['course.thread', 'course.thread.post'], true)) {
            $thread = $this->getCourseThread($use, true);
            if (!$thread || (!$admin && !$this->canReadCourse($thread['courseId']))) {
                return null;
            }

            return $use;
        }
        if (!$admin && 'itemBank' === $use['targetType'] && $this->canManageItemBank($use['targetId'])) {
            return $use;
        }

        return null;
    }

    private function isCloudVideo($file)
    {
        if (!$file || 'cloud' !== $file['storage']) {
            return false;
        }

        return 'video' === $file['type'] && !empty($file['globalId']);
    }

    public function getAttachmentForDownload($useId)
    {
        $attachment = $this->getAttachmentWithFile($useId);
        if (!$attachment) {
            return null;
        }

        $use = $attachment['use'];
        if ('courseMaterial' !== $use['targetType']) {
            return $this->canReadAttachment($use, $attachment['file']) ? $use : null;
        }

        // 课程资料仅允许通过专用下载控制器处理。
        $material = $this->getCourseMaterialDao()->get($use['targetId']);
        if (!$this->canDownloadCourseMaterial($material, $use['fileId'])) {
            return null;
        }
        $use['courseId'] = $material['courseId'];

        return $use;
    }

    public function getFileForPreview($useId)
    {
        $attachment = $this->getAttachmentWithFile($useId);
        if (!$attachment || 'cloud' !== $attachment['file']['storage']) {
            return null;
        }

        return $this->canReadAttachment($attachment['use'], $attachment['file']) ? $attachment['file'] : null;
    }

    public function getFileForDisplay($globalId)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin() || !is_string($globalId) || '' === $globalId) {
            return null;
        }
        $file = $this->getUploadFileDao()->getByGlobalId($globalId);
        if (!$file || 'attachment' !== $file['targetType'] || 'ok' !== $file['status']) {
            return null;
        }
        $uses = $this->getFileUsedDao()->search(['fileId' => $file['id'], 'type' => 'attachment'], ['id' => 'DESC'], 0, 2);
        if (!$uses) {
            return $file['createdUserId'] == $user->getId() ? $file : null;
        }
        if (1 !== count($uses)) {
            return null;
        }

        return $this->canReadAttachment(reset($uses), $file) ? $file : null;
    }

    private function getAttachmentWithFile($useId)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin() || !$this->validId($useId)) {
            return null;
        }

        $use = $this->getFileUsedDao()->get($useId);
        if (!$use || 'attachment' !== $use['type']) {
            return null;
        }
        if (!$this->validId($use['targetId']) || !$this->validId($use['fileId'])) {
            return null;
        }
        $file = $this->getUploadFileDao()->get($use['fileId']);
        if (!$file || 'ok' !== $file['status']) {
            return null;
        }
        if ('cloud' === $file['storage'] && empty($file['globalId'])) {
            return null;
        }

        return ['use' => $use, 'file' => $file];
    }

    private function canReadAttachment(array $use, array $file)
    {
        if ('attachment' !== $file['targetType'] || 'attachment' !== $use['type']) {
            return false;
        }
        if ($use['fileId'] != $file['id'] || !$this->validId($use['targetId'])) {
            return false;
        }
        if ('cloud' === $file['storage'] && empty($file['globalId'])) {
            return false;
        }

        $targetId = $use['targetId'];
        switch ($use['targetType']) {
            case 'course':
                return $this->canReadCourse($targetId);
            case 'course.thread':
            case 'course.thread.post':
                $thread = $this->getCourseThread($use, false);

                return $thread && $this->canReadCourse($thread['courseId']);
            case 'classroom.thread':
            case 'classroom.thread.post':
                $thread = $this->getDiscussion($use, 'classroom');

                return $thread && $this->canReadClassroomThread($thread);
            case 'group':
                return $this->canReadGroup($targetId);
            case 'group.thread':
            case 'group.thread.post':
                $thread = $this->getDiscussion($use, 'group');

                return $thread && $this->canReadGroup($thread['groupId']);
            case 'article':
                $article = $this->getArticleService()->getArticle($targetId);

                return $article && 'published' === $article['status'] && $article['publishedTime'] <= time();
            case 'itemBank':
                return $this->canManageItemBank($targetId);
            case 'question':
            case 'question.stem':
            case 'question.analysis':
                return $this->canReadLegacyQuestion($use);
            case 'question.answer':
                return $this->canReadLegacyAnswer($targetId);
            default:
                return false;
        }
    }

    private function canDownloadCourseMaterial($material, $fileId)
    {
        if (!$material || 'course' !== $material['type'] || $material['fileId'] != $fileId) {
            return false;
        }
        if ('courseactivity' === $material['source'] || !$material['lessonId']) {
            return false;
        }

        return $this->canReadCourse($material['courseId']);
    }

    private function getDiscussion(array $use, $scope)
    {
        $service = 'group' === $scope ? $this->getGroupThreadService() : $this->getThreadService();
        $post = null;
        if ($scope.'.thread.post' === $use['targetType']) {
            $post = $service->getPost($use['targetId']);
            if (!$post || 'illegal' === $post['auditStatus']) {
                return null;
            }
        }
        $thread = $service->getThread($post ? $post['threadId'] : $use['targetId']);
        if (!$thread || 'open' !== $thread['status'] || 'illegal' === $thread['auditStatus']) {
            return null;
        }
        if ('classroom' === $scope && !$this->isClassroomDiscussion($thread, $post)) {
            return null;
        }

        return $thread;
    }

    private function isClassroomDiscussion(array $thread, $post)
    {
        if ('classroom' !== $thread['targetType']) {
            return false;
        }
        if (!$post) {
            return true;
        }

        return 'classroom' === $post['targetType'] && $post['targetId'] == $thread['targetId'];
    }

    private function canReadGroup($groupId)
    {
        $group = $this->getGroupService()->getGroup($groupId);
        $userId = $this->getCurrentUser()['id'];

        if (!$group || 'open' !== $group['status']) {
            return false;
        }

        return $userId == $group['ownerId'] || $this->getGroupService()->isMember($groupId, $userId);
    }

    private function canReadClassroomThread(array $thread)
    {
        $classroomId = $thread['targetId'];
        $includeAuditor = in_array($thread['type'], ['discussion', 'question'], true);
        $classroom = $this->getClassroomService()->getClassroom($classroomId);
        if (!$classroom || !$this->getClassroomService()->canLookClassroom($classroomId)) {
            return false;
        }
        $member = $this->getClassroomService()->getClassroomMember($classroomId, $this->getCurrentUser()['id']);
        if (!$member) {
            return $this->getClassroomService()->canManageClassroom($classroomId);
        }

        if ('published' !== $classroom['status'] || !empty($member['locked'])) {
            return false;
        }
        if (!$this->getClassroomService()->canTakeClassroom($classroomId, $includeAuditor)) {
            return false;
        }
        if ($member['deadline'] && $member['deadline'] <= time()) {
            return false;
        }

        return $this->getClassroomService()->isMemberNonExpired($classroom, $member);
    }

    private function canReadLegacyQuestion(array $use)
    {
        $question = $this->getFileUsedDao()->getLegacyQuestion($use['targetId']);
        if (!$question) {
            return false;
        }

        $bank = $this->getQuestionBankDao()->get($question['bankId']);
        if ($bank && $this->getQuestionBankService()->canManageBank($bank['id'])) {
            return true;
        }
        if ('question' === $use['targetType']) {
            return false;
        }

        // A course membership alone does not grant access to all questions in its bank.
        $results = $this->getFileUsedDao()->findLegacyQuestionResults($question['id'], $this->getCurrentUser()['id']);
        foreach ($results as $result) {
            if (!$this->canReadCourse($result['courseId'])) {
                continue;
            }
            if ('question.stem' === $use['targetType']) {
                return true;
            }
            $settings = $this->getSettingService()->get('questions', []);
            $mode = $settings['testpaper_answers_show_mode'] ?? 'submitted';
            if ($this->isLegacyAnswerPublished($mode, $result)) {
                return true;
            }
        }

        return false;
    }

    private function isLegacyAnswerPublished($mode, array $result)
    {
        if ('submitted' === $mode) {
            return in_array($result['status'], ['reviewing', 'finished'], true);
        }

        return 'reviewed' === $mode && $result['allReviewed'];
    }

    private function canReadLegacyAnswer($itemResultId)
    {
        $result = $this->getFileUsedDao()->getLegacyAnswerResult($itemResultId);
        if (!$result || !$this->canReadCourse($result['courseId'])) {
            return false;
        }
        $userId = $this->getCurrentUser()['id'];
        if ($userId == $result['userId']) {
            return true;
        }
        if (!in_array($result['status'], ['reviewing', 'finished'], true)) {
            return false;
        }

        return $this->getCourseMemberService()->isCourseTeacher($result['courseId'], $userId)
            || ('exercise' !== $result['type'] && $this->getCourseMemberService()->isCourseAssistant($result['courseId'], $userId));
    }

    private function validId($id)
    {
        return (is_int($id) || is_string($id)) && false !== filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    private function getCourseThread(array $use, $appVideo)
    {
        $post = null;
        if ('course.thread.post' === $use['targetType']) {
            $post = $this->getCourseThreadService()->getThreadPost($use['targetId']);
            if (!$post) {
                return null;
            }
        }
        $thread = $this->getCourseThreadService()->getThread(null, $post ? $post['threadId'] : $use['targetId']);
        if (!$thread || 'illegal' === $thread['auditStatus']) {
            return null;
        }
        if ($post && ('illegal' === $post['auditStatus'] || $post['courseId'] != $thread['courseId'])) {
            return null;
        }
        $source = $post ?: $thread;
        if ($appVideo && ('question' !== $thread['type'] || 'app' !== $source['source'])) {
            return null;
        }

        return $thread;
    }

    private function canReadCourse($courseId)
    {
        $course = $this->getCourseService()->getCourse($courseId);
        if (!$course || !$this->getCourseService()->canTakeCourse($course)) {
            return false;
        }
        if (!empty($course['parentId'])) {
            $classroom = $this->getClassroomService()->getClassroomByCourseId($courseId);
            if (!$classroom || !$this->getClassroomService()->canLookClassroom($classroom['id'])) {
                return false;
            }
        }
        $user = $this->getCurrentUser();
        $member = $this->getCourseMemberService()->getCourseMember($courseId, $user['id']);
        if (!$member) {
            return $user->hasPermission('admin_course_manage') || $user->hasPermission('admin_v2_course_manage');
        }

        if (!empty($member['locked'])) {
            return false;
        }
        if ('student' === $member['role'] && 'published' !== $course['status']) {
            return false;
        }

        return $this->getCourseMemberService()->isMemberNonExpired($course, $member);
    }

    private function canManageItemBank($itemBankId)
    {
        $bank = $this->getQuestionBankDao()->getByItemBankId($itemBankId);

        return $bank && $this->getQuestionBankService()->canManageBank($bank['id']);
    }

    /**
     * @return FileUsedDao
     */
    protected function getFileUsedDao()
    {
        return $this->createDao('File:FileUsedDao');
    }

    /**
     * @return UploadFileDao
     */
    protected function getUploadFileDao()
    {
        return $this->createDao('File:UploadFileDao');
    }

    /**
     * @return CourseMaterialDao
     */
    protected function getCourseMaterialDao()
    {
        return $this->createDao('Course:CourseMaterialDao');
    }

    /**
     * @return ArticleService
     */
    protected function getArticleService()
    {
        return $this->createService('Article:ArticleService');
    }

    /**
     * @return GroupThreadService
     */
    protected function getGroupThreadService()
    {
        return $this->createService('Group:ThreadService');
    }

    /**
     * @return ThreadService
     */
    protected function getThreadService()
    {
        return $this->createService('Thread:ThreadService');
    }

    /**
     * @return GroupService
     */
    protected function getGroupService()
    {
        return $this->createService('Group:GroupService');
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

    /**
     * @return QuestionBankDao
     */
    protected function getQuestionBankDao()
    {
        return $this->createDao('QuestionBank:QuestionBankDao');
    }

    /**
     * @return QuestionBankService
     */
    protected function getQuestionBankService()
    {
        return $this->createService('QuestionBank:QuestionBankService');
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    /**
     * @return CourseMemberService
     */
    protected function getCourseMemberService()
    {
        return $this->createService('Course:MemberService');
    }

    /**
     * @return CourseThreadService
     */
    protected function getCourseThreadService()
    {
        return $this->createService('Course:ThreadService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }
}
