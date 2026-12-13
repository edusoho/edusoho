<?php

namespace Biz\Course\Service\Impl;

use AppBundle\Common\ArrayToolkit;
use Biz\AppLoggerConstant;
use Biz\BaseService;
use Biz\Classroom\Service\ClassroomService;
use Biz\Common\CommonException;
use Biz\Content\Service\FileService;
use Biz\Course\CourseException;
use Biz\Course\CourseSetException;
use Biz\Course\Dao\CourseDao;
use Biz\Course\Dao\CourseSetDao;
use Biz\Course\Service\CourseDeleteService;
use Biz\Course\Service\CourseNoteService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MaterialService;
use Biz\Course\Service\MemberService;
use Biz\Goods\Mediator\CourseSetGoodsMediator;
use Biz\Goods\Service\GoodsService;
use Biz\MultiClass\MultiClassException;
use Biz\MultiClass\Service\MultiClassService;
use Biz\Product\Service\ProductService;
use Biz\QuestionBank\Service\QuestionBankService;
use Biz\Review\Service\ReviewService;
use Biz\S2B2C\Service\CourseProductService;
use Biz\System\Service\LogService;
use Biz\Taxonomy\Service\TagService;
use Biz\User\Service\UserService;
use Biz\User\UserException;
use Biz\WrongBook\Service\WrongQuestionService;
use Codeages\Biz\Framework\Event\Event;

class CourseSetServiceImpl extends BaseService implements CourseSetService
{
    public function findCourseSetsByParentIdAndLocked($parentId, $locked)
    {
        return $this->getCourseSetDao()->findCourseSetsByParentIdAndLocked($parentId, $locked);
    }

    public function findProductIdAndGoodsIdsByIds($ids)
    {
        return $this->getCourseSetDao()->findProductIdAndGoodsIdsByIds($ids);
    }

    // Refactor: recommendCourseSet
    public function recommendCourse($id, $number)
    {
        $this->tryManageCourseSet($id);
        if (!is_numeric($number)) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $fields = [
            'recommended' => 1,
            'recommendedSeq' => (int) $number,
            'recommendedTime' => time(),
        ];

        $courseSet = $this->getCourseSetDao()->update($id, $fields);
        $this->getCourseSetGoodsMediator()->onRecommended($courseSet);

        $this->dispatchEvent('courseSet.recommend', new Event($courseSet, $fields));

        return $courseSet;
    }

    // Refactor: cancelRecommendCourseSet
    public function cancelRecommendCourse($id)
    {
        $this->tryManageCourseSet($id);
        $fields = [
            'recommended' => 0,
            'recommendedTime' => 0,
            'recommendedSeq' => 0,
        ];
        $courseSet = $this->getCourseSetDao()->update(
            $id,
            $fields
        );
        $this->getCourseSetGoodsMediator()->onCancelRecommended($courseSet);

        $this->dispatchEvent('courseSet.recommend.cancel', new Event($courseSet, $fields));
    }

    /**
     * {@inheritdoc}
     */
    public function findRandomCourseSets($conditions, $num = 3)
    {
        $count = $this->countCourseSets($conditions);
        $max = $count - $num - 1;
        if ($max < 0) {
            $max = 0;
        }
        $offset = rand(0, $max);

        return $this->searchCourseSets($conditions, 'latest', $offset, $num);
    }

