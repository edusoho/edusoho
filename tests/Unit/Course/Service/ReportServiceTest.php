<?php

namespace Tests\Unit\Course\Service;

use Biz\BaseTestCase;
use Biz\Course\Service\ReportService;

class ReportServiceTest extends BaseTestCase
{
    public function testSummary()
    {
        $mockStartTime = strtotime('2017-07-01');
        $course = $this->mockCourse(['id' => 1, 'compulsoryTaskNum' => '3']);
        $this->mockCourseMember(['courseId' => 1, 'learnedCompulsoryTaskNum' => 3, 'lastLearnTime' => $mockStartTime + 24 * 60 * 60]);
        $this->mockTaskTryView(['courseId' => 1]);
        $this->mockCourseNote();
        $this->mockThread();
        $this->mockThread(['type' => 'discussion']);
        $this->getReportService()->mockStartTime($mockStartTime);
        $result = $this->getReportService()->summary(1);
        $expect = [
            'studentNum' => 1,
            'studentNumToday' => 1,
            'finishedNum' => 1,
            'finishedNumToday' => 1,
            'tryViewNum' => 1,
            'tryViewNumToday' => 1,
            'noteNum' => 1,
            'noteNumToday' => 1,
            'askNum' => 1,
            'askNumToday' => 1,
            'discussionNum' => 1,
            'discussionNumToday' => 1,
        ];
        $this->assertArrayEquals($expect, $result);
    }

    public function testGetCompletionRateTrend()
    {
        $this->mockBiz('Course:CourseService', [
            ['functionName' => 'getCourse', 'returnValue' => ['id' => 1, 'studentNum' => 10]],
        ]);

        $result = $this->getReportService()->getCompletionRateTrend(1, '2017-07-01', '2017-07-10');

        $this->assertCount(10, $result);
    }

    public function testGetStudentTrend()
    {
        $result = $this->getReportService()->getStudentTrend(1, ['startDate' => '2017-07-01', 'endDate' => '2017-07-10']);
        $this->assertCount(10, $result);
    }

    public function testGetStudentDetail()
    {
        $this->mockBiz(
            'User:UserService', [
                [
                    'functionName' => 'searchUsers',
                    'withParams' => [
                        ['userIds' => [1, 2]],
                        [],
                        0,
                        2,
                    ],
                    'returnValue' => [
                        ['id' => 1, 'nickname' => 'user1'],
                        ['id' => 2, 'nickname' => 'user2'],
                    ],
                ],
                [
                    'functionName' => 'findUserProfilesByIds',
                    'withParams' => [[1, 2]],
                    'returnValue' => [
                        [
                            'id' => 1,
                            'idcard' => '123',
                        ],
                        [
                            'id' => 2,
                            'idcard' => '222',
                        ],
                ], ],
            ]
        );

        $this->mockBiz(
            'Task:TaskService', [
                [
                    'functionName' => 'searchTasks',
                    'withParams' => [
                        [
                            'courseId' => 1,
                            'isOptional' => 0,
                            'status' => 'published',
                        ],
                        ['seq' => 'ASC'],
                        0,
                        20,
                    ],
                    'returnValue' => [
                        ['id' => 1, 'courseId' => '1'],
                        ['id' => 2, 'courseId' => '1'],
                    ],
                ],
            ]
        );

        $this->mockBiz(
            'Task:TaskResultService', [
                [
                    'functionName' => 'searchTaskResults',
                    'withParams' => [
                        [
                            'courseId' => 1,
                            'userIds' => [1, 2],
                            'courseTaskIds' => [1, 2],
                        ],
                        [],
                        0,
                        PHP_INT_MAX,
                    ],
                    'returnValue' => [
                        ['userId' => 1, 'courseTaskId' => '1'],
                        ['userId' => 1, 'courseTaskId' => '2'],
                        ['userId' => 2, 'courseTaskId' => '1'],
                        ['userId' => 2, 'courseTaskId' => '2'],
                    ],
                ],
            ]
        );
        $result = $this->getReportService()->getStudentDetail(1, [1, 2]);
        $this->assertEquals(4, count($result));
    }

