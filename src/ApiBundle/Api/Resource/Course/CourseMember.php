<?php

namespace ApiBundle\Api\Resource\Course;

use ApiBundle\Api\Annotation\ResponseFilter;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use AppBundle\Common\ArrayToolkit;
use Biz\Course\CourseException;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\LearningDataAnalysisService;
use Biz\Course\Service\MemberService;
use Biz\Course\Service\StudentLearningDataService;
use Biz\Exception\UnableJoinException;
use Biz\MemberOperation\Service\MemberOperationService;
use Biz\User\Service\UserService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class CourseMember extends AbstractResource
{
    /**
     * @ResponseFilter(class="ApiBundle\Api\Resource\Course\CourseMemberReadFilter")
     */
    public function search(ApiRequest $request, $courseId)
    {
        $course = $this->managedCourse($courseId);
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        if (!$course) {
            if (!$this->isOwnMemberQuery($request)) {
                $this->denyRead($courseId);
            }

            $member = $this->ownMember($courseId);
            $members = $offset ? [] : $this->getLearningDataAnalysisService()->fillCourseProgress([$member]);
            $this->getOCUtil()->multiple($members, ['userId']);

            return $this->makePagingObject($members, 1, $offset, $limit);
        }

        if ($offset || self::MAX_PAGING_LIMIT === $limit) {
            $this->getLogService()->info('course', 'member_list', '分页查询课程成员', [
                'courseId' => $courseId, 'offset' => $offset, 'limit' => $limit,
            ]);
        }
        if ($request->query->has('memberStatus')) {
            return $this->searchManagedStudents($request, $course);
        }

        $conditions = $request->query->all();
        $conditions['courseId'] = $courseId;
        $conditions['locked'] = 0;
        if (isset($conditions['userKeyword']) && '' != $conditions['userKeyword']) {
            $conditions['userIds'] = $this->getUserService()->getUserIdsByKeyword($conditions['userKeyword']);
        }
        unset($conditions['userKeyword']);

        $members = $this->getMemberService()->searchMembers(
            $conditions,
            ['createdTime' => 'DESC'],
            $offset,
            $limit
        );
        $members = $this->getLearningDataAnalysisService()->fillCourseProgress($members);
        $members = $this->convertJoinedChannel($members);
        foreach ($members as &$member) {
            $member['remark'] = in_array($member['remark'], ['site.join_by_free', 'site.join_by_purchase']) ? '' : $member['remark'];
        }

        $total = $this->getMemberService()->countMembers($conditions);

        $this->getOCUtil()->multiple($members, ['userId']);

        return $this->makePagingObject($members, $total, $offset, $limit);
    }

    private function searchManagedStudents(ApiRequest $request, array $course)
    {
        $courseId = $course['id'];
        $conditions = ArrayToolkit::parts($request->query->all(), [
            'memberStatus', 'startTimeGreaterThan', 'startTimeLessThan',
            'joinedChannel', 'deadlineAfter', 'deadlineBefore',
        ]);
        $keyword = $request->query->get('userKeyword', '');
        if ('' !== $keyword) {
            $conditions['userIds'] = $this->getUserService()->getUserIdsByKeyword($keyword);
        }

        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $students = $this->getStudentLearningDataService()->searchStudents($courseId, $conditions, ['createdTime' => 'DESC'], $offset, $limit);
        foreach ($students as &$student) {
            $student['role'] = 'student';
            $progress = $this->getLearningDataAnalysisService()->makeProgress($student['learnedCompulsoryTaskNum'], $course['compulsoryTaskNum']);
            $student['learningProgressPercent'] = $progress['percent'];
            $student['remark'] = in_array($student['remark'], ['site.join_by_free', 'site.join_by_purchase']) ? '' : $student['remark'];
        }

        $students = $this->convertJoinedChannel($students);
        $this->getOCUtil()->multiple($students, ['userId']);

        return $this->makePagingObject($students, $this->getStudentLearningDataService()->countStudents($courseId, $conditions), $offset, $limit);
    }

    /**
     * @ResponseFilter(class="ApiBundle\Api\Resource\Course\CourseMemberReadFilter")
     */
    public function get(ApiRequest $request, $courseId, $userId)
    {
        if ($this->managedCourse($courseId)) {
            $courseMember = $this->getMemberService()->getCourseMember($courseId, $userId);
        } else {
            if ((string) $this->getCurrentUser()->getId() !== (string) $userId) {
                $this->denyRead($courseId);
            }
            $courseMember = $this->ownMember($courseId);
        }
        $this->getOCUtil()->single($courseMember, ['userId']);

        return $courseMember;
    }

    // 复用课程管理规则，含班级课程的班主任。仅管理权限不足时才允许查询本人。
    private function managedCourse($courseId)
    {
        try {
            return $this->getCourseService()->tryManageCourse($courseId);
        } catch (CourseException $e) {
            if (CourseException::FORBIDDEN_MANAGE_COURSE !== $e->getCode()) {
                throw $e;
            }

            return null;
        }
    }

    private function isOwnMemberQuery(ApiRequest $request)
    {
        if ($request->query->has('memberStatus') || $request->query->has('userIds')) {
            return false;
        }
        $userId = $this->getCurrentUser()->getId();
        $target = $request->query->get('userId', $userId);

        return is_scalar($target) && (string) $userId === (string) $target;
    }

    private function ownMember($courseId)
    {
        $member = $this->getMemberService()->getCourseMember($courseId, $this->getCurrentUser()->getId());
        if (!$member || !empty($member['locked'])
            || !$this->getMemberService()->isMemberNonExpired($this->getCourseService()->getCourse($courseId), $member)) {
            $this->denyRead($courseId);
        }
        $member['_selfView'] = true;

        return $member;
    }

    private function denyRead($courseId)
    {
        $this->getLogService()->warning('course', 'member_read_denied', '无权读取课程成员', ['courseId' => $courseId]);
        throw CourseException::FORBIDDEN_TAKE_COURSE();
    }

    public function add(ApiRequest $request, $courseId)
    {
        $course = $this->getCourseService()->getCourse($courseId);

        if (!$course) {
            throw CourseException::NOTFOUND_COURSE();
        }

        $member = $this->getMemberService()->getCourseMember($courseId, $this->getCurrentUser()->getId());

        if (!$member) {
            $member = $this->tryJoin($course);
        }

        if ($member) {
            $this->getOCUtil()->single($member, ['userId']);

            return $member;
        }

        return null;
    }

    private function tryJoin($course)
    {
        try {
            $this->getCourseService()->tryFreeJoin($course['id']);
        } catch (UnableJoinException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e, $e->getCode());
        }

        $member = $this->getMemberService()->getCourseMember($course['id'], $this->getCurrentUser()->getId());
        if (!empty($member)) {
            $this->getLogService()->info('course', 'join_course', "加入 教学计划《{$course['title']}》", ['courseId' => $course['id'], 'title' => $course['title'] ? $course['title'] : $course['courseSetTitle']]);
        }

        return $member;
    }

    private function convertJoinedChannel($members)
    {
        foreach ($members as &$member) {
            if ('import_join' === $member['joinedChannel']) {
                $conditions = ['target_type' => 'course', 'target_id' => $member['courseId'], 'user_id' => $member['userId'], 'operate_type' => 'join'];
                $memberId = $member['currentMemberId'] ?? $member['historyMemberId'] ?? null;
                if ($memberId) {
                    $conditions['member_id'] = $memberId;
                }
                $records = $this->getMemberOperationService()->searchRecords($conditions, ['id' => 'DESC'], 0, 1);
                if (!empty($records)) {
                    $operator = $this->getUserService()->getUser($records[0]['operator_id']);
                    $member['joinedChannelText'] = $this->formatJoinedChannelText($operator['nickname']);
                }
            } else {
                $member['joinedChannelText'] = ['free_join' => '免费加入', 'buy_join' => '购买加入', 'vip_join' => '会员加入'][$member['joinedChannel']] ?? '';
            }
        }

        return $members;
    }

    protected function formatJoinedChannelText($nickname)
    {
        return $nickname.' '.$this->trans('course.members_manage.official_student.add');
    }

    /**
     * @return \Biz\System\Service\Impl\LogServiceImpl
     */
    private function getLogService()
    {
        return $this->service('System:LogService');
    }

    /**
     * @return MemberService
     */
    private function getMemberService()
    {
        return $this->service('Course:MemberService');
    }

    /**
     * @return CourseService
     */
    private function getCourseService()
    {
        return $this->service('Course:CourseService');
    }

    /**
     * @return LearningDataAnalysisService
     */
    private function getLearningDataAnalysisService()
    {
        return $this->service('Course:LearningDataAnalysisService');
    }

    /**
     * @return UserService
     */
    private function getUserService()
    {
        return $this->service('User:UserService');
    }

    /**
     * @return MemberOperationService
     */
    private function getMemberOperationService()
    {
        return $this->service('MemberOperation:MemberOperationService');
    }

    /**
     * @return StudentLearningDataService
     */
    private function getStudentLearningDataService()
    {
        return $this->service('Course:StudentLearningDataService');
    }
}
