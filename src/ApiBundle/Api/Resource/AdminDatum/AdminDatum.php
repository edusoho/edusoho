<?php

namespace ApiBundle\Api\Resource\AdminDatum;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use AppBundle\Common\ArrayToolkit;
use Biz\Common\CommonException;
use Biz\User\UserException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Super-admin-only read APIs for third-party data synchronization.
 *
 * The resource deliberately lives behind a new URL namespace so changes here
 * cannot alter the response contract used by legacy App clients.
 */
class AdminDatum extends AbstractResource
{
    const DATASET_USERS = 'users';
    const DATASET_COURSE_LEARNING_RECORDS = 'course_learning_records';
    const DATASET_COURSE_TASK_LEARNING_RECORDS = 'course_task_learning_records';
    const DATASET_EXAM_RESULTS = 'exam_results';
    const DATASET_ORDERS = 'orders';
    const DATASET_COURSE_CONTENTS = 'course_contents';
    const DATASET_COURSE_MATERIALS = 'course_materials';

    public function get(ApiRequest $request, $dataset)
    {
        $this->denyAccessUnlessSuperAdmin();

        switch ($dataset) {
            case self::DATASET_USERS:
                $result = $this->getUsers($request);
                break;
            case self::DATASET_COURSE_LEARNING_RECORDS:
                $result = $this->getCourseLearningRecords($request);
                break;
            case self::DATASET_COURSE_TASK_LEARNING_RECORDS:
                $result = $this->getCourseTaskLearningRecords($request);
                break;
            case self::DATASET_EXAM_RESULTS:
                $result = $this->getExamResults($request);
                break;
            case self::DATASET_ORDERS:
                $result = $this->getOrders($request);
                break;
            case self::DATASET_COURSE_CONTENTS:
                $result = $this->getCourseContents($request);
                break;
            case self::DATASET_COURSE_MATERIALS:
                $result = $this->getCourseMaterials($request);
                break;
            default:
                throw CommonException::NOTFOUND_API();
        }

        $this->getLogService()->info('admin_data', 'read', sprintf('超级管理员读取数据接口：%s', $dataset), [
            'dataset' => $dataset,
            'query' => $request->query->all(),
        ]);

        return $result;
    }

    private function getUsers(ApiRequest $request)
    {
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $conditions = ['isStudent' => 1];
        $this->copyQueryCondition($request, $conditions, 'locked');
        $this->copyQueryCondition($request, $conditions, 'destroyed');
        $this->copyQueryCondition($request, $conditions, 'nickname');
        $this->copyQueryCondition($request, $conditions, 'verifiedMobile');
        $this->copyQueryCondition($request, $conditions, 'email');
        $this->copyQueryCondition($request, $conditions, 'id_GT');
        $this->copyTimeCondition($request, $conditions, 'createdTimeStart', 'startTime');
        $this->copyTimeCondition($request, $conditions, 'createdTimeEnd', 'endTime');
        $this->copyTimeCondition($request, $conditions, 'updatedTimeStart', 'updatedTime_GE');

        $allowedFields = [
            'id', 'uuid', 'nickname', 'truename', 'verifiedMobile', 'email', 'createdTime', 'updatedTime',
            'registeredWay', 'locked', 'destroyed', 'roles', 'type', 'gender', 'company', 'job', 'school', 'class',
        ];
        $defaultFields = [
            'id', 'uuid', 'nickname', 'truename', 'verifiedMobile', 'email', 'createdTime', 'updatedTime',
            'registeredWay', 'locked', 'destroyed',
        ];
        $fields = $this->parseFields($request, $allowedFields, $defaultFields);
        $users = $this->getUserService()->searchUsers($conditions, ['id' => 'ASC'], $offset, $limit);
        $profiles = ArrayToolkit::index($this->getUserService()->findUserProfilesByIds(ArrayToolkit::column($users, 'id')), 'id');

        $data = [];
        foreach ($users as $user) {
            $profile = empty($profiles[$user['id']]) ? [] : $profiles[$user['id']];
            $row = array_merge($user, [
                'truename' => empty($profile['truename']) ? '' : $profile['truename'],
                'gender' => empty($profile['gender']) ? '' : $profile['gender'],
                'company' => empty($profile['company']) ? '' : $profile['company'],
                'job' => empty($profile['job']) ? '' : $profile['job'],
                'school' => empty($profile['school']) ? '' : $profile['school'],
                'class' => empty($profile['class']) ? '' : $profile['class'],
            ]);
            $data[] = $this->pickFields($row, $fields);
        }

        return $this->makePagingObject($data, $this->getUserService()->countUsers($conditions), $offset, $limit);
    }

