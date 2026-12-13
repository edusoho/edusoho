<?php

namespace Tests\Unit\WrongBook\Pool;

use Biz\Activity\Dao\ActivityDao;
use Biz\Activity\Service\ExerciseActivityService;
use Biz\Activity\Service\HomeworkActivityService;
use Biz\Activity\Service\TestpaperActivityService;
use Biz\BaseTestCase;
use Biz\Course\Service\CourseService;
use Biz\WrongBook\Dao\WrongQuestionBookPoolDao;
use Doctrine\DBAL\Logging\SQLLogger;

class CoursePoolTest extends BaseTestCase
{
    public function testBuildConditionsSkipsDetailsWhenNoQuestionsNeedCorrection()
    {
        $courseSet = $this->createDao('Course:CourseSetDao')->create(['title' => 'Course A']);
        $emptyPool = $this->createPool(['target_id' => $courseSet['id'], 'item_num' => 0]);
        $correctedPool = $this->createPool(['target_id' => $courseSet['id'], 'item_num' => 0, 'user_id' => 2]);
        $this->createDao('WrongBook:WrongQuestionCollectDao')->create([
            'pool_id' => $correctedPool['id'],
            'item_id' => 1,
            'status' => 'correct',
            'last_submit_time' => time(),
        ]);

        $logger = $this->createMock(SQLLogger::class);
        $logger->method('startQuery')->willReturnCallback(function ($sql) {
            $this->assertNotRegExp('/\bbiz_wrong_question\b/i', $sql);
        });
        $configuration = $this->biz['db']->getConfiguration();
        $previousLogger = $configuration->getSQLLogger();
        $configuration->setSQLLogger($logger);
        try {
            foreach ([$emptyPool, $correctedPool] as $pool) {
                $conditions = $this->biz['wrong_question.course_pool']->buildConditions($pool, []);
                $this->assertSame(['plans' => [], 'source' => [], 'tasks' => [], 'title' => 'Course A'], $conditions);
            }
        } finally {
            $configuration->setSQLLogger($previousLogger);
        }
    }

    public function testBuildConditionsOnlyIncludesQuestionsFromTheCurrentPool()
    {
        $courseSet = $this->createDao('Course:CourseSetDao')->create(['title' => 'Course A']);
        $course = $this->createDao('Course:CourseDao')->create([
            'courseSetId' => $courseSet['id'],
            'title' => 'Plan A',
            'status' => 'published',
        ]);
        $pool = $this->createPool(['target_id' => $courseSet['id']]);
        $studentActivities = [[1, 101, 'homework'], [2, 102, 'testpaper']];
        foreach ($studentActivities as list($userId, $sceneId, $type)) {
            $activity = $this->createActivityWithMedia($sceneId, [
                'mediaType' => $type,
                'fromCourseId' => $course['id'],
                'fromCourseSetId' => $courseSet['id'],
            ]);
            $this->createDao('Task:TaskDao')->create([
                'courseId' => $course['id'],
                'activityId' => $activity['id'],
                'title' => $type,
                'type' => $type,
                'fromCourseSetId' => $courseSet['id'],
                'createdUserId' => 1,
            ]);
            $this->createService('WrongBook:WrongQuestionService')->buildWrongQuestion(
                ['item_id' => 1, 'question_id' => 1, 'answer_question_report_id' => 1],
                [
                    'user_id' => $userId,
                    'target_type' => 'course',
                    'target_id' => $courseSet['id'],
                    'answer_scene_id' => $sceneId,
                    'testpaper_id' => 1,
                ]
            );
        }

        $conditions = $this->biz['wrong_question.course_pool']->buildConditions($pool, []);

        $this->assertSame(['Plan A'], array_column($conditions['plans'], 'title'));
        $this->assertSame(['homework'], $conditions['source']);
        $this->assertSame(['homework'], array_column($conditions['tasks'], 'title'));
    }

    public function testPrepareSceneIds()
    {
        $pool = $this->createPool();
        $this->createActivityWithMedia(1, ['mediaType' => 'homework', 'fromCourseSetId' => 1, 'fromCourseId' => 2]);
        $this->createActivityWithMedia(2, ['mediaType' => 'testpaper', 'fromCourseSetId' => 1, 'fromCourseId' => 3]);
        $coursePool = $this->biz['wrong_question.course_pool'];
        $sceneIds = $coursePool->prepareSceneIds($pool['id'], ['courseId' => 2, 'courseMediaType' => 'homework']);

        $this->assertEquals([1], array_values($sceneIds));
    }