    public function tryManageCourseSet($id, $permission = 'admin_v2_course_content_manage')
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin()) {
            $this->createNewException(UserException::UN_LOGIN());
        }
        $courseSet = $this->getCourseSetDao()->get($id);
        if (empty($courseSet)) {
            $this->createNewException(CourseSetException::NOTFOUND_COURSESET());
        }
        if ($courseSet['parentId'] > 0) {
            $classroomCourse = $this->getClassroomService()->getClassroomCourseByCourseSetId($id);
            if (!empty($classroomCourse)) {
                $classroom = $this->getClassroomService()->getClassroom($classroomCourse['classroomId']);
                if (!empty($classroom) && $classroom['headTeacherId'] == $user['id']) {
                    //班主任有权管理班级下所有课程
                    return $courseSet;
                }
            }
        }
        if (!$this->hasCourseSetManageRole($id) && !$user->hasPermission($permission)) {
            $this->createNewException(CourseSetException::FORBIDDEN_MANAGE());
        }

        return $courseSet;
    }

    public function hasCourseSetManageRole($courseSetId = 0)
    {
        $user = $this->getCurrentUser();

        if (!$user->isLogin()) {
            return false;
        }

        if ($this->hasAdminRole()) {
            return true;
        }

        if (empty($courseSetId)) {
            return $user->isTeacher();
        }

        $courseSet = $this->getCourseSetDao()->get($courseSetId);
        if (empty($courseSet)) {
            return false;
        }

        if ($courseSet['creator'] == $user->getId()) {
            return true;
        }

        if ($courseSet['parentId'] > 0) {
            $classroomCourse = $this->getClassroomService()->getClassroomCourseByCourseSetId($courseSetId);
            if (!empty($classroomCourse)) {
                $classroom = $this->getClassroomService()->getClassroom($classroomCourse['classroomId']);
                if (!empty($classroom) && $classroom['headTeacherId'] == $user['id'] || $user->hasPermission('admin_v2_classroom')) {
                    return true;
                }
            }
        }

        $teachers = $this->getCourseMemberService()->findCourseSetTeachersAndAssistant($courseSetId);
        $teacherIds = ArrayToolkit::column($teachers, 'userId');

        $courses = $this->getCourseService()->findCoursesByCourseSetId($courseSetId);
        foreach ($courses as $course) {
            if (in_array($user->getId(), $teacherIds)) {
                $canManageRole = $this->getCourseService()->hasCourseManagerRole($course['id']);
                if ($canManageRole) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function hasAdminRole()
    {
        $user = $this->getCurrentUser();

        return $user->hasPermission('admin_course_content_manage') || $user->hasPermission('admin_v2_course_content_manage');
    }

    public function searchCourseSets(array $conditions, $orderBys, $start, $limit, $columns = [], $withMarketingInfo = false)
    {
        $orderBys = $this->getOrderBys($orderBys);
        $preparedCondtions = $this->prepareConditions($conditions);
        $courseSets = $this->getCourseSetDao()->search($preparedCondtions, $orderBys, $start, $limit, $columns);

        if ($withMarketingInfo) {
            $relatedInfos = ArrayToolkit::index($this->findProductIdAndGoodsIdsByIds(ArrayToolkit::column($courseSets, 'id')), 'courseSetId');
            foreach ($courseSets as &$courseSet) {
                $courseSet['productId'] = !empty($relatedInfos[$courseSet['id']]) ? $relatedInfos[$courseSet['id']]['productId'] : null;
                $courseSet['goodsId'] = !empty($relatedInfos[$courseSet['id']]) ? $relatedInfos[$courseSet['id']]['goodsId'] : null;
            }
        }

        if ($this->isPluginInstalled('Discount') && method_exists("DiscountPlugin\Biz\Discount\Service\DiscountService", 'getDiscountsByIds')) {
            $discountIds = ArrayToolkit::column($courseSets, 'discountId');
            $discountIds = array_values(array_filter($discountIds));
            if (!empty($discountIds)) {
                $discounts = $this->getDiscountService()->getDiscountsByIds($discountIds);
                $discounts = ArrayToolkit::index($discounts, 'id');
                foreach ($courseSets as &$courseSet) {
                    if (!empty($courseSet['discountId']) && $courseSet['discountId'] > 0) {
                        $courseSet['discountEndtime'] = $discounts[$courseSet['discountId']]['endTime'];
                    }
                }
                unset($courseSet);
            }
        }

        return $courseSets;
    }

    public function countCourseSets(array $conditions)
    {
        $conditions = $this->prepareConditions($conditions);

        return $this->getCourseSetDao()->count($conditions);
    }

    // Refactor: countLearnCourseSets
    public function countUserLearnCourseSets($userId)
    {
        $sets = $this->findLearnCourseSetsByUserId($userId);
        $ids = ArrayToolkit::column($sets, 'id');

        if (empty($ids)) {
            return 0;
        }

        //屏蔽预约课程
        $count = $this->countCourseSets(
            [
                'ids' => $ids,
                'status' => 'published',
                'excludeTypes' => ['reservation'],
                'parentId' => 0,
            ]
        );

        return $count;
    }

    // Refactor: searchLearnCourseSets
    public function searchUserLearnCourseSets($userId, $start, $limit)
    {
        $sets = $this->findLearnCourseSetsByUserId($userId);
        $ids = ArrayToolkit::column($sets, 'id');

        if (empty($ids)) {
            return [];
        }

        //屏蔽预约课程
        return $this->searchCourseSets(
            [
                'ids' => $ids,
                'status' => 'published',
                'excludeTypes' => ['reservation'],
                'parentId' => 0,
            ],
            [
                'createdTime' => 'DESC',
            ],
            $start,
            $limit
        );
    }

    // Refactor: countTeachingCourseSets
    public function countUserTeachingCourseSets($userId, array $conditions)
    {
        $members = $this->getCourseMemberService()->findMembersByUserIdAndRoles($userId, ['teacher', 'assistant']);
        $ids = ArrayToolkit::column($members, 'courseSetId');

        if (empty($ids)) {
            return 0;
        }

        $conditions = array_merge($conditions, ['ids' => $ids]);
        //屏蔽预约课程
        $conditions['excludeTypes'] = ['reservation'];

        return $this->countCourseSets($conditions);
    }

    // Refactor: searchTeachingCourseSets
    public function searchUserTeachingCourseSets($userId, array $conditions, $start, $limit)
    {
        $members = $this->getCourseMemberService()->findMembersByUserIdAndRoles($userId, ['teacher', 'assistant']);
        $ids = ArrayToolkit::column($members, 'courseSetId');

        if (empty($ids)) {
            return [];
        }

        $conditions = array_merge($conditions, ['ids' => $ids]);
        //屏蔽预约课程
        $conditions['excludeTypes'] = ['reservation'];

        return $this->searchCourseSets($conditions, ['createdTime' => 'DESC'], $start, $limit);
    }

    public function searchCourseSetsByTeacherOrderByStickTime($conditions, $orderBy, $userId, $start, $limit)
    {
        //屏蔽预约课程
        $conditions['excludeTypes'] = ['reservation'];

        return $this->getCourseSetDao()->searchCourseSetsByTeacherOrderByStickTime($conditions, $orderBy, $userId, $start, $limit);
    }

    public function findCourseSetsByCourseIds(array $courseIds)
    {
        $courses = $this->getCourseService()->findCoursesByIds($courseIds);
        $courseSetIds = ArrayToolkit::column($courses, 'courseSetId');

        return $this->findCourseSetsByIds($courseSetIds);
    }

    public function findCourseSetsByIds(array $ids)
    {
        $courseSets = $this->getCourseSetDao()->findByIds($ids);

        return ArrayToolkit::index($courseSets, 'id');
    }

    public function findCourseSetsByIdsWithMarketingInfo(array $ids)
    {
        $courseSets = $this->getCourseSetDao()->findByIds($ids);
        $relatedInfos = ArrayToolkit::index($this->findProductIdAndGoodsIdsByIds(ArrayToolkit::column($courseSets, 'id')), 'courseSetId');
        foreach ($courseSets as &$courseSet) {
            $courseSet['productId'] = !empty($relatedInfos[$courseSet['id']]) ? $relatedInfos[$courseSet['id']]['productId'] : null;
            $courseSet['goodsId'] = !empty($relatedInfos[$courseSet['id']]) ? $relatedInfos[$courseSet['id']]['goodsId'] : null;
        }

        return ArrayToolkit::index($courseSets, 'id');
    }

    public function findCourseSetsLikeTitle($title)
    {
        return $this->getCourseSetDao()->findLikeTitle($title);
    }

    public function findCourseSetsByCategoryIdAndCreator($categoryId, $creator)
    {
        return $this->getCourseSetDao()->findCourseSetsByCategoryIdAndCreator($categoryId, $creator);
    }

    public function getCourseSet($id)
    {
        return $this->getCourseSetDao()->get($id);
    }

    public function createCourseSet($courseSet)
    {
        $created = $this->addCourseSet($courseSet);
        $defaultCourse = $this->addDefaultCourse($courseSet, $created);

        //update courseSet defaultId
        $created = $this->getCourseSetDao()->update($created['id'], ['defaultCourseId' => $defaultCourse['id']]);

        return $created;
    }

    public function copyCourseSet($classroomId, $courseSetId, $courseId)
    {
        //$courseSet = $this->tryManageCourseSet($courseSetId);
        $courseSet = $this->getCourseSet($courseSetId);

        $newCourse = $this->biz['classroom_course_copy']->copy($courseSet, ['courseId' => $courseId, 'classroomId' => $classroomId]);

        $this->dispatchEvent(
            'classroom.course.copy',
            new Event(
                $newCourse,
                ['classroomId' => $classroomId, 'courseSetId' => $courseSetId, 'courseId' => $courseId]
            )
        );

        return $newCourse;
    }

    public function cloneCourseSet($courseSetId, $params = [])
    {
        $courseSet = $this->getCourseSetDao()->get($courseSetId);
        try {
            $this->beginTransaction();
            $courseSet = $this->getCourseSet($courseSetId);
            if (empty($courseSet)) {
                $this->createNotFoundException('courseSet not found');
            }
            $this->biz['course_set_courses_copy']->copy($courseSet, ['params' => $params]);

            $this->getLogService()->info(AppLoggerConstant::COURSE, 'clone_course_set', "复制课程 - {$courseSet['title']}(#{$courseSetId}) 成功", ['courseSetId' => $courseSetId]);
            $this->commit();
        } catch (\Exception $e) {
            $this->rollback();
            $this->getLogService()->error(AppLoggerConstant::COURSE, 'clone_course_set', "复制课程 - {$courseSet['title']}(#{$courseSetId}) 失败", ['error' => $e->getMessage()]);

            throw $e;
        }
    }

    public function updateCourseSet($id, $fields)
    {
        if (!ArrayToolkit::requireds($fields, ['title', 'categoryId', 'serializeMode'])) {
            $this->createNewException(CommonException::ERROR_PARAMETER_MISSING());
        }
        if (!in_array($fields['serializeMode'], ['none', 'serialized', 'finished'])) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $courseSet = $this->tryManageCourseSet($id);
        $oldCourseSet = $courseSet;

        $fields = ArrayToolkit::parts(
            $fields,
            [
                'title',
                'subtitle',
                'tags',
                'categoryId',
                'serializeMode',
                'smallPicture',
                'middlePicture',
                'largePicture',
                'teacherIds',
                'orgCode',
                'summary',
                'goals',
                'audiences',
            ]
        );

        $fields = $this->filterFields($fields);
        $isCoursesSummaryEmpty = $this->getCourseService()->isCourseSetCoursesSummaryEmpty($courseSet['id']);
        if ($isCoursesSummaryEmpty && $courseSet['summary'] != $fields['summary']) {
            $this->updateCourseSummary($courseSet);
        }
        $this->updateCourseSerializeMode($courseSet, $fields);

        $courseSet = $this->getCourseSetDao()->update($courseSet['id'], $fields);

        $this->dispatchEvent('course-set.update', new Event($courseSet, ['oldCourseSet' => $oldCourseSet]));

        $this->getCourseSetGoodsMediator()->onUpdateNormalData($courseSet);

        return $courseSet;
    }

    protected function updateCourseSerializeMode($courseSet, $fields)
    {
        if (isset($fields['serializeMode']) && $fields['serializeMode'] !== $courseSet['serializeMode']) {
            $courses = $this->getCourseDao()->findByCourseSetIds([$courseSet['id']]);
            foreach ($courses as $course) {
                $this->getCourseService()->updateCourse(
                    $course['id'],
                    [
                        'serializeMode' => $fields['serializeMode'],
                    ]
                );
            }
        }
    }

    protected function updateCourseSummary($courseSet)
    {
        $courses = $this->getCourseService()->findCoursesByCourseSetId($courseSet['id']);
        foreach ($courses as $course) {
            $this->getCourseService()->updateCourse(
                $course['id'],
                [
                    'summary' => '',
                ]
            );
        }
    }

    public function banLearningByIds($ids)
    {
        if (empty($ids)) {
            return;
        }
        $this->getCourseSetDao()->banLearningByIds($ids);
        $this->getCourseService()->banLearningByCourseSetIds($ids);
    }

    public function canLearningByIds($ids)
    {
        $this->getCourseSetDao()->canLearningByIds($ids);
        $this->getCourseService()->canLearningByCourseSetIds($ids);
    }

    public function updateDefaultCourse($courseSetId, $courseId)
    {
        $this->getCourseSetDao()->update($courseSetId, ['defaultCourseId' => $courseId]);
    }

    public function updateCourseSetRatingNum($id, $fields)
    {
        $fields = ArrayToolkit::parts(
            $fields,
            [
                'ratingNum',
            ]
        );

        return $this->getCourseSetDao()->update($id, $fields);
    }

    /**
     * {@inheritdoc}
     */
    public function updateCourseSetMarketing($id, $fields)
    {
        $courseSet = $this->tryManageCourseSet($id);
        $oldCourseSet = $courseSet;
        $fields = ArrayToolkit::parts(
            $fields,
            [
                'discountId',
                'discount',
                'discountType',
            ]
        );

        $courseSet = $this->getCourseSetDao()->update($courseSet['id'], $fields);
        $this->getCourseSetGoodsMediator()->onUpdateNormalData($courseSet);

        $this->dispatchEvent(
            'course-set.marketing.update',
            new Event($courseSet, ['oldCourseSet' => $oldCourseSet, 'newCourseSet' => $courseSet])
        );

        return $courseSet;
    }

    public function updateCourseSetTeacherIds($id, $teacherIds)
    {
        $courseSet = $this->tryManageCourseSet($id);
        $courseSet['teacherIds'] = $teacherIds;
        $courseSet = $this->getCourseSetDao()->update($courseSet['id'], $courseSet);
        $this->dispatchEvent('course-set.update', new Event($courseSet));
    }

    public function changeCourseSetCover($id, $coverArray)
    {
        if (empty($coverArray)) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }
        $courseSet = $this->tryManageCourseSet($id);
        $oldCourseSet = $courseSet;
        $covers = [];
        foreach ($coverArray as $cover) {
            $file = $this->getFileService()->getFile($cover['id']);
            $covers[$cover['type']] = $file['uri'];
        }

        $courseSet = $this->getCourseSetDao()->update($courseSet['id'], ['cover' => $covers]);

        $this->dispatchEvent('course-set.update', new Event($courseSet, ['oldCourseSet' => $oldCourseSet]));

        $this->getCourseSetGoodsMediator()->onUpdateNormalData($courseSet);

        return $courseSet;
    }

    public function deleteCourseSet($id)
    {
        $courseSet = $this->tryManageCourseSet($id);
        $subCourseSets = $this->getCourseSetDao()->findCourseSetsByParentIdAndLocked($id, 1);
        if (!empty($subCourseSets)) {
            $this->createNewException(CourseSetException::SUB_COURSESET_EXIST());
        }

        $courses = $this->getCourseService()->findCoursesByCourseSetId($courseSet['id']);
        $multiClasses = $this->getMultiClassService()->findMultiClassesByCourseIds(ArrayToolkit::column($courses, 'id'));
        if (!empty($multiClasses)) {
            $this->createNewException(MultiClassException::FORBIDDEN_DELETE_MULTI_CLASS_COURSE());
        }

        $this->getCourseProductService()->deleteProductsByCourseSet($courseSet);

        $this->getCourseDeleteService()->deleteCourseSet($courseSet['id']);
        $this->getCourseSetGoodsMediator()->onDelete($courseSet);
        $this->dispatchEvent('course-set.delete', new Event($courseSet));
        $this->dispatchEvent('wrong_question_pool.delete', ['target_id' => $courseSet['id'], 'target_type' => 'course']);
    }

    public function findTeachingCourseSetsByUserId($userId, $onlyPublished = true)
    {
        $courses = $this->getCourseService()->findTeachingCoursesByUserId($userId, $onlyPublished);
        $setIds = ArrayToolkit::column($courses, 'courseSetId');

        if ($onlyPublished) {
            return $this->findPublicCourseSetsByIds($setIds);
        } else {
            return $this->findCourseSetsByIds($setIds);
        }
    }

    public function findLearnCourseSetsByUserId($userId)
    {
        $courses = $this->getCourseService()->findLearnCoursesByUserId($userId);
        $setIds = ArrayToolkit::column($courses, 'courseSetId');

        return $this->findPublicCourseSetsByIds($setIds);
    }

    public function findPublicCourseSetsByIds(array $ids)
    {
        if (empty($ids)) {
            return [];
        }

        $conditions = [
            'ids' => $ids,
            'status' => 'published',
        ];
        $count = $this->countCourseSets($conditions);

        return $this->searchCourseSets($conditions, ['createdTime' => 'DESC'], 0, $count);
    }

    public function updateCourseSetStatistics($id, array $fields)
    {
        if (empty($fields)) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        $updateFields = [];
        foreach ($fields as $field) {
            if ('ratingNum' === $field) {
                $courses = $this->getCourseService()->findCoursesByCourseSetId($id);
                $ratingFields = $this->getReviewService()->countRatingByTargetTypeAndTargetIds('course', array_values(array_column($courses, 'id')));
                $updateFields = array_merge($updateFields, $ratingFields);
            } elseif ('noteNum' === $field) {
                $noteNum = $this->getNoteService()->countCourseNoteByCourseSetId($id);
                $updateFields['noteNum'] = $noteNum;
            } elseif ('studentNum' === $field) {
                $updateFields['studentNum'] = $this->getCourseMemberService()->countStudentMemberByCourseSetId($id);
            } elseif ('materialNum' === $field) {
                $updateFields['materialNum'] = $this->getCourseMaterialService()->countMaterials(
                    ['courseSetId' => $id, 'source' => 'coursematerial']
                );
            }
        }

        $courseSet = $this->getCourseSetDao()->update($id, $updateFields);
        $this->dispatchEvent('course-set.update', new Event($courseSet));

        return $courseSet;
    }

    public function publishCourseSet($id)
    {
        $courseSet = $this->tryManageCourseSet($id);

        if (empty($courseSet)) {
            $this->createNewException(CourseSetException::NOTFOUND_COURSESET());
        }

        $publishedCourses = $this->getCourseService()->findPublishedCoursesByCourseSetId($id);

        $classroomRef = $this->getClassroomService()->getClassroomCourseByCourseSetId($courseSet['id']);

        $courses = $this->getCourseService()->findCoursesByCourseSetId($courseSet['id']);

        $this->beginTransaction();
        try {
            if ('closed' == $courseSet['status']) {
                $this->dispatchEvent('exercise.canLearn', new Event(['bindType' => 'courseSet', 'bindId' => $courseSet['id']]));
            }
            // 直播课程隐藏了教学计划，所以发布直播课程的时候自动发布教学计划
            if (empty($publishedCourses) && 'live' === $courseSet['type']) {
                //对于直播课程，有且仅有一个教学计划
                $course = $courses[0];
                if ($course['maxStudentNum'] < 0) {
                    $this->createNewException(CourseSetException::LIVE_STUDENT_NUM_REQUIRED());
                }
                $this->getCourseService()->publishCourse($course['id']);
                $publishedCourses = $this->getCourseService()->findPublishedCoursesByCourseSetId($id);
            }

            if (empty($publishedCourses)) {
                if (!empty($classroomRef)) {
                    $this->getCourseService()->publishCourse($classroomRef['courseId']);
                } elseif (1 === count($courses)) {
                    //如果普通课程下仅有一个教学计划且未发布，则级联发布该教学计划
                    $this->getCourseService()->publishCourse($courses[0]['id']);
                } else {
                    $this->createNewException(CourseSetException::PUBLISHED_COURSE_REQUIRED());
                }
            }

            $courseSet = $this->getCourseSetDao()->update($courseSet['id'], ['status' => 'published', 'canLearn' => '1']);
            $this->getCourseSetGoodsMediator()->onUpdateNormalData($courseSet);
            $this->getCourseSetGoodsMediator()->onPublish($courseSet);
            $this->getCourseService()->canLearningByCourseSetIds([$courseSet['id']]);

            $this->commit();

            $this->dispatchEvent('course-set.publish', new Event($courseSet));
        } catch (\Exception $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    public function unpublishedCourseSet($id)
    {
        $courseSet = $this->tryManageCourseSet($id, 'admin_v2_course_set_unpublished');
        if ('published' !== $courseSet['status']) {
            $this->createNewException(CourseSetException::UNPUBLISHED_COURSESET());
        }

        $classroomRef = $this->getClassroomService()->getClassroomCourseByCourseSetId($courseSet['id']);

        try {
            $this->beginTransaction();

            if (!empty($classroomRef)) {
                $this->getCourseService()->unpublishedCourse($classroomRef['courseId']);
            }
            $courseSet = $this->getCourseSetDao()->update($courseSet['id'], ['status' => 'unpublished']);
            $this->getCourseSetGoodsMediator()->onClose($courseSet);
            $this->commit();
        } catch (\Exception $exception) {
            $this->rollback();
            throw $exception;
        }

        $this->dispatchEvent('course-set.closed', new Event($courseSet));
    }

    public function closeCourseSet($id)
    {
        $courseSet = $this->tryManageCourseSet($id);
        if (!in_array($courseSet['status'], ['published', 'unpublished'])) {
            $this->createNewException(CourseSetException::UNPUBLISHED_COURSESET());
        }

        $classroomRef = $this->getClassroomService()->getClassroomCourseByCourseSetId($courseSet['id']);

        try {
            $this->beginTransaction();

            if (!empty($classroomRef)) {
                $this->getCourseService()->closeCourse($classroomRef['courseId']);
            }
            $courseSet = $this->getCourseSetDao()->update($courseSet['id'], ['status' => 'closed', 'canLearn' => '0']);
            $this->getCourseSetGoodsMediator()->onClose($courseSet);
            $this->getCourseService()->banLearningByCourseSetIds([$courseSet['id']]);
            $this->dispatchEvent('exercise.banLearn', new Event(['bindType' => 'courseSet', 'bindId' => $courseSet['id']]));
            $this->commit();
        } catch (\Exception $exception) {
            $this->rollback();
            throw $exception;
        }

        $this->dispatchEvent('course-set.closed', new Event($courseSet));
    }

    /**
     * 根据排序规则返回排序数组.
     *
     * @param string $order
     *
     * @return array
     */
    protected function getOrderBys($order)
    {
        if (is_array($order)) {
            return $order;
        }

        $typeOrderByMap = [
            'hitNum' => ['hitNum' => 'DESC'],
            'recommended' => ['recommendedTime' => 'DESC'],
            'rating' => ['rating' => 'DESC'],
            'studentNum' => ['studentNum' => 'DESC'],
            'recommendedSeq' => ['recommendedSeq' => 'ASC', 'recommendedTime' => 'DESC', 'createdTime' => 'DESC'],
            'hotSeq' => ['hotSeq' => 'DESC', 'studentNum' => 'DESC', 'id' => 'DESC'],
        ];
        if (isset($typeOrderByMap[$order])) {
            return $typeOrderByMap[$order];
        } else {
            return ['createdTime' => 'DESC'];
        }
    }

    public function findCourseSetIncomesByCourseSetIds(array $courseSetIds)
    {
        return $this->getCourseDao()->findCourseSetIncomesByCourseSetIds($courseSetIds);
    }

    public function batchUpdateOrg($courseSetIds, $orgCode)
    {
        if (!is_array($courseSetIds)) {
            $courseSetIds = [$courseSetIds];
        }

        $fields = $this->fillOrgId(['orgCode' => $orgCode]);

        foreach ($courseSetIds as $courseSetId) {
            $this->getCourseSetDao()->update($courseSetId, $fields);
        }
    }

    /**
     * @param $id
     * @param bool $shouldClose
     *
     * @return mixed
     *
     * @throws \Exception
     */
    public function unlockCourseSet($id, $shouldClose = false)
    {
        $courseSet = $this->tryManageCourseSet($id);

        if (!(bool) $courseSet['locked']) {
            return $courseSet;
        }

        if ($courseSet['parentId'] <= 0 || 0 == $courseSet['locked']) {
            $this->createNewException(CourseSetException::UNLOCK_ERROR());
        }
        $courses = $this->getCourseService()->findCoursesByCourseSetId($id);
        try {
            $this->beginTransaction();

            $fields = ['locked' => 0];
            if ($shouldClose) {
                $fields['status'] = 'closed';
            }
            $courseSet = $this->getCourseSetDao()->update($id, $fields);

            $this->getCourseDao()->update($courses[0]['id'], $fields);

            $this->dispatchEvent('course-set.unlock', new Event($courseSet));

            $this->commit();

            $this->getLogService()->info(
                'course',
                'unlock_course',
                "解除班级课程同步《{$courseSet['title']}》(#{$courseSet['id']})"
            );

            return $courseSet;
        } catch (\Exception $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    // Refactor: 函数意图不明显
    public function analysisCourseSetDataByTime($startTime, $endTime)
    {
        return $this->getCourseSetDao()->analysisCourseSetDataByTime($startTime, $endTime);
    }

    public function updateCourseSetMinAndMaxPublishedCoursePrice($courseSetId)
    {
        $courses = $this->getCourseService()->findCoursesByCourseSetId($courseSetId);
        //只有一个计划时，直接同步计划的价格到课程上
        if (1 === count($courses)) {
            $course = array_shift($courses);

            //考虑打折的情况, 未解锁的班级课程使用教学计划的原价
            $coursePrice = $course['locked'] ? $course['originPrice'] : $course['price'];
            $price = ['minPrice' => $coursePrice, 'maxPrice' => $coursePrice];
        } else {
            $price = $this->getCourseService()->getMinAndMaxPublishedCoursePriceByCourseSetId($courseSetId);
        }

        return $this->getCourseSetDao()->update(
            $courseSetId,
            ['minCoursePrice' => $price['minPrice'], 'maxCoursePrice' => $price['maxPrice']]
        );
    }

    /**
     * @param $id
     *
     * @return mixed|void
     *
     * @throws \Exception
     *                    默认策略更新课程defaultCourseId
     */
    public function updateCourseSetDefaultCourseId($id)
    {
        //获取发布课程中排序第一位的教学计划
        $publishedCourse = $this->getCourseService()->getFirstPublishedCourseByCourseSetId($id);

        //如果不存在则取第一个未发布的课程
        $course = $publishedCourse ?: $this->getCourseService()->getFirstCourseByCourseSetId($id);

        if (empty($course)) {
            $this->createNewException(CourseSetException::NO_COURSE());
        }
        $this->getCourseSetDao()->update($id, ['defaultCourseId' => $course['id']]);
    }

    /**
     * @param $courseSetId
     * @param $courseId
     *
     * @return mixed
     *
     * @throws \Exception
     *                    手动策略更新课程defaultCourseId
     */
    public function updateDefaultCourseId($courseSetId, $courseId)
    {
        $courseSet = $this->getCourseSet($courseSetId);
        if (!$courseSet) {
            $this->createNewException(CourseSetException::NOTFOUND_COURSESET());
        }

        $course = $this->getCourseService()->getCourse($courseId);
        if (!$course) {
            $this->createNewException(CourseException::NOTFOUND_COURSE());
        }

        return $this->getCourseSetDao()->update($courseSetId, ['defaultCourseId' => $courseId]);
    }

    public function updateMaxRate($id, $maxRate)
    {
        $courseSet = $this->getCourseSetDao()->update($id, ['maxRate' => $maxRate]);
        $this->getCourseSetGoodsMediator()->onMaxRateChange($courseSet);
        $this->dispatchEvent(
            'courseSet.maxRate.update',
            new Event(['courseSet' => $courseSet, 'maxRate' => $maxRate])
        );

        return $courseSet;
    }

    public function hitCourseSet($id)
    {
        $courseSet = $this->getCourseSet($id);

        if (empty($courseSet)) {
            $this->createNewException(CourseSetException::NOTFOUND_COURSESET());
        }

        return $this->getCourseSetDao()->wave([$courseSet['id']], ['hitNum' => 1]);
    }

    protected function validateCourseSet($courseSet)
    {
        if (!ArrayToolkit::requireds($courseSet, ['title', 'type'])) {
            $this->createNewException(CommonException::ERROR_PARAMETER_MISSING());
        }
        if (!in_array($courseSet['type'], ['normal', 'live', 'liveOpen', 'open'])) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }
    }

    protected function prepareConditions($conditions)
    {
        $conditions = array_filter($conditions, function ($value) {
            if (is_numeric($value)) {
                return true;
            }

            return !empty($value);
        });

        if (!empty($conditions['creatorName'])) {
            $user = $this->getUserService()->getUserByNickname($conditions['creatorName']);
            $conditions['creator'] = $user ? $user['id'] : -1;
        }

        if (isset($conditions['categoryId'])) {
            $conditions['categoryIds'] = [];
            if (!empty($conditions['categoryId'])) {
                $childrenIds = $this->getCategoryService()->findCategoryChildrenIds($conditions['categoryId']);
                $conditions['categoryIds'] = array_merge([$conditions['categoryId']], $childrenIds);
            }
            unset($conditions['categoryId']);
        }

        if (isset($conditions['recommendedSeq'])) {
            $conditions['recommended'] = 1;
            unset($conditions['recommendedSeq']);
        }

        return $conditions;
    }

    protected function countStudentNumById($id)
    {
        $courseSet = $this->getCourseSet($id);
        $courses = $this->getCourseService()->findCoursesByCourseSetId($courseSet['id']);

        return array_reduce(
            $courses,
            function ($studentNum, $course) {
                $studentNum += $course['studentNum'];

                return $studentNum;
            }
        );
    }

    public function findRelatedCourseSetsByCourseSetId($courseSetId, $count)
    {
        $courseSet = $this->getCourseSet($courseSetId);
        $tags = $courseSet['tags'];
        if (empty($tags)) {
            return [];
        }
        $courseSetIds = $this->getRelatedCourseSetDao()->pickRelatedCourseSetIdsByTags($tags, $count, $courseSet['id']);

        $courseSets = $this->findCourseSetsByIds($courseSetIds);
        $courseSets = ArrayToolkit::index($courseSets, 'id');

        $relatedCourseSets = [];
        foreach ($courseSetIds as $key => $courseId) {
            $relatedCourseSets[] = $courseSets[$courseId];
        }

        return $relatedCourseSets;
    }

    public function refreshHotSeq()
    {
        return $this->getCourseSetDao()->refreshHotSeq();
    }

    public function resetParentIdByCourseId($courseId)
    {
        $course = $this->getCourseService()->getCourse($courseId);

        if (empty($course)) {
            $this->createNewException(CourseException::NOTFOUND_COURSE());
        }

        $courseSet = $this->getCourseSet($course['courseSetId']);

        if (empty($courseSet)) {
            $this->createNewException(CourseSetException::NOTFOUND_COURSESET());
        }

        $course['parentId'] = 0;
        $courseSet['parentId'] = 0;

        $this->getCourseDao()->update($course['id'], $course);
        $this->getCourseSetDao()->update($courseSet['id'], $courseSet);
    }

    protected function getRelatedCourseSetDao()
    {
        return $this->createDao('Course:RelatedCourseSetDao');
    }

    /**
     * @return CourseSetDao
     */
    protected function getCourseSetDao()
    {
        return $this->createDao('Course:CourseSetDao');
    }

    /**
     * @return CourseDao
     */
    protected function getCourseDao()
    {
        return $this->createDao('Course:CourseDao');
    }

    /**
     * @return CourseNoteService
     */
    protected function getNoteService()
    {
        return $this->createService('Course:CourseNoteService');
    }

    /**
     * @return MemberService
     */
    protected function getCourseMemberService()
    {
        return $this->biz->service('Course:MemberService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->biz->service('Course:CourseService');
    }

    /**
     * @return TagService
     */
    protected function getTagService()
    {
        return $this->biz->service('Taxonomy:TagService');
    }

    /**
     * @return ReviewService
     */
    protected function getReviewService()
    {
        return $this->createService('Review:ReviewService');
    }

    /**
     * @return FileService
     */
    protected function getFileService()
    {
        return $this->biz->service('Content:FileService');
    }

    /**
     * @return LogService
     */
    protected function getLogService()
    {
        return $this->createService('System:LogService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }

    /**
     * @return MaterialService
     */
    protected function getCourseMaterialService()
    {
        return $this->createService('Course:MaterialService');
    }

    /**
     * @return CourseDeleteService
     */
    protected function getCourseDeleteService()
    {
        return $this->createService('Course:CourseDeleteService');
    }

    /**
     * @return \Biz\Taxonomy\Service\CategoryService
     */
    protected function getCategoryService()
    {
        return $this->createService('Taxonomy:CategoryService');
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

    /**
     * @return \Biz\System\Service\SettingService
     */
    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    /**
     * @return QuestionBankService
     */
    protected function getQuestionBankService()
    {
        return $this->createService('QuestionBank:QuestionBankService');
    }

    protected function generateDefaultCourse($created)
    {
        $defaultTitle = '默认计划';
        $defaultCourse = [
            'courseSetId' => $created['id'],
            'title' => $defaultTitle,
            'expiryMode' => 'forever',
            'learnMode' => empty($created['learnMode']) ? CourseService::FREE_LEARN_MODE : $created['learnMode'],
            'courseType' => empty($created['courseType']) ? CourseService::DEFAULT_COURSE_TYPE : $created['courseType'],
            'isDefault' => 1,
            'isFree' => 1,
            'serializeMode' => $created['serializeMode'],
            'status' => 'draft',
            'type' => $created['type'],
            'showServices' => isset($created['showServices']) ? $created['showServices'] : 0,
        ];

        return $defaultCourse;
    }

    protected function filterFields($fields)
    {
        if (isset($fields['tags'])) {
            if (empty($fields['tags'])) {
                $fields['tags'] = [];
            } else {
                $tags = is_array($fields['tags']) ? $fields['tags'] : explode(',', $fields['tags']);
                $tags = $this->getTagService()->findTagsByNames($tags);
                $tagIds = ArrayToolkit::column($tags, 'id');
                $fields['tags'] = $tagIds;
            }
        }
        foreach ($fields as $key => $value) {
            if (in_array($key, ['summary', 'subtitle'])) {
                continue;
            }
            if ('' === $value || null === $value) {
                unset($fields[$key]);
            }
        }

        if (!empty($fields['title'])) {
            $fields['title'] = $this->purifyHtml($fields['title'], true);
        }

        if (!empty($fields['subtitle'])) {
            $fields['subtitle'] = $this->purifyHtml($fields['subtitle'], true);
        }

        if (!empty($fields['summary'])) {
            $fields['summary'] = $this->purifyHtml($fields['summary'], true);
        }

        if (!empty($fields['goals'])) {
            $fields['goals'] = json_decode($fields['goals'], true);
        }

        if (!empty($fields['audiences'])) {
            $fields['audiences'] = json_decode($fields['audiences'], true);
        }

        return $this->fillOrgId($fields);
    }

    /**
     * @param $courseSet
     *
     * @return mixed
     *
     * @throws CommonException
     * @throws \Exception
     */
    public function addCourseSet($courseSet)
    {
        if (!$this->hasCourseSetManageRole() && !$this->getCurrentUser()->hasPermission('admin_v2_course_add')) {
            $this->createNewException(CourseSetException::FORBIDDEN_MANAGE());
        }

        if (!ArrayToolkit::requireds($courseSet, ['title', 'type'])) {
            $this->createNewException(CommonException::ERROR_PARAMETER_MISSING());
        }

        $courseSet = ArrayToolkit::parts(
            $courseSet,
            [
                'type',
                'title',
                'orgCode',
                'subtitle',
                'summary',
                'cover',
                'maxCoursePrice',
                'minCoursePrice',
                'platform',
            ]
        );
        $courseSet = $this->fillOrgId($courseSet);

        $courseSet['status'] = 'draft';
        $courseSet['title'] = $this->purifyHtml($courseSet['title'], true);
        $coinSetting = $this->getSettingService()->get('coin', []);
        if (!empty($coinSetting['coin_enabled']) && (bool) $coinSetting['coin_enabled']) {
            $courseSet['maxRate'] = 100;
        }

        $courseSet['creator'] = $this->getCurrentUser()->getId();

        $created = $this->getCourseSetDao()->create($courseSet);
        $this->getCourseSetGoodsMediator()->onCreate($created);

        return $created;
    }

    protected static function courseSetTypes()
    {
        return [
            CourseSetService::NORMAL_TYPE,
            CourseSetService::LIVE_TYPE,
        ];
    }

    /**
     * @param $courseSet
     * @param $created
     *
     * @return array
     */
    protected function addDefaultCourse($courseSet, $created)
    {
        $created = array_merge($created, $courseSet);
        $defaultCourse = $this->generateDefaultCourse($created);

        return $this->getCourseService()->createCourse($defaultCourse);
    }

    /**
     * @return ProductService
     */
    protected function getProductService()
    {
        return $this->createService('Product:ProductService');
    }

    /**
     * @return GoodsService
     */
    protected function getGoodsService()
    {
        return $this->createService('Goods:GoodsService');
    }

    protected function getDiscountService()
    {
        return $this->createService('DiscountPlugin:Discount:DiscountService');
    }

    /**
     * @return CourseSetGoodsMediator
     */
    protected function getCourseSetGoodsMediator()
    {
        return $this->biz['goods.mediator.course_set'];
    }

    /**
     * @return CourseProductService
     */
    protected function getCourseProductService()
    {
        return $this->createService('S2B2C:CourseProductService');
    }

    /**
     * @return MultiClassService
     */
    protected function getMultiClassService()
    {
        return $this->createService('MultiClass:MultiClassService');
    }

    /**
     * @return WrongQuestionService
     */
    protected function getWrongQuestionService()
    {
        return $this->createService('WrongBook:WrongQuestionService');
    }

    /**
     * @param $pluginCode
     *
     * @return bool
     */
    protected function isPluginInstalled($pluginCode)
    {
        global $kernel;

        return $kernel->getPluginConfigurationManager()->isPluginInstalled($pluginCode);
    }
}
