<?php

namespace Tests\Unit\MarketingMallBundle\Api\Resource\MallCourse;

use ApiBundle\Api\ApiRequest;
use MarketingMallBundle\Api\Resource\MallCourse\MallCourse;

class MallCourseTest extends \PHPUnit_Framework_TestCase
{
    public function testSearchWithoutTitleLike()
    {
        $expectedConditions = $this->getExpectedConditions();
        $resource = $this->createResource($expectedConditions);

        $result = $resource->search(new ApiRequest('/api/mall_courses', 'GET'));

        $this->assertSame(0, $result['total']);
    }

    public function testSearchMapsTitleLikeToCourseSetTitleLike()
    {
        $expectedConditions = $this->getExpectedConditions();
        $expectedConditions['courseSetTitleLike'] = '测试课程';
        $resource = $this->createResource($expectedConditions);

        $result = $resource->search(new ApiRequest('/api/mall_courses', 'GET', [
            'titleLike' => '测试课程',
        ]));

        $this->assertSame(0, $result['total']);
    }

    private function createResource(array $expectedConditions)
    {
        $courseService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['searchWithJoinCourseSet', 'countWithJoinCourseSet'])
            ->getMock();
        $courseService->expects($this->once())
            ->method('searchWithJoinCourseSet')
            ->with(
                $expectedConditions,
                ['createdTime' => 'DESC'],
                0,
                10,
                ['id', 'courseSetId', 'title', 'price', 'cover']
            )
            ->willReturn([]);
        $courseService->expects($this->once())
            ->method('countWithJoinCourseSet')
            ->with($expectedConditions)
            ->willReturn(0);

        $relationService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['findProductMallGoodsRelationsByProductType'])
            ->getMock();
        $relationService->expects($this->once())
            ->method('findProductMallGoodsRelationsByProductType')
            ->with('course')
            ->willReturn([]);

        $objectCombinationUtil = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['multiple'])
            ->getMock();
        $objectCombinationUtil->expects($this->once())
            ->method('multiple')
            ->with([], ['courseSetId'], 'courseSet');

        return new TestableMallCourse($courseService, $relationService, $objectCombinationUtil);
    }

    private function getExpectedConditions()
    {
        return [
            'status' => 'published',
            'courseSetStatus' => 'published',
            'parentId' => 0,
            'excludeTypes' => ['reservation'],
            'excludeIds' => [],
        ];
    }
}

class TestableMallCourse extends MallCourse
{
    private $courseService;

    private $relationService;

    private $objectCombinationUtil;

    public function __construct($courseService, $relationService, $objectCombinationUtil)
    {
        $this->courseService = $courseService;
        $this->relationService = $relationService;
        $this->objectCombinationUtil = $objectCombinationUtil;
    }

    public function getOCUtil()
    {
        return $this->objectCombinationUtil;
    }

    protected function getCourseService()
    {
        return $this->courseService;
    }

    protected function getProductMallGoodsRelationService()
    {
        return $this->relationService;
    }
}
