<?php

namespace Tests\Unit\Task\Event;

use Biz\BaseTestCase;
use Biz\Task\Event\TestpaperSubscriber;
use Codeages\Biz\Framework\Event\Event;

class TestpaperSubscriberTest extends BaseTestCase
{
    public function testGetSubscribedEvents()
    {
        $expected = [
            'answer.submitted' => 'onAnswerSubmitted',
            'answer.finished' => 'onAnswerFinished',
        ];

        $this->assertEquals($expected, TestpaperSubscriber::getSubscribedEvents());
    }

    public function testOnAnswerSubmittedFinishesTaskWhenAutoMarkedScorePasses()
    {
        $this->mockAnswerReport(['score' => 100]);
        $this->mockPassingActivity();
        $this->mockTaskResult('start', 1);

        $subscriber = new TestableTestpaperSubscriber($this->biz);
        $subscriber->onAnswerSubmitted(new Event($this->createAnswerRecord()));

        $this->assertCount(1, $subscriber->dispatchedEvents);
        $this->assertEquals('course.task.finish', $subscriber->dispatchedEvents[0]);
    }

    public function testOnAnswerSubmittedDoesNotFinishReviewingAnswer()
    {
        $subscriber = new TestableTestpaperSubscriber($this->biz);
        $subscriber->onAnswerSubmitted(new Event($this->createAnswerRecord(['status' => 'reviewing'])));

        $this->assertEmpty($subscriber->dispatchedEvents);
    }

    public function testOnAnswerSubmittedDoesNotFinishWhenReportIsMissing()
    {
        $this->mockAnswerReport(null);

        $subscriber = new TestableTestpaperSubscriber($this->biz);
        $subscriber->onAnswerSubmitted(new Event($this->createAnswerRecord()));

        $this->assertEmpty($subscriber->dispatchedEvents);
    }

    public function testOnAnswerSubmittedDoesNotFinishWhenScoreDoesNotPass()
    {
        $this->mockAnswerReport(['score' => 59]);
        $this->mockPassingActivity();

        $subscriber = new TestableTestpaperSubscriber($this->biz);
        $subscriber->onAnswerSubmitted(new Event($this->createAnswerRecord()));

        $this->assertEmpty($subscriber->dispatchedEvents);
    }

    public function testOnAnswerSubmittedDoesNotFinishWhenActivityIsMissing()
    {
        $this->mockAnswerReport(['score' => 100]);
        $this->mockBiz('Activity:TestpaperActivityService', [
            [
                'functionName' => 'getActivityByAnswerSceneId',
                'returnValue' => null,
                'withParams' => [4],
            ],
        ]);

        $subscriber = new TestableTestpaperSubscriber($this->biz);
        $subscriber->onAnswerSubmitted(new Event($this->createAnswerRecord()));

        $this->assertEmpty($subscriber->dispatchedEvents);
    }

    public function testOnAnswerSubmittedDoesNotFinishWhenTaskIsMissing()
    {
        $this->mockAnswerReport(['score' => 100]);
        $this->mockPassingActivity(null);

        $subscriber = new TestableTestpaperSubscriber($this->biz);
        $subscriber->onAnswerSubmitted(new Event($this->createAnswerRecord()));

        $this->assertEmpty($subscriber->dispatchedEvents);
    }

    public function testOnAnswerSubmittedIsIdempotentForFinishedTaskResult()
    {
        $this->mockAnswerReport(['score' => 100]);
        $this->mockPassingActivity();
        $this->mockTaskResult('finish', 0);

        $subscriber = new TestableTestpaperSubscriber($this->biz);
        $subscriber->onAnswerSubmitted(new Event($this->createAnswerRecord()));

        $this->assertEmpty($subscriber->dispatchedEvents);
    }

    public function testOnAnswerFinishedFinishesTaskAfterManualReview()
    {
        $this->mockBiz('ItemBank:Answer:AnswerRecordService', [
            [
                'functionName' => 'get',
                'returnValue' => $this->createAnswerRecord(),
                'withParams' => [9189],
            ],
        ]);
        $this->mockPassingActivity();
        $this->mockTaskResult('start', 1);

        $subscriber = new TestableTestpaperSubscriber($this->biz);
        $subscriber->onAnswerFinished(new Event($this->createAnswerReport()));

        $this->assertCount(1, $subscriber->dispatchedEvents);
        $this->assertEquals('course.task.finish', $subscriber->dispatchedEvents[0]);
    }

    private function mockAnswerReport($answerReport)
    {
        $this->mockBiz('ItemBank:Answer:AnswerReportService', [
            [
                'functionName' => 'getSimple',
                'returnValue' => empty($answerReport) ? $answerReport : $this->createAnswerReport($answerReport),
                'withParams' => [1],
            ],
        ]);
    }

    private function mockPassingActivity($task = ['id' => 57])
    {
        $this->mockBiz('Activity:TestpaperActivityService', [
            [
                'functionName' => 'getActivityByAnswerSceneId',
                'returnValue' => [
                    'id' => 2,
                    'finishCondition' => ['finishScore' => 60],
                ],
                'withParams' => [4],
            ],
        ]);
        $this->mockBiz('Activity:ActivityService', [
            [
                'functionName' => 'getByMediaIdAndMediaType',
                'returnValue' => [
                    'id' => 57,
                    'fromCourseId' => 3,
                    'finishType' => 'score',
                ],
                'withParams' => [2, 'testpaper'],
            ],
        ]);
        $this->mockBiz('Task:TaskService', [
            [
                'functionName' => 'getTaskByCourseIdAndActivityId',
                'returnValue' => $task,
                'withParams' => [3, 57],
            ],
        ]);
    }

    private function mockTaskResult($status, $updateTimes)
    {
        $this->mockBiz('Task:TaskResultService', [
            [
                'functionName' => 'getTaskResultByTaskIdAndUserId',
                'returnValue' => ['id' => 136661, 'status' => $status],
                'withParams' => [57, 9544],
            ],
            [
                'functionName' => 'updateTaskResult',
                'returnValue' => ['id' => 136661, 'status' => 'finish'],
                'runTimes' => $updateTimes,
            ],
        ]);

        if ($updateTimes) {
            $this->mockBiz('User:UserService', [
                [
                    'functionName' => 'getUser',
                    'returnValue' => ['id' => 9544],
                    'withParams' => [9544],
                ],
            ]);
        }
    }

    private function createAnswerRecord(array $fields = [])
    {
        return array_merge([
            'id' => 9189,
            'user_id' => 9544,
            'answer_report_id' => 1,
            'status' => 'finished',
        ], $fields);
    }

    private function createAnswerReport(array $fields = [])
    {
        return array_merge([
            'answer_record_id' => 9189,
            'answer_scene_id' => 4,
            'score' => 100,
        ], $fields);
    }
}

class TestableTestpaperSubscriber extends TestpaperSubscriber
{
    public $dispatchedEvents = [];

    protected function dispatch($eventName, $event)
    {
        $this->dispatchedEvents[] = $eventName;
    }
}
