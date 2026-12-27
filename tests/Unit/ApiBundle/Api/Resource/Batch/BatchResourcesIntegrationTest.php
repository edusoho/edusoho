<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Batch;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Classroom\ClassroomStudentBatchAdd;
use ApiBundle\Api\Resource\ClassroomBatchCreate\ClassroomBatchCreate;
use ApiBundle\Api\Resource\UserBatchCreate\UserBatchCreate;
use Biz\BaseTestCase;
use Symfony\Component\HttpFoundation\Request;

class BatchResourcesIntegrationTest extends BaseTestCase
{
    public function testUserBatchCreatePersistsSuccessfulItemsAndRollsBackFailedItem()
    {
        $connection = $this->getBiz()['db'];
        $nestingLevel = $connection->getTransactionNestingLevel();
        $beforeCount = $this->createService('User:UserService')->countUsers([]);
        $resource = new UserBatchCreate(self::$appKernel->getContainer(), $this->getBiz());

        $results = $resource->add($this->createApiRequest('/api/user_batch_create', [
            [
                'nickname' => 'integration_user_1',
                'email' => 'integration_user_1@example.com',
                'initialPassword' => 'Example123!',
                'truename' => '张三',
            ],
            [
                'nickname' => 'integration_user_2',
                'email' => 'integration_user_1@example.com',
                'initialPassword' => 'Example123!',
            ],
            [
                'nickname' => 'integration_user_3',
                'verifiedMobile' => '13800000009',
                'initialPassword' => 'Example123!',
            ],
        ]));

        $this->assertCount(3, $results);
        $this->assertTrue($results[0]['success']);
        $this->assertInternalType('integer', $results[0]['data']['id']);
        $this->assertSame('integration_user_1', $results[0]['data']['nickname']);
        $this->assertSame('张三', $results[0]['data']['truename']);

        $this->assertFalse($results[1]['success']);
        $this->assertSame(5000120, $results[1]['error']['code']);
        $this->assertNotEmpty($results[1]['error']['message']);

        $this->assertTrue($results[2]['success']);
        $this->assertSame('', $results[2]['data']['email']);
        $this->assertSame('13800000009', $results[2]['data']['verifiedMobile']);

        $userService = $this->createService('User:UserService');
        $emailUser = $userService->getUser($results[0]['data']['id']);
        $mobileUser = $userService->getUser($results[2]['data']['id']);
        $this->assertSame(1, (int) $emailUser['emailVerified']);
        $this->assertSame(0, (int) $mobileUser['emailVerified']);

        $this->assertSame($beforeCount + 2, $this->createService('User:UserService')->countUsers([]));
        $this->assertSame($nestingLevel, $connection->getTransactionNestingLevel());
        $this->assertFalse($connection->getNestTransactionsWithSavepoints());
    }

    public function testClassroomBatchCreatePersistsSuccessfulItemsAndRejectsDuplicateTitle()
    {
        $connection = $this->getBiz()['db'];
        $nestingLevel = $connection->getTransactionNestingLevel();
        $beforeClassroomCount = $this->countTable('classroom');
        $beforeProductCount = $this->countTable('product');
        $beforeGoodsCount = $this->countTable('goods');
        $beforeGoodsSpecsCount = $this->countTable('goods_specs');
        $resource = new ClassroomBatchCreate(self::$appKernel->getContainer(), $this->getBiz());

        $results = $resource->add($this->createApiRequest('/api/classroom_batch_create', [
            [
                'title' => '  Integration Classroom A  ',
                'about' => '<p>班级简介</p>',
                'description' => '<div>班级说明</div>',
            ],
            [
                'title' => 'Integration Classroom A',
            ],
            [
                'title' => 'Integration Classroom B',
            ],
        ]));

        $this->assertCount(3, $results);
        $this->assertTrue($results[0]['success']);
        $this->assertInternalType('integer', $results[0]['data']['id']);
        $this->assertSame('Integration Classroom A', $results[0]['data']['title']);
        $this->assertSame('draft', $results[0]['data']['status']);
        $this->assertSame('班级简介', $results[0]['data']['about']);
        $this->assertSame('班级说明', $results[0]['data']['description']);
        $this->assertSame('0.00', $results[0]['data']['price']);
        $this->assertSame('forever', $results[0]['data']['expiryMode']);

        $this->assertFalse($results[1]['success']);
        $this->assertSame(9, $results[1]['error']['code']);
        $this->assertSame('班级标题已存在。', $results[1]['error']['message']);

        $this->assertTrue($results[2]['success']);
        $this->assertSame('Integration Classroom B', $results[2]['data']['title']);

        $this->assertSame($beforeClassroomCount + 2, $this->countTable('classroom'));
        $this->assertSame($beforeProductCount + 2, $this->countTable('product'));
        $this->assertSame($beforeGoodsCount + 2, $this->countTable('goods'));
        $this->assertSame($beforeGoodsSpecsCount + 2, $this->countTable('goods_specs'));
        $this->assertSame($nestingLevel, $connection->getTransactionNestingLevel());
        $this->assertFalse($connection->getNestTransactionsWithSavepoints());
    }

