<?php

namespace Tests\Unit\ApiBundle\Api\Resource\AdminDatum;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AdminDatum\AdminDatum;
use Biz\User\CurrentUser;
use Biz\User\UserException;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class AdminDatumTest extends TestCase
{
    public function testNormalUserCannotReadAdminData()
    {
        $this->expectException(UserException::class);

        $resource = $this->buildResource([], false);
        $resource->get(new ApiRequest('/api/admin_data/users', 'GET'), 'users');
    }

    public function testUsersSupportsFieldSelectionAndPaging()
    {
        $userService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['searchUsers', 'countUsers', 'findUserProfilesByIds'])
            ->getMock();
        $userService->expects($this->once())
            ->method('searchUsers')
            ->with(
                ['isStudent' => 1, 'startTime' => 1722470400],
                ['id' => 'ASC'],
                10,
                20
            )
            ->willReturn([[
                'id' => 7,
                'nickname' => 'student',
                'verifiedMobile' => '13800000000',
                'createdTime' => 1722470400,
            ]]);
        $userService->method('countUsers')->willReturn(31);
        $userService->method('findUserProfilesByIds')->with([7])->willReturn([
            7 => ['id' => 7, 'truename' => '测试学员'],
        ]);

        $resource = $this->buildResource(['User:UserService' => $userService]);
        $request = new ApiRequest('/api/admin_data/users', 'GET', [
            'offset' => 10,
            'limit' => 20,
            'createdTimeStart' => 1722470400,
            'fields' => 'id,nickname,truename,createdTime',
        ]);
        $result = $resource->get($request, 'users');

        $this->assertEquals(31, $result['paging']['total']);
        $this->assertEquals([
            'id' => 7,
            'nickname' => 'student',
            'truename' => '测试学员',
            'createdTime' => date('c', 1722470400),
        ], $result['data'][0]);
    }

    public function testUsersRejectInvalidFieldWithBadRequest()
    {
        $this->expectException(BadRequestHttpException::class);

        $resource = $this->buildResource([]);
        $resource->get(
            new ApiRequest('/api/admin_data/users', 'GET', ['fields' => 'id,password']),
            'users'
        );
    }

    public function testCourseMaterialsReturnsLocalAndCloudIdentifiersWithoutDownloadUrl()
    {
        $materialService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['searchMaterials', 'countMaterials'])
            ->getMock();
        $materialService->expects($this->once())
            ->method('searchMaterials')
            ->with(['courseId' => 33, 'type' => 'course'], ['id' => 'ASC'], 0, 10)
            ->willReturn([[
                'id' => 11,
                'fileId' => 22,
                'courseId' => 33,
                'courseSetId' => 44,
                'lessonId' => 55,
                'copyId' => 66,
                'syncId' => 77,
                'source' => 'coursematerial',
                'type' => 'course',
                'title' => '讲义',
                'description' => '',
                'link' => '',
                'createdTime' => 1722470400,
            ]]);
        $materialService->method('countMaterials')->willReturn(1);

        $uploadFileService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['findFilesByIds'])
            ->getMock();
        $uploadFileService->method('findFilesByIds')->with([22])->willReturn([
            22 => [
                'id' => 22,
                'globalId' => 'cloud-global-id',
                'hashId' => 'file-hash-id',
                'filename' => 'lesson.pdf',
                'type' => 'document',
                'fileSize' => 1024,
                'length' => 0,
                'storage' => 'cloud',
            ],
        ]);

        $resource = $this->buildResource([
            'Course:MaterialService' => $materialService,
            'File:UploadFileService' => $uploadFileService,
        ]);
        $result = $resource->get(
            new ApiRequest('/api/admin_data/course_materials', 'GET', ['courseId' => 33]),
            'course_materials'
        );

        $material = $result['data'][0];
        $this->assertEquals(11, $material['id']);
        $this->assertEquals(22, $material['fileId']);
        $this->assertEquals('cloud-global-id', $material['cloudResourceId']);
        $this->assertEquals('file-hash-id', $material['fileHashId']);
        $this->assertArrayNotHasKey('url', $material);
        $this->assertArrayNotHasKey('downloadUrl', $material);
        $this->assertArrayNotHasKey('token', $material);
    }

    public function testCourseLearningRecordsReuseExportStatisticsDefinition()
    {
        $memberService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['searchMembers', 'countMembers'])
            ->getMock();
        $memberService->method('searchMembers')->willReturn([[
            'id' => 1,
            'userId' => 2,
            'courseId' => 3,
            'courseSetId' => 4,
            'learnedCompulsoryTaskNum' => 2,
            'learnedNum' => 4,
            'lastLearnTime' => 1722470400,
            'finishedTime' => 1722470500,
            'createdTime' => 1722470000,
            'updatedTime' => 1722470500,
        ]]);
        $memberService->method('countMembers')->willReturn(1);

        $userService = $this->createUserService([
            2 => ['id' => 2, 'nickname' => 'student'],
        ], [
            2 => ['id' => 2, 'truename' => '学员'],
        ]);
        $courseService = $this->getMockBuilder(\stdClass::class)->setMethods(['findCoursesByIds'])->getMock();
        $courseService->method('findCoursesByIds')->willReturn([
            3 => ['id' => 3, 'title' => '计划', 'compulsoryTaskNum' => 3, 'taskNum' => 5],
        ]);
        $courseSetService = $this->getMockBuilder(\stdClass::class)->setMethods(['findCourseSetsByIds'])->getMock();
        $courseSetService->method('findCourseSetsByIds')->willReturn([
            4 => ['id' => 4, 'title' => '课程'],
        ]);
        $statisticsService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['sumLearnedTimeByConditions'])
            ->getMock();
        $statisticsService->expects($this->once())
            ->method('sumLearnedTimeByConditions')
            ->with(['userId' => 2, 'courseIds' => [3]])
            ->willReturn(120);
        $progressService = $this->getMockBuilder(\stdClass::class)->setMethods(['makeProgress'])->getMock();
        $progressService->expects($this->once())
            ->method('makeProgress')
            ->with(2, 3)
            ->willReturn(['percent' => 66]);

        $resource = $this->buildResource([
            'Course:MemberService' => $memberService,
            'User:UserService' => $userService,
            'Course:CourseService' => $courseService,
            'Course:CourseSetService' => $courseSetService,
            'Visualization:CoursePlanLearnDataDailyStatisticsService' => $statisticsService,
            'Course:LearningDataAnalysisService' => $progressService,
        ]);
        $result = $resource->get(
            new ApiRequest('/api/admin_data/course_learning_records', 'GET', ['courseId' => 3]),
            'course_learning_records'
        );

        $record = $result['data'][0];
        $this->assertEquals(2, $record['learnTimeMinutes']);
        $this->assertEquals(66, $record['compulsoryTaskFinishRate']);
        $this->assertTrue($record['isFinished']);
    }

    public function testExamResultsReturnFirstHighestLatestAndReviewState()
    {
        $taskService = $this->getMockBuilder(\stdClass::class)->setMethods(['getTask'])->getMock();
        $taskService->method('getTask')->with(8)->willReturn([
            'id' => 8, 'courseId' => 3, 'activityId' => 9, 'type' => 'testpaper', 'title' => '期末考试',
        ]);
        $activityService = $this->getMockBuilder(\stdClass::class)->setMethods(['getActivity'])->getMock();
        $activityService->method('getActivity')->with(9, true)->willReturn([
            'id' => 9, 'ext' => ['answerSceneId' => 10],
        ]);
        $records = [
            [
                'id' => 11, 'answer_scene_id' => 10, 'answer_report_id' => 21, 'user_id' => 2,
                'status' => 'finished', 'used_time' => 60, 'begin_time' => 100, 'end_time' => 160,
            ],
            [
                'id' => 12, 'answer_scene_id' => 10, 'answer_report_id' => 22, 'user_id' => 2,
                'status' => 'finished', 'used_time' => 50, 'begin_time' => 200, 'end_time' => 250,
            ],
        ];
        $recordService = $this->getMockBuilder(\stdClass::class)->setMethods(['search', 'count'])->getMock();
        $recordService->method('search')->willReturn($records);
        $recordService->method('count')->willReturn(2);
        $reportService = $this->getMockBuilder(\stdClass::class)->setMethods(['findByIds'])->getMock();
        $reportService->method('findByIds')->willReturn([
            21 => ['id' => 21, 'score' => 60, 'grade' => 'unpassed', 'review_user_id' => 5, 'review_time' => 170],
            22 => ['id' => 22, 'score' => 90, 'grade' => 'good', 'review_user_id' => 5, 'review_time' => 260],
        ]);

        $resource = $this->buildResource([
            'Task:TaskService' => $taskService,
            'Activity:ActivityService' => $activityService,
            'ItemBank:Answer:AnswerRecordService' => $recordService,
            'ItemBank:Answer:AnswerReportService' => $reportService,
            'User:UserService' => $this->createUserService([2 => ['id' => 2, 'nickname' => 'student']], []),
        ]);
        $result = $resource->get(
            new ApiRequest('/api/admin_data/exam_results', 'GET', ['taskId' => 8]),
            'exam_results'
        );

        $this->assertEquals(60, $result['data'][0]['firstScore']);
        $this->assertEquals(90, $result['data'][0]['highestScore']);
        $this->assertEquals(90, $result['data'][0]['latestScore']);
        $this->assertEquals(2, $result['data'][0]['attemptCount']);
        $this->assertTrue($result['data'][1]['isPassed']);
    }

    public function testCourseTaskLearningRecordsReturnAllStudentsInsteadOfCurrentUserOnly()
    {
        $taskResultService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['searchTaskResults', 'countTaskResults'])
            ->getMock();
        $taskResultService->expects($this->once())
            ->method('searchTaskResults')
            ->with(['courseId' => 3], ['createdTime' => 'ASC'], 0, 100)
            ->willReturn([[
                'id' => 1,
                'userId' => 2,
                'courseId' => 3,
                'courseTaskId' => 4,
                'status' => 'finish',
                'time' => 120,
                'watchTime' => 90,
                'createdTime' => 100,
                'lastLearnTime' => 110,
                'finishedTime' => 120,
                'updatedTime' => 120,
            ]]);
        $taskResultService->method('countTaskResults')->willReturn(1);
        $taskService = $this->getMockBuilder(\stdClass::class)->setMethods(['findTasksByIds'])->getMock();
        $taskService->method('findTasksByIds')->with([4])->willReturn([
            4 => ['id' => 4, 'title' => '任务', 'type' => 'video', 'isOptional' => 0],
        ]);

        $resource = $this->buildResource([
            'Task:TaskResultService' => $taskResultService,
            'Task:TaskService' => $taskService,
            'User:UserService' => $this->createUserService([2 => ['id' => 2, 'nickname' => 'student']], []),
        ]);
        $result = $resource->get(
            new ApiRequest('/api/admin_data/course_task_learning_records', 'GET', ['courseId' => 3, 'limit' => 100]),
            'course_task_learning_records'
        );

        $this->assertEquals(2, $result['data'][0]['user']['id']);
        $this->assertEquals('finish', $result['data'][0]['status']);
        $this->assertEquals(120, $result['data'][0]['learnTimeSeconds']);
    }

    public function testOrdersOnlyExposeDocumentedItemMetadata()
    {
        $orderService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['searchOrders', 'countOrders', 'findOrderItemsByOrderIds'])
            ->getMock();
        $orderService->method('searchOrders')->willReturn([[
            'id' => 1,
            'sn' => 'O1',
            'user_id' => 2,
            'title' => '课程订单',
            'status' => 'paid',
            'price_amount' => 1000,
            'pay_amount' => 800,
            'paid_coin_amount' => 0,
            'paid_cash_amount' => 800,
            'payment' => 'alipay',
            'source' => 'self',
            'created_time' => 100,
            'updated_time' => 110,
            'pay_time' => 105,
        ]]);
        $orderService->method('countOrders')->willReturn(1);
        $orderService->method('findOrderItemsByOrderIds')->with([1])->willReturn([[
            'id' => 3,
            'order_id' => 1,
            'user_id' => 2,
            'title' => '商品',
            'target_id' => 4,
            'target_type' => 'course',
            'status' => 'paid',
            'price_amount' => 1000,
            'pay_amount' => 800,
            'create_extra' => ['private' => true],
            'snapshot' => ['private' => true],
        ]]);
        $payService = $this->getMockBuilder(\stdClass::class)->setMethods(['findTradesByOrderSns'])->getMock();
        $payService->method('findTradesByOrderSns')->with(['O1'])->willReturn([
            ['order_sn' => 'O1', 'platform_sn' => 'P1'],
        ]);

        $resource = $this->buildResource([
            'Order:OrderService' => $orderService,
            'Pay:PayService' => $payService,
            'User:UserService' => $this->createUserService([2 => [
                'id' => 2, 'nickname' => 'buyer', 'email' => 'a@example.com', 'verifiedMobile' => '13800000000',
            ]], [2 => ['id' => 2, 'truename' => '买家']]),
        ]);
        $result = $resource->get(new ApiRequest('/api/admin_data/orders', 'GET'), 'orders');

        $this->assertEquals('P1', $result['data'][0]['platformSn']);
        $this->assertEquals(200, $result['data'][0]['discountAmount']);
        $this->assertEquals(1, $result['data'][0]['items'][0]['orderId']);
        $this->assertEquals(2, $result['data'][0]['items'][0]['userId']);
        $this->assertEquals(4, $result['data'][0]['items'][0]['targetId']);
        $this->assertEquals(1000, $result['data'][0]['items'][0]['priceAmount']);
        $this->assertArrayNotHasKey('create_extra', $result['data'][0]['items'][0]);
        $this->assertArrayNotHasKey('snapshot', $result['data'][0]['items'][0]);
        $this->assertArrayNotHasKey('order_id', $result['data'][0]['items'][0]);
    }

    public function testCourseContentsExcludeActivityMediaDetails()
    {
        $courseService = $this->getMockBuilder(\stdClass::class)->setMethods(['findCourseItems'])->getMock();
        $courseService->method('findCourseItems')->with(3)->willReturn(['chapter-1' => [
            'id' => 1,
            'title' => '第一章',
            'type' => 'chapter',
            'seq' => 1,
            'tasks' => [[
                'id' => 2,
                'title' => '视频任务',
                'type' => 'video',
                'activityId' => 9,
                'activity' => ['ext' => ['mediaUri' => 'private-url']],
            ]],
        ]]);
        $resource = $this->buildResource(['Course:CourseService' => $courseService]);
        $result = $resource->get(
            new ApiRequest('/api/admin_data/course_contents', 'GET', ['courseId' => 3]),
            'course_contents'
        );

        $this->assertEquals('第一章', $result['data'][0]['title']);
        $this->assertSame([0], array_keys($result['data']));
        $this->assertArrayNotHasKey('activity', $result['data'][0]['tasks'][0]);
    }

    private function createUserService(array $users, array $profiles)
    {
        $userService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['findUsersByIds', 'findUserProfilesByIds'])
            ->getMock();
        $userService->method('findUsersByIds')->willReturn($users);
        $userService->method('findUserProfilesByIds')->willReturn($profiles);

        return $userService;
    }

    private function buildResource(array $services, $isSuperAdmin = true)
    {
        $currentUser = $this->getMockBuilder(CurrentUser::class)->getMock();
        $currentUser->method('isSuperAdmin')->willReturn($isSuperAdmin);

        $logService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['info'])
            ->getMock();
        $services['System:LogService'] = $logService;

        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service', 'offsetGet'])
            ->getMock();
        $biz->method('service')->willReturnCallback(function ($alias) use ($services) {
            return isset($services[$alias]) ? $services[$alias] : null;
        });
        $biz->method('offsetGet')->with('user')->willReturn($currentUser);

        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();

        return new AdminDatum($container, $biz);
    }
}