    public function testPrepareSceneIdsByTargetId()
    {
        $this->createCourse(1, 1);
        $this->createActivityWithMedia(1, ['mediaType' => 'homework', 'fromCourseSetId' => 1, 'fromCourseId' => 1]);
        $this->createActivityWithMedia(2, ['mediaType' => 'testpaper', 'fromCourseSetId' => 1, 'fromCourseId' => 1]);
        $this->createActivityWithMedia(3, ['mediaType' => 'exercise', 'fromCourseSetId' => 1, 'fromCourseId' => 1]);

        $coursePool = $this->biz['wrong_question.course_pool'];
        $sceneIds = array_values($coursePool->prepareSceneIdsByTargetId(1, ['courseId' => 1]));
        sort($sceneIds);
        $this->assertEquals([1, 2, 3], $sceneIds);
    }

    public function testBuildTargetConditionsReturnsEmptyConditionsOnCacheMiss()
    {
        $conditions = ['courseId' => 987654];
        $this->mockManageCourse(987654, 987654);

        $result = $this->biz['wrong_question.course_pool']->buildTargetConditions(987654, $conditions);

        $this->assertSame(['source' => [], 'tasks' => []], $result);
    }

    public function testBuildTargetConditionsReturnsCachedConditions()
    {
        $targetId = 987655;
        $conditions = ['courseId' => 987655];
        $this->mockManageCourse(987655, $targetId);
        $expected = [
            'source' => ['testpaper'],
            'tasks' => [['id' => 1, 'title' => 'cached task']],
        ];
        $cacheKey = $this->getTargetConditionsCacheKey($targetId, $conditions);
        $this->getCacheService()->set($cacheKey, $expected, time() + 3600);

        $result = $this->biz['wrong_question.course_pool']->buildTargetConditions($targetId, $conditions);

        $this->assertSame($expected, $result);
    }

    public function testBuildTargetConditionsBuildsAndCachesConditions()
    {
        $targetId = 987656;
        $courseId = 987656;
        $conditions = ['courseId' => $courseId];
        $beforeBuild = time();
        $this->mockManageCourse($courseId, $targetId);
        $activity = $this->createActivityWithMedia(41, [
            'mediaId' => 41,
            'mediaType' => 'testpaper',
            'fromCourseSetId' => $targetId,
            'fromCourseId' => $courseId,
        ]);
        $task = $this->createDao('Task:TaskDao')->create([
            'courseId' => $courseId,
            'activityId' => $activity['id'],
            'title' => 'testpaper task',
            'type' => 'testpaper',
            'fromCourseSetId' => $targetId,
            'createdUserId' => 1,
        ]);
        $this->createDao('WrongBook:WrongQuestionDao')->create([
            'collect_id' => 999999,
            'user_id' => 1,
            'item_id' => 1,
            'question_id' => 1,
            'answer_scene_id' => 41,
            'testpaper_id' => 1,
            'answer_question_report_id' => 1,
            'source_type' => 'course_task',
            'source_id' => $task['id'],
        ]);

        $result = $this->biz['wrong_question.course_pool']->buildTargetConditions($targetId, $conditions);
        $expected = [
            'source' => ['testpaper'],
            'tasks' => [['id' => $task['id'], 'title' => 'testpaper task']],
        ];
        $cacheKey = $this->getTargetConditionsCacheKey($targetId, $conditions);
        $cache = $this->createDao('System:CacheDao')->getByName($cacheKey);

        $this->assertSame($expected, $result);
        $this->assertSame($expected, $this->getCacheService()->get($cacheKey));
        $this->assertGreaterThanOrEqual($beforeBuild + 5 * 3600, $cache['expiredTime']);
        $this->assertLessThanOrEqual(time() + 5 * 3600, $cache['expiredTime']);
    }

    public function testBuildTargetConditionsFiltersTasksByMediaType()
    {
        $targetId = 987657;
        $courseId = 987657;
        $conditions = ['courseId' => $courseId, 'courseMediaType' => 'homework'];
        $this->mockManageCourse($courseId, $targetId);

        $activityService = $this->mockBiz('Activity:ActivityService', [
            [
                'functionName' => 'findActivitiesByCourseIdAndType',
                'withParams' => [$courseId, 'homework', true],
                'returnValue' => [[
                    'id' => 22,
                    'fromCourseId' => $courseId,
                    'mediaType' => 'homework',
                    'ext' => ['answerSceneId' => 42],
                ]],
            ],
            [
                'functionName' => 'getActivityByAnswerSceneId',
                'withParams' => [42],
                'returnValue' => [
                    'id' => 22,
                    'fromCourseId' => $courseId,
                    'mediaType' => 'homework',
                ],
            ],
        ]);
        $this->mockBiz('WrongBook:WrongQuestionService', [[
            'functionName' => 'searchWrongQuestion',
            'returnValue' => [['answer_scene_id' => 42]],
        ]]);
        $this->mockBiz('Task:TaskService', [[
            'functionName' => 'findTasksByActivityIds',
            'withParams' => [[22]],
            'returnValue' => [['id' => 12, 'title' => 'homework task', 'activityId' => 22]],
        ]]);

        $result = $this->biz['wrong_question.course_pool']->buildTargetConditions($targetId, $conditions);

        $this->assertSame([
            'source' => ['homework'],
            'tasks' => [['id' => 12, 'title' => 'homework task']],
        ], $result);
        $activityService->shouldHaveReceived('findActivitiesByCourseIdAndType')->once();
    }