    private function getCourseLearningRecords(ApiRequest $request)
    {
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $conditions = ['role' => 'student'];
        foreach (['courseId', 'courseSetId', 'userId'] as $key) {
            $this->copyQueryCondition($request, $conditions, $key);
        }
        $this->copyTimeCondition($request, $conditions, 'createdTimeStart', 'startTimeGreaterThan');
        $this->copyTimeCondition($request, $conditions, 'createdTimeEnd', 'startTimeLessThan');
        $this->copyTimeCondition($request, $conditions, 'updatedTimeStart', 'updatedTime_GE');

        $members = $this->getCourseMemberService()->searchMembers($conditions, ['id' => 'ASC'], $offset, $limit);
        $users = ArrayToolkit::index($this->getUserService()->findUsersByIds(ArrayToolkit::column($members, 'userId')), 'id');
        $profiles = ArrayToolkit::index($this->getUserService()->findUserProfilesByIds(ArrayToolkit::column($members, 'userId')), 'id');
        $courses = ArrayToolkit::index($this->getCourseService()->findCoursesByIds(ArrayToolkit::column($members, 'courseId')), 'id');
        $courseSets = ArrayToolkit::index($this->getCourseSetService()->findCourseSetsByIds(ArrayToolkit::column($members, 'courseSetId')), 'id');

        $data = [];
        foreach ($members as $member) {
            if (empty($courses[$member['courseId']])) {
                continue;
            }
            $course = $courses[$member['courseId']];
            $learnedTime = $this->getCoursePlanLearnDataDailyStatisticsService()->sumLearnedTimeByConditions([
                'userId' => $member['userId'],
                'courseIds' => [$member['courseId']],
            ]);
            $compulsoryTaskNum = intval($course['compulsoryTaskNum']);
            $finishedCompulsoryTaskNum = intval($member['learnedCompulsoryTaskNum']);
            $progress = $this->getLearningDataAnalysisService()->makeProgress($finishedCompulsoryTaskNum, $compulsoryTaskNum);
            $data[] = [
                'memberId' => intval($member['id']),
                'user' => $this->makeUserSummary($member['userId'], $users, $profiles),
                'courseSet' => $this->makeEntitySummary($member['courseSetId'], $courseSets),
                'course' => $this->makeEntitySummary($member['courseId'], $courses),
                'learnTimeMinutes' => round($learnedTime / 60),
                'compulsoryTaskNum' => $compulsoryTaskNum,
                'finishedCompulsoryTaskNum' => $finishedCompulsoryTaskNum,
                'compulsoryTaskFinishRate' => $progress['percent'],
                'taskNum' => intval($course['taskNum']),
                'finishedTaskNum' => intval($member['learnedNum']),
                'lastLearnTime' => $this->formatTime($member['lastLearnTime']),
                'finishedTime' => $this->formatTime($member['finishedTime']),
                'isFinished' => !empty($member['finishedTime']) || (!empty($compulsoryTaskNum) && $finishedCompulsoryTaskNum >= $compulsoryTaskNum),
                'joinedTime' => $this->formatTime($member['createdTime']),
                'updatedTime' => $this->formatTime($member['updatedTime']),
            ];
        }

        return $this->makePagingObject($data, $this->getCourseMemberService()->countMembers($conditions), $offset, $limit);
    }

