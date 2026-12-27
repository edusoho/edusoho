<?php

namespace Tests\Unit\ApiBundle\Api\Resource\UserBatchCreate;

use ApiBundle\Api\Resource\UserBatchCreate\UserBatchCreate;
use Biz\Common\CommonException;
use Biz\User\Service\UserBatchService;
use Biz\User\UserException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Tests\Unit\ApiBundle\Api\Resource\Batch\AbstractBatchResourceTestCase;

class UserBatchCreateTest extends AbstractBatchResourceTestCase
{
    public function testRejectsNonSuperAdmin()
    {
        $biz = $this->createBiz(['ROLE_USER', 'ROLE_ADMIN']);
        $resource = new UserBatchCreate($this->createContainer(), $biz);
        $request = $this->createApiRequest('/api/user_batch_create', '[{"nickname":"testuser","email":"test@example.com","initialPassword":"Example123!"}]');

        try {
            $resource->add($request);
            $this->fail('Expected permission denied.');
        } catch (UserException $e) {
            $this->assertSame(403, (int) $e->getStatusCode());
            $this->assertSame(UserException::PERMISSION_DENIED, $e->getCode());
        }
    }

    /**
     * @dataProvider invalidBatchPayloadProvider
     */
    public function testRejectsInvalidBatchPayload($content, $contentType, $expectedCode)
    {
        $biz = $this->createBiz();
        $service = $this->createMock(UserBatchService::class);
        $service->expects($this->never())->method('createUser');
        $biz['@User:UserBatchService'] = $service;

        $resource = new UserBatchCreate($this->createContainer(), $biz);
        $request = $this->createApiRequest('/api/user_batch_create', $content, $contentType);

        try {
            $resource->add($request);
            $this->fail('Expected bad request.');
        } catch (BadRequestHttpException $e) {
            $this->assertSame(400, $e->getStatusCode());
            $this->assertSame($expectedCode, $e->getCode());
        }
    }

    public function invalidBatchPayloadProvider()
    {
        return [
            'malformed json' => ['not json', 'application/json', 2],
            'empty body' => ['', 'application/json', 2],
            'missing content type' => ['[{}]', null, 2],
            'non json content type' => ['[{}]', 'text/plain', 2],
            'json object top level' => ['{}', 'application/json', 9],
            'json scalar top level' => ['"abc"', 'application/json', 9],
            'json null top level' => ['null', 'application/json', 9],
            'empty array' => ['[]', 'application/json', 9],
            'more than 100 items' => [
                '['.implode(',', array_fill(0, 101, '{}')).']',
                'application/json',
                9,
            ],
        ];
    }

    public function testRejectsMissingRawHttpRequest()
    {
        $resource = new UserBatchCreate($this->createContainer(), $this->createBiz());
        $request = new \ApiBundle\Api\ApiRequest('/api/user_batch_create', 'POST', [], [], null, null);

        try {
            $resource->add($request);
            $this->fail('Expected bad request.');
        } catch (BadRequestHttpException $e) {
            $this->assertSame(400, $e->getStatusCode());
            $this->assertSame(2, $e->getCode());
        }
    }

    public function testAcceptsJsonContentTypeWithCharsetAndUpTo100Items()
    {
        $biz = $this->createBiz();
        $service = $this->createMock(UserBatchService::class);
        $service->expects($this->exactly(100))
            ->method('createUser')
            ->willReturnCallback(function ($fields) {
                return ['id' => 1000 + (int) substr($fields['nickname'], 2)];
            });
        $biz['@User:UserBatchService'] = $service;

        $payload = [];
        for ($i = 0; $i < 100; ++$i) {
            $payload[] = json_encode(['nickname' => 'u_'.$i]);
        }
        $request = $this->createApiRequest(
            '/api/user_batch_create',
            '['.implode(',', $payload).']',
            'Application/JSON; charset=UTF-8'
        );

        $results = (new UserBatchCreate($this->createContainer(), $biz))->add($request);

        $this->assertCount(100, $results);
        $this->assertSame(0, $results[0]['index']);
        $this->assertSame(99, $results[99]['index']);
        $this->assertTrue($results[0]['success']);
        $this->assertSame(['id' => 1000], $results[0]['data']);
        $this->assertTrue($results[99]['success']);
        $this->assertSame(['id' => 1099], $results[99]['data']);
    }