    protected function getTargetConditionsCacheKey($targetId, $conditions)
    {
        return sprintf('wrong_book:target_conditions:%d:%s', $targetId, md5(json_encode($conditions)));
    }

    protected function mockManageCourse($courseId, $courseSetId)
    {
        $this->mockBiz('Course:CourseService', [[
            'functionName' => 'tryManageCourse',
            'withParams' => [$courseId],
            'returnValue' => ['id' => $courseId, 'courseSetId' => $courseSetId],
        ]]);
    }

    protected function createCourse($courseId, $courseSetId)
    {
        $this->mockBiz('Course:CourseSetService', [
            [
                'functionName' => 'getCourseSet',
                'withParams' => [$courseSetId],
                'returnValue' => [
                    'id' => $courseSetId,
                    'title' => 'course set title',
                    'recommended' => 0,
                    'recommendedSeq' => 0,
                    'recommendedTime' => 0,
                    'maxRate' => 100,
                ],
            ],
            [
                'functionName' => 'updateCourseSetTeacherIds',
                'returnValue' => null,
            ],
        ]);

        $course = [
            'id' => $courseId,
            'title' => 'course title',
            'courseSetId' => $courseSetId,
            'expiryMode' => 'forever',
            'learnMode' => 'freeMode',
            'isDefault' => 1,
            'courseType' => 'normal',
        ];

        $this->getCourseService()->createCourse($course);
    }

    protected function createPool($poolFields = [])
    {
        $pool = array_merge([
            'user_id' => 1,
            'item_num' => 1,
            'target_type' => 'course',
            'target_id' => 1,
        ], $poolFields);

        return $this->getWrongQuestionBookPoolDao()->create($pool);
    }

    protected function createActivityWithMedia($answerSceneId, $activityFields = [])
    {
        $activity = [
            'title' => 'test activity',
            'mediaId' => 1,
            'mediaType' => 'testpaper',
            'fromCourseId' => 2,
            'fromCourseSetId' => 1,
        ];

        $activity = array_merge($activity, $activityFields);
        $activity = $this->getActivityDao()->create($activity);
        $typeMethod = 'createActivity'.ucfirst($activity['mediaType']);

        if (method_exists($this, $typeMethod)) {
            $this->$typeMethod($activity['mediaId'], $answerSceneId);
        }

        return $activity;
    }

    protected function createActivityTestpaper($id, $answerSceneId)
    {
        $activityTestpaper = [
            'id' => $id,
            'answerSceneId' => $answerSceneId,
        ];
        $this->getTestpaperActivityService()->createActivity($activityTestpaper);
    }

    protected function createActivityHomework($id, $answerSceneId)
    {
        $activityHomework = [
            'id' => $id,
            'answerSceneId' => $answerSceneId,
        ];
        $this->getHomeworkActivityService()->create($activityHomework);
    }

    protected function createActivityExercise($id, $answerSceneId)
    {
        $activityExercise = [
            'id' => $id,
            'answerSceneId' => $answerSceneId,
        ];
        $this->getExerciseActivityService()->createActivity($activityExercise);
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }

    /**
     * @return WrongQuestionBookPoolDao
     */
    protected function getWrongQuestionBookPoolDao()
    {
        return $this->createDao('WrongBook:WrongQuestionBookPoolDao');
    }

    /**
     * @return ActivityDao
     */
    protected function getActivityDao()
    {
        return $this->createDao('Activity:ActivityDao');
    }

    /**
     * @return TestpaperActivityService
     */
    protected function getTestpaperActivityService()
    {
        return $this->createService('Activity:TestpaperActivityService');
    }

    /**
     * @return HomeworkActivityService
     */
    protected function getHomeworkActivityService()
    {
        return $this->createService('Activity:HomeworkActivityService');
    }

    /**
     * @return ExerciseActivityService
     */
    protected function getExerciseActivityService()
    {
        return $this->createService('Activity:ExerciseActivityService');
    }

    protected function getCacheService()
    {
        return $this->createService('System:CacheService');
    }
}
