<?php

namespace Biz\Task\Event;

use Biz\Activity\Service\ActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\Task\Service\TaskResultService;
use Biz\Task\Service\TaskService;
use Biz\User\Service\UserService;
use Codeages\Biz\Framework\Event\Event;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerService;
use Codeages\PluginBundle\Event\EventSubscriber;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class TestpaperSubscriber extends EventSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents()
    {
        return [
            'answer.submitted' => 'onAnswerSubmitted',
            'answer.finished' => 'onAnswerFinished',
        ];
    }

    public function onAnswerSubmitted(Event $event)
    {
        $answerRecord = $event->getSubject();
        if (AnswerService::ANSWER_RECORD_STATUS_FINISHED !== $answerRecord['status'] || empty($answerRecord['answer_report_id'])) {
            return;
        }

        $answerReport = $this->getAnswerReportService()->getSimple($answerRecord['answer_report_id']);
        if (empty($answerReport)) {
            return;
        }

        $this->finishTaskByAnswerReport($answerReport, $answerRecord['user_id']);
    }

    public function onAnswerFinished(Event $event)
    {
        $answerReport = $event->getSubject();
        if (empty($answerReport['answer_record_id'])) {
            return;
        }

        $answerRecord = $this->getAnswerRecordService()->get($answerReport['answer_record_id']);
        if (empty($answerRecord)) {
            return;
        }

        $this->finishTaskByAnswerReport($answerReport, $answerRecord['user_id']);
    }

    protected function finishTaskByAnswerReport($answerReport, $userId)
    {
        if (empty($answerReport['answer_scene_id'])) {
            return;
        }

        $testpaperActivity = $this->getTestpaperActivityService()->getActivityByAnswerSceneId($answerReport['answer_scene_id']);
        if (empty($testpaperActivity)) {
            return;
        }

        $activity = $this->getActivityService()->getByMediaIdAndMediaType($testpaperActivity['id'], 'testpaper');
        if (empty($activity)) {
            return;
        }

        if ('score' !== $activity['finishType'] || !isset($answerReport['score'], $testpaperActivity['finishCondition']['finishScore'])) {
            return;
        }

        if ($answerReport['score'] < $testpaperActivity['finishCondition']['finishScore']) {
            return;
        }

        $task = $this->getTaskService()->getTaskByCourseIdAndActivityId($activity['fromCourseId'], $activity['id']);
        if (empty($task)) {
            return;
        }

        $this->finishTaskResult($task['id'], $userId);
    }

    protected function finishTaskResult($taskId, $userId)
    {
        $taskResult = $this->getTaskResultService()->getTaskResultByTaskIdAndUserId($taskId, $userId);

        if (empty($taskResult) || 'finish' === $taskResult['status']) {
            return;
        }

        $update['updatedTime'] = time();
        $update['status'] = 'finish';
        $update['finishedTime'] = time();
        $taskResult = $this->getTaskResultService()->updateTaskResult($taskResult['id'], $update);

        $user = $this->getUserService()->getUser($userId);
        $this->dispatch('course.task.finish', new Event($taskResult, ['user' => $user]));
    }

    protected function dispatch($eventName, $event)
    {
        return $this->getBiz()->offsetGet('dispatcher')->dispatch($eventName, $event);
    }

    /**
     * @return TaskResultService
     */
    protected function getTaskResultService()
    {
        return $this->getBiz()->service('Task:TaskResultService');
    }

    /**
     * @return TaskService
     */
    protected function getTaskService()
    {
        return $this->getBiz()->service('Task:TaskService');
    }

    /**
     * @return ActivityService
     */
    protected function getActivityService()
    {
        return $this->getBiz()->service('Activity:ActivityService');
    }

    /**
     * @return TestpaperActivityService
     */
    protected function getTestpaperActivityService()
    {
        return $this->getBiz()->service('Activity:TestpaperActivityService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->getBiz()->service('User:UserService');
    }

    /**
     * @return AnswerRecordService
     */
    protected function getAnswerRecordService()
    {
        return $this->getBiz()->service('ItemBank:Answer:AnswerRecordService');
    }

    /**
     * @return AnswerReportService
     */
    protected function getAnswerReportService()
    {
        return $this->getBiz()->service('ItemBank:Answer:AnswerReportService');
    }
}