    public function testGetStudentVideoWatchDetail()
    {
        $startTime = strtotime('2026-06-04 10:00:00');
        $userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_2) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/65.0.3325.181 Safari/537.36';
        $task = [
            'id' => 11,
            'courseId' => 1,
            'courseSetId' => 2,
            'activityId' => 21,
            'type' => 'video',
            'title' => '视频任务',
            'length' => 120,
        ];
        $taskResult = [
            'id' => 31,
            'courseId' => 1,
            'courseTaskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'status' => 'finish',
            'time' => 180,
            'watchTime' => 120,
            'lastLearnTime' => 35,
            'createdTime' => $startTime,
            'finishedTime' => $startTime + 180,
        ];
        $watchRecord = [
            'id' => 41,
            'courseId' => 1,
            'courseSetId' => 2,
            'taskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'client' => 5,
            'startTime' => $startTime,
            'endTime' => $startTime + 60,
            'duration' => 60,
            'flowSign' => 'flow-video',
            'data' => ['userAgent' => $userAgent],
        ];
        $learnRecords = [
            [
                'id' => 51,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 1,
                'startTime' => $startTime,
                'endTime' => $startTime + 1,
                'duration' => 1,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => ['userAgent' => $userAgent],
            ],
            [
                'id' => 52,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 3,
                'startTime' => $startTime + 120,
                'endTime' => $startTime + 180,
                'duration' => 60,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => 60],
                ],
            ],
        ];

        $this->mockBiz('Task:TaskService', [
            [
                'functionName' => 'getTask',
                'withParams' => [11],
                'returnValue' => $task,
            ],
        ]);
        $this->mockBiz('User:UserService', [
            [
                'functionName' => 'getUser',
                'withParams' => [7],
                'returnValue' => ['id' => 7, 'nickname' => 'student'],
            ],
        ]);
        $this->mockBiz('Task:TaskResultService', [
            [
                'functionName' => 'searchTaskResults',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userIds' => [7],
                        'courseTaskIds' => [11],
                    ],
                    [],
                    0,
                    1,
                ],
                'returnValue' => [$taskResult],
            ],
        ]);
        $this->mockBiz('Visualization:ActivityVideoWatchRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userId' => 7,
                        'taskId' => 11,
                        'activityId' => 21,
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => [$watchRecord],
            ],
        ]);
        $this->mockBiz('Visualization:ActivityLearnRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userId' => 7,
                        'taskId' => 11,
                        'activityId' => 21,
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => $learnRecords,
            ],
        ]);

        $result = $this->getReportService()->getStudentVideoWatchDetail(1, 7, 11);

        $this->assertEquals($task, $result['task']);
        $this->assertEquals($taskResult, $result['taskResult']);
        $this->assertEquals(60, $result['watchSummary']['duration']);
        $this->assertEquals(61, $result['learnSummary']['duration']);
        $this->assertEquals('PC', $result['watchRecords'][0]['clientName']);
        $this->assertEquals('Chrome 65.0.3325.181', $result['watchRecords'][0]['playerName']);
        $this->assertEquals('finish', $result['learnRecords'][1]['eventName']);
        $this->assertEquals('Chrome 65.0.3325.181', $result['learnRecords'][0]['playerName']);
        $this->assertEquals('Chrome 65.0.3325.181', $result['watchSessions'][0]['playerName']);
        $this->assertEquals(60, $result['trackMeta']['deduplicatedWatchTime']);
        $this->assertEquals(60, $result['watchSessions'][0]['watchedDuration']);
        $this->assertEquals('flow-video', $result['sessionSummary'][0]['flowSign']);
        $this->assertEquals(60, $result['sessionSummary'][0]['watchDuration']);
        $this->assertEquals(61, $result['sessionSummary'][0]['learnDuration']);
        $this->assertEquals('Chrome', $result['watchRecords'][0]['userAgentInfo']['client']['name']);
    }

    public function testStudentVideoWatchDetailPlayerNameFallsBackWithoutVersionOrName()
    {
        $startTime = strtotime('2026-06-04 10:00:00');
        $task = [
            'id' => 11,
            'courseId' => 1,
            'courseSetId' => 2,
            'activityId' => 21,
            'type' => 'video',
            'title' => '视频任务',
        ];
        $taskResult = [
            'id' => 31,
            'courseId' => 1,
            'courseTaskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'status' => 'start',
            'time' => 30,
            'watchTime' => 30,
            'createdTime' => $startTime,
            'finishedTime' => 0,
        ];
        $watchRecord = [
            'id' => 41,
            'courseId' => 1,
            'courseSetId' => 2,
            'taskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'client' => 5,
            'startTime' => $startTime,
            'endTime' => $startTime + 30,
            'duration' => 30,
            'flowSign' => 'flow-video',
            'data' => [
                'userAgent' => 'Mozilla/5.0 Chrome Safari/537.36',
            ],
        ];
        $learnRecords = [
            [
                'id' => 51,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 1,
                'startTime' => $startTime,
                'endTime' => $startTime,
                'duration' => 0,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [],
            ],
        ];

        $this->mockBiz('Task:TaskService', [
            [
                'functionName' => 'getTask',
                'withParams' => [11],
                'returnValue' => $task,
            ],
        ]);
        $this->mockBiz('User:UserService', [
            [
                'functionName' => 'getUser',
                'withParams' => [7],
                'returnValue' => ['id' => 7, 'nickname' => 'student'],
            ],
        ]);
        $this->mockBiz('Task:TaskResultService', [
            [
                'functionName' => 'searchTaskResults',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userIds' => [7],
                        'courseTaskIds' => [11],
                    ],
                    [],
                    0,
                    1,
                ],
                'returnValue' => [$taskResult],
            ],
        ]);
        $this->mockBiz('Visualization:ActivityVideoWatchRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userId' => 7,
                        'taskId' => 11,
                        'activityId' => 21,
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => [$watchRecord],
            ],
        ]);
        $this->mockBiz('Visualization:ActivityLearnRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userId' => 7,
                        'taskId' => 11,
                        'activityId' => 21,
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => $learnRecords,
            ],
        ]);

        $result = $this->getReportService()->getStudentVideoWatchDetail(1, 7, 11);

        $this->assertEquals('Chrome', $result['watchRecords'][0]['playerName']);
        $this->assertEquals('未采集', $result['learnRecords'][0]['playerName']);
        $this->assertEmpty($result['watchSessions']);
    }

    public function testStudentVideoWatchDetailUsesDeduplicatedLastLearnTimeInSameFlow()
    {
        $startTime = strtotime('2026-06-04 10:00:00');
        $userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_2) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/65.0.3325.181 Safari/537.36';
        $task = [
            'id' => 11,
            'courseId' => 1,
            'courseSetId' => 2,
            'activityId' => 21,
            'type' => 'video',
            'title' => '视频任务',
            'length' => 131,
        ];
        $taskResult = [
            'id' => 31,
            'courseId' => 1,
            'courseTaskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'status' => 'finish',
            'time' => 120,
            'watchTime' => 120,
            'lastLearnTime' => 131,
            'createdTime' => $startTime,
            'finishedTime' => $startTime + 120,
        ];
        $learnRecords = [
            [
                'id' => 51,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 1,
                'startTime' => $startTime,
                'endTime' => $startTime,
                'duration' => 0,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => ['userAgent' => $userAgent],
            ],
            [
                'id' => 52,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime,
                'endTime' => $startTime + 70,
                'duration' => 70,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => 131],
                ],
            ],
            [
                'id' => 53,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime + 70,
                'endTime' => $startTime + 140,
                'duration' => 70,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => 131],
                ],
            ],
        ];

        $this->mockBiz('Task:TaskService', [
            [
                'functionName' => 'getTask',
                'withParams' => [11],
                'returnValue' => $task,
            ],
        ]);
        $this->mockBiz('User:UserService', [
            [
                'functionName' => 'getUser',
                'withParams' => [7],
                'returnValue' => ['id' => 7, 'nickname' => 'student'],
            ],
        ]);
        $this->mockBiz('Task:TaskResultService', [
            [
                'functionName' => 'searchTaskResults',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userIds' => [7],
                        'courseTaskIds' => [11],
                    ],
                    [],
                    0,
                    1,
                ],
                'returnValue' => [$taskResult],
            ],
        ]);
        $this->mockBiz('Visualization:ActivityVideoWatchRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userId' => 7,
                        'taskId' => 11,
                        'activityId' => 21,
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => [],
            ],
        ]);
        $this->mockBiz('Visualization:ActivityLearnRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userId' => 7,
                        'taskId' => 11,
                        'activityId' => 21,
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => $learnRecords,
            ],
        ]);

        $result = $this->getReportService()->getStudentVideoWatchDetail(1, 7, 11);

        $this->assertCount(1, $result['watchedSegments']);
        $this->assertEquals(0, $result['watchedSegments'][0]['start']);
        $this->assertEquals(131, $result['watchedSegments'][0]['end']);
        $this->assertEquals(131, $result['trackMeta']['deduplicatedWatchTime']);
        $this->assertCount(1, $result['watchSessions'][0]['segments']);
        $this->assertEquals(0, $result['watchSessions'][0]['segments'][0]['start']);
        $this->assertEquals(131, $result['watchSessions'][0]['segments'][0]['end']);
        $this->assertEquals($startTime, $result['watchSessions'][0]['segments'][0]['realStartTime']);
        $this->assertEquals($startTime + 70, $result['watchSessions'][0]['segments'][0]['realEndTime']);
        $this->assertEquals([0, 131], $result['watchSessions'][0]['points']);
        $this->assertEquals(131, $result['watchSessions'][0]['watchedDuration']);
        $this->assertEquals(131, $result['trackMeta']['currentPlayTime']);
    }

    public function testStudentVideoWatchDetailUsesStartEventLastLearnTimeAsTrackStart()
    {
        $startTime = strtotime('2026-06-08 15:11:35');
        $userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_2) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/65.0.3325.181 Safari/537.36';
        $task = [
            'id' => 11,
            'courseId' => 1,
            'courseSetId' => 2,
            'activityId' => 21,
            'type' => 'video',
            'title' => '视频任务',
            'length' => 132,
        ];
        $taskResult = [
            'id' => 31,
            'courseId' => 1,
            'courseTaskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'status' => 'finish',
            'time' => 58,
            'watchTime' => 58,
            'lastLearnTime' => 132,
            'createdTime' => $startTime,
            'finishedTime' => $startTime + 58,
        ];
        $learnRecords = [
            [
                'id' => 51,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 1,
                'startTime' => $startTime,
                'endTime' => $startTime,
                'duration' => 0,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => 0],
                ],
            ],
            [
                'id' => 52,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime,
                'endTime' => $startTime + 58,
                'duration' => 58,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => 132],
                ],
            ],
        ];

        $this->mockBiz('Task:TaskService', [
            [
                'functionName' => 'getTask',
                'withParams' => [11],
                'returnValue' => $task,
            ],
        ]);
        $this->mockBiz('User:UserService', [
            [
                'functionName' => 'getUser',
                'withParams' => [7],
                'returnValue' => ['id' => 7, 'nickname' => 'student'],
            ],
        ]);
        $this->mockBiz('Task:TaskResultService', [
            [
                'functionName' => 'searchTaskResults',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userIds' => [7],
                        'courseTaskIds' => [11],
                    ],
                    [],
                    0,
                    1,
                ],
                'returnValue' => [$taskResult],
            ],
        ]);
        $this->mockBiz('Visualization:ActivityVideoWatchRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userId' => 7,
                        'taskId' => 11,
                        'activityId' => 21,
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => [],
            ],
        ]);
        $this->mockBiz('Visualization:ActivityLearnRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => 1,
                        'userId' => 7,
                        'taskId' => 11,
                        'activityId' => 21,
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => $learnRecords,
            ],
        ]);

        $result = $this->getReportService()->getStudentVideoWatchDetail(1, 7, 11);

        $this->assertCount(1, $result['watchedSegments']);
        $this->assertEquals(0, $result['watchedSegments'][0]['start']);
        $this->assertEquals(132, $result['watchedSegments'][0]['end']);
        $this->assertEquals(132, $result['trackMeta']['deduplicatedWatchTime']);
        $this->assertEquals(132, $result['trackMeta']['currentPlayTime']);
        $this->assertCount(1, $result['watchSessions'][0]['segments']);
        $this->assertEquals(0, $result['watchSessions'][0]['segments'][0]['start']);
        $this->assertEquals(132, $result['watchSessions'][0]['segments'][0]['end']);
        $this->assertEquals($startTime, $result['watchSessions'][0]['segments'][0]['realStartTime']);
        $this->assertEquals($startTime + 58, $result['watchSessions'][0]['segments'][0]['realEndTime']);
        $this->assertEquals([0, 132], $result['watchSessions'][0]['points']);
        $this->assertEquals(132, $result['watchSessions'][0]['watchedDuration']);
    }

    public function testStudentVideoWatchDetailDoesNotInferDurationWhenLastLearnTimeLagsBehind()
    {
        $startTime = strtotime('2026-06-08 10:13:15');
        $userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_2) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/65.0.3325.181 Safari/537.36';
        $task = [
            'id' => 11,
            'courseId' => 1,
            'courseSetId' => 2,
            'activityId' => 21,
            'type' => 'video',
            'title' => '视频任务',
            'length' => 132,
        ];
        $taskResult = [
            'id' => 31,
            'courseId' => 1,
            'courseTaskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'status' => 'start',
            'time' => 48,
            'watchTime' => 48,
            'lastLearnTime' => 1,
            'createdTime' => $startTime,
            'finishedTime' => 0,
        ];
        $learnRecords = [
            [
                'id' => 51,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 1,
                'startTime' => $startTime,
                'endTime' => $startTime,
                'duration' => 0,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                ],
            ],
            [
                'id' => 52,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime,
                'endTime' => $startTime + 48,
                'duration' => 48,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => 1],
                ],
            ],
        ];

        $this->mockStudentVideoWatchDetailDependencies($task, $taskResult, $learnRecords);

        $result = $this->getReportService()->getStudentVideoWatchDetail(1, 7, 11);

        $this->assertCount(1, $result['watchedSegments']);
        $this->assertEquals(0, $result['watchedSegments'][0]['start']);
        $this->assertEquals(1, $result['watchedSegments'][0]['end']);
        $this->assertEquals(1, $result['trackMeta']['deduplicatedWatchTime']);
        $this->assertCount(1, $result['watchSessions'][0]['segments']);
        $this->assertEquals(0, $result['watchSessions'][0]['segments'][0]['start']);
        $this->assertEquals(1, $result['watchSessions'][0]['segments'][0]['end']);
        $this->assertEquals([0, 1], $result['watchSessions'][0]['points']);
        $this->assertEquals(1, $result['watchSessions'][0]['watchedDuration']);
    }

    public function testStudentVideoWatchDetailIgnoresRecordsWithoutLastLearnTime()
    {
        $startTime = strtotime('2026-06-08 10:13:15');
        $userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_2) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/65.0.3325.181 Safari/537.36';
        $task = [
            'id' => 11,
            'courseId' => 1,
            'courseSetId' => 2,
            'activityId' => 21,
            'type' => 'video',
            'title' => '视频任务',
            'length' => 132,
        ];
        $taskResult = [
            'id' => 31,
            'courseId' => 1,
            'courseTaskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'status' => 'start',
            'time' => 30,
            'watchTime' => 30,
            'lastLearnTime' => 10,
            'createdTime' => $startTime,
            'finishedTime' => 0,
        ];
        $learnRecords = [
            [
                'id' => 51,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 1,
                'startTime' => $startTime,
                'endTime' => $startTime,
                'duration' => 0,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                ],
            ],
            [
                'id' => 52,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime,
                'endTime' => $startTime + 30,
                'duration' => 30,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                ],
            ],
        ];

        $this->mockStudentVideoWatchDetailDependencies($task, $taskResult, $learnRecords);

        $result = $this->getReportService()->getStudentVideoWatchDetail(1, 7, 11);

        $this->assertEmpty($result['trackRecords']);
        $this->assertEmpty($result['watchedSegments']);
        $this->assertEmpty($result['watchSessions']);
        $this->assertEquals(0, $result['trackMeta']['deduplicatedWatchTime']);
    }

    public function testStudentVideoWatchDetailNormalizesLastLearnTimeValues()
    {
        $startTime = strtotime('2026-06-08 10:13:15');
        $userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_2) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/65.0.3325.181 Safari/537.36';
        $task = [
            'id' => 11,
            'courseId' => 1,
            'courseSetId' => 2,
            'activityId' => 21,
            'type' => 'video',
            'title' => '视频任务',
            'length' => 100,
        ];
        $taskResult = [
            'id' => 31,
            'courseId' => 1,
            'courseTaskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'status' => 'start',
            'time' => 100,
            'watchTime' => 100,
            'lastLearnTime' => 100,
            'createdTime' => $startTime,
            'finishedTime' => 0,
        ];
        $learnRecords = [
            [
                'id' => 51,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 1,
                'startTime' => $startTime,
                'endTime' => $startTime,
                'duration' => 0,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => '-5'],
                ],
            ],
            [
                'id' => 52,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime,
                'endTime' => $startTime + 39,
                'duration' => 39,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => '39'],
                ],
            ],
            [
                'id' => 53,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime + 39,
                'endTime' => $startTime + 95,
                'duration' => 56,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => '95.27'],
                ],
            ],
            [
                'id' => 54,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime + 95,
                'endTime' => $startTime + 120,
                'duration' => 25,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => $userAgent,
                    'data' => ['lastLearnTime' => '120'],
                ],
            ],
        ];

        $this->mockStudentVideoWatchDetailDependencies($task, $taskResult, $learnRecords);

        $result = $this->getReportService()->getStudentVideoWatchDetail(1, 7, 11);

        $this->assertEquals([0, 39, 95, 100], $result['watchSessions'][0]['points']);
        $this->assertCount(3, $result['watchSessions'][0]['segments']);
        $this->assertEquals(39, $result['watchSessions'][0]['segments'][0]['end']);
        $this->assertEquals($startTime, $result['watchSessions'][0]['segments'][0]['realStartTime']);
        $this->assertEquals($startTime + 39, $result['watchSessions'][0]['segments'][0]['realEndTime']);
        $this->assertEquals(95, $result['watchSessions'][0]['segments'][1]['end']);
        $this->assertEquals($startTime + 39, $result['watchSessions'][0]['segments'][1]['realStartTime']);
        $this->assertEquals($startTime + 95, $result['watchSessions'][0]['segments'][1]['realEndTime']);
        $this->assertEquals(100, $result['watchSessions'][0]['segments'][2]['end']);
        $this->assertEquals($startTime + 95, $result['watchSessions'][0]['segments'][2]['realStartTime']);
        $this->assertEquals($startTime + 120, $result['watchSessions'][0]['segments'][2]['realEndTime']);
        $this->assertEquals(100, $result['watchSessions'][0]['watchedDuration']);
        $this->assertEquals(100, $result['trackMeta']['deduplicatedWatchTime']);
        $this->assertEquals(100, $result['trackMeta']['currentPlayTime']);
    }

    public function testStudentVideoWatchDetailUsesNeighborPointTimesForSegmentRealTime()
    {
        $startTime = strtotime('2026-06-10 11:20:17');
        $task = [
            'id' => 11,
            'courseId' => 1,
            'courseSetId' => 2,
            'activityId' => 21,
            'type' => 'video',
            'title' => '视频任务',
            'length' => 180,
        ];
        $taskResult = [
            'id' => 31,
            'courseId' => 1,
            'courseTaskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'status' => 'start',
            'time' => 126,
            'watchTime' => 126,
            'lastLearnTime' => 126,
            'createdTime' => $startTime,
            'finishedTime' => 0,
        ];
        $learnRecords = [
            [
                'id' => 51,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime,
                'endTime' => $startTime + 67,
                'duration' => 67,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => '',
                    'data' => ['lastLearnTime' => 67],
                ],
            ],
            [
                'id' => 52,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => $startTime + 67,
                'endTime' => $startTime + 126,
                'duration' => 59,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => '',
                    'data' => ['lastLearnTime' => 126],
                ],
            ],
        ];

        $this->mockStudentVideoWatchDetailDependencies($task, $taskResult, $learnRecords);

        $result = $this->getReportService()->getStudentVideoWatchDetail(1, 7, 11);

        $this->assertEquals([0, 67, 126], $result['watchSessions'][0]['points']);
        $this->assertEquals(67, $result['watchSessions'][0]['segments'][1]['start']);
        $this->assertEquals(126, $result['watchSessions'][0]['segments'][1]['end']);
        $this->assertEquals($startTime + 67, $result['watchSessions'][0]['segments'][1]['realStartTime']);
        $this->assertEquals($startTime + 126, $result['watchSessions'][0]['segments'][1]['realEndTime']);
        $this->assertEquals(126, $result['trackMeta']['currentPlayTime']);
    }

    public function testStudentVideoWatchDetailReturnsZeroRealTimeWhenSegmentRecordsHaveNoValidTime()
    {
        $task = [
            'id' => 11,
            'courseId' => 1,
            'courseSetId' => 2,
            'activityId' => 21,
            'type' => 'video',
            'title' => '视频任务',
            'length' => 100,
        ];
        $taskResult = [
            'id' => 31,
            'courseId' => 1,
            'courseTaskId' => 11,
            'activityId' => 21,
            'userId' => 7,
            'status' => 'start',
            'time' => 10,
            'watchTime' => 10,
            'lastLearnTime' => 10,
            'createdTime' => 0,
            'finishedTime' => 0,
        ];
        $learnRecords = [
            [
                'id' => 51,
                'courseId' => 1,
                'courseSetId' => 2,
                'taskId' => 11,
                'activityId' => 21,
                'userId' => 7,
                'client' => 5,
                'event' => 2,
                'startTime' => 0,
                'endTime' => 0,
                'duration' => 10,
                'flowSign' => 'flow-video',
                'mediaType' => 'video',
                'data' => [
                    'userAgent' => '',
                    'data' => ['lastLearnTime' => 10],
                ],
            ],
        ];

        $this->mockStudentVideoWatchDetailDependencies($task, $taskResult, $learnRecords);

        $result = $this->getReportService()->getStudentVideoWatchDetail(1, 7, 11);

        $this->assertEquals(0, $result['watchSessions'][0]['segments'][0]['realStartTime']);
        $this->assertEquals(0, $result['watchSessions'][0]['segments'][0]['realEndTime']);
    }

    public function testBuildStudentDetailOrderBy()
    {
        $conditions1 = ['orderBy' => 'createdTimeDesc'];
        $conditions2 = ['orderBy' => 'createdTimeAsc'];
        $conditions3 = ['orderBy' => 'learnedCompulsoryTaskNumDesc'];
        $conditions4 = ['orderBy' => 'learnedCompulsoryTaskNumAsc'];
        $result1 = $this->getReportService()->buildStudentDetailOrderBy($conditions1);
        $result2 = $this->getReportService()->buildStudentDetailOrderBy($conditions2);
        $result3 = $this->getReportService()->buildStudentDetailOrderBy($conditions3);
        $result4 = $this->getReportService()->buildStudentDetailOrderBy($conditions4);
        $this->assertArrayEquals(['createdTime' => 'DESC'], $result1);
        $this->assertArrayEquals(['createdTime' => 'ASC'], $result2);
        $this->assertArrayEquals(['learnedCompulsoryTaskNum' => 'DESC'], $result3);
        $this->assertArrayEquals(['learnedCompulsoryTaskNum' => 'ASC'], $result4);
    }

    public function testBuildStudentDetailConditions()
    {
        $course = $this->mockCourse(['id' => 1, 'compulsoryTaskNum' => '3']);
        $this->mockBiz(
            'User:UserService', [
                [
                    'functionName' => 'getUserByVerifiedMobile',
                    'withParams' => [
                        '18435180001',
                    ],
                    'returnValue' => ['id' => 1, 'nickname' => 'user name'],
                ],
            ]
        );
        $conditions = [
            'range' => 'unLearnedSevenDays',
            'nameOrMobile' => '18435180001',
        ];
        $result = $this->getReportService()->buildStudentDetailConditions($conditions, 1);
        $expect = ['courseId' => 1, 'role' => 'student', 'learnedCompulsoryTaskNumLT' => 3, 'userIds' => [1]];
        $this->assertArrayEquals($expect, ['courseId' => $result['courseId'], 'role' => $result['role'], 'learnedCompulsoryTaskNumLT' => $result['learnedCompulsoryTaskNumLT'], 'userIds' => $result['userIds']]);
    }

    public function testSearchUserIdsByCourseIdAndFilterAndSortAndKeyword()
    {
        $this->mockCourseMember(['userId' => 1, 'courseId' => 1, 'isLearned' => '1', 'learnedCompulsoryTaskNum' => 1]);
        $this->mockCourseMember(['userId' => 2, 'courseId' => 1, 'isLearned' => '0', 'learnedCompulsoryTaskNum' => 2]);
        $this->mockCourseMember(['userId' => 3, 'courseId' => 1, 'isLearned' => '0', 'learnedCompulsoryTaskNum' => 3]);

        $result1 = $this->getReportService()->searchUserIdsByCourseIdAndFilterAndSortAndKeyword(1, 'all', 'createdTimeDesc', 0, PHP_INT_MAX);
        $result2 = $this->getReportService()->searchUserIdsByCourseIdAndFilterAndSortAndKeyword(1, 'unFinished', 'createdTimeAsc', 0, PHP_INT_MAX);
        $result3 = $this->getReportService()->searchUserIdsByCourseIdAndFilterAndSortAndKeyword(1, 'unFinished', 'CompletionRateDAsc', 0, PHP_INT_MAX);
        $result4 = $this->getReportService()->searchUserIdsByCourseIdAndFilterAndSortAndKeyword(1, 'unFinished', 'CompletionRateDesc', 0, PHP_INT_MAX);

        $this->assertArrayValueEquals([1, 2, 3], $result1);
        $this->assertArrayValueEquals([2, 3], $result2);
        $this->assertArrayValueEquals([2, 3], $result3);
        $this->assertArrayValueEquals([3, 2], $result4);
    }

    public function testGetCourseTaskLearnData()
    {
        $this->mockCourse(['id' => 1, 'studentNum' => 3]);
        $this->mockTaskResult(['courseTaskId' => 1, 'userId' => 1, 'status' => 'finish']);
        $this->mockTaskResult(['courseTaskId' => 1, 'userId' => 2, 'status' => 'finish']);
        $this->mockTaskResult(['courseTaskId' => 1, 'userId' => 3, 'status' => 'start']);
        $tasks = [
            ['id' => 1, 'status' => 'published'],
        ];
        $result = $this->getReportService()->getCourseTaskLearnData($tasks, 1);
        $expect = [[
            'id' => 1,
            'status' => 'published',
            'finishedNum' => 2,
            'learnNum' => 1,
            'notStartedNum' => 0,
            'rate' => (float) 66.667,
        ]];
        $this->assertArrayEquals($expect, $result);
    }

    /**
     * @return ReportService
     */
    private function getReportService()
    {
        return $this->createService('Course:ReportService');
    }

    private function mockStudentVideoWatchDetailDependencies($task, $taskResult, $learnRecords, $watchRecords = [])
    {
        $this->mockBiz('Task:TaskService', [
            [
                'functionName' => 'getTask',
                'withParams' => [$task['id']],
                'returnValue' => $task,
            ],
        ]);
        $this->mockBiz('User:UserService', [
            [
                'functionName' => 'getUser',
                'withParams' => [$taskResult['userId']],
                'returnValue' => ['id' => $taskResult['userId'], 'nickname' => 'student'],
            ],
        ]);
        $this->mockBiz('Task:TaskResultService', [
            [
                'functionName' => 'searchTaskResults',
                'withParams' => [
                    [
                        'courseId' => $task['courseId'],
                        'userIds' => [$taskResult['userId']],
                        'courseTaskIds' => [$task['id']],
                    ],
                    [],
                    0,
                    1,
                ],
                'returnValue' => [$taskResult],
            ],
        ]);
        $this->mockBiz('Visualization:ActivityVideoWatchRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => $task['courseId'],
                        'userId' => $taskResult['userId'],
                        'taskId' => $task['id'],
                        'activityId' => $task['activityId'],
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => $watchRecords,
            ],
        ]);
        $this->mockBiz('Visualization:ActivityLearnRecordDao', [
            [
                'functionName' => 'search',
                'withParams' => [
                    [
                        'courseId' => $task['courseId'],
                        'userId' => $taskResult['userId'],
                        'taskId' => $task['id'],
                        'activityId' => $task['activityId'],
                    ],
                    ['startTime' => 'ASC'],
                    0,
                    PHP_INT_MAX,
                ],
                'returnValue' => $learnRecords,
            ],
        ]);
    }

    protected function mockCourseMember($fileds = [])
    {
        $defaultFileds = [
            'courseId' => 1,
            'classroomId' => 0,
            'joinedType' => 'course',
            'userId' => 1,
            'role' => 'student',
            'learnedCompulsoryTaskNum' => 1,
            'courseSetId' => 1,
        ];
        $courseMember = array_merge($defaultFileds, $fileds);

        return $this->getCourseMemberDao()->create($courseMember);
    }

    protected function mockCourse($fileds = [])
    {
        $defaultFileds = [
            'courseSetId' => 1,
            'title' => 'course title',
            'summary' => '<p>summary</p>',
            'status' => 'published',
        ];
        $course = array_merge($defaultFileds, $fileds);

        return $this->getCourseDao()->create($course);
    }

    protected function mockTaskTryView($fileds = [])
    {
        $defaultFileds = [
            'userId' => 1,
            'courseSetId' => 1,
            'courseId' => 1,
            'taskId' => 1,
            'taskType' => 'text',
        ];
        $course = array_merge($defaultFileds, $fileds);

        return $this->getTryViewLogDao()->create($course);
    }

    protected function mockThread($fileds = [])
    {
        $defaultFileds = [
            'userId' => 1,
            'courseId' => 1,
            'taskId' => 1,
            'type' => 'question',
            'courseSetId' => 1,
            'title' => 'title',
        ];
        $thread = array_merge($defaultFileds, $fileds);

        return $this->getThreadDao()->create($thread);
    }

    protected function mockCourseNote($fileds = [])
    {
        $defaultFileds = [
            'userId' => 1,
            'courseId' => 1,
            'taskId' => 1,
            'content' => 'content',
            'courseSetId' => 1,
        ];
        $thread = array_merge($defaultFileds, $fileds);

        return $this->getCourseNoteDao()->create($thread);
    }

    protected function mockTaskResult($fileds = [])
    {
        $defaultFileds = [
            'userId' => 1,
            'courseId' => 1,
            'courseTaskId' => 1,
            'status' => 'finish',
        ];
        $taskResult = array_merge($defaultFileds, $fileds);

        return $this->getTaskResultDao()->create($taskResult);
    }

    private function getCourseDao()
    {
        return $this->createDao('Course:CourseDao');
    }

    private function getCourseMemberDao()
    {
        return $this->createDao('Course:CourseMemberDao');
    }

    private function getTryViewLogDao()
    {
        return $this->createDao('Task:TryViewLogDao');
    }

    private function getThreadDao()
    {
        return $this->createDao('Course:ThreadDao');
    }

    private function getCourseNoteDao()
    {
        return $this->createDao('Course:CourseNoteDao');
    }

    private function getTaskResultDao()
    {
        return $this->createDao('Task:TaskResultDao');
    }
}
