<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Classroom;

use ApiBundle\Api\Resource\Classroom\ClassroomStudentBatchAdd;
use Biz\Classroom\ClassroomException;
use Biz\Classroom\Service\ClassroomService;
use Biz\Classroom\Service\ClassroomStudentBatchService;
use Biz\Common\CommonException;
use Biz\User\UserException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Tests\Unit\ApiBundle\Api\Resource\Batch\AbstractBatchResourceTestCase;

class ClassroomStudentBatchAddTest extends AbstractBatchResourceTestCase
{
    public function testRejectsNonSuperAdmin()
    {
        $biz = $this->createBiz(['ROLE_USER', 'ROLE_TEACHER']);
        $resource = new ClassroomStudentBatchAdd($this->createContainer(), $biz);
        $request = $this->createApiRequest('/api/classrooms/2001/student_batch_add', '[{"userId":101}]');

        try {
            $resource->add($request, '2001');
            $this->fail('Expected permission denied.');
        } catch (UserException $e) {
            $this->assertSame(403, (int) $e->getStatusCode());
            $this->assertSame(UserException::PERMISSION_DENIED, $e->getCode());
        }
    }

    /**
     * @dataProvider invalidClassroomIdProvider
     */
    public function testRejectsInvalidClassroomId($classroomId)
    {
        $biz = $this->createBiz();
        $classroomService = $this->createMock(ClassroomService::class);
        $classroomService->expects($this->never())->method('getClassroom');
        $biz['@Classroom:ClassroomService'] = $classroomService;

        $request = $this->createApiRequest('/api/classrooms/'.$classroomId.'/student_batch_add', '[{"userId":101}]');
        $resource = new ClassroomStudentBatchAdd($this->createContainer(), $biz);

        try {
            $resource->add($request, $classroomId);
            $this->fail('Expected bad request.');
        } catch (BadRequestHttpException $e) {
            $this->assertSame(400, $e->getStatusCode());
            $this->assertSame(9, $e->getCode());
        }
    }

    public function invalidClassroomIdProvider()
    {
        return [
            ['0'],
            ['-1'],
            ['abc'],
            ['1.5'],
            ['01'],
            [''],
        ];
    }

    public function testRejectsMissingClassroomBeforeProcessingItems()
    {
        $biz = $this->createBiz();
        $classroomService = $this->createMock(ClassroomService::class);
        $classroomService->expects($this->once())->method('getClassroom')->with(2001)->willReturn(null);
        $biz['@Classroom:ClassroomService'] = $classroomService;

        $studentService = $this->createMock(ClassroomStudentBatchService::class);
        $studentService->expects($this->never())->method('addStudent');
        $biz['@Classroom:ClassroomStudentBatchService'] = $studentService;

        $request = $this->createApiRequest('/api/classrooms/2001/student_batch_add', '["not-an-object"]');

        try {
            (new ClassroomStudentBatchAdd($this->createContainer(), $biz))->add($request, '2001');
            $this->fail('Expected classroom not found.');
        } catch (ClassroomException $e) {
            $this->assertSame(404, (int) $e->getStatusCode());
            $this->assertSame(ClassroomException::NOTFOUND_CLASSROOM, $e->getCode());
        }
    }

    public function testProcessesItemsIndependentlyAndTranslatesErrors()
    {
        $biz = $this->createBiz();
        $userNotFoundKey = UserException::NOTFOUND_USER()->getMessage();
        $lockedKey = UserException::LOCKED_USER()->getMessage();
        $missingKey = CommonException::ERROR_PARAMETER_MISSING()->getMessage();
        $translator = $this->createTranslator([
            $userNotFoundKey => '用户不存在。',
            $lockedKey => '用户已被锁定。',
            $missingKey => '缺少必填字段。',
        ]);

        $classroomService = $this->createMock(ClassroomService::class);
        $classroomService->expects($this->once())->method('getClassroom')->with(2001)->willReturn(['id' => 2001]);
        $biz['@Classroom:ClassroomService'] = $classroomService;

        $studentService = $this->createMock(ClassroomStudentBatchService::class);
        $calls = [];
        $studentService->method('addStudent')->willReturnCallback(function ($classroomId, $userId) use (&$calls) {
            $calls[] = [$classroomId, $userId];
            if (102 === $userId) {
                throw new \Biz\User\UserException(\Biz\User\UserException::NOTFOUND_USER);
            }
            if (103 === $userId) {
                throw new \Biz\User\UserException(\Biz\User\UserException::LOCKED_USER);
            }

            return ['classroomId' => $classroomId, 'userId' => $userId];
        });
        $biz['@Classroom:ClassroomStudentBatchService'] = $studentService;

        $items = [
            ['userId' => 101],
            ['userId' => 0],
            ['userId' => -5],
            ['userId' => '101'],
            ['userId' => 101.0],
            ['userId' => 101, 'role' => 'student'],
            'not-an-object',
            ['userId' => 102],
            ['userId' => 103],
        ];
        $rawItems = [];
        foreach ($items as $item) {
            $rawItems[] = is_string($item) ? '"'.$item.'"' : json_encode($item, JSON_PRESERVE_ZERO_FRACTION);
        }

        $request = $this->createApiRequest('/api/classrooms/2001/student_batch_add', '['.implode(',', $rawItems).']');
        $results = (new ClassroomStudentBatchAdd($this->createContainer($translator), $biz))->add($request, '2001');

        $this->assertCount(9, $results);
        foreach ($results as $index => $result) {
            $this->assertSame($index, $result['index']);
        }

        $this->assertTrue($results[0]['success']);
        $this->assertSame(['classroomId' => 2001, 'userId' => 101], $results[0]['data']);

        foreach ([1, 2, 3, 4, 5, 6] as $index) {
            $this->assertFalse($results[$index]['success']);
            $this->assertSame(9, $results[$index]['error']['code']);
            $this->assertSame('请求参数不正确。', $results[$index]['error']['message']);
        }

        $this->assertFalse($results[7]['success']);
        $this->assertSame(UserException::NOTFOUND_USER, $results[7]['error']['code']);
        $this->assertSame('用户不存在。', $results[7]['error']['message']);

        $this->assertFalse($results[8]['success']);
        $this->assertSame(UserException::LOCKED_USER, $results[8]['error']['code']);
        $this->assertSame('用户已被锁定。', $results[8]['error']['message']);

        $this->assertSame([[2001, 101], [2001, 102], [2001, 103]], $calls);
    }