    private function getCourseTaskLearningRecords(ApiRequest $request)
    {
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $conditions = [];
        foreach (['courseId', 'userId', 'courseTaskId', 'status'] as $key) {
            $this->copyQueryCondition($request, $conditions, $key);
        }
        $this->copyTimeCondition($request, $conditions, 'createdTimeStart', 'createdTime_GE');
        $this->copyTimeCondition($request, $conditions, 'createdTimeEnd', 'createdTime_LE');
        $this->copyTimeCondition($request, $conditions, 'finishedTimeStart', 'finishedTime_GE');
        $this->copyTimeCondition($request, $conditions, 'finishedTimeEnd', 'finishedTime_LE');

        $results = $this->getTaskResultService()->searchTaskResults($conditions, ['createdTime' => 'ASC'], $offset, $limit);
        $tasks = ArrayToolkit::index($this->getTaskService()->findTasksByIds(ArrayToolkit::column($results, 'courseTaskId')), 'id');
        $users = ArrayToolkit::index($this->getUserService()->findUsersByIds(ArrayToolkit::column($results, 'userId')), 'id');
        $profiles = ArrayToolkit::index($this->getUserService()->findUserProfilesByIds(ArrayToolkit::column($results, 'userId')), 'id');

        $data = [];
        foreach ($results as $result) {
            $task = empty($tasks[$result['courseTaskId']]) ? [] : $tasks[$result['courseTaskId']];
            $data[] = [
                'taskResultId' => intval($result['id']),
                'user' => $this->makeUserSummary($result['userId'], $users, $profiles),
                'courseId' => intval($result['courseId']),
                'taskId' => intval($result['courseTaskId']),
                'taskTitle' => empty($task['title']) ? '' : $task['title'],
                'taskType' => empty($task['type']) ? '' : $task['type'],
                'isOptional' => empty($task['isOptional']) ? false : true,
                'status' => $result['status'],
                'learnTimeSeconds' => empty($result['time']) ? 0 : intval($result['time']),
                'watchTimeSeconds' => empty($result['watchTime']) ? 0 : intval($result['watchTime']),
                'createdTime' => $this->formatTime($result['createdTime']),
                'lastLearnTime' => $this->formatTime($result['lastLearnTime']),
                'finishedTime' => $this->formatTime($result['finishedTime']),
                'updatedTime' => $this->formatTime($result['updatedTime']),
            ];
        }

        return $this->makePagingObject($data, $this->getTaskResultService()->countTaskResults($conditions), $offset, $limit);
    }

