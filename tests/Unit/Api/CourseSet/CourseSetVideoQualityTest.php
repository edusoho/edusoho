<?php

namespace Tests\Unit\Api\CourseSet;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\CourseSet\CourseSet;
use Biz\BaseTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class CourseSetVideoQualityTest extends BaseTestCase
{
    public function testSearchReadsQualityFromDefaultCourseWithoutReplacingSelectedPlan()
    {
        $this->mockBiz('Course:CourseSetService', [
            [
                'functionName' => 'searchCourseSets',
                'returnValue' => [
                    ['id' => 1, 'defaultCourseId' => 11, 'title' => '多教学计划课程'],
                    ['id' => 7, 'defaultCourseId' => 7, 'title' => '单教学计划课程'],
                ],
            ],
            [
                'functionName' => 'countCourseSets',
                'returnValue' => 2,
            ],
        ]);
        $this->mockBiz('Course:CourseService', [
            [
                'functionName' => 'findCoursesByCourseSetIds',
                'withParams' => [[1, 7]],
                'returnValue' => [
                    ['id' => 8, 'courseSetId' => 1, 'courseType' => 'default', 'vipLevelId' => 0, 'tryLookVideo' => 0],
                    ['id' => 7, 'courseSetId' => 7, 'courseType' => 'default', 'vipLevelId' => 0, 'tryLookVideo' => 0],
                ],
            ],
            [
                'functionName' => 'fillCourseTryLookVideo',
                'withParams' => [[
                    ['id' => 8, 'courseSetId' => 1, 'courseType' => 'default', 'vipLevelId' => 0, 'tryLookVideo' => 0],
                    ['id' => 7, 'courseSetId' => 7, 'courseType' => 'default', 'vipLevelId' => 0, 'tryLookVideo' => 0],
                ]],
                'returnValue' => [
                    ['id' => 8, 'courseSetId' => 1, 'courseType' => 'default', 'vipLevelId' => 0, 'tryLookVideo' => 0],
                    ['id' => 7, 'courseSetId' => 7, 'courseType' => 'default', 'vipLevelId' => 0, 'tryLookVideo' => 0],
                ],
            ],
            [
                'functionName' => 'getVideoMaxLevel',
                'withParams' => [11],
                'returnValue' => '4k',
            ],
            [
                'functionName' => 'getVideoMaxLevel',
                'withParams' => [7],
                'returnValue' => '4k',
            ],
        ]);

        $container = new ContainerBuilder();
        $container->set('api.util.oc', new NoOpObjectCombinationUtil());
        $resource = new CourseSet($container, $this->getBiz());

        $result = $resource->search(new ApiRequest('', 'GET', ['sort' => '-createdTime']));

        $this->assertSame(8, $result['data'][0]['course']['id']);
        $this->assertSame('4k', $result['data'][0]['course']['videoMaxLevel']);
        $this->assertSame(7, $result['data'][1]['course']['id']);
        $this->assertSame('4k', $result['data'][1]['course']['videoMaxLevel']);
    }
}

class NoOpObjectCombinationUtil
{
    public function single(&$sourceObject, array $targetIdFields, $targetObjectType = 'user')
    {
    }

    public function multiple(&$sourceObjects, array $targetIdFields, $targetObjectType = 'user', $newFieldName = '', $keepFields = false)
    {
    }
}
