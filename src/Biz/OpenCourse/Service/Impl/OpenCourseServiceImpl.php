<?php

namespace Biz\OpenCourse\Service\Impl;

use AppBundle\Common\ArrayToolkit;
use Biz\BaseService;
use Biz\Common\CommonException;
use Biz\File\UploadFileException;
use Biz\Live\Constant\LiveStatus;
use Biz\OpenCourse\Dao\OpenCourseDao;
use Biz\OpenCourse\Dao\OpenCourseLessonDao;
use Biz\OpenCourse\Dao\OpenCourseMemberDao;
use Biz\OpenCourse\OpenCourseException;
use Biz\OpenCourse\Service\OpenCourseService;
use Biz\System\Constant\LogModule;
use Biz\System\Service\LogService;
use Biz\User\UserException;

class OpenCourseServiceImpl extends BaseService implements OpenCourseService
{
    /**
     * open_course.
     */
    public function getCourse($id)
    {
        return $this->getOpenCourseDao()->get($id);
    }

    public function findCoursesByIds(array $ids)
    {
        return $this->getOpenCourseDao()->findByIds($ids);
    }

    public function searchCourses($conditions, $orderBy, $start, $limit, $columns = [])
    {
        $conditions = $this->_prepareCourseConditions($conditions);
        $courses = $this->getOpenCourseDao()->search($conditions, $orderBy, $start, $limit, $columns);
        foreach ($courses as &$course) {
            $course['lesson'] = null;
            $course['liveStatus'] = 'noLesson';
        }
        unset($course);

        if (empty($courses)) {
            return $courses;
        }

        $lessons = $this->getOpenCourseLessonDao()->searchLessonsWithOrderBy(['courseIds' => ArrayToolkit::column($courses, 'id')], 0, PHP_INT_MAX);

        foreach ($lessons as $lesson) {
            $courseId = $lesson['courseId'];
            foreach ($courses as &$course) {
                if ($course['id'] != $courseId) {
                    continue;
                }
                if (!empty($course['lesson'])) {
                    continue;
                }
                $course['lesson'] = $lesson;
                $course['liveStatus'] = $this->filterLessonStatus($lesson['startTime'], $lesson['endTime']);
                $course['liveStatus'] = ('end' == $course['liveStatus'] && $this->hasReplay($lesson['replayStatus'])) ? 'hasReplay' : $course['liveStatus'];
            }
            unset($course);
        }

        return $courses;
    }

    public function countCourses($conditions)
    {
        $conditions = $this->_prepareCourseConditions($conditions);

        return $this->getOpenCourseDao()->count($conditions);
    }

    public function createCourse($course)
    {
        $this->tryCreateCourse();

        if (!ArrayToolkit::requireds($course, ['title'])) {
            $this->createNewException(CommonException::ERROR_PARAMETER_MISSING());
        }

        $course = ArrayToolkit::parts($course, ['title', 'type', 'about', 'categoryId', 'orgCode']);
        $course['title'] = strip_tags($course['title']);
        $course['status'] = 'draft';
        $course['about'] = !empty($course['about']) ? $this->purifyHtml($course['about']) : '';
        $course['userId'] = $this->getCurrentUser()->id;
        $course['teacherIds'] = [$course['userId']];
        $course = $this->fillOrgId($course);

        $course = $this->getOpenCourseDao()->create($course);

        $member = [
            'courseId' => $course['id'],
            'userId' => $course['userId'],
            'role' => 'teacher',
        ];

        $this->getOpenCourseMemberDao()->create($member);

        return $course;
    }