    private function getExamResults(ApiRequest $request)
    {
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $taskId = intval($request->query->get('taskId', 0));
        $courseId = intval($request->query->get('courseId', 0));
        if (empty($taskId) && empty($courseId)) {
            throw CommonException::ERROR_PARAMETER_MISSING();
        }

        $tasks = [];
        if ($taskId) {
            $task = $this->getTaskService()->getTask($taskId);
            if (!empty($task) && 'testpaper' === $task['type']) {
                $tasks[$task['id']] = $task;
            }
        } else {
            $tasks = ArrayToolkit::index($this->getTaskService()->findTasksByCourseIdAndType($courseId, 'testpaper'), 'id');
        }
        $activities = [];
        foreach ($tasks as $task) {
            $activity = $this->getActivityService()->getActivity($task['activityId'], true);
            if (!empty($activity)) {
                $activities[$activity['id']] = $activity;
            }
        }
        $sceneToTask = [];
        foreach ($tasks as $task) {
            if (!empty($activities[$task['activityId']]['ext']['answerSceneId'])) {
                $sceneToTask[$activities[$task['activityId']]['ext']['answerSceneId']] = $task;
            }
        }

        $conditions = ['answer_scene_ids' => empty($sceneToTask) ? [-1] : array_keys($sceneToTask)];
        if ($request->query->has('userId')) {
            $conditions['user_id'] = intval($request->query->get('userId'));
        }
        $this->copyQueryCondition($request, $conditions, 'status');
        $this->copyTimeCondition($request, $conditions, 'beginTimeStart', 'beginTime_GT');
        $this->copyTimeCondition($request, $conditions, 'endTimeEnd', 'endTime_LE');

        $records = $this->getAnswerRecordService()->search($conditions, ['created_time' => 'ASC'], $offset, $limit);
        $aggregateConditions = [
            'answer_scene_ids' => array_values(array_unique(ArrayToolkit::column($records, 'answer_scene_id'))),
            'user_ids' => array_values(array_unique(ArrayToolkit::column($records, 'user_id'))),
        ];
        $aggregateRecords = empty($records) ? [] : $this->getAnswerRecordService()->search($aggregateConditions, ['created_time' => 'ASC'], 0, PHP_INT_MAX);
        $reportIds = array_merge(ArrayToolkit::column($records, 'answer_report_id'), ArrayToolkit::column($aggregateRecords, 'answer_report_id'));
        $allReports = ArrayToolkit::index($this->getAnswerReportService()->findByIds(array_values(array_unique($reportIds))), 'id');
        $users = ArrayToolkit::index($this->getUserService()->findUsersByIds(ArrayToolkit::column($records, 'user_id')), 'id');
        $profiles = ArrayToolkit::index($this->getUserService()->findUserProfilesByIds(ArrayToolkit::column($records, 'user_id')), 'id');
        $groupedRecords = [];
        foreach ($aggregateRecords as $allRecord) {
            $groupedRecords[$allRecord['user_id'].'-'.$allRecord['answer_scene_id']][] = $allRecord;
        }

        $data = [];
        foreach ($records as $record) {
            $report = empty($allReports[$record['answer_report_id']]) ? [] : $allReports[$record['answer_report_id']];
            $task = empty($sceneToTask[$record['answer_scene_id']]) ? [] : $sceneToTask[$record['answer_scene_id']];
            $groupKey = $record['user_id'].'-'.$record['answer_scene_id'];
            $userRecords = empty($groupedRecords[$groupKey]) ? [] : $groupedRecords[$groupKey];
            $scores = [];
            foreach ($userRecords as $userRecord) {
                $userReport = empty($allReports[$userRecord['answer_report_id']]) ? [] : $allReports[$userRecord['answer_report_id']];
                if (!empty($userReport)) {
                    $scores[] = floatval($userReport['score']);
                }
            }
            $data[] = [
                'answerRecordId' => intval($record['id']),
                'user' => $this->makeUserSummary($record['user_id'], $users, $profiles),
                'courseId' => empty($task['courseId']) ? 0 : intval($task['courseId']),
                'taskId' => empty($task['id']) ? 0 : intval($task['id']),
                'examTitle' => empty($task['title']) ? '' : $task['title'],
                'status' => $record['status'],
                'score' => empty($report['score']) ? 0 : floatval($report['score']),
                'firstScore' => empty($scores) ? 0 : reset($scores),
                'highestScore' => empty($scores) ? 0 : max($scores),
                'latestScore' => empty($scores) ? 0 : end($scores),
                'passedStatus' => empty($report['grade']) ? 'none' : $report['grade'],
                'isPassed' => !empty($report['grade']) && in_array($report['grade'], ['excellent', 'good', 'passed']),
                'attemptCount' => count($userRecords),
                'usedTimeSeconds' => empty($record['used_time']) ? 0 : intval($record['used_time']),
                'beginTime' => $this->formatTime($record['begin_time']),
                'endTime' => $this->formatTime($record['end_time']),
                'reviewUserId' => empty($report['review_user_id']) ? 0 : intval($report['review_user_id']),
                'reviewTime' => $this->formatTime(empty($report['review_time']) ? 0 : $report['review_time']),
            ];
        }

        return $this->makePagingObject($data, $this->getAnswerRecordService()->count($conditions), $offset, $limit);
    }

