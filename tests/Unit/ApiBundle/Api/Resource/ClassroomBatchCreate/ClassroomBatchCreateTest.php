<?php

namespace Tests\Unit\ApiBundle\Api\Resource\ClassroomBatchCreate;

use ApiBundle\Api\Resource\ClassroomBatchCreate\ClassroomBatchCreate;
use Biz\Classroom\Service\ClassroomBatchService;
use Biz\Taxonomy\CategoryException;
use Biz\User\UserException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Tests\Unit\ApiBundle\Api\Resource\Batch\AbstractBatchResourceTestCase;

class ClassroomBatchCreateTest extends AbstractBatchResourceTestCase
{
    public function testRejectsNonSuperAdmin()
    {
        $biz = $this->createBiz(['ROLE_USER', 'ROLE_ADMIN']);
        $resource = new ClassroomBatchCreate($this->createContainer(), $biz);
        $request = $this->createApiRequest('/api/classroom_batch_create', '[{"title":"Class A"}]');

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
        $service = $this->createMock(ClassroomBatchService::class);
        $service->expects($this->never())->method('createClassroom');
        $biz['@Classroom:ClassroomBatchService'] = $service;

        $request = $this->createApiRequest('/api/classroom_batch_create', $content, $contentType);

        try {
            (new ClassroomBatchCreate($this->createContainer(), $biz))->add($request);
            $this->fail('Expected bad request.');
        } catch (BadRequestHttpException $e) {
            $this->assertSame(400, $e->getStatusCode());
            $this->assertSame($expectedCode, $e->getCode());
        }
    }

    public function invalidBatchPayloadProvider()
    {
        return [
            'malformed json' => ['{', 'application/json', 2],
            'missing content type' => ['[{}]', null, 2],
            'non array top level' => ['{}', 'application/json', 9],
            'empty array' => ['[]', 'application/json', 9],
            'more than 100 items' => [
                '['.implode(',', array_fill(0, 101, '{}')).']',
                'application/json',
                9,
            ],
        ];
    }

    public function testProcessesItemsIndependentlyAndTranslatesErrors()
    {
        $biz = $this->createBiz();
        $categoryKey = CategoryException::NOTFOUND_CATEGORY()->getMessage();
        $translator = $this->createTranslator([$categoryKey => '分类不存在。']);

        $service = $this->createMock(ClassroomBatchService::class);
        $calls = [];
        $service->method('createClassroom')->willReturnCallback(function ($fields) use (&$calls) {
            $calls[] = $fields;
            if (isset($fields['title']) && 'Duplicate' === $fields['title']) {
                throw new BadRequestHttpException('班级标题已存在。', null, 9);
            }
            if (isset($fields['title']) && 'BadCategory' === $fields['title']) {
                throw new \Biz\Taxonomy\CategoryException(\Biz\Taxonomy\CategoryException::NOTFOUND_CATEGORY);
            }

            return ['id' => 3001, 'title' => $fields['title']];
        });
        $biz['@Classroom:ClassroomBatchService'] = $service;

        $items = [
            ['title' => 'Class A'],
            'not-an-object',
            ['title' => 'Class B', 'unknown' => 'value'],
            ['title' => 'Class C', 'categoryId' => '15'],
            ['title' => 'Class D', 'categoryId' => 1.5],
            ['title' => 123],
            ['title' => 'Duplicate'],
            ['title' => 'BadCategory', 'categoryId' => 999],
        ];
        $request = $this->createApiRequest('/api/classroom_batch_create', json_encode($items));

        $results = (new ClassroomBatchCreate($this->createContainer($translator), $biz))->add($request);

        $this->assertCount(8, $results);
        $this->assertTrue($results[0]['success']);
        $this->assertSame(['id' => 3001, 'title' => 'Class A'], $results[0]['data']);
        foreach ([1, 2, 3, 4, 5] as $index) {
            $this->assertFalse($results[$index]['success']);
            $this->assertSame(9, $results[$index]['error']['code']);
            $this->assertSame('请求参数不正确。', $results[$index]['error']['message']);
        }
        $this->assertFalse($results[6]['success']);
        $this->assertSame(9, $results[6]['error']['code']);
        $this->assertSame('班级标题已存在。', $results[6]['error']['message']);
        $this->assertFalse($results[7]['success']);
        $this->assertSame(CategoryException::NOTFOUND_CATEGORY, $results[7]['error']['code']);
        $this->assertSame('分类不存在。', $results[7]['error']['message']);

        $this->assertCount(3, $calls);
        $this->assertSame([['title' => 'Class A']], [$calls[0]]);
    }

    public function testPassesWhitelistedFieldsToService()
    {
        $biz = $this->createBiz();
        $service = $this->createMock(ClassroomBatchService::class);
        $service->expects($this->exactly(2))
            ->method('createClassroom')
            ->willReturnMap([
                [
                    ['title' => 'Full', 'about' => 'intro', 'description' => 'desc', 'categoryId' => 15, 'orgCode' => '1.2.'],
                    ['id' => 1],
                ],
                [
                    ['title' => 'Minimal'],
                    ['id' => 2],
                ],
            ]);
        $biz['@Classroom:ClassroomBatchService'] = $service;

        $items = [
            ['title' => 'Full', 'about' => 'intro', 'description' => 'desc', 'categoryId' => 15, 'orgCode' => '1.2.'],
            ['title' => 'Minimal'],
        ];
        $request = $this->createApiRequest('/api/classroom_batch_create', json_encode($items));
        $results = (new ClassroomBatchCreate($this->createContainer(), $biz))->add($request);

        $this->assertSame(['id' => 1], $results[0]['data']);
        $this->assertSame(['id' => 2], $results[1]['data']);
    }

    public function testUnexpectedExceptionIsMaskedAsInternalError()
    {
        $biz = $this->createBiz();
        $service = $this->createMock(ClassroomBatchService::class);
        $service->method('createClassroom')->willThrowException(new \RuntimeException('SQL internal detail'));
        $biz['@Classroom:ClassroomBatchService'] = $service;

        $request = $this->createApiRequest('/api/classroom_batch_create', '[{"title":"Class A"}]');
        $results = (new ClassroomBatchCreate($this->createContainer(), $biz))->add($request);

        $this->assertFalse($results[0]['success']);
        $this->assertSame(7, $results[0]['error']['code']);
        $this->assertNotContains('SQL internal detail', json_encode($results));
    }

    public function testGetAndDeleteReturnMethodNotAllowed()
    {
        $resource = new ClassroomBatchCreate($this->createContainer(), $this->createBiz());
        $request = $this->createApiRequest('/api/classroom_batch_create', '[]', 'application/json', 'GET');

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