    protected function tryCreateCourse()
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin() || !($user->isTeacher() || $user->isAdmin() || $user->isSuperAdmin())) {
            $this->createNewException(UserException::PERMISSION_DENIED());
        }
    }

    protected function filterOpenCourseFields($fields)
    {
        $fields = ArrayToolkit::parts($fields, [
            'title',
            'subtitle',
            'status',
            'lessonNum',
            'categoryId',
            'tags',
            'smallPicture',
            'middlePicture',
            'largePicture',
            'about',
            'teacherIds',
            'studentNum',
            'hitNum',
            'likeNum',
            'postNum',
            'userId',
            'parentId',
            'locked',
            'recommended',
            'recommendedSeq',
            'recommendedTime',
            'createdTime',
            'updateTime',
            'orgId',
            'orgCode',
            'startTime',
            'length',
            'authUrl',
            'jumpUrl',
            'replayEnable',
        ]);

        return $fields;
    }

    protected function updateOpenCourse($course, $fields)
    {
        $user = $this->getCurrentUser();

        $courseFields = ArrayToolkit::parts($fields, [
            'title',
            'subtitle',
            'status',
            'lessonNum',
            'categoryId',
            'tags',
            'smallPicture',
            'middlePicture',
            'largePicture',
            'about',
            'teacherIds',
            'studentNum',
            'hitNum',
            'likeNum',
            'postNum',
            'userId',
            'parentId',
            'locked',
            'recommended',
            'recommendedSeq',
            'recommendedTime',
            'createdTime',
            'updateTime',
            'orgId',
            'orgCode',
            'replayEnable',
        ]);

        $courseFields = $this->_filterCourseFields($courseFields);

        $tagIds = isset($courseFields['tags']) ? $courseFields['tags'] : null;

        $updatedCourse = $this->getOpenCourseDao()->update($course['id'], $courseFields);

        $this->dispatchEvent('open.course.update', ['argument' => $fields, 'course' => $updatedCourse, 'tagIds' => $tagIds, 'userId' => $user['id']]);

        return $updatedCourse;
    }

    public function updateCourse($id, $fields)
    {
        $fields = $this->filterOpenCourseFields($fields);

        $course = $this->getCourse($id);
        if (empty($course)) {
            $this->createNewException(OpenCourseException::NOTFOUND_OPENCOURSE());
        }

        return $this->updateOpenCourse($course, $fields);
    }

    public function deleteCourse($id)
    {
        $course = $this->tryAdminCourse($id);

        $this->getOpenCourseMemberDao()->deleteByCourseId($id);
        $this->deleteLessonsByCourseId($id);

        $this->getOpenCourseDao()->delete($id);

        if ('liveOpen' == $course['type']) {
            $this->getLiveReplayService()->deleteReplaysByCourseId($id, 'liveOpen');
        }

        $this->dispatchEvent('open.course.delete', $course);

        return true;
    }

    public function waveCourse($id, $field, $diff)
    {
        $this->getOpenCourseDao()->wave([$id], [$field => $diff]);

        return $this->getCourse($id);
    }

    public function publishCourse($id)
    {
        $this->tryManageOpenCourse($id);

        $lessonCount = $this->countLessons(['courseId' => $id]);

        if ($lessonCount < 1) {
            return ['result' => false, 'message' => '请先添加课时并发布！'];
        }

        $course = $this->updateCourse($id, ['status' => 'published']);
        $this->dispatchEvent('open.course.publish', $course);

        return ['result' => true, 'course' => $course];
    }

    public function closeCourse($id)
    {
        $course = $this->tryManageOpenCourse($id);

        $this->dispatchEvent('open.course.close', $course);

        return $this->getOpenCourseDao()->update($id, ['status' => 'closed']);
    }

    public function batchUpdateOrg($openCourseIds, $orgCode)
    {
        if (!is_array($openCourseIds)) {
            $openCourseIds = [$openCourseIds];
        }

        $fields = $this->fillOrgId(['orgCode' => $orgCode]);

        foreach ($openCourseIds as $openCourseId) {
            $this->getOpenCourseDao()->update($openCourseId, $fields);
        }
    }

    public function tryManageOpenCourse($courseId)
    {
        $user = $this->getCurrentUser();

        if (!$user->isLogin()) {
            $this->createNewException(UserException::UN_LOGIN());
        }

        $course = $this->getCourse($courseId);

        if (empty($course)) {
            $this->createNewException(OpenCourseException::NOTFOUND_OPENCOURSE());
        }

        if (!$this->hasOpenCourseManagerRole($courseId, $user['id'])) {
            $this->createNewException(OpenCourseException::FORBIDDEN_MANAGE_COURSE());
        }

        return $course;
    }

    public function tryAdminCourse($courseId)
    {
        $course = $this->getCourse($courseId);

        if (empty($course)) {
            $this->createNewException(OpenCourseException::NOTFOUND_OPENCOURSE());
        }

        $user = $this->getCurrentUser();

        if (empty($user->id)) {
            $this->createNewException(UserException::UN_LOGIN());
        }

        if (0 == count(array_intersect($user['roles'], ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN']))) {
            $this->createNewException(UserException::PERMISSION_DENIED());
        }

        return $course;
    }

    public function changeCoursePicture($courseId, $data)
    {
        $course = $this->getCourse($courseId);

        if (empty($course)) {
            $this->createNewException(OpenCourseException::NOTFOUND_OPENCOURSE());
        }

        $fileIds = ArrayToolkit::column($data, 'id');
        $files = $this->getFileService()->getFilesByIds($fileIds);

        $files = ArrayToolkit::index($files, 'id');
        $fileIds = ArrayToolkit::index($data, 'type');

        $fields = [
            'smallPicture' => $files[$fileIds['small']['id']]['uri'],
            'middlePicture' => $files[$fileIds['middle']['id']]['uri'],
            'largePicture' => $files[$fileIds['large']['id']]['uri'],
        ];

        $this->_deleteNotUsedPictures($course);

        $update_picture = $this->getOpenCourseDao()->update($courseId, $fields);

        $this->dispatchEvent('open.course.picture.update', ['argument' => $data, 'course' => $update_picture]);

        return $update_picture;
    }

    public function getLessonItems($courseId)
    {
        $lessons = $this->searchLessons(['courseId' => $courseId], ['seq' => 'ASC'], 0, PHP_INT_MAX);

        $items = [];

        foreach ($lessons as $lesson) {
            $lesson['itemType'] = 'lesson';
            $items["lesson-{$lesson['id']}"] = $lesson;
        }

        uasort($items, function ($item1, $item2) {
            return $item1['seq'] > $item2['seq'];
        });

        return $items;
    }

    /**
     * open_course_lesson.
     */
    public function getLesson($id)
    {
        return $this->getOpenCourseLessonDao()->get($id);
    }

    public function findLessonsByIds(array $ids)
    {
        return $this->getOpenCourseLessonDao()->findByIds($ids);
    }

    public function findLessonsByCourseId($courseId)
    {
        return $this->getOpenCourseLessonDao()->findByCourseId($courseId);
    }

    public function searchLessons($condition, $orderBy, $start, $limit)
    {
        return $this->getOpenCourseLessonDao()->search($condition, $orderBy, $start, $limit);
    }

    public function countLessons($conditions)
    {
        return $this->getOpenCourseLessonDao()->count($conditions);
    }

    public function createLesson($lesson)
    {
        $lesson = ArrayToolkit::filter($lesson, [
            'courseId' => 0,
            'chapterId' => 0,
            'seq' => 0,
            'free' => 0,
            'title' => '',
            'summary' => '',
            'type' => 'text',
            'media' => [],
            'content' => '',
            'mediaId' => 0,
            'mediaName' => '',
            'mediaUri' => '',
            'length' => 0,
            'startTime' => 0,
            'giveCredit' => 0,
            'requireCredit' => 0,
            'liveProvider' => 'none',
            'copyId' => 0,
            'testMode' => 'normal',
            'testStartTime' => 0,
            'status' => 'unpublished',
            'mediaSource' => '',
            'replayEnable' => 1,
        ]);
        $lesson['replayStatus'] = 'ungenerated';

        if (!ArrayToolkit::requireds($lesson, ['courseId', 'title', 'type'])) {
            $this->createNewException(CommonException::ERROR_PARAMETER_MISSING());
        }

        if (empty($lesson['courseId'])) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $course = $this->getCourse($lesson['courseId']);

        if (empty($course)) {
            $this->createNewException(OpenCourseException::NOTFOUND_OPENCOURSE());
        }

        if (!in_array($lesson['type'], ['video', 'liveOpen', 'open', 'replay'])) {
            $this->createNewException(OpenCourseException::LESSON_TYPE_INVALID());
        }

        $this->fillLessonMediaFields($lesson);

        $lesson['status'] = 'unpublished';
        $lesson['number'] = $this->_getNextLessonNumber($lesson['courseId']);
        $lesson['seq'] = $this->_getNextCourseItemSeq($lesson['courseId']);
        $lesson['userId'] = $this->getCurrentUser()->id;

        if ('liveOpen' == $lesson['type']) {
            $lesson['endTime'] = $lesson['startTime'] + $lesson['length'] * 60;
        }

        $lesson = $this->getOpenCourseLessonDao()->create($lesson);

        if (!empty($lesson['mediaId']) && 'video' == $lesson['type']) {
            $this->getUploadFileService()->waveUploadFile($lesson['mediaId'], 'usedCount', 1);
        }

        $this->dispatchEvent('open.course.lesson.create', ['lesson' => $lesson]);

        return $lesson;
    }

    public function updateLesson($courseId, $lessonId, $fields)
    {
        $course = $this->getCourse($courseId);

        if (empty($course)) {
            $this->createNewException(OpenCourseException::NOTFOUND_OPENCOURSE());
        }

        $lesson = $this->getCourseLesson($courseId, $lessonId);

        if (empty($lesson)) {
            $this->createNewException(OpenCourseException::NOTFOUND_LESSON());
        }

        $fields = ArrayToolkit::filter($fields, [
            'title' => '',
            'summary' => '',
            'content' => '',
            'media' => [],
            'mediaId' => 0,
            'mediaSource' => '',
            'mediaName' => '',
            'mediaUri' => '',
            'number' => 0,
            'seq' => 0,
            'chapterId' => 0,
            'free' => 0,
            'length' => 0,
            'startTime' => 0,
            'giveCredit' => 0,
            'requireCredit' => 0,
            'homeworkId' => 0,
            'exerciseId' => 0,
            'testMode' => 'normal',
            'testStartTime' => 0,
            'progressStatus' => '',
            'replayStatus' => 'ungenerated',
            'status' => 'unpublished',
            'materialNum' => 0,
            'replayEnable' => 1,
            'copyId' => '',
        ]);

        if (isset($fields['title'])) {
            $fields['title'] = $this->purifyHtml($fields['title']);
        }

        $fields['type'] = $lesson['type'];

        if ('liveOpen' == $fields['type'] && isset($fields['startTime'])) {
            $fields['endTime'] = $fields['startTime'] + $fields['length'] * 60;
        }

        if (array_key_exists('media', $fields)) {
            $this->fillLessonMediaFields($fields);
        }

        $updatedLesson = $this->getOpenCourseLessonDao()->update($lessonId, $fields);

        $updatedLesson['fields'] = $lesson;
        $this->dispatchEvent('open.course.lesson.update', ['lesson' => $updatedLesson, 'sourceLesson' => $lesson]);

        return $updatedLesson;
    }

    public function waveCourseLesson($id, $field, $diff)
    {
        return $this->getOpenCourseLessonDao()->wave([$id], [$field => $diff]);
    }

    public function deleteLesson($id)
    {
        $lesson = $this->getLesson($id);

        $result = $this->getOpenCourseLessonDao()->delete($id);

        $this->dispatchEvent('open.course.lesson.delete', ['lesson' => $lesson]);

        return $result;
    }

    public function generateLessonVideoReplay($courseId, $lessonId, $fileId)
    {
        $lesson = $this->getCourseLesson($courseId, $lessonId);

        if (empty($lesson)) {
            $this->createNewException(OpenCourseException::NOTFOUND_LESSON());
        }

        $file = $this->getUploadFileService()->getFile($fileId);
        if (!$file) {
            $this->createNewException(UploadFileException::NOTFOUND_FILE());
        }

        $lessonFields = [
            'mediaId' => $file['id'],
            'mediaName' => $file['filename'],
            'mediaSource' => 'self',
            'replayStatus' => 'videoGenerated',
        ];

        $updatedLesson = $this->getOpenCourseLessonDao()->update($lessonId, $lessonFields);

        $this->dispatchEvent('open.course.lesson.generate.video.replay', ['lesson' => $updatedLesson]);

        return $lesson;
    }

    public function getCourseLesson($courseId, $lessonId)
    {
        $lesson = $this->getOpenCourseLessonDao()->get($lessonId);

        if (empty($lesson) || ($lesson['courseId'] != $courseId)) {
            return null;
        }

        return $lesson;
    }

    public function getLiveOpenLessonByLiveId($liveId)
    {
        return $this->getOpenCourseLessonDao()->getLiveOpenLessonByMediaId($liveId);
    }

    public function getNextLesson($courseId, $lessonId)
    {
        $lesson = $this->getCourseLesson($courseId, $lessonId);

        if (empty($lesson)) {
            $this->createNewException(OpenCourseException::NOTFOUND_LESSON());
        }

        $conditions = [
            'number' => $lesson['number'] + 1,
            'courseId' => $courseId,
        ];
        $orderBy = ['seq' => 'ASC'];
        $nextLessons = $this->searchLessons($conditions, $orderBy, 0, 1);

        return array_shift($nextLessons);
    }

    public function publishLesson($courseId, $lessonId)
    {
        $course = $this->tryManageOpenCourse($courseId);

        $lesson = $this->getCourseLesson($courseId, $lessonId);

        if (empty($lesson)) {
            $this->createNewException(OpenCourseException::NOTFOUND_LESSON());
        }

        $publishedLesson = $this->getOpenCourseLessonDao()->update($lesson['id'], ['status' => 'published']);

        $this->dispatchEvent('open.course.lesson.publish', $publishedLesson);

        return $publishedLesson;
    }

    public function unpublishLesson($courseId, $lessonId)
    {
        $course = $this->tryManageOpenCourse($courseId);

        $lesson = $this->getCourseLesson($course['id'], $lessonId);

        if (empty($lesson)) {
            $this->createNewException(OpenCourseException::NOTFOUND_LESSON());
        }

        $lesson = $this->getOpenCourseLessonDao()->update($lesson['id'], ['status' => 'unpublished']);

        $this->dispatchEvent('open.course.lesson.unpublish', ['lesson' => $lesson]);

        return $lesson;
    }

    public function resetLessonMediaId($lessonId)
    {
        $lesson = $this->getLesson($lessonId);
        if ($lesson) {
            $this->getOpenCourseLessonDao()->update($lesson['id'], ['mediaId' => 0]);
            $this->getUploadFileService()->updateUsedCount($lesson['mediaId']);

            return true;
        }

        return false;
    }

    public function sortCourseItems($courseId, array $itemIds)
    {
        $items = $this->getLessonItems($courseId);
        $existedItemIds = array_keys($items);

        if (count($itemIds) != count($existedItemIds)) {
            $this->createNewException(OpenCourseException::ITEMIDS_INVALID());
        }

        $diffItemIds = array_diff($itemIds, array_keys($items));

        if (!empty($diffItemIds)) {
            $this->createNewException(OpenCourseException::ITEMIDS_INVALID());
        }

        $lessonNum = $seq = 0;

        foreach ($itemIds as $itemId) {
            ++$seq;
            ++$lessonNum;

            $item = $items[$itemId];
            $fields = ['number' => $lessonNum, 'seq' => $seq];

            if ($fields['number'] != $item['number'] || $fields['seq'] != $item['seq']) {
                $this->updateLesson($courseId, $item['id'], $fields);
            }
        }
    }

    public function liveLessonTimeCheck($courseId, $lessonId, $startTime, $length)
    {
        $course = $this->getCourse($courseId);

        if (empty($course)) {
            $this->createNewException(OpenCourseException::NOTFOUND_OPENCOURSE());
        }

        if ($lessonId) {
            $liveLesson = $this->getCourseLesson($course['id'], $lessonId);
        } else {
            $lessonId = '';
        }

        $startTime = is_numeric($startTime) ? $startTime : strtotime($startTime);
        $endTime = $startTime + $length * 60;

        $thisLessons = $this->getOpenCourseLessonDao()->findTimeSlotOccupiedLessonsByCourseId($courseId, $startTime, $endTime, $lessonId);

        if (($length / 60) > 8) {
            return ['error_timeout', '时长不能超过8小时！'];
        }

        if ($thisLessons) {
            return ['error_occupied', '该时段内已有直播课时存在，请调整直播开始时间'];
        }

        return ['success', ''];
    }

    public function startLive($liveId, $startTime)
    {
        $lesson = $this->getLiveOpenLessonByLiveId($liveId);
        if (empty($lesson) || empty($startTime)) {
            return;
        }
        if (LiveStatus::CREATED != $lesson['progressStatus']) {
            return;
        }
        $this->getOpenCourseLessonDao()->update($lesson['id'], ['progressStatus' => LiveStatus::LIVING, 'startTime' => $startTime]);
        $this->getLogService()->info(LogModule::OPEN_COURSE, 'update_live_status', '公开课开始直播', ['pre' => $lesson]);
    }

    public function closeLive($liveId, $closeTime)
    {
        $lesson = $this->getLiveOpenLessonByLiveId($liveId);
        if (empty($lesson)) {
            return;
        }
        if (LiveStatus::CLOSED == $lesson['progressStatus']) {
            return;
        }
        $this->getOpenCourseLessonDao()->update($lesson['id'], ['progressStatus' => LiveStatus::CLOSED, 'endTime' => $closeTime ?: $lesson['endTime']]);
        $this->getLogService()->info(LogModule::OPEN_COURSE, 'update_live_status', '公开课结束直播', ['pre' => $lesson]);
    }

    /**
     * open_course_member.
     */
    public function getMember($id)
    {
        return $this->getOpenCourseMemberDao()->get($id);
    }

    public function getCourseMember($courseId, $userId)
    {
        return $this->getOpenCourseMemberDao()->getByUserIdAndCourseId($userId, $courseId);
    }

    public function getCourseMemberByIp($courseId, $ip)
    {
        return $this->getOpenCourseMemberDao()->getByIpAndCourseId($courseId, $ip);
    }

    public function getCourseMemberByMobile($courseId, $mobile)
    {
        return $this->getOpenCourseMemberDao()->getByMobileAndCourseId($courseId, $mobile);
    }

    public function findMembersByCourseIds($courseIds)
    {
        return $this->getOpenCourseMemberDao()->findByCourseIds($courseIds);
    }

    public function countMembers($conditions)
    {
        return $this->getOpenCourseMemberDao()->count($conditions);
    }

    public function searchMembers($conditions, $orderBy, $start, $limit, $columns = [])
    {
        return $this->getOpenCourseMemberDao()->search($conditions, $orderBy, $start, $limit, $columns);
    }

    public function setCourseTeachers($courseId, $teachers)
    {
        $teacherMembers = [];

        foreach (array_values($teachers) as $index => $teacher) {
            if (empty($teacher['id'])) {
                $this->createNewException(CommonException::ERROR_PARAMETER());
            }

            $user = $this->getUserService()->getUser($teacher['id']);

            if (empty($user)) {
                $user = $this->getUserService()->getUserByUUID($teacher['id']);
                if (empty($user)) {
                    $this->createNewException(UserException::NOTFOUND_USER());
                }
            }

            $teacherMembers[] = [
                'courseId' => $courseId,
                'userId' => $user['id'],
                'role' => 'teacher',
                'seq' => $index,
                'isVisible' => empty($teacher['isVisible']) ? 0 : 1,
                'createdTime' => time(),
            ];
        }

        $existTeacherMembers = $this->findCourseTeachers($courseId);

        foreach ($existTeacherMembers as $member) {
            $this->getOpenCourseMemberDao()->delete($member['id']);
        }

        $visibleTeacherIds = [];

        foreach ($teacherMembers as $member) {
            $existMember = $this->getCourseMember($courseId, $member['userId']);

            if ($existMember) {
                $this->getOpenCourseMemberDao()->delete($existMember['id']);
            }

            $member = $this->getOpenCourseMemberDao()->create($member);

            if ($member['isVisible']) {
                $visibleTeacherIds[] = $member['userId'];
            }
        }

        $fields = ['teacherIds' => $visibleTeacherIds];
        $course = $this->updateCourse($courseId, $fields);
    }

    public function createMember($member)
    {
        $user = $this->getCurrentUser();

        if ($user->isLogin()) {
            $member['userId'] = $user['id'];
            $member['mobile'] = isset($user['verifiedMobile']) ? $user['verifiedMobile'] : '';
        } else {
            $member['userId'] = 0;
        }

        $member['createdTime'] = time();

        $newMember = $this->getOpenCourseMemberDao()->create($member);

        $this->dispatchEvent('open.course.member.create', ['argument' => $member, 'newMember' => $newMember]);

        return $newMember;
    }

    public function updateMember($id, $member)
    {
        $member = ArrayToolkit::filter($member, [
            'userId' => 0,
            'learnedNum' => '',
            'learnTime' => '',
            'role' => '',
            'ip' => '',
            'lastEnterTime' => 0,
            'mobile' => '',
            'seq' => 0,
            'isVisible' => 1,
            'isNotified' => 0,
        ]);

        return $this->getOpenCourseMemberDao()->update($id, $member);
    }

    public function deleteMember($id)
    {
        return $this->getOpenCourseMemberDao()->delete($id);
    }

    public function getTodayOpenLiveCourseNumber()
    {
        $user = $this->getCurrentUser();
        $openLiveCourseNumber = 0;
        $beginToday = mktime(0, 0, 0, date('m'), date('d'), date('Y'));
        $endToday = mktime(0, 0, 0, date('m'), date('d') + 1, date('Y')) - 1;
        $openLessons = $this->searchLessons(
            ['type' => 'liveOpen', 'startTimeGreaterThan' => $beginToday, 'endTimeLessThan' => $endToday, 'status' => 'published'],
            [],
            0,
            PHP_INT_MAX
        );
        foreach ($openLessons as $openLesson) {
            $members = $this->searchMembers(['courseId' => $openLesson['courseId'], 'role' => 'teacher'], [], 0, PHP_INT_MAX);
            $userIds = ArrayToolkit::column($members, 'userId');
            if (empty($userIds) || !in_array($user['id'], $userIds)) {
                continue;
            }
            $openCourse = $this->getCourse($openLesson['courseId']);
            if (!empty($openCourse) && 'published' == $openCourse['status']) {
                $openLiveCourseNumber = $openLiveCourseNumber + 1;
            }
        }

        return $openLiveCourseNumber;
    }

    public function findOpenLiveCourse($conditions, $userId)
    {
        $openLiveCourses = [];
        $openLessons = $this->searchLessons(
            ['type' => 'liveOpen', 'startTimeGreaterThan' => $conditions['startTime_GE'], 'endTimeLessThan' => $conditions['endTime_LT'], 'status' => 'published'],
            [],
            0,
            PHP_INT_MAX
        );
        foreach ($openLessons as $openLesson) {
            $members = $this->searchMembers(['courseId' => $openLesson['courseId'], 'role' => 'teacher'], [], 0, PHP_INT_MAX);
            $userIds = ArrayToolkit::column($members, 'userId');
            if (empty($userIds) || !in_array($userId, $userIds)) {
                continue;
            }
            $openCourse = $this->getCourse($openLesson['courseId']);
            if (!empty($openCourse) && 'published' == $openCourse['status']) {
                $openLiveCourse = [
                    'title' => $openCourse['title'],
                    'event' => $openCourse['title'],
                    'id' => $openCourse['id'],
                    'startTime' => date('Y-m-d H:i:s', $openLesson['startTime']),
                    'endTime' => date('Y-m-d H:i:s', $openLesson['endTime']),
                    'date' => date('w', $openLesson['startTime']),
                ];
                array_push($openLiveCourses, $openLiveCourse);
            }
        }

        return $openLiveCourses;
    }

    public function countLiveCourses($conditions = [])
    {
        $lessonConditions = $this->_prepareLiveCourseLessonConditions($conditions);

        $total = $this->countLessons($lessonConditions);

        if (!$total) {
            return $total;
        }

        $lessons = $this->getOpenCourseLessonDao()->searchLessonsWithOrderBy($lessonConditions, 0, $total);

        $courseConditions = [
            'type' => 'liveOpen',
            'status' => 'published',
            'parentId' => 0,
            'ids' => ArrayToolkit::column($lessons, 'courseId'),
            'categoryId' => empty($conditions['categoryId']) ? '' : $conditions['categoryId'],
            'titleLike' => empty($conditions['title']) ? '' : $conditions['title'],
        ];

        return $this->countCourses($courseConditions);
    }

    public function searchAndSortLiveCourses($conditions = [], $start, $limit = 10)
    {
        if (empty($conditions)) {
            return [];
        }

        if (!empty($conditions['title']) || !empty($conditions['categoryId']) || !empty($conditions['ids'])) {
            $courseConditions = [
                'type' => 'liveOpen',
                'status' => 'published',
                'parentId' => 0,
                'categoryId' => empty($conditions['categoryId']) ? '' : $conditions['categoryId'],
                'titleLike' => empty($conditions['title']) ? '' : $conditions['title'],
                'ids' => empty($conditions['ids']) ? [] : $conditions['ids'],
            ];

            $total = $this->countCourses($courseConditions);

            $courses = $this->searchCourses($courseConditions, [], 0, $total);

            $courses = ArrayToolkit::index($courses, 'id');

            $conditions['courseIds'] = ArrayToolkit::column($courses, 'id');
        } elseif ($conditions['isHomePage']) {
            return $this->getLatestCourse($conditions);
        } else {
            $sort = $conditions['sort'] ?? 'createdTime';
            // 默认降序
            $direction = 'DESC';
            // 如果带负号，改为降序，并去掉负号前缀
            if (0 === strpos($sort, '-')) {
                $direction = 'DESC';
                $sort = substr($sort, 1);
            }
            // 白名单校验，防止非法字段排序
            $allowedSortFields = ['recommendedSeq', 'studentNum', 'createdTime'];
            if (!in_array($sort, $allowedSortFields)) {
                $sort = 'createdTime';
                $direction = 'DESC'; // 默认降序
            }
            $orderBys = [$sort => $direction];
            $courseConditions = [
                'type' => 'liveOpen',
                'status' => 'published',
            ];
            $courses = $this->searchCourses($courseConditions, $orderBys, $start, $conditions['limit']);
            $courses = ArrayToolkit::index($courses, 'id');
        }

        $conditions['courseIds'] = array_keys($courses);
        $lessons = $this->getOpenCourseLessonDao()->searchLessonsWithOrderBy($this->_prepareLiveCourseLessonConditions($conditions), 0, PHP_INT_MAX);

        $results = [];
        $courseMap = []; // 用于存储courseId对应的course对象

        // 首先初始化所有课程，确保没有课时的课程也会被包含
        foreach ($courses as $courseId => $course) {
            if ('published' == $course['status']) {
                $course['lesson'] = null; // 只保存第一个课时
                $course['lessons'] = [];  // 保存所有课时
                $course['liveStatus'] = 'noLesson'; // 默认状态，表示没有课时
                $courseMap[$courseId] = $course;
            }
        }

        // 处理课时数据
        foreach ($lessons as $lesson) {
            if (isset($conditions['courseIds']) && empty($courses[$lesson['courseId']])) {
                continue;
            }

            $courseId = $lesson['courseId'];
            $course = !empty($courses[$courseId]) ? $courses[$courseId] : $this->getCourse($courseId);

            if ('published' != $course['status']) {
                continue;
            }

            // 如果这个course还没有处理过，初始化它
            if (!isset($courseMap[$courseId])) {
                $course['lesson'] = null;
                $course['lessons'] = [];
                $courseMap[$courseId] = $course;
            }

            // 将lesson添加到对应的course中
            $courseMap[$courseId]['lessons'][] = $lesson;
            // 只保存第一个课时到lesson字段
            if (1 === count($courseMap[$courseId]['lessons'])) {
                $courseMap[$courseId]['lesson'] = $lesson;
            }

            // 更新liveStatus（使用最新的lesson状态）
            $courseMap[$courseId]['liveStatus'] = $this->filterLessonStatus($lesson['startTime'], $lesson['endTime']);
            $courseMap[$courseId]['liveStatus'] = ('end' == $courseMap[$courseId]['liveStatus'] && $this->hasReplay($lesson['replayStatus'])) ? 'hasReplay' : $courseMap[$courseId]['liveStatus'];
        }

        foreach ($courseMap as $courseId => $course) {
            $results[] = $course;
        }

        if (!empty($conditions['ids'])) {
            $orderedResults = [];
            foreach ($conditions['ids'] as $courseId) {
                if (isset($courseMap[$courseId])) {
                    $orderedResults[] = $courseMap[$courseId];
                }
            }

            return $orderedResults;
        }

        return $results;
    }

    protected function getLatestCourse($conditions = [])
    {
        if (empty($conditions)) {
            return [];
        }

        $publishedCourses = $this->searchCourses([
            'status' => 'published',
            'type' => 'liveOpen',
            'parentId' => 0,
            'categoryId' => empty($conditions['categoryId']) ? '' : $conditions['categoryId'],
        ], [], 0, PHP_INT_MAX);

        $conditions['courseIds'] = empty($publishedCourses) ? [-1] : array_column($publishedCourses, 'id');

        $lesson = $this->getLatestLesson($conditions);

        $course = !empty($courses[$lesson['courseId']]) ? $courses[$lesson['courseId']] : $this->getCourse($lesson['courseId']);
        if (empty($course)) {
            return [];
        }

        $course['lesson'] = $lesson;

        $course['liveStatus'] = $this->filterLessonStatus($lesson['startTime'], $lesson['endTime']);
        $course['liveStatus'] = ('end' == $course['liveStatus'] && $this->hasReplay($lesson['replayStatus'])) ? 'hasReplay' : $course['liveStatus'];

        return [$course];
    }

    protected function getLatestLesson($conditions)
    {
        /**
         * 根据公开课的状态进行分组
         * 判断是否有直播中的公开课，有则取最近开始的一个并返回，没有则进行下一步判断
         * 判断是否有未开始的公开课，有则取最近开始的一个并返回，没有则进行下一步判断
         * 判断是否有有回放的公开课，有则取最近结束的一个并返回，没有则进行下一步判断
         * 上述情况都没有则返回最近结束的一个公开课
         */
        $conditions = $this->_prepareLiveCourseLessonConditions($conditions);
        $latestLivingLesson = $this->searchLessons(
            array_merge($conditions, [
                'startTimeLessThan' => time(),
                'endTimeGreaterThan' => time(),
            ]),
            ['startTime' => 'DESC'], 0, 1)[0];
        if (!empty($latestLivingLesson)) {
            return $latestLivingLesson;
        }

        $latestAheadLesson = $this->searchLessons(
            array_merge($conditions, [
                'startTimeGreaterThan' => time(),
            ]),
            ['startTime' => 'ASC'], 0, 1)[0];
        if (!empty($latestAheadLesson)) {
            return $latestAheadLesson;
        }

        $latestReplayLesson = $this->searchLessons(
            array_merge($conditions, [
                'replayStatusList' => ['generated', 'videoGenerated'],
                'endTimeLessThan' => time(),
            ]),
            ['endTime' => 'DESC'], 0, 1)[0];
        if (!empty($latestReplayLesson)) {
            return $latestReplayLesson;
        }

        return $this->searchLessons(
            array_merge($conditions, [
                'endTimeLessThan' => time(),
            ]),
            ['endTime' => 'DESC'], 0, 1)[0];
    }

    protected function hasReplay($replayStatus)
    {
        return ('generated' == $replayStatus || 'videoGenerated' == $replayStatus) ? true : false;
    }

    protected function filterLessonStatus($startTime, $endTime)
    {
        if ($startTime <= time() && time() <= $endTime) {
            return 'living';
        }

        if (time() > $endTime) {
            return 'end';
        }

        if ($startTime > time()) {
            return 'ahead';
        }
    }

    protected function _prepareLiveCourseLessonConditions($conditions)
    {
        $ids = $conditions['ids'] ?? null;
        $defaultConditions = ['categoryId' => '', 'isReplay' => 0, 'courseIds' => []];
        $conditions = ArrayToolkit::filter($conditions, $defaultConditions);
        $conditions = array_merge(['types' => ['liveOpen', 'replay'], 'status' => 'published', 'parentId' => 0], $conditions);

        if (!empty($conditions['isReplay'])) {
            $conditions['endTimeLessThan'] = time();
        } elseif (isset($conditions['isReplay'])) {
            $conditions['endTimeGreaterThan'] = time();
        }

        unset($conditions['isReplay']);
        if (isset($ids)) {
            $conditions['courseIds'] = $ids;
        }

        return $conditions;
    }

    protected function deleteLessonsByCourseId($courseId)
    {
        $lessons = $this->findLessonsByCourseId($courseId);
        $this->getOpenCourseLessonDao()->deleteByCourseId($courseId);

        if ($lessons) {
            foreach ($lessons as $key => $lesson) {
                $this->dispatchEvent('open.course.lesson.delete', ['lesson' => $lesson]);
            }
        }
    }

    protected function fillLessonMediaFields(&$lesson)
    {
        if ('liveOpen' == $lesson['type'] && 'videoGenerated' != $lesson['replayStatus']) {
            $lesson['mediaName'] = '';
            $lesson['mediaSource'] = '';
            $lesson['mediaUri'] = '';
        } elseif ('self' == $lesson['mediaSource']) {
            $file = $this->getUploadFileService()->getFile($lesson['mediaId']);
            $lesson['mediaName'] = $file['filename'];
            $lesson['mediaSource'] = 'self';
            $lesson['mediaUri'] = '';
        }
        unset($lesson['media']);

        return $lesson;
    }

    protected function _filterCourseFields($fields)
    {
        $fields = ArrayToolkit::filter($fields, [
            'title' => '',
            'subtitle' => '',
            'about' => '',
            'categoryId' => 0,
            'startTime' => 0,
            'endTime' => 0,
            'tags' => '',
            'locationId' => 0,
            'address' => '',
            'locked' => 0,
            'hitNum' => 0,
            'likeNum' => 0,
            'postNum' => 0,
            'status' => 'draft',
            'lessonNum' => 0,
            'smallPicture' => '',
            'middlePicture' => '',
            'largePicture' => '',
            'teacherIds' => [],
            'recommended' => 0,
            'recommendedSeq' => 0,
            'recommendedTime' => 0,
            'studentNum' => 0,
            'updateTime' => time(),
            'orgCode' => '1.',
            'orgId' => '1',
            'replayEnable' => 0,
        ]);

        if (isset($fields['tags'])) {
            if (!empty($fields['tags'])) {
                $fields['tags'] = explode(',', $fields['tags']);
                $fields['tags'] = $this->getTagService()->findTagsByNames($fields['tags']);
                array_walk($fields['tags'], function (&$item, $key) {
                    $item = (int) $item['id'];
                });
            } else {
                $fields['tags'] = [];
            }
        }

        if (isset($fields['about'])) {
            $fields['about'] = $this->purifyHtml($fields['about'], true);
        }

        return $this->fillOrgId($fields);
    }

    protected function hasOpenCourseManagerRole($courseId, $userId)
    {
        if ($this->getCurrentUser()->hasPermission('admin_v2_open_course_manage')) {
            return true;
        }

        $member = $this->getCourseMember($courseId, $userId);

        if ($member && ('teacher' == $member['role'])) {
            return true;
        }

        return false;
    }

    protected function _prepareCourseConditions($conditions)
    {
        $conditions = array_filter($conditions, function ($value) {
            if (0 == $value) {
                return true;
            }

            return !empty($value);
        });

        if (isset($conditions['creator']) && !empty($conditions['creator'])) {
            $user = $this->getUserService()->getUserByNickname($conditions['creator']);
            $conditions['userId'] = $user ? $user['id'] : -1;
            unset($conditions['creator']);
        }

        if (isset($conditions['categoryId']) && !empty($conditions['categoryId'])) {
            $childrenIds = $this->getCategoryService()->findCategoryChildrenIds($conditions['categoryId']);
            $conditions['categoryIds'] = array_merge([$conditions['categoryId']], $childrenIds);
            unset($conditions['categoryId']);
        }

        if (isset($conditions['nickname'])) {
            $user = $this->getUserService()->getUserByNickname($conditions['nickname']);
            $conditions['userId'] = $user ? $user['id'] : -1;
            unset($conditions['nickname']);
        }

        if (!empty($conditions['title'])) {
            $conditions['titleLike'] = $conditions['title'];
            unset($conditions['title']);
        }

        return $conditions;
    }

    private function _getNextLessonNumber($courseId)
    {
        $lessonCount = $this->countLessons(['courseId' => $courseId]);

        return $lessonCount + 1;
    }

    private function _getNextCourseItemSeq($courseId)
    {
        $lessonMaxSeq = $this->getOpenCourseLessonDao()->getLessonMaxSeqByCourseId($courseId);

        return $lessonMaxSeq + 1;
    }

    private function _deleteNotUsedPictures($course)
    {
        $oldPictures = [
            'smallPicture' => $course['smallPicture'] ? $course['smallPicture'] : null,
            'middlePicture' => $course['middlePicture'] ? $course['middlePicture'] : null,
            'largePicture' => $course['largePicture'] ? $course['largePicture'] : null,
        ];

        $courseCount = $this->countCourses(['smallPicture' => $course['smallPicture']]);

        if ($courseCount <= 1) {
            $fileService = $this->getFileService();
            array_map(function ($oldPicture) use ($fileService) {
                if (!empty($oldPicture)) {
                    $fileService->deleteFileByUri($oldPicture);
                }
            }, $oldPictures);
        }
    }

    public function findCourseTeachers($courseId)
    {
        $conditions = [
            'courseId' => $courseId,
            'role' => 'teacher',
        ];
        $orders = ['seq' => 'DESC', 'createdTime' => 'DESC'];

        return $this->getOpenCourseMemberDao()->search($conditions, $orders, 0, 100);
    }

    protected function getUploadFileService()
    {
        return $this->createService('File:UploadFileService');
    }

    protected function getLiveReplayService()
    {
        return $this->createService('Course:LiveReplayService');
    }

    /**
     * @return OpenCourseDao
     */
    protected function getOpenCourseDao()
    {
        return $this->createDao('OpenCourse:OpenCourseDao');
    }

    /**
     * @return OpenCourseLessonDao
     */
    protected function getOpenCourseLessonDao()
    {
        return $this->createDao('OpenCourse:OpenCourseLessonDao');
    }

    /**
     * @return OpenCourseMemberDao
     */
    protected function getOpenCourseMemberDao()
    {
        return $this->createDao('OpenCourse:OpenCourseMemberDao');
    }

    /**
     * @return LogService
     */
    protected function getLogService()
    {
        return $this->createService('System:LogService');
    }

    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }

    protected function getFileService()
    {
        return $this->createService('Content:FileService');
    }

    protected function getTagService()
    {
        return $this->createService('Taxonomy:TagService');
    }

    protected function getCategoryService()
    {
        return $this->createService('Taxonomy:CategoryService');
    }

    protected function getLiveCourseService()
    {
        return $this->createService('OpenCourse:LiveCourseService');
    }
}