    private function getOrders(ApiRequest $request)
    {
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $conditions = [];
        foreach (['status', 'payment', 'source'] as $key) {
            $this->copyQueryCondition($request, $conditions, $key);
        }
        if ($request->query->has('orderItemType')) {
            $conditions['order_item_target_type'] = $request->query->get('orderItemType');
        }
        if ($request->query->has('buyer')) {
            $buyer = $this->getUserService()->getUserByNickname($request->query->get('buyer'));
            $conditions['user_id'] = empty($buyer) ? -1 : $buyer['id'];
        }
        if ($request->query->has('mobile')) {
            $buyer = $this->getUserService()->getUserByVerifiedMobile($request->query->get('mobile'));
            $conditions['user_id'] = empty($buyer) ? -1 : $buyer['id'];
        }
        $this->copyTimeCondition($request, $conditions, 'createdTimeStart', 'start_time');
        $this->copyTimeCondition($request, $conditions, 'createdTimeEnd', 'end_time');
        $this->copyTimeCondition($request, $conditions, 'updatedTimeStart', 'updated_time_GE');
        $this->copyTimeCondition($request, $conditions, 'payTimeStart', 'pay_time_GT');
        $this->copyTimeCondition($request, $conditions, 'payTimeEnd', 'pay_time_LT');

        $orders = $this->getOrderService()->searchOrders($conditions, ['created_time' => 'ASC', 'id' => 'ASC'], $offset, $limit);
        $users = ArrayToolkit::index($this->getUserService()->findUsersByIds(ArrayToolkit::column($orders, 'user_id')), 'id');
        $profiles = ArrayToolkit::index($this->getUserService()->findUserProfilesByIds(ArrayToolkit::column($orders, 'user_id')), 'id');
        $trades = ArrayToolkit::index($this->getPayService()->findTradesByOrderSns(ArrayToolkit::column($orders, 'sn')), 'order_sn');
        $items = ArrayToolkit::group($this->getOrderService()->findOrderItemsByOrderIds(ArrayToolkit::column($orders, 'id')), 'order_id');

        $data = [];
        foreach ($orders as $order) {
            $trade = empty($trades[$order['sn']]) ? [] : $trades[$order['sn']];
            $data[] = [
                'id' => intval($order['id']),
                'sn' => $order['sn'],
                'platformSn' => empty($trade['platform_sn']) ? '' : $trade['platform_sn'],
                'title' => $order['title'],
                'status' => $order['status'],
                'priceAmount' => intval($order['price_amount']),
                'discountAmount' => intval($order['price_amount'] - $order['pay_amount']),
                'payAmount' => intval($order['pay_amount']),
                'paidCoinAmount' => empty($order['paid_coin_amount']) ? 0 : intval($order['paid_coin_amount']),
                'paidCashAmount' => empty($order['paid_cash_amount']) ? 0 : intval($order['paid_cash_amount']),
                'payment' => $order['payment'],
                'source' => $order['source'],
                'buyer' => $this->makeUserSummary($order['user_id'], $users, $profiles, true),
                'items' => empty($items[$order['id']]) ? [] : array_map([$this, 'sanitizeOrderItem'], array_values($items[$order['id']])),
                'createdTime' => $this->formatTime($order['created_time']),
                'updatedTime' => $this->formatTime($order['updated_time']),
                'payTime' => $this->formatTime($order['pay_time']),
            ];
        }

        return $this->makePagingObject($data, $this->getOrderService()->countOrders($conditions), $offset, $limit);
    }

    private function getCourseContents(ApiRequest $request)
    {
        $courseId = $this->getRequiredCourseId($request);
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $items = $this->getCourseService()->findCourseItems($courseId);
        $total = count($items);
        $items = array_slice($items, $offset, $limit);

        $items = array_values(array_map([$this, 'sanitizeCourseItem'], $items));

        return $this->makePagingObject($items, $total, $offset, $limit);
    }

