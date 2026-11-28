<?php

namespace Tests\Unit\Activity\Type;

use Biz\Activity\ActivityException;
use Biz\Task\Event\TaskSyncSubscriber;
use Symfony\Component\EventDispatcher\EventDispatcher;

class TestpaperTest extends BaseTypeTestCase
{
    const TYPE = 'testpaper';

    public function testGet()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $this->_mockTestpaperActivity();

        $result = $type->get(1);

        $this->assertEquals(1, $result['id']);
        $this->assertEquals(1, $result['testpaper']['id']);
        $this->assertEquals(1, $result['answerScene']['id']);
    }

    public function testFind()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $this->_mockTestpaperActivity();

        $results = $type->find([1, 2]);

        $this->assertEquals(1, count($results));
        $this->assertEquals(1, $results[0]['id']);
    }

    public function testCreate()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $this->_mockTestpaperActivity();

        $activity = $type->create([
            'title' => 'title',
            'redoInterval' => 1,
            'startTime' => time() + 10,
            'doTimes' => 1,
            'limitedTime' => 1,
            'testpaperId' => 2,
            'checkType' => '',
            'requireCredit' => '',
            'finishCondition' => 2,
        ]);

        $this->assertEquals(2, $activity['mediaId']);
    }

    public function testCopy()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $mockTestpaperActivity = $this->_mockTestpaperActivity();
        $result = $type->copy(['mediaType' => 'homework', []]);
        $this->assertNull($result);

        $copy = $type->copy(['mediaType' => 'testpaper', 'mediaId' => 1, 'redoInterval' => 1, 'title' => '1', 'startTime' => time(), 'doTimes' => 1, 'finishData' => []], []);
        $this->assertEquals(1, $copy['mediaId']);
    }

    public function testSync()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $mockTestpaperActivity = $this->_mockTestpaperActivity();

        $mockTestpaperActivity2 = $this->getTestpaperActivityDao()->create([
            'id' => 2,
            'answerSceneId' => 2,
            'mediaId' => 1,
        ]);

        $syncedActivity = $type->sync(['finishData' => [], 'title' => 'title', 'mediaId' => $mockTestpaperActivity['id'], 'startTime' => 1], ['mediaId' => $mockTestpaperActivity2['id'], 'fromCourseSetId' => 2]);

        $this->assertEquals($syncedActivity['answerSceneId'], 2);
    }

    /**
     * @dataProvider validPeriodModeTransitions
     */
    public function testSyncValidPeriodMode($targetMode, $sourceMode)
    {
        $startTime = time() + 3600;
        $source = $this->createSyncTestpaper($sourceMode, $startTime);
        $target = $this->createSyncTestpaper($targetMode, $startTime + 7200);

        $type = $this->getActivityConfig(self::TYPE);
        $type->sync($source, $target);

        $sourceExt = $type->get($source['mediaId']);
        $targetExt = $type->get($target['mediaId']);
        $this->assertEquals($sourceMode, $targetExt['validPeriodMode']);
        foreach (['valid_period_mode', 'start_time', 'end_time', 'limited_time'] as $field) {
            $this->assertEquals($sourceExt['answerScene'][$field], $targetExt['answerScene'][$field], $field);
        }
    }

    public function validPeriodModeTransitions()
    {
        $transitions = [];
        foreach ([0, 1, 2, 3] as $targetMode) {
            foreach ([0, 1, 2, 3] as $sourceMode) {
                $transitions["{$targetMode}_to_{$sourceMode}"] = [$targetMode, $sourceMode];
            }
        }

        return $transitions;
    }

    /**
     * @dataProvider protectedFixedTimeChanges
     */
    public function testSyncRejectsFixedTimeChangesWithAnswerRecord($status, $sourceMode, $changeTime)
    {
        $startTime = time() + 3600;
        $source = $this->createSyncTestpaper($sourceMode, $startTime + ($changeTime ? 3600 : 0));
        $target = $this->createSyncTestpaper(3, $startTime);
        $this->createSyncAnswerRecord($target, $status);
        $before = $this->getActivityConfig(self::TYPE)->get($target['mediaId']);

        try {
            $this->getActivityConfig(self::TYPE)->sync($source, $target);
            $this->fail('A fixed-time exam with an answer record must reject protected changes.');
        } catch (ActivityException $e) {
            $this->assertEquals(4002404, $e->getCode());
        }

        $after = $this->getActivityConfig(self::TYPE)->get($target['mediaId']);
        $this->assertEquals($before['answerScene'], $after['answerScene']);
    }

    public function protectedFixedTimeChanges()
    {
        $changes = [];
        foreach (['doing', 'paused', 'reviewing', 'finished'] as $status) {
            $changes[$status.'_mode'] = [$status, 1, false];
            $changes[$status.'_time'] = [$status, 3, true];
        }

        return $changes;
    }

    public function testSyncAllowsTitleOnlyChangeWithAnswerRecord()
    {
        $startTime = time() + 3600;
        $source = $this->createSyncTestpaper(3, $startTime);
        $source['title'] = 'Renamed exam';
        $target = $this->createSyncTestpaper(3, $startTime);
        $this->createSyncAnswerRecord($target, 'finished');
        $type = $this->getActivityConfig(self::TYPE);
        $before = $type->get($target['mediaId']);

        $type->sync($source, $target);

        $after = $type->get($target['mediaId']);
        $this->assertEquals('Renamed exam', $after['answerScene']['name']);
        foreach (['valid_period_mode', 'start_time', 'end_time', 'limited_time'] as $field) {
            $this->assertEquals($before['answerScene'][$field], $after['answerScene'][$field], $field);
        }
        $this->assertEquals(1, $this->createService('ItemBank:Answer:AnswerRecordService')->count([
            'answer_scene_id' => $after['answerSceneId'],
        ]));
    }

    public function testUpdateTaskRollsBackWhenFixedTimeCopyHasAnswerRecord()
    {
        $startTime = time() + 3600;
        $source = $this->createSyncTestpaper(3, $startTime);
        $target = $this->createSyncTestpaper(3, $startTime);
        $this->createSyncAnswerRecord($target, 'finished');

        $courseDao = $this->createDao('Course:CourseDao');
        $course = $courseDao->create(['courseSetId' => 1, 'title' => 'Source course', 'courseType' => 'normal']);
        $copy = $courseDao->create(['courseSetId' => 2, 'title' => 'Classroom course', 'courseType' => 'normal', 'parentId' => $course['id'], 'locked' => 1]);
        $this->mockBiz('Course:CourseService', [
            ['functionName' => 'tryManageCourse', 'returnValue' => $course],
            ['functionName' => 'getCourse', 'withParams' => [$course['id']], 'returnValue' => $course],
        ]);
        $activityDao = $this->createDao('Activity:ActivityDao');
        $taskDao = $this->createDao('Task:TaskDao');
        $tasks = [];
        foreach ([[$source, $course], [$target, $copy]] as $index => $fixture) {
            list($activityFields, $courseFields) = $fixture;
            $activity = $activityDao->create(array_merge($activityFields, [
                'fromCourseId' => $courseFields['id'],
                'fromCourseSetId' => $courseFields['courseSetId'],
            ]));
            $tasks[] = $taskDao->create([
                'courseId' => $courseFields['id'],
                'fromCourseSetId' => $courseFields['courseSetId'],
                'activityId' => $activity['id'],
                'copyId' => $index ? $tasks[0]['id'] : 0,
                'type' => 'testpaper',
                'mode' => 'homework',
                'createdUserId' => $this->getCurrentUser()->getId(),
                'title' => $activity['title'],
                'startTime' => $activity['startTime'],
                'endTime' => $activity['endTime'],
                'length' => $activity['length'],
            ]);
        }
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new TaskSyncSubscriber($this->biz));
        unset($this->biz['dispatcher']);
        $this->biz['dispatcher'] = $dispatcher;
        $scenesBefore = $this->getSyncScenes([$source, $target]);
        $activitiesBefore = $activityDao->findByIds(array_column($tasks, 'activityId'));

        // Let updateTask own the outer transaction so its rollback reaches the database.
        $this->biz['db']->commit();
        try {
            $this->createService('Task:TaskService')->updateTask($tasks[0]['id'], array_merge($source, [
                'testpaperId' => 1,
                'validPeriodMode' => 0,
                'isLimitDoTimes' => 1,
                'doTimes' => 1,
                'redoInterval' => 0,
                'title' => 'Changed exam',
            ]));
            $this->fail('A protected classroom exam must roll back the source task update.');
        } catch (ActivityException $e) {
            $this->assertEquals(4002404, $e->getCode());
        } finally {
            $this->biz['db']->beginTransaction();
        }

        $this->assertEquals($scenesBefore, $this->getSyncScenes([$source, $target]));
        $this->assertEquals($activitiesBefore, $activityDao->findByIds(array_column($tasks, 'activityId')));
        foreach ($tasks as $task) {
            $this->assertEquals($task, $taskDao->get($task['id']));
        }
    }

    private function createSyncTestpaper($mode, $startTime)
    {
        $this->mockBiz('ItemBank:Assessment:AssessmentService', [
            ['functionName' => 'getAssessment', 'returnValue' => ['id' => 1, 'total_score' => 100]],
        ]);
        $scene = $this->createService('ItemBank:Answer:AnswerSceneService')->create([
            'name' => 'Exam',
            'valid_period_mode' => 3 == $mode ? 3 : 0,
            'start_time' => 0 == $mode ? 0 : $startTime,
            'end_time' => in_array($mode, [1, 3]) ? $startTime + 3600 : 0,
            'limited_time' => 60,
            'do_times' => 1,
            'redo_interval' => 0,
            'pass_score' => 60,
            'exam_mode' => 0,
            'enable_facein' => 0,
            'is_items_seq_random' => 0,
            'is_options_seq_random' => 0,
        ]);
        $ext = $this->getTestpaperActivityDao()->create([
            'mediaId' => 1,
            'answerSceneId' => $scene['id'],
            'finishCondition' => ['type' => 'score', 'finishScore' => 60],
            'customComments' => [],
        ]);

        return [
            'mediaId' => $ext['id'],
            'mediaType' => 'testpaper',
            'title' => 'Exam',
            'startTime' => $scene['start_time'],
            'endTime' => $scene['end_time'],
            'length' => $scene['limited_time'],
            'finishType' => 'score',
            'finishData' => 0.6,
        ];
    }

    private function createSyncAnswerRecord($activity, $status)
    {
        $ext = $this->getTestpaperActivityDao()->get($activity['mediaId']);

        return $this->createDao('ItemBank:Answer:AnswerRecordDao')->create([
            'answer_scene_id' => $ext['answerSceneId'],
            'assessment_id' => 1,
            'user_id' => $this->getCurrentUser()->getId(),
            'status' => $status,
        ]);
    }

    private function getSyncScenes($activities)
    {
        $scenes = [];
        foreach ($activities as $activity) {
            $ext = $this->getTestpaperActivityDao()->get($activity['mediaId']);
            $scenes[] = $this->createService('ItemBank:Answer:AnswerSceneService')->get($ext['answerSceneId']);
        }

        return $scenes;
    }

    /**
     * @expectedException \Biz\Activity\ActivityException
     * @expectedExceptionMessage exception.activity.not_found
     */
    public function testUpdate()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $update = ['name' => 'test'];

        $result = $type->update(1, $update, []);
    }

    public function testDelete()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $mockTestpaperActivity = $this->_mockTestpaperActivity();

        $type->delete($mockTestpaperActivity['id']);
        $result = $type->get($mockTestpaperActivity['id']);

        $this->assertNull($result);
    }

    public function testIsFinishedBySubmit()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $this->_mockTestpaperActivity();

        $this->mockBiz('ItemBank:Answer:AnswerRecordService', [
            [
                'functionName' => 'getLatestAnswerRecordByAnswerSceneIdAndUserId',
                'returnValue' => ['status' => 'finished', 'answer_report_id' => 1],
            ],
        ]);

        $this->mockBiz('Activity:ActivityService', [
            [
                'functionName' => 'getActivity',
                'returnValue' => ['finishType' => 'submit', 'ext' => ['answerScene' => ['id' => 1]]],
            ],
        ]);

        $result = $type->isFinished(1);

        $this->assertTrue($result);
    }

    public function testIsFinishedByScore()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $this->_mockTestpaperActivity();

        $this->mockBiz('ItemBank:Answer:AnswerRecordService', [
            [
                'functionName' => 'getLatestAnswerRecordByAnswerSceneIdAndUserId',
                'returnValue' => ['status' => 'finished', 'score' => 20, 'answer_report_id' => 1],
            ],
        ]);

        $this->mockBiz('ItemBank:Answer:AnswerReportService', [
            [
                'functionName' => 'getSimple',
                'returnValue' => ['score' => 20],
            ],
        ]);

        $this->mockBiz('Activity:ActivityService', [
            [
                'functionName' => 'getActivity',
                'returnValue' => [
                    'id' => 1,
                    'mediaId' => 1,
                    'fromCourseId' => 1,
                    'ext' => [
                        'id' => 1,
                        'testpaper' => [
                            'id' => 2,
                            'score' => 10,
                        ],
                        'answerScene' => ['id' => 1],
                        'finishCondition' => ['finishType' => 'score', 'finishScore' => 1],
                    ],
                    'finishType' => 'score',
                    'finishData' => '0.8',
                ],
            ],
        ]);

        $result = $type->isFinished(1);
        $this->assertTrue($result);
    }

    public function testUnFinished()
    {
        $type = $this->getActivityConfig(self::TYPE);

        $this->_mockTestpaperActivity();

        $this->mockBiz('ItemBank:Answer:AnswerRecordService', [
            [
                'functionName' => 'getLatestAnswerRecordByAnswerSceneIdAndUserId',
                'returnValue' => ['status' => 'finished', 'answer_report_id' => 1],
            ],
        ]);

        $this->mockBiz('Activity:ActivityService', [
            [
                'functionName' => 'getActivity',
                'returnValue' => ['finishType' => 'doing', 'ext' => ['answerScene' => ['id' => 1]]],
            ],
        ]);

        $result = $type->isFinished(1);

        $this->assertFalse($result);
    }

    public function testRegisterListeners()
    {
        $type = $this->getActivityConfig(self::TYPE);
        $result = $type->getListener('activity.created');

        $this->assertInstanceOf('Biz\Activity\Listener\TestpaperActivityCreateListener', $result);
    }

    private function _mockTestpaperActivity()
    {
        $this->mockBiz('ItemBank:Assessment:AssessmentService', [
            [
                'functionName' => 'getAssessment',
                'returnValue' => ['id' => 1],
            ],
        ]);

        $this->mockBiz('ItemBank:Answer:AnswerSceneService', [
            [
                'functionName' => 'get',
                'returnValue' => ['id' => 1, 'do_times' => 1, 'redo_interval' => 1, 'limited_time' => 1, 'enable_facein' => 1],
            ],
            [
                'functionName' => 'create',
                'returnValue' => ['id' => 1],
            ],
            [
                'functionName' => 'update',
                'returnValue' => ['id' => 1],
            ],
            [
                'functionName' => 'canStart',
                'returnValue' => true,
            ],
        ]);

        return $this->getTestpaperActivityDao()->create([
            'id' => 1,
            'answerSceneId' => 1,
            'mediaId' => 1,
        ]);
    }

    protected function getTestpaperActivityDao()
    {
        return $this->getBiz()->dao('Activity:TestpaperActivityDao');
    }
}
