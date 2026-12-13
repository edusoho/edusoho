<?php

namespace Tests\Unit\Activity\Service;

use AppBundle\Common\ReflectionUtils;
use Biz\Activity\Service\LiveActivityService;
use Biz\BaseTestCase;

class LiveActivityServiceTest extends BaseTestCase
{
    public function testCreate()
    {
        $live = [
            'title' => 'test live activity',
            'remark' => 'remark ...',
            'mediaType' => 'live',
            'fromCourseId' => 1,
            'fromCourseSetId' => 1,
            'fromUserId' => 1,
            'startTime' => time() + 1000,
            'endTime' => time() + 3000,
            'length' => 2000,
            '_base_url' => 'url...',
            'roomType' => 'small',
        ];
        $this->mockBiz('User:UserService', [
            [
                'functionName' => 'getUser',
                'withParams' => [1],
                'returnValue' => ['nickname' => 'speaker'],
            ],
        ]);
        $savedActivity = $this->getLiveActivityService()->createLiveActivity($live);
        $this->assertNotNull($savedActivity['id']);
        $this->assertNotNull($savedActivity['liveId']);
        $this->assertNotNull($savedActivity['liveProvider']);
        $this->assertEquals('small', $savedActivity['roomType']);
    }

    public function testUpdate()
    {
        $live = [
            'title' => 'test live activity 2',
            'remark' => 'remark ...',
            'mediaType' => 'live',
            'fromCourseId' => 1,
            'fromCourseSetId' => 1,
            'fromUserId' => '1',
            'startTime' => time() + 1000,
            'endTime' => time() + 4000,
            'length' => 3,
            'roomType' => 'small',
        ];
        $savedActivity = $this->getLiveActivityService()->createLiveActivity($live);
        $savedActivity = array_merge($savedActivity, $live);
        $savedActivity['startTime'] = time() + 2000;
        $savedActivity['endTime'] = time() + 5000;
        $updatedData = ['length' => 100, 'endTime' => time() + 100000];
        list($updatedActivity, $updatedData) = $this->getLiveActivityService()->updateLiveActivity($savedActivity['id'], $updatedData, $savedActivity);
        $this->assertEquals($savedActivity['liveId'], $updatedActivity['liveId']);
        $this->assertEquals(array_merge($savedActivity, $updatedData), $updatedData);
    }

    public function testUpdateLiveAfterReplayGenerated()
    {
        $live = [
            'title' => 'old live title',
            'remark' => 'old remark',
            'mediaType' => 'live',
            'fromCourseId' => 1,
            'fromCourseSetId' => 1,
            'fromUserId' => '1',
            'startTime' => time() + 1000,
            'endTime' => time() + 4000,
            'length' => 50,
            'roomType' => 'small',
            'fileIds' => [],
        ];
        $service = $this->createService('Activity:LiveActivityService');
        $client = new MockEdusohoLiveClient();
        ReflectionUtils::setProperty($service, 'client', $client);
        $savedLiveActivity = $service->createLiveActivity($live);
        $activity = array_merge($savedLiveActivity, $live, [
            'startTime' => time() - 4000,
            'endTime' => time() - 1000,
        ]);

        $service->updateLiveActivity($savedLiveActivity['id'], [
            'title' => 'new live title',
            'replayStatus' => 'generated',
        ], $activity);

        $this->assertEquals([
            'liveId' => $savedLiveActivity['liveId'],
            'summary' => 'old remark',
            'title' => 'new live title',
        ], $client->updatedLives[0]);
    }

    public function testDelete()
    {
        $live = [
            'title' => 'test live activity 2',
            'remark' => 'remark ...',
            'mediaType' => 'live',
            'fromCourseId' => 1,
            'fromCourseSetId' => 1,
            'fromUserId' => '1',
            'startTime' => time() + 1000,
            'endTime' => time() + 4000,
            'length' => 3000,
            '_base_url' => 'url...',
            'roomType' => 'large',
        ];
        $savedActivity = $this->getLiveActivityService()->createLiveActivity($live);
        $this->getLiveActivityService()->deleteLiveActivity($savedActivity['id']);
        $result = $this->getLiveActivityService()->getLiveActivity($savedActivity['id']);
        $this->assertNull($result);
    }