    private function getCourseMaterials(ApiRequest $request)
    {
        $courseId = $this->getRequiredCourseId($request);
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $conditions = ['courseId' => $courseId, 'type' => 'course'];
        foreach (['lessonId', 'source'] as $key) {
            $this->copyQueryCondition($request, $conditions, $key);
        }
        $materials = $this->getMaterialService()->searchMaterials($conditions, ['id' => 'ASC'], $offset, $limit);
        $files = ArrayToolkit::index($this->getUploadFileService()->findFilesByIds(ArrayToolkit::column($materials, 'fileId')), 'id');

        $data = [];
        foreach ($materials as $material) {
            $file = empty($files[$material['fileId']]) ? [] : $files[$material['fileId']];
            $data[] = [
                'id' => intval($material['id']),
                'fileId' => empty($material['fileId']) ? 0 : intval($material['fileId']),
                'cloudResourceId' => empty($file['globalId']) ? '' : $file['globalId'],
                'fileHashId' => empty($file['hashId']) ? '' : $file['hashId'],
                'courseId' => intval($material['courseId']),
                'courseSetId' => intval($material['courseSetId']),
                'lessonId' => empty($material['lessonId']) ? 0 : intval($material['lessonId']),
                'copyId' => empty($material['copyId']) ? 0 : intval($material['copyId']),
                'syncId' => empty($material['syncId']) ? 0 : intval($material['syncId']),
                'source' => empty($material['source']) ? '' : $material['source'],
                'type' => empty($material['type']) ? '' : $material['type'],
                'title' => empty($material['title']) ? '' : $material['title'],
                'description' => empty($material['description']) ? '' : $material['description'],
                'link' => empty($material['link']) ? '' : $material['link'],
                'filename' => empty($file['filename']) ? '' : $file['filename'],
                'fileType' => empty($file['type']) ? '' : $file['type'],
                'fileSize' => empty($file['fileSize']) ? 0 : intval($file['fileSize']),
                'length' => empty($file['length']) ? 0 : intval($file['length']),
                'storage' => empty($file['storage']) ? '' : $file['storage'],
                'createdTime' => $this->formatTime($material['createdTime']),
            ];
        }

        return $this->makePagingObject($data, $this->getMaterialService()->countMaterials($conditions), $offset, $limit);
    }

    private function sanitizeCourseItem($item)
    {
        $allowed = ['id', 'title', 'type', 'seq', 'number', 'status', 'isOptional', 'categoryId', 'courseId', 'activityId', 'length', 'startTime', 'endTime'];
        $result = $this->pickFields($item, $allowed);
        foreach (['startTime', 'endTime'] as $timeField) {
            if (isset($result[$timeField])) {
                $result[$timeField] = $this->formatTime($result[$timeField]);
            }
        }
        foreach (['tasks', 'children'] as $childrenField) {
            if (!empty($item[$childrenField])) {
                $result[$childrenField] = array_map([$this, 'sanitizeCourseItem'], $item[$childrenField]);
            }
        }

        return $result;
    }

    private function sanitizeOrderItem($item)
    {
        return [
            'id' => intval($item['id']),
            'orderId' => intval($item['order_id']),
            'userId' => intval($item['user_id']),
            'title' => $item['title'],
            'targetId' => intval($item['target_id']),
            'targetType' => $item['target_type'],
            'status' => $item['status'],
            'priceAmount' => intval($item['price_amount']),
            'payAmount' => intval($item['pay_amount']),
            'createdTime' => $this->formatTime(empty($item['created_time']) ? 0 : $item['created_time']),
            'updatedTime' => $this->formatTime(empty($item['updated_time']) ? 0 : $item['updated_time']),
            'payTime' => $this->formatTime(empty($item['pay_time']) ? 0 : $item['pay_time']),
        ];
    }

    private function denyAccessUnlessSuperAdmin()
    {
        if (!$this->getCurrentUser()->isSuperAdmin()) {
            throw UserException::PERMISSION_DENIED();
        }
    }

    private function getRequiredCourseId(ApiRequest $request)
    {
        $courseId = intval($request->query->get('courseId', 0));
        if (empty($courseId)) {
            throw CommonException::ERROR_PARAMETER_MISSING();
        }

        return $courseId;
    }

