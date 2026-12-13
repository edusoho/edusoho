<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Page;

use ApiBundle\Api\Resource\Page\PageCourse;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class PageCourseSourceGoodsTest extends TestCase
{
    public function testBuildsClassroomSourceGoodsContext()
    {
        $resource = $this->buildResource(
            ['id' => 2, 'type' => 'classroom', 'productId' => 20, 'status' => 'published'],
            ['id' => 20, 'targetType' => 'classroom', 'targetId' => 1],
            ['id' => 21, 'goodsId' => 2, 'targetId' => 1],
            true,
            true
        );

        $result = $resource->invokeBuildSourceGoods(
            ['id' => 3, 'courseSetId' => 3],
            2,
            8
        );

        $this->assertSame([
            'id' => 2,
            'type' => 'classroom',
            'status' => 'published',
            'valid' => true,
            'isMember' => true,
            'isLogin' => true,
        ], $result);
    }

    public function testBuildsCourseSourceGoodsContext()
    {
        $resource = $this->buildResource(
            ['id' => 10, 'type' => 'course', 'productId' => 30, 'status' => 'published'],
            ['id' => 30, 'targetType' => 'course', 'targetId' => 3],
            ['id' => 31, 'goodsId' => 10, 'targetId' => 3],
            false,
            false
        );

        $result = $resource->invokeBuildSourceGoods(
            ['id' => 3, 'courseSetId' => 3],
            10,
            8
        );

        $this->assertTrue($result['valid']);
        $this->assertFalse($result['isMember']);
        $this->assertTrue($result['isLogin']);
        $this->assertEquals('course', $result['type']);
    }

    public function testRejectsUnrelatedSourceGoods()
    {
        $resource = $this->buildResource(
            ['id' => 20, 'type' => 'classroom', 'productId' => 40, 'status' => 'published'],
            ['id' => 40, 'targetType' => 'classroom', 'targetId' => 9],
            ['id' => 41, 'goodsId' => 20, 'targetId' => 9],
            false,
            true
        );

        $result = $resource->invokeBuildSourceGoods(
            ['id' => 3, 'courseSetId' => 3],
            20,
            8
        );

        $this->assertSame([
            'id' => 20,
            'valid' => false,
            'isMember' => false,
            'isLogin' => true,
        ], $result);
    }

    public function testBuildsClassroomSourceGoodsContextByParentCourseId()
    {
        $resource = $this->buildResource(
            ['id' => 2, 'type' => 'classroom', 'productId' => 20, 'status' => 'published'],
            ['id' => 20, 'targetType' => 'classroom', 'targetId' => 1],
            ['id' => 21, 'goodsId' => 2, 'targetId' => 1],
            false,
            false,
            [['classroomId' => 1]]
        );

        $result = $resource->invokeBuildSourceGoods(
            ['id' => 3, 'courseSetId' => 3],
            2,
            8
        );

        $this->assertTrue($result['valid']);
        $this->assertEquals('classroom', $result['type']);
    }

    public function testResolvesCopiedClassroomCourseGoodsIdFromParentCourse()
    {
        $resource = $this->buildResource(
            null,
            null,
            null,
            false,
            false,
            [],
            ['id' => 3, 'goodsId' => 10]
        );

        $this->assertSame(
            10,
            $resource->invokeResolveCourseGoodsId(['id' => 5, 'goodsId' => 0, 'parentId' => 3])
        );
    }

    public function testRejectsMissingSourceGoods()
    {
        $resource = $this->buildResource(null, null, null, false, false);

        $result = $resource->invokeBuildSourceGoods(
            ['id' => 3, 'courseSetId' => 3],
            999,
            8
        );

        $this->assertSame([
            'id' => 999,
            'valid' => false,
            'isMember' => false,
            'isLogin' => true,
        ], $result);
    }

    public function testBuildsAnonymousSourceGoodsContext()
    {
        $resource = $this->buildResource(
            ['id' => 10, 'type' => 'course', 'productId' => 30, 'status' => 'published'],
            ['id' => 30, 'targetType' => 'course', 'targetId' => 3],
            ['id' => 31, 'goodsId' => 10, 'targetId' => 3],
            false,
            false
        );

        $result = $resource->invokeBuildSourceGoods(
            ['id' => 3, 'courseSetId' => 3],
            10,
            0
        );

        $this->assertFalse($result['isLogin']);
    }

    private function buildResource($goods, $product, $spec, $isCourseInClassroom, $isMember, $classroomParentCourseRows = [], $parentCourse = null)
    {
        $goodsService = $this->getMockBuilder(\stdClass::class)
            ->setMethods([
                'getGoods',
                'getGoodsSpecsByGoodsIdAndTargetId',
                'getGoodsEntityFactory',
            ])
            ->getMock();
        $goodsService->method('getGoods')->willReturn($goods);
        $goodsService->method('getGoodsSpecsByGoodsIdAndTargetId')->willReturn($spec);
        $goodsService->method('getGoodsEntityFactory')->willReturn(
            $this->buildGoodsEntityFactory($goods ? $goods['type'] : 'classroom', $isMember)
        );

        $productService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getProduct'])
            ->getMock();
        $productService->method('getProduct')->willReturn($product);

        $classroomService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['isCourseInClassroom', 'findClassroomIdsByParentCourseId'])
            ->getMock();
        $classroomService->method('isCourseInClassroom')->willReturn($isCourseInClassroom);
        $classroomService->method('findClassroomIdsByParentCourseId')->willReturn($classroomParentCourseRows);

        $courseService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getCourse', 'appendSpecInfo'])
            ->getMock();
        $courseService->method('getCourse')->willReturn($parentCourse);
        $courseService->method('appendSpecInfo')->willReturnCallback(function ($course) {
            return $course;
        });

        $services = [
            'Goods:GoodsService' => $goodsService,
            'Product:ProductService' => $productService,
            'Classroom:ClassroomService' => $classroomService,
            'Course:CourseService' => $courseService,
        ];

        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service'])
            ->getMock();
        $biz->method('service')->willReturnCallback(function ($alias) use ($services) {
            return $services[$alias];
        });

        return new TestablePageCourse(
            $this->getMockBuilder(ContainerInterface::class)->getMock(),
            $biz
        );
    }

    private function buildGoodsEntityFactory($type, $isMember)
    {
        $entity = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['isSpecsMember'])
            ->getMock();
        $entity->method('isSpecsMember')->willReturn($isMember);

        $factory = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['create'])
            ->getMock();
        $factory->method('create')->with($type)->willReturn($entity);

        return $factory;
    }
}

class TestablePageCourse extends PageCourse
{
    public function invokeBuildSourceGoods($course, $sourceGoodsId, $userId)
    {
        return $this->buildSourceGoods($course, $sourceGoodsId, $userId);
    }

    public function invokeResolveCourseGoodsId($course)
    {
        return $this->resolveCourseGoodsId($course);
    }
}