    public function testMissingUserIdReturnsRequiredError()
    {
        $biz = $this->createBiz();
        $classroomService = $this->createMock(ClassroomService::class);
        $classroomService->method('getClassroom')->willReturn(['id' => 2001]);
        $biz['@Classroom:ClassroomService'] = $classroomService;

        $studentService = $this->createMock(ClassroomStudentBatchService::class);
        $studentService->expects($this->never())->method('addStudent');
        $biz['@Classroom:ClassroomStudentBatchService'] = $studentService;

        $missingKey = CommonException::ERROR_PARAMETER_MISSING()->getMessage();
        $translator = $this->createTranslator([$missingKey => '缺少必填字段。']);
        $request = $this->createApiRequest('/api/classrooms/2001/student_batch_add', '[{}]');

        $results = (new ClassroomStudentBatchAdd($this->createContainer($translator), $biz))->add($request, '2001');

        $this->assertFalse($results[0]['success']);
        $this->assertSame(4000305, $results[0]['error']['code']);
        $this->assertSame('缺少必填字段。', $results[0]['error']['message']);
    }

    public function testAcceptsJsonCharsetAndPassesIntegerClassroomId()
    {
        $biz = $this->createBiz();
        $classroomService = $this->createMock(ClassroomService::class);
        $classroomService->expects($this->once())->method('getClassroom')->with(2001)->willReturn(['id' => 2001]);
        $biz['@Classroom:ClassroomService'] = $classroomService;

        $studentService = $this->createMock(ClassroomStudentBatchService::class);
        $studentService->expects($this->once())
            ->method('addStudent')
            ->with(2001, 101)
            ->willReturn(['classroomId' => 2001, 'userId' => 101]);
        $biz['@Classroom:ClassroomStudentBatchService'] = $studentService;

        $request = $this->createApiRequest('/api/classrooms/2001/student_batch_add', '[{"userId":101}]', 'application/json; charset=utf-8');
        $results = (new ClassroomStudentBatchAdd($this->createContainer(), $biz))->add($request, '2001');

        $this->assertSame([['index' => 0, 'success' => true, 'data' => ['classroomId' => 2001, 'userId' => 101]]], $results);
    }

    public function testRejectsInvalidBatchPayload()
    {
        $biz = $this->createBiz();
        $classroomService = $this->createMock(ClassroomService::class);
        $classroomService->expects($this->never())->method('getClassroom');
        $biz['@Classroom:ClassroomService'] = $classroomService;
        $resource = new ClassroomStudentBatchAdd($this->createContainer(), $biz);

        $cases = [
            ['not json', 2],
            ['[]', 9],
            ['{}', 9],
        ];
        foreach ($cases as $case) {
            $request = $this->createApiRequest('/api/classrooms/2001/student_batch_add', $case[0]);
            try {
                $resource->add($request, '2001');
                $this->fail('Expected bad request.');
            } catch (BadRequestHttpException $e) {
                $this->assertSame(400, $e->getStatusCode());
                $this->assertSame($case[1], $e->getCode());
            }
        }
    }

    public function testGetAndDeleteReturnMethodNotAllowed()
    {
        $resource = new ClassroomStudentBatchAdd($this->createContainer(), $this->createBiz());
        $request = $this->createApiRequest('/api/classrooms/2001/student_batch_add', '[]', 'application/json', 'GET');

        foreach (['search', 'remove'] as $method) {
            try {
                $resource->$method($request, '2001');
                $this->fail('Expected method not allowed.');
            } catch (MethodNotAllowedHttpException $e) {
                $this->assertSame(405, $e->getStatusCode());
                $this->assertSame(12, $e->getCode());
            }
        }
    }
}