    private function copyQueryCondition(ApiRequest $request, &$conditions, $queryKey, $conditionKey = null)
    {
        if ($request->query->has($queryKey) && '' !== $request->query->get($queryKey)) {
            $conditions[empty($conditionKey) ? $queryKey : $conditionKey] = $request->query->get($queryKey);
        }
    }

    private function copyTimeCondition(ApiRequest $request, &$conditions, $queryKey, $conditionKey)
    {
        if (!$request->query->has($queryKey) || '' === $request->query->get($queryKey)) {
            return;
        }
        $value = $request->query->get($queryKey);
        $timestamp = is_numeric($value) ? intval($value) : strtotime($value);
        if (false === $timestamp) {
            throw CommonException::ERROR_PARAMETER();
        }
        $conditions[$conditionKey] = $timestamp;
    }

    private function parseFields(ApiRequest $request, $allowedFields, $defaultFields)
    {
        if (!$request->query->has('fields')) {
            return $defaultFields;
        }
        $fields = array_values(array_filter(array_map('trim', explode(',', $request->query->get('fields')))));
        if (array_diff($fields, $allowedFields)) {
            throw new BadRequestHttpException('exception.common_parameter_error', null, CommonException::ERROR_PARAMETER);
        }

        return empty($fields) ? $defaultFields : $fields;
    }

    private function pickFields($data, $fields)
    {
        $result = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $result[$field] = in_array($field, ['createdTime', 'updatedTime']) ? $this->formatTime($data[$field]) : $data[$field];
            }
        }

        return $result;
    }

    private function makeUserSummary($userId, $users, $profiles, $includeContact = false)
    {
        $user = empty($users[$userId]) ? [] : $users[$userId];
        $profile = empty($profiles[$userId]) ? [] : $profiles[$userId];
        $result = [
            'id' => intval($userId),
            'nickname' => empty($user['nickname']) ? '' : $user['nickname'],
            'truename' => empty($profile['truename']) ? '' : $profile['truename'],
        ];
        if ($includeContact) {
            $result['email'] = empty($user['email']) ? '' : $user['email'];
            $result['verifiedMobile'] = empty($user['verifiedMobile']) ? '' : $user['verifiedMobile'];
        }

        return $result;
    }

    private function makeEntitySummary($id, $entities)
    {
        $entity = empty($entities[$id]) ? [] : $entities[$id];

        return [
            'id' => intval($id),
            'title' => empty($entity['title']) ? '' : $entity['title'],
        ];
    }

    private function formatTime($timestamp)
    {
        return empty($timestamp) ? null : date('c', $timestamp);
    }

    private function getUserService()
    {
        return $this->service('User:UserService');
    }

    private function getCourseMemberService()
    {
        return $this->service('Course:MemberService');
    }

    private function getCourseService()
    {
        return $this->service('Course:CourseService');
    }

    private function getCourseSetService()
    {
        return $this->service('Course:CourseSetService');
    }

    private function getCoursePlanLearnDataDailyStatisticsService()
    {
        return $this->service('Visualization:CoursePlanLearnDataDailyStatisticsService');
    }

    private function getLearningDataAnalysisService()
    {
        return $this->service('Course:LearningDataAnalysisService');
    }

    private function getTaskResultService()
    {
        return $this->service('Task:TaskResultService');
    }

    private function getTaskService()
    {
        return $this->service('Task:TaskService');
    }

    private function getActivityService()
    {
        return $this->service('Activity:ActivityService');
    }

    private function getAnswerRecordService()
    {
        return $this->service('ItemBank:Answer:AnswerRecordService');
    }

    private function getAnswerReportService()
    {
        return $this->service('ItemBank:Answer:AnswerReportService');
    }

    private function getOrderService()
    {
        return $this->service('Order:OrderService');
    }

    private function getPayService()
    {
        return $this->service('Pay:PayService');
    }

    private function getMaterialService()
    {
        return $this->service('Course:MaterialService');
    }

    private function getUploadFileService()
    {
        return $this->service('File:UploadFileService');
    }

    private function getLogService()
    {
        return $this->service('System:LogService');
    }
}