    public function testClassroomStudentBatchAddIsIdempotentAndKeepsDraftClassroom()
    {
        $classroom = $this->createService('Classroom:ClassroomBatchService')->createClassroom([
            'title' => 'Integration Student Classroom',
        ]);
        $firstUser = $this->createService('User:UserBatchService')->createUser([
            'nickname' => 'integration_student_1',
            'email' => 'integration_student_1@example.com',
            'initialPassword' => 'Student123!',
        ]);
        $secondUser = $this->createService('User:UserBatchService')->createUser([
            'nickname' => 'integration_student_2',
            'email' => 'integration_student_2@example.com',
            'initialPassword' => 'Student123!',
        ]);
        $resource = new ClassroomStudentBatchAdd(self::$appKernel->getContainer(), $this->getBiz());

        $results = $resource->add($this->createApiRequest(
            '/api/classrooms/'.$classroom['id'].'/student_batch_add',
            [
                ['userId' => $firstUser['id']],
                ['userId' => $firstUser['id']],
                ['userId' => $secondUser['id']],
                ['userId' => 999999],
            ]
        ), (string) $classroom['id']);

        $this->assertCount(4, $results);
        $this->assertTrue($results[0]['success']);
        $this->assertFalse($results[0]['data']['alreadyMember']);
        $this->assertSame(['student'], $results[0]['data']['role']);

        $this->assertTrue($results[1]['success']);
        $this->assertTrue($results[1]['data']['alreadyMember']);
        $this->assertSame($results[0]['data']['memberId'], $results[1]['data']['memberId']);

        $this->assertTrue($results[2]['success']);
        $this->assertFalse($results[2]['data']['alreadyMember']);

        $this->assertFalse($results[3]['success']);
        $this->assertSame(4040104, $results[3]['error']['code']);
        $this->assertNotEmpty($results[3]['error']['message']);

        $this->assertSame(2, $this->countStudentMembers($classroom['id']));
        $this->assertSame(2, $this->getClassroomStudentNum($classroom['id']));
        $this->assertSame('draft', $this->getClassroomStatus($classroom['id']));
    }

    private function createApiRequest($path, array $items)
    {
        $content = json_encode($items);
        $httpRequest = Request::create($path, 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '127.0.0.1',
        ], $content);

        return new ApiRequest($path, 'POST', [], [], $httpRequest->headers, $httpRequest);
    }

    private function countTable($table)
    {
        return (int) $this->getBiz()['db']->fetchColumn("SELECT COUNT(*) FROM `{$table}`");
    }

    private function countStudentMembers($classroomId)
    {
        return (int) $this->getBiz()['db']->fetchColumn(
            "SELECT COUNT(*) FROM classroom_member WHERE classroomId = ? AND role LIKE '%|student|%'",
            [$classroomId]
        );
    }

    private function getClassroomStudentNum($classroomId)
    {
        return (int) $this->getBiz()['db']->fetchColumn(
            'SELECT studentNum FROM classroom WHERE id = ?',
            [$classroomId]
        );
    }

    private function getClassroomStatus($classroomId)
    {
        return $this->getBiz()['db']->fetchColumn(
            'SELECT status FROM classroom WHERE id = ?',
            [$classroomId]
        );
    }
}
