<?php

namespace Tests\Unit\Activity\Event;

use Biz\BaseTestCase;
use Biz\Util\EdusohoLiveClient;
use Mockery;

class LiveReplayEventSubscriberTest extends BaseTestCase
{
    public function testDeleteReplayByLessonIdUpdatesMatchedLiveActivityOnly()
    {
        $liveActivityDao = $this->createDao('Activity:LiveActivityDao');
        $activityDao = $this->createDao('Activity:ActivityDao');

        $liveActivityA = $liveActivityDao->create(['id' => 161, 'liveId' => 1001, 'liveProvider' => 1, 'replayStatus' => 'generated']);
        $liveActivityB = $liveActivityDao->create(['id' => 162, 'liveId' => 1002, 'liveProvider' => 1, 'replayStatus' => 'generated']);
        $activityA = $this->createLiveActivityRow($activityDao, ['id' => 162, 'mediaId' => $liveActivityA['id'], 'title' => 'live A']);
        $activityB = $this->createLiveActivityRow($activityDao, ['id' => 161, 'mediaId' => $liveActivityB['id'], 'title' => 'live B']);

        $replayA = $this->getLiveReplayService()->addReplay($this->createReplayFields($activityA, 'A'));
        $replayB = $this->getLiveReplayService()->addReplay($this->createReplayFields($activityB, 'B'));

        $this->getLiveReplayService()->deleteReplayByLessonId($activityA['id'], 'live');

        $this->assertEquals('ungenerated', $liveActivityDao->get($liveActivityA['id'])['replayStatus']);
        $this->assertEquals('generated', $liveActivityDao->get($liveActivityB['id'])['replayStatus']);
        $this->assertNull($this->getLiveReplayService()->getReplay($replayA['id']));
        $this->assertNotEmpty($this->getLiveReplayService()->getReplay($replayB['id']));
    }

    public function testDeleteReplaysByCourseIdUpdatesOnlyCourseLiveActivities()
    {
        $liveActivityDao = $this->createDao('Activity:LiveActivityDao');
        $activityDao = $this->createDao('Activity:ActivityDao');

        $liveActivityA = $liveActivityDao->create(['id' => 201, 'liveId' => 2001, 'liveProvider' => 1, 'replayStatus' => 'generated']);
        $liveActivityB = $liveActivityDao->create(['id' => 202, 'liveId' => 2002, 'liveProvider' => 1, 'replayStatus' => 'generated']);
        $liveActivityOther = $liveActivityDao->create(['id' => 203, 'liveId' => 2003, 'liveProvider' => 1, 'replayStatus' => 'generated']);
        $activityA = $this->createLiveActivityRow($activityDao, ['id' => 202, 'mediaId' => $liveActivityA['id'], 'fromCourseId' => 10, 'title' => 'live A']);
        $activityB = $this->createLiveActivityRow($activityDao, ['id' => 203, 'mediaId' => $liveActivityB['id'], 'fromCourseId' => 10, 'title' => 'live B']);
        $activityOther = $this->createLiveActivityRow($activityDao, ['id' => 204, 'mediaId' => $liveActivityOther['id'], 'fromCourseId' => 20, 'title' => 'live other']);

        $replayA = $this->getLiveReplayService()->addReplay($this->createReplayFields($activityA, 'A'));
        $replayB = $this->getLiveReplayService()->addReplay($this->createReplayFields($activityB, 'B'));
        $replayOther = $this->getLiveReplayService()->addReplay($this->createReplayFields($activityOther, 'other'));

        $this->getLiveReplayService()->deleteReplaysByCourseId(10, 'live');

        $this->assertEquals('ungenerated', $liveActivityDao->get($liveActivityA['id'])['replayStatus']);
        $this->assertEquals('ungenerated', $liveActivityDao->get($liveActivityB['id'])['replayStatus']);
        $this->assertEquals('generated', $liveActivityDao->get($liveActivityOther['id'])['replayStatus']);
        $this->assertNull($this->getLiveReplayService()->getReplay($replayA['id']));
        $this->assertNull($this->getLiveReplayService()->getReplay($replayB['id']));
        $this->assertNotEmpty($this->getLiveReplayService()->getReplay($replayOther['id']));
    }

    public function testGenerateReplayOnlyResetsMatchedLiveActivity()
    {
        $liveActivityDao = $this->createDao('Activity:LiveActivityDao');
        $activityDao = $this->createDao('Activity:ActivityDao');

        $liveActivityA = $liveActivityDao->create(['id' => 301, 'liveId' => 3001, 'liveProvider' => 1, 'replayStatus' => 'generated']);
        $liveActivityB = $liveActivityDao->create(['id' => 302, 'liveId' => 3002, 'liveProvider' => 1, 'replayStatus' => 'generated']);
        $activityA = $this->createLiveActivityRow($activityDao, ['id' => 302, 'mediaId' => $liveActivityA['id'], 'title' => 'live A']);
        $activityB = $this->createLiveActivityRow($activityDao, ['id' => 301, 'mediaId' => $liveActivityB['id'], 'title' => 'live B']);
        $replayB = $this->getLiveReplayService()->addReplay($this->createReplayFields($activityB, 'B'));

        $mockLiveClient = Mockery::mock(new EdusohoLiveClient());
        $mockLiveClient->shouldReceive('createReplayList')->once()->andReturn([
            'data' => json_encode([['id' => 9001, 'subject' => 'new replay', 'resourceNo' => 'resource-9001']]),
        ]);

        $this->mockBiz(
            'Activity:ActivityService',
            [
                ['functionName' => 'getActivity', 'returnValue' => $activityA],
                ['functionName' => 'updateActivity', 'returnValue' => []],
            ]
        );

        $this->getLiveReplayService()->setLiveClient($mockLiveClient);
        $this->getLiveReplayService()->generateReplay(3001, 10, $activityA['id'], 'ESLive', 'live');

        $this->assertEquals('ungenerated', $liveActivityDao->get($liveActivityA['id'])['replayStatus']);
        $this->assertEquals('generated', $liveActivityDao->get($liveActivityB['id'])['replayStatus']);
        $this->assertNotEmpty($this->getLiveReplayService()->getReplay($replayB['id']));

        $replays = $this->getLiveReplayService()->findReplayByLessonId($activityA['id'], 'live');
        $this->assertCount(1, $replays);
        $this->assertEquals('new replay', $replays[0]['title']);
    }

    private function createLiveActivityRow($activityDao, $fields)
    {
        return $activityDao->create(array_merge([
            'title' => 'live activity',
            'mediaType' => 'live',
            'fromCourseId' => 10,
            'fromCourseSetId' => 10,
            'fromUserId' => 1,
            'length' => 3600,
            'startTime' => time(),
            'endTime' => time() + 3600,
        ], $fields));
    }

    private function createReplayFields($activity, $title)
    {
        return [
            'courseId' => $activity['fromCourseId'],
            'lessonId' => $activity['id'],
            'title' => 'replay '.$title,
            'replayId' => crc32($title),
            'globalId' => 'global-'.$title,
            'type' => 'live',
        ];
    }

    private function getLiveReplayService()
    {
        return $this->createService('Course:LiveReplayService');
    }
}