    public function testGetLiveActivity()
    {
        $this->mockBiz(
            'Activity:LiveActivityDao',
            [
                [
                    'functionName' => 'get',
                    'returnValue' => ['id' => 111, 'liveId' => 111],
                    'withParams' => [1],
                ],
            ]
        );
        $result = $this->getLiveActivityService()->getLiveActivity(1);

        $this->assertEquals(['id' => 111, 'liveId' => 111], $result);
    }

    public function testFindLiveActivitiesByIds()
    {
        $this->mockBiz(
            'Activity:LiveActivityDao',
            [
                [
                    'functionName' => 'findByIds',
                    'returnValue' => [['id' => 111, 'liveId' => 111]],
                    'withParams' => [[1, 2]],
                ],
            ]
        );

        $results = $this->getLiveActivityService()->findLiveActivitiesByIds([1, 2]);

        $this->assertEquals([['id' => 111, 'liveId' => 111]], $results);
    }

    public function testCreateLiveroom()
    {
        $this->mockBiz(
            'User:UserService',
            [
                [
                    'functionName' => 'getUser',
                    'returnValue' => ['id' => 111, 'nickname' => 'test'],
                    'withParams' => [111],
                ],
            ]
        );
        $liveRoom = $this->getLiveActivityService()->createLiveroom([
            'fromUserId' => 111,
            'remark' => 'test',
            'startTime' => 4541222,
            'length' => 2,
            'title' => 'test',
            'fromCourseId' => 12,
            'roomType' => 'large',
        ]);
    }

    public function testCanUpdateRoomType()
    {
        $liveTime = time() + 3600 * 2 + 10;
        $result = $this->getLiveActivityService()->canUpdateRoomType($liveTime);
        $this->assertEquals(1, $result);

        $liveTime = time() + 3600 * 2 - 10;
        $result = $this->getLiveActivityService()->canUpdateRoomType($liveTime);
        $this->assertEquals(0, $result);

        $liveTime = time() - 5 * 60;
        $result = $this->getLiveActivityService()->canUpdateRoomType($liveTime);
        $this->assertEquals(0, $result);
    }

    public function testIsRoomType()
    {
        $result = ReflectionUtils::invokeMethod($this->getLiveActivityService(), 'isRoomType', ['small']);
        $this->assertTrue($result);

        $result = ReflectionUtils::invokeMethod($this->getLiveActivityService(), 'isRoomType', ['large']);
        $this->assertTrue($result);

        $result = ReflectionUtils::invokeMethod($this->getLiveActivityService(), 'isRoomType', ['middle']);
        $this->assertFalse($result);
    }

    public function testSearch()
    {
        $this->mockBiz('Activity:LiveActivityDao', [
            [
                'functionName' => 'search',
                'returnValue' => [['id' => 1], ['id' => 2]],
            ],
        ]);

        $results = $this->getLiveActivityService()->search(['ids' => [1, 2, 3]], null, 0, 5);

        $this->assertEquals(2, count($results));
    }

    public function testGetBySyncIdGTAndLiveId()
    {
        $this->mockBiz('Activity:LiveActivityDao', [
            [
                'functionName' => 'getBySyncIdGTAndLiveId',
                'returnValue' => ['id' => 1, 'syncId' => 2],
            ],
        ]);
        $result = $this->getLiveActivityService()->getBySyncIdGTAndLiveId(1);

        $this->assertEquals(2, $result['syncId']);
    }

    /**
     * @return LiveActivityService
     */
    protected function getLiveActivityService()
    {
        $service = $this->createService('Activity:LiveActivityService');
        //mock client
        ReflectionUtils::setProperty($service, 'client', new MockEdusohoLiveClient());

        return $service;
    }
}

/*
Mock of Topxia\Service\Util\EdusohoLiveClient
 */
class MockEdusohoLiveClient
{
    public $updatedLives = [];

    public function __contruct()
    {
    }

    public function getLiveAccount()
    {
        return [
            'provider' => rand(1, 10),
        ];
    }

    public function createLive($live)
    {
        return [
            'id' => rand(1, 1000),
            'provider' => rand(1, 10),
        ];
    }

    public function updateLive($live)
    {
        $this->updatedLives[] = $live;

        return $live;
    }

    public function deleteLive($id)
    {
        return [
            'id' => $id,
        ];
    }
}