    public function testProcessesItemsIndependentlyAndTranslatesErrors()
    {
        $biz = $this->createBiz();
        $emailExistedKey = UserException::EMAIL_EXISTED()->getMessage();
        $missingKey = CommonException::ERROR_PARAMETER_MISSING()->getMessage();
        $translator = $this->createTranslator([
            $emailExistedKey => '邮箱已存在。',
            $missingKey => '缺少必填字段。',
        ]);

        $service = $this->createMock(UserBatchService::class);
        $calls = [];
        $service->method('createUser')->willReturnCallback(function ($fields, $clientIp) use (&$calls) {
            $calls[] = [$fields, $clientIp];
            if (!array_key_exists('nickname', $fields)) {
                throw new CommonException(4000305);
            }
            if (isset($fields['email']) && 'dup@example.com' === $fields['email']) {
                throw new BadRequestHttpException('邮箱已存在。', null, 5000120);
            }

            return ['id' => 2000 + count($calls), 'nickname' => $fields['nickname']];
        });
        $biz['@User:UserBatchService'] = $service;

        $items = [
            ['nickname' => 'user01', 'email' => 'user01@example.com', 'initialPassword' => 'Example123!'],
            'not-an-object',
            ['nickname' => 'user02', 'unknown' => 'value'],
            ['nickname' => ['invalid'], 'initialPassword' => 'Example123!'],
            ['nickname' => 'user03', 'email' => 'dup@example.com', 'initialPassword' => 'Example123!'],
            ['email' => 'nonickname@example.com', 'initialPassword' => 'Example123!'],
        ];
        $request = $this->createApiRequest('/api/user_batch_create', json_encode($items));

        $results = (new UserBatchCreate($this->createContainer($translator), $biz))->add($request);

        $this->assertCount(6, $results);
        foreach ($results as $index => $result) {
            $this->assertSame($index, $result['index']);
        }

        $this->assertTrue($results[0]['success']);
        $this->assertSame(['id' => 2001, 'nickname' => 'user01'], $results[0]['data']);
        $this->assertArrayNotHasKey('error', $results[0]);

        $this->assertFalse($results[1]['success']);
        $this->assertSame(9, $results[1]['error']['code']);
        $this->assertSame('请求参数不正确。', $results[1]['error']['message']);
        $this->assertArrayNotHasKey('data', $results[1]);

        $this->assertFalse($results[2]['success']);
        $this->assertSame(9, $results[2]['error']['code']);
        $this->assertSame('请求参数不正确。', $results[2]['error']['message']);

        $this->assertFalse($results[3]['success']);
        $this->assertSame(9, $results[3]['error']['code']);

        $this->assertFalse($results[4]['success']);
        $this->assertSame(5000120, $results[4]['error']['code']);
        $this->assertSame('邮箱已存在。', $results[4]['error']['message']);

        $this->assertFalse($results[5]['success']);
        $this->assertSame(4000305, $results[5]['error']['code']);
        $this->assertSame('缺少必填字段。', $results[5]['error']['message']);

        $this->assertCount(3, $calls);
        $this->assertSame('127.0.0.1', $calls[0][1]);
    }

    public function testPassesWhitelistedFieldsAndClientIpToService()
    {
        $biz = $this->createBiz();
        $fields = [
            'nickname' => 'zhangsan01',
            'email' => 'zhangsan01@example.com',
            'verifiedMobile' => '13800000001',
            'initialPassword' => 'Example123!',
            'truename' => '张三',
            'orgCode' => '1.2.',
        ];
        $expectedData = ['id' => 1024];

        $service = $this->createMock(UserBatchService::class);
        $service->expects($this->once())
            ->method('createUser')
            ->with($this->identicalTo($fields), '127.0.0.1')
            ->willReturn($expectedData);
        $biz['@User:UserBatchService'] = $service;

        $request = $this->createApiRequest('/api/user_batch_create', json_encode([$fields]));
        $results = (new UserBatchCreate($this->createContainer(), $biz))->add($request);

        $this->assertSame([['index' => 0, 'success' => true, 'data' => $expectedData]], $results);
    }

    public function testUnexpectedExceptionIsMaskedAsInternalError()
    {
        $biz = $this->createBiz();
        $service = $this->createMock(UserBatchService::class);
        $service->method('createUser')->willThrowException(new \RuntimeException('SQL password hash leak'));
        $biz['@User:UserBatchService'] = $service;

        $request = $this->createApiRequest('/api/user_batch_create', '[{"nickname":"user01","email":"user01@example.com","initialPassword":"Example123!"}]');
        $results = (new UserBatchCreate($this->createContainer(), $biz))->add($request);

        $this->assertFalse($results[0]['success']);
        $this->assertSame(7, $results[0]['error']['code']);
        $this->assertSame('Internal server error', $results[0]['error']['message']);
        $this->assertNotContains('password hash leak', json_encode($results));
    }

    public function testGetAndDeleteReturnMethodNotAllowed()
    {
        $resource = new UserBatchCreate($this->createContainer(), $this->createBiz());
        $request = $this->createApiRequest('/api/user_batch_create', '[]', 'application/json', 'GET');

        foreach (['search', 'remove'] as $method) {
            try {
                $resource->$method($request);
                $this->fail('Expected method not allowed.');
            } catch (MethodNotAllowedHttpException $e) {
                $this->assertSame(405, $e->getStatusCode());
                $this->assertSame(12, $e->getCode());
            }
        }
    }
}
