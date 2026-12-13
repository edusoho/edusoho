<?php

namespace Tests\Unit\MarketingMallBundle\Common\GoodsContentBuilder;

use MarketingMallBundle\Common\GoodsContentBuilder\CourseInfoBuilder;

class CourseInfoBuilderTest extends \PHPUnit_Framework_TestCase
{
    public function testPublicCourseDataContainsCourseCount()
    {
        $courseService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['countCoursesByCourseSetId', 'findCourseItems'])
            ->getMock();
        $courseService->expects($this->once())
            ->method('countCoursesByCourseSetId')
            ->with(10)
            ->willReturn(2);
        $courseService->expects($this->once())
            ->method('findCourseItems')
            ->with(20)
            ->willReturn([]);

        $courseSetService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getCourseSet'])
            ->getMock();
        $courseSetService->expects($this->once())
            ->method('getCourseSet')
            ->with(10)
            ->willReturn(['id' => 10]);

        $builder = new TestableCourseInfoBuilder($courseService, $courseSetService);
        $result = $builder->publicCourseDataForTest([
            'id' => 20,
            'courseSetId' => 10,
            'parentId' => 1,
        ]);

        $this->assertSame(2, $result['count']);
    }

    public function testConvertToTreeAcceptsItemsWithNonSequentialKeys()
    {
        $builder = new TestableCourseInfoBuilder(null, null);

        $result = $builder->convertToTreeForTest([
            12 => [
                'type' => 'lesson',
                'tasks' => [],
            ],
        ]);

        $this->assertCount(1, $result);
        $this->assertSame('未分类章', $result[0]['title']);
    }
}

class TestableCourseInfoBuilder extends CourseInfoBuilder
{
    private $courseService;

    private $courseSetService;

    public function __construct($courseService, $courseSetService)
    {
        $this->courseService = $courseService;
        $this->courseSetService = $courseSetService;
    }

    public function publicCourseDataForTest($course)
    {
        return $this->publicCourseData($course);
    }

    public function convertToTreeForTest($items)
    {
        return $this->convertToTree($items);
    }

    protected function getCourseService()
    {
        return $this->courseService;
    }

    protected function getCourseSetService()
    {
        return $this->courseSetService;
    }
}
