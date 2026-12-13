<?php

namespace Topxia\MobileBundleV2\Processor\Impl;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\FileToolkit;
use AppBundle\Component\MediaParser\ParserProxy;
use Biz\Accessor\AccessorInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Topxia\MobileBundleV2\Processor\BaseProcessor;
use Topxia\MobileBundleV2\Processor\LessonProcessor;
use VipPlugin\Biz\Marketing\VipRightSupplier\CourseVipRightSupplier;

class LessonProcessorImpl extends BaseProcessor implements LessonProcessor
{
    public function getVideoMediaUrl()
    {
        $courseId = filter_var($this->getParam('courseId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $lessonId = filter_var($this->getParam('lessonId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!$courseId || !$lessonId) {
            return $this->createErrorResponse('not_courseId', '课程信息不存在！');
        }

        $user = $this->getAuthenticatedUser();
        $task = $this->getTaskService()->getTask($lessonId);
        if (empty($task) || $task['courseId'] != $courseId) {
            return $this->createErrorResponse('not_courseId', '课时信息不存在！');
        }

        $course = $this->getCourseService()->getCourse($task['courseId']);
        $activity = $this->getActivityService()->getActivity($task['activityId']);
        if (empty($course) || empty($activity) || $activity['fromCourseId'] != $course['id']) {
            return $this->createErrorResponse('not_courseId', '课时信息不存在！');
        }

        $access = $this->getLessonAccess($course, $task, $user, true);
        if (!$access) {
            return $this->createErrorResponse($user ? 'not_student' : 'not_login', '无权访问该课时！');
        }

        $lessons = $this->getCourseService()->convertTasks([$task], $course);
        if (empty($lessons)) {
            return $this->createErrorResponse('not_courseId', '课时信息不存在！');
        }
        $lesson = reset($lessons);

        if ('learn' === $access) {
            $this->getTaskService()->startTask($task['id']);
        }

        if ('self' == $lesson['mediaSource']) {
            $file = $this->getUploadFileService()->getFile($lesson['mediaId']);
            if (!empty($file) && 'local' === $file['storage']) {
                // A public free lesson can stream locally without a mobile login token.
                return $this->createLocalMediaResponse($file);
            }
        }

        $lesson = $this->coverLesson($lesson);
        if (isset($lesson['error'])) {
            return $lesson;
        }

        if ('self' == $lesson['mediaSource']) {
            return new Response($this->curlRequest('GET', $lesson['mediaUri'], null));
        }

        return $lesson['mediaUri'];
    }

    public function getLessonMaterial()
    {
        $user = $this->getAuthenticatedUser();
        if (!$user) {
            return $this->createErrorResponse('not_login', '您尚未登录！');
        }

        // This legacy parameter is the activity ID stored in course_material_v8.
        $lessonId = filter_var($this->getParam('lessonId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $activity = $lessonId ? $this->getActivityService()->getActivity($lessonId) : null;
        if (empty($activity)) {
            return $this->createErrorResponse('not_courseId', '课时信息不存在！');
        }

        $task = $this->getTaskService()->getTaskByCourseIdAndActivityId($activity['fromCourseId'], $activity['id']);
        $course = $this->getCourseService()->getCourse($activity['fromCourseId']);
        if (empty($task) || empty($course) || $task['courseId'] != $course['id'] || $task['activityId'] != $activity['id']) {
            return $this->createErrorResponse('not_courseId', '课时信息不存在！');
        }

        // Course materials have no public flag; a free media preview does not grant access.
        if (!$this->getLessonAccess($course, $task, $user)) {
            return $this->createErrorResponse('not_student', '无权访问该课时资料！');
        }

        $start = (int) $this->getParam('start', 0);
        $limit = (int) $this->getParam('limit', 10);
        $lessonMaterials = $this->controller->getMaterialService()->searchMaterials(
            [
                'courseId' => $course['id'],
                'lessonId' => $activity['id'],
                'source' => 'coursematerial',
                'type' => 'course',
            ],
            ['createdTime' => 'DESC'],
            0,
            1000
        );
        $files = $this->controller->getUploadFileService()->findFilesByIds(ArrayToolkit::column($lessonMaterials, 'fileId'));

        return [
            'start' => $start,
            'limit' => $limit,
            'total' => 1000,
            'data' => $this->filterMaterial($lessonMaterials, $files),
        ];
    }

    private function filterMaterial($lessonMaterials, $files)
    {
        $newFiles = [];

        foreach ($files as $key => $file) {
            $newFiles[$file['id']] = $file;
        }

        return array_map(function ($lessonMaterial) use ($newFiles) {
            $lessonMaterial['createdTime'] = date('c', $lessonMaterial['createdTime']);
            $field = $lessonMaterial['fileId'];
            $lessonMaterial['fileMime'] = isset($newFiles[$field]) ? $newFiles[$field]['type'] : '';

            return $lessonMaterial;
        }, $lessonMaterials);
    }

    public function downMaterial()
    {
        $courseId = $this->request->get('courseId');
        $materialId = $this->request->get('materialId');
        $user = $this->controller->getUserByToken($this->request);

        if (!$user->isLogin()) {
            return $this->createErrorResponse('not_login', '您尚未登录！');
        }

        list($course, $member) = $this->controller->getCourseService()->tryTakeCourse($courseId);

        if ($member && !$this->controller->getCourseMemberService()->isMemberNonExpired($course, $member)) {
            return 'course_materials';
        }

        if ($member && 'vip_join' == $member['joinedChannel']) {
            if ('ok' != $this->controller->getVipService()->checkUserVipRight($member['userId'], CourseVipRightSupplier::CODE, $course['id'])) {
                return 'course_show';
            }
        }

        $material = $this->controller->getMaterialService()->getMaterial($courseId, $materialId);

        if (empty($material)) {
            throw new \RuntimeException('资料不存在');
        }

        return $this->controller->forward('TopxiaWebBundle:UploadFile:download', ['fileId' => $material['fileId']]);
    }

    public function learnLesson()
    {
        $courseId = $this->getParam('courseId');
        $lessonId = $this->getParam('lessonId');
        $user = $this->controller->getuserByToken($this->request);
        $task = $this->getTaskService()->getTask($lessonId);

        if (!$user->isLogin()) {
            return $this->createErrorResponse('not_login', '您尚未登录！');
        }

        try {
            if ($this->canStartTask($task)) {
                $this->getActivityService()->trigger($task['activityId'], 'start', [
                    'task' => $task,
                ]);
            }

            $this->getTaskService()->finishTaskResult($task['id']);
        } catch (\Exception $e) {
            return $this->createErrorResponse('404', $e->getMessage());
        }

        return 'finished';
    }

    public function getLessonStatus()
    {
        $user = $this->controller->getuserByToken($this->request);
        $courseId = $this->getParam('courseId');
        $lessonId = $this->getParam('lessonId');

        if ($user->isLogin()) {
            $learnStatus = $this->getTaskResultService()->getUserTaskResultByTaskId($lessonId);
            if ($learnStatus) {
                $learnStatus['lessonId'] = $lessonId;
            }

            $conditions = [
                'lessonId' => $lessonId,
                'source' => 'courseactivity',
                'type' => 'course',
            ];
            $lessonMaterialCount = $this->getMaterialService()->countMaterials($conditions);

            return [
                'learnStatus' => $learnStatus,
                'hasMaterial' => empty($lessonMaterialCount) ? false : true,
            ];
        }

        return [];
    }

    public function getLearnStatus()
    {
        $user = $this->controller->getuserByToken($this->request);
        $courseId = $this->getParam('courseId');

        if ($user->isLogin() && !empty($courseId)) {
            $taskResults = $this->controller->getTaskResultService()->findUserTaskResultsByCourseId($courseId);
            $learnStatuses = [];
            foreach ($taskResults as $result) {
                if ('finish' === $result['status']) {
                    $status = 'finished';
                } elseif ('start' === $result['status']) {
                    $status = 'learning';
                } else {
                    continue;
                }
                $learnStatuses[$result['courseTaskId']] = $status;
            }
        } else {
            $learnStatuses = [];
        }

        return $learnStatuses;
    }

    public function unLearnLesson()
    {
        $courseId = $this->getParam('courseId');
        $lessonId = $this->getParam('lessonId');
        $user = $this->controller->getuserByToken($this->request);

        if (!$user->isLogin()) {
            return $this->createErrorResponse('not_login', '您尚未登录！');
        }

        $this->controller->getCourseService()->cancelLearnLesson($courseId, $lessonId);

        return 'learning';
    }

    public function getCourseDownLessons()
    {
        $courseId = $this->getParam('courseId');
        $user = $this->controller->getuserByToken($this->request);

        if (!$this->controller->getCourseService()->canTakeCourse($courseId)) {
            return $this->createErrorResponse('403', 'Access Denied');
        }
        $course = $this->controller->getCourseService()->getCourse($courseId);
        $lessons = $this->controller->getCourseService()->findCourseTasksAndChapters($courseId);

        $lessons = $this->controller->filterItems($lessons);

        $fileIds = ArrayToolkit::column($lessons, 'mediaId');

        $files = ArrayToolkit::index($this->getUploadFileService()->findFilesByIds($fileIds), 'id');
        $files = array_map(function ($file) {
            $file['convertParams'] = null; //过滤convertParams防止移动端报错

            return $file;
        }, $files);

        $lessons = $this->filterLessons($lessons, $files);

        return [
            'lessons' => array_values($lessons),
            'course' => $this->controller->filterCourse($course),
        ];
    }

    public function getCourseLessons()
    {
        $user = $this->controller->getuserByToken($this->request);
        $courseId = $this->getParam('courseId');

        $lessons = $this->controller->getCourseService()->findCourseTasksAndChapters($courseId);
        $lessons = $this->controller->filterItems($lessons);

        if ($user->isLogin()) {
            $learnStatuses = $this->_findUserLearnTaskStatus($courseId);
        } else {
            $learnStatuses = null;
        }

        $files = $this->getUploadFiles($courseId);
        $lessons = $this->filterLessons($lessons, $files);

        return [
            'lessons' => array_values($lessons),
            'learnStatuses' => empty($learnStatuses) ? ['-1' => 'learning'] : $learnStatuses,
        ];
    }

    private function makeTryLookVideoUrl($lessons, $courseId)
    {
        $course = $this->getCourseService()->getCourse($courseId);

        foreach ($lessons as $key => $lesson) {
            if ('video' == $lesson['type']) {
                $lessonFree = $this->isLessonFree($lesson);
                $courseTryLookAble = $this->isCourseTryLookAble($course);

                if ($lessonFree) {
                    $lessons[$key] = $this->getVideoLesson($lesson);
                }

                if ($courseTryLookAble && !$lessonFree) {
                    $tryLookTime = $course['tryLookTime'];
                    $options = ['watchTimeLimit' => $tryLookTime * 60];
                    $lessons[$key] = $this->getVideoLesson($lesson, $options);
                }
            }
        }

        return $lessons;
    }

    private function isCourseTryLookAble($course)
    {
        return empty($course['tryLookable']) ? false : true;
    }

    private function isLessonFree($lesson)
    {
        return empty($lesson['free']) ? false : true;
    }

    private function getUploadFiles($courseId)
    {
        $conditions = [
            'targetType' => 'courselesson',
            'targetId' => $courseId,
        ];

        $files = $this->getUploadFileService()->searchFiles(
            $conditions,
            ['createdTime' => 'DESC'],
            0,
            100
        );

        $uploadFiles = [];

        foreach ($files as $key => $file) {
            unset($file['metas']);
            unset($file['metas2']);
            unset($file['hashId']);
            unset($file['etag']);
            $uploadFiles[$file['id']] = $file;
        }

        return $uploadFiles;
    }

    public function getLesson()
    {
        $courseId = $this->getParam('courseId');
        $lessonId = $this->getParam('lessonId');
        $ssl = $this->request->isSecure() ? true : false;

        $course = $this->getCourseService()->getCourse($courseId);
        if (empty($course)) {
            return $this->createErrorResponse('not_courseId', '课程信息不存在！');
        }

        $user = $this->controller->getUserByToken($this->request);
        $lesson = $this->getTaskService()->getTask($lessonId);
        $lessons = $this->getCourseService()->convertTasks([$lesson], $course);
        $lesson = $lessons[0];

        if (empty($lesson)) {
            return $this->createErrorResponse('not_courseId', '课时信息不存在！');
        }

        if (1 == $lesson['free']) {
            if ($user->isLogin()) {
                if ($this->controller->getCourseMemberService()->isCourseStudent($courseId, $user['id'])) {
                    $this->getTaskService()->startTask($lesson['id']);
                }
            }

            return $this->coverLesson($lesson, $ssl);
        }

        if (!$user->isLogin()) {
            return $this->createErrorResponse('not_login', '您尚未登录，不能查看该课时');
        }

        if ($this->controller->getCourseMemberService()->isCourseStudent($courseId, $user['id'])) {
            $this->getTaskService()->startTask($lesson['id']);
        }

        $member = $this->controller->getCourseMemberService()->getCourseMember($courseId, $user['id']);
        $member = $this->previewAsMember($member, $courseId, $user);

        if ($member && in_array($member['role'], ['teacher', 'student'])) {
            return $this->coverLesson($lesson, $ssl);
        }

        return $this->createErrorResponse('not_student', '你不是该课程学员，请加入学习!');
    }

    private function getTestpaperLesson($lesson)
    {
        $user = $this->controller->getUser();
        $id = $lesson['mediaId'];

        $testpaper = $this->getTestpaperService()->getTestpaper($id);

        if (empty($testpaper)) {
            return $this->createErrorResponse('error', '试卷不存在!');
        }

        $testResult = $this->getTestpaperService()->getUserLatelyResultByTestId($user['id'], $id, $lesson['courseId'], $lesson['activityId'], 'testpaper');
        $lesson['content'] = [
            'status' => empty($testResult) ? 'nodo' : $testResult['status'],
            'resultId' => empty($testResult) ? 0 : $testResult['id'],
        ];

        return $lesson;
    }

    public function getTestpaperInfo()
    {
        $id = $this->getParam('testId');
        $user = $this->controller->getUserByToken($this->request);

        if (!$user->isLogin()) {
            return $this->createErrorResponse('not_login', '您尚未登录，不能查看该课时');
        }

        $testpaper = $this->getTestpaperService()->getTestpaper($id);

        if (empty($testpaper)) {
            return $this->createErrorResponse('error', '试卷已删除，请联系管理员。!');
        }

        $items = $this->getTestpaperService()->showTestpaperItems($id);
        $testpaper['metas']['question_type_seq'] = array_keys($items);

        return [
            'testpaper' => $testpaper,
            'items' => $this->filterTestpaperItems($items),
        ];
    }

    private function filterTestpaperItems($items)
    {
        $itemArray = [];

        foreach ($items as $questionType => $item) {
            $itemArray[$questionType] = count($item);
        }

        return $itemArray;
    }

    private function coverLesson($lesson, $ssl = false)
    {
        $lesson['createdTime'] = date('c', $lesson['createdTime']);

        switch ($lesson['type']) {
            case 'ppt':
                return $this->getPPTLesson($lesson);
            case 'audio':
            case 'video':
                return $this->getVideoLesson($lesson);
            case 'testpaper':
                return $this->getTestpaperLesson($lesson);
            case 'document':
                return $this->getDocumentLesson($lesson, $ssl);
            default:
                $lesson['content'] = $this->wrapContent($lesson['content']);
        }

        return $lesson;
    }

    protected function makeTokenData($fields)
    {
        $options = [];
        if (!empty($fields['options'])) {
            $options = $fields['options'];
            unset($fields['options']);
        }

        return array_merge($fields, $options);
    }

    private function getVideoLesson($lesson, $options = null)
    {
        $token = $this->controller->getUserToken($this->request);
        $mediaId = $lesson['mediaId'];
        $mediaSource = $lesson['mediaSource'];
        $mediaUri = $lesson['mediaUri'];
        if ($lesson['length'] > 0) {
            $lesson['length'] = $this->getContainer()->get('web.twig.extension')->durationFilter($lesson['length']);
        } else {
            $lesson['length'] = '';
        }

        if ('self' == $mediaSource) {
            $file = $this->controller->getUploadFileService()->getFullFile($lesson['mediaId']);

            if (!empty($file)) {
                if ('cloud' == $file['storage']) {
                    $lesson['mediaConvertStatus'] = $file['status'];

                    if (!empty($file['metas2']) && !empty($file['metas2']['sd']['key'])) {
                        if (isset($file['convertParams']['convertor']) && ('HLSEncryptedVideo' == $file['convertParams']['convertor'])) {
                            $headLeaderInfo = $this->getHeadLeaderInfo();

                            if ($headLeaderInfo) {
                                $token = $this->getTokenService()->makeToken('hls.playlist', [
                                    'data' => [
                                        'id' => $headLeaderInfo['id'],
                                        'fromApi' => true,
                                    ],
                                    'times' => 2,
                                    'duration' => 3600,
                                ]);

                                $headUrl = [
                                    'url' => $this->controller->generateUrl('hls_playlist', [
                                        'id' => $headLeaderInfo['id'],
                                        'token' => $token['token'],
                                        'line' => $this->request->get('line'),
                                        'hideBeginning' => 1,
                                    ], UrlGeneratorInterface::ABSOLUTE_URL),
                                ];

                                $lesson['headUrl'] = $headUrl['url'];
                                $lesson['headLength'] = $headLeaderInfo['length'];
                            }

                            $token = $this->getTokenService()->makeToken('hls.playlist', [
                                'data' => $this->makeTokenData([
                                    'id' => $file['id'],
                                    'fromApi' => true,
                                    'options' => $options,
                                ]),
                                'times' => 2,
                                'duration' => 3600,
                            ]);

                            $url = [
                                'url' => $this->controller->generateUrl('hls_playlist', [
                                    'id' => $file['id'],
                                    'token' => $token['token'],
                                    'line' => $this->request->get('line'),
                                    'hideBeginning' => 1,
                                ], UrlGeneratorInterface::ABSOLUTE_URL),
                            ];
                        } else {
                            throw new \RuntimeException('当前视频不支持播放！');
                        }

                        $lesson['mediaUri'] = (isset($url) && is_array($url) && !empty($url['url'])) ? $url['url'] : '';
                    } else {
                        if (!empty($file['metas']) && !empty($file['metas']['hd']['key'])) {
                            $key = $file['metas']['hd']['key'];
                        } else {
                            if ('video' == $file['type']) {
                                $key = null;
                            } else {
                                $key = $file['hashId'];
                            }
                        }

                        if ($key) {
                            $result = $this->controller->getMaterialLibService()->player($file['globalId']);
                            $lesson['mediaUri'] = $result['url'];
                        } else {
                            $lesson['mediaUri'] = '';
                        }
                    }
                } else {
                    $lesson['mediaUri'] = $this->request->getSchemeAndHttpHost()."/mapi_v2/Lesson/getLocalVideo?targetId={$file['id']}&token={$token['token']}";
                }
            } else {
                $lesson['mediaUri'] = '';
            }
        } else {
            $proxy = new ParserProxy();
            $lesson = $proxy->prepareMediaUriForMobile($lesson, $this->getScheme());
        }

        return $lesson;
    }

    public function getLocalVideo()
    {
        $user = $this->getAuthenticatedUser();

        if (!$user) {
            return $this->createErrorResponse('not_login', '您尚未登录！');
        }

        $fileId = filter_var($this->getParam('targetId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $file = $fileId ? $this->getUploadFileService()->getFile($fileId) : null;
        if (empty($file) || 'local' !== $file['storage'] || !in_array($file['type'], ['video', 'audio'], true)) {
            return $this->createErrorResponse('error', '视频文件不存在!');
        }

        // targetId on an upload is a course set, not proof of access to this file.
        $materials = $this->getMaterialService()->searchMaterials(
            ['fileId' => $file['id'], 'source' => 'courseactivity', 'type' => 'course'],
            ['id' => 'ASC'],
            0,
            PHP_INT_MAX
        );
        if (empty($materials)) {
            return $this->createErrorResponse('not_student', '无权访问该视频！');
        }

        $activities = ArrayToolkit::index($this->getActivityService()->findActivities(ArrayToolkit::column($materials, 'lessonId'), true), 'id');
        foreach ($materials as $material) {
            $activity = isset($activities[$material['lessonId']]) ? $activities[$material['lessonId']] : null;
            if (empty($activity) || $activity['fromCourseId'] != $material['courseId']
                || !in_array($activity['mediaType'], ['video', 'audio'], true)
                || !isset($activity['ext']['mediaId'])
                || ('video' === $activity['mediaType'] && (!isset($activity['ext']['mediaSource']) || 'self' !== $activity['ext']['mediaSource']))
                || $activity['ext']['mediaId'] != $file['id']) {
                continue;
            }

            $task = $this->getTaskService()->getTaskByCourseIdAndActivityId($activity['fromCourseId'], $activity['id']);
            $course = $this->getCourseService()->getCourse($activity['fromCourseId']);
            if (empty($task) || empty($course) || $task['courseId'] != $course['id'] || $task['activityId'] != $activity['id']) {
                continue;
            }

            if ($this->getLessonAccess($course, $task, $user, true)) {
                return $this->createLocalMediaResponse($file);
            }
        }

        return $this->createErrorResponse('not_student', '无权访问该视频！');
    }

    private function createLocalMediaResponse($file)
    {
        if ('local' !== $file['storage'] || !in_array($file['type'], ['video', 'audio'], true)) {
            return $this->createErrorResponse('error', '视频文件不存在!');
        }

        $response = BinaryFileResponse::create($file['fullpath'], 200, [], false);
        $response->trustXSendfileTypeHeader();
        $mimeType = FileToolkit::getMimeTypeByExtension($file['ext']);

        if ($mimeType) {
            $response->headers->set('Content-Type', $mimeType);
        }

        return $response;
    }

    private function getLessonAccess($course, $task, $user, $allowFree = false)
    {
        try {
            if ($user && $this->getCourseService()->hasCourseManagerRole($course['id'])) {
                return 'manage';
            }

            if ('published' !== $task['status'] || empty($course['canLearn'])) {
                return false;
            }

            $courseSet = $this->controller->getCourseSetService()->getCourseSet($course['courseSetId']);
            if (empty($courseSet) || empty($courseSet['canLearn'])) {
                return false;
            }

            if ($user && $this->canLearnLesson($course, $task, $user)) {
                return 'learn';
            }

            if ($allowFree && !empty($task['isFree']) && 'published' === $course['status']
                && in_array($courseSet['status'], ['published', 'unpublished'], true)
                && ($user || $this->getSettingService()->node('course.allowAnonymousPreview', 1))) {
                return 'preview';
            }
        } catch (\Exception $e) {
            // A failed permission check must never fall through to media or file output.
            return false;
        }

        return false;
    }

    private function canLearnLesson($course, $task, $user)
    {
        $member = $this->getCourseMemberService()->getCourseMember($course['id'], $user['id']);
        if (empty($member) || 'student' !== $member['role'] || !empty($member['locked'])) {
            return false;
        }

        $access = $this->getCourseService()->canLearnCourse($course['id']);
        if (AccessorInterface::SUCCESS !== $access['code'] || !$this->getCourseMemberService()->isMemberNonExpired($course, $member)) {
            return false;
        }

        if ('classroom' === $member['joinedType'] && !empty($member['classroomId'])) {
            $classroomService = $this->controller->getService('Classroom:ClassroomService');
            $classroomMember = $classroomService->getClassroomMember($member['classroomId'], $user['id']);
            if (empty($classroomMember) || !empty($classroomMember['locked'])) {
                return false;
            }

            $access = $classroomService->canLearnClassroom($member['classroomId']);
            if (AccessorInterface::SUCCESS !== $access['code']) {
                return false;
            }
        }

        return $this->getTaskService()->canLearnTask($task['id']);
    }

    private function getPPTLesson($lesson)
    {
        $file = $this->controller->getUploadFileService()->getFullFile($lesson['mediaId']);

        if (empty($file)) {
            return $this->createErrorResponse('not_ppt', '获取ppt课时失败!');
        }

        if ('success' != $file['convertStatus']) {
            if ('error' == $file['convertStatus']) {
                return $this->createErrorResponse('not_ppt', 'PPT文档转换失败，请到课程文件管理中，重新转换!');
            } else {
                return $this->createErrorResponse('not_ppt', 'PPT文档还在转换中，还不能查看，请稍等。!');
            }
        }

        $ppt = $this->controller->getMaterialLibService()->player($file['globalId']);

        if (isset($ppt['convertStatus'])) {
            $ppt = [];
        }

        $lesson['content'] = $ppt['images'];

        return $lesson;
    }

    private function getDocumentLesson($lesson, $ssl = false)
    {
        $file = $this->controller->getUploadFileService()->getFullFile($lesson['mediaId']);

        if (empty($file)) {
            return $this->createErrorResponse('not_document', '文档还在转换中，还不能查看，请稍等。!');
        }

        if ('success' != $file['convertStatus']) {
            if ('error' == $file['convertStatus']) {
                return $this->createErrorResponse('not_document', '文档转换失败，请联系管理员!');
            } else {
                return $this->createErrorResponse('not_document', '文档还在转换中，还不能查看，请稍等!');
            }
        }

        $result = $this->controller->getMaterialLibService()->player($file['globalId'], $ssl);

        $content = $lesson['content'];
        $content = $this->controller->convertAbsoluteUrl($this->request, $content);

        $response = $this->controller->render('material-lib/player/global-document-player.html.twig', [
                'globalId' => $file['globalId'],
                'token' => $result['token'],
            ]);

        $lesson['content'] = $response->getContent();

        return $lesson;
    }

    private function getHeadLeaderInfo()
    {
        $storage = $this->controller->getSettingService()->get('storage');

        if (!empty($storage) && array_key_exists('video_header', $storage) && $storage['video_header']) {
            $file = $this->controller->getUploadFileService()->getFileByTargetType('headLeader');

            return $file;
        }

        return false;
    }

    private function wrapContent($content)
    {
        $content = $this->controller->convertAbsoluteUrl($this->request, $content);

        $render = $this->controller->render('TopxiaMobileBundleV2:Content:index.html.twig', [
            'content' => $content,
        ]);

        return $render->getContent();
    }

    private function filterLessons($lessons, $files)
    {
        return array_map(function ($lesson) use ($files) {
            $lesson['content'] = '';

            if (isset($lesson['mediaId'])) {
                $file = isset($files[$lesson['mediaId']]) ? $files[$lesson['mediaId']] : null;
                $lesson['uploadFile'] = $file;
                $lesson['mediaName'] = isset($file['filename']) ? $file['filename'] : '';
            }

            unset($lesson['tags']);

            return $lesson;
        }, $lessons);
    }

    private function _findUserLearnTaskStatus($courseId)
    {
        $taskResults = $this->controller->getTaskResultService()->findUserTaskResultsByCourseId($courseId);
        $learnStatuses = [];
        foreach ($taskResults as $result) {
            if ('finish' === $result['status']) {
                $status = 'finished';
            } elseif ('start' === $result['status']) {
                $status = 'learning';
            } else {
                continue;
            }
            $learnStatuses[$result['courseTaskId']] = $status;
        }

        return $learnStatuses;
    }

    private function canStartTask($task)
    {
        $activity = $this->getActivityService()->getActivity($task['activityId']);
        $config = $this->getActivityService()->getActivityConfig($activity['mediaType']);

        return $config->allowTaskAutoStart($activity);
    }

    protected function getActivityService()
    {
        return $this->controller->getService('Activity:ActivityService');
    }

    protected function getTaskResultService()
    {
        return $this->controller->getService('Task:TaskResultService');
    }

    protected function getMaterialService()
    {
        return $this->controller->getService('Course:MaterialService');
    }

    protected function getTaskService()
    {
        return $this->controller->getService('Task:TaskService');
    }
}
