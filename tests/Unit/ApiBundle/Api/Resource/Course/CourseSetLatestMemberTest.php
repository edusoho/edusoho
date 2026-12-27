<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Course;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\CourseSet\CourseSetLatestMember;
use ApiBundle\Api\Util\ObjectCombinationUtil;
use Biz\BaseTestCase;
use Symfony\Component\DependencyInjection\Container;

class CourseSetLatestMemberTest extends BaseTestCase
{
    public function testLatestStudentsFollowPublishedProductVisibility()
    {
        $set = $this->createDao('Course:CourseSetDao')->create([
            'title' => 'Course', 'type' => 'normal', 'creator' => 1, 'status' => 'published', 'parentId' => 0,
        ]);
        $this->createDao('Course:CourseMemberDao')->create([
            'userId' => 17, 'courseId' => 8, 'courseSetId' => $set['id'], 'role' => 'student',
        ]);
        $container = new Container();
        $container->set('api.util.oc', $this->createMock(ObjectCombinationUtil::class));
        $resource = new CourseSetLatestMember($container, $this->getBiz());
        $request = new ApiRequest('/', 'GET');
        $this->assertSame([], $resource->search($request, $set['id']));

        $product = $this->createDao('Product:ProductDao')->create([
            'targetType' => 'course', 'targetId' => $set['id'], 'title' => 'Course', 'owner' => 1,
        ]);
        $this->assertSame([], $resource->search($request, $set['id']));
        $goodsDao = $this->createDao('Goods:GoodsDao');
        $goods = $goodsDao->create([
            'productId' => $product['id'], 'type' => 'course', 'title' => 'Course', 'status' => 'published', 'showable' => 1,
        ]);
        $this->assertCount(1, $resource->search($request, $set['id']));
        $goodsDao->update($goods['id'], ['showable' => 0]);
        $this->assertSame([], $resource->search($request, $set['id']));
        $goodsDao->update($goods['id'], ['showable' => 1, 'status' => 'unpublished']);
        $this->assertSame([], $resource->search($request, $set['id']));
    }
}
