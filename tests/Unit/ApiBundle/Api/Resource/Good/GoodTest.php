<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Good;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Good\Good;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class GoodTest extends TestCase
{
    public function testManagerPreviewCanSeeDraftCourseSpecs()
    {
        $resource = $this->buildGoodResource(true);

        $result = $resource->get($this->buildRequest(['preview' => 1, 'targetId' => 2]), 3);

        $this->assertCount(1, $result['specs']);
        $this->assertEquals(2, $result['specs'][0]['targetId']);
        $this->assertEquals('draft', $result['product']['target']['status']);
        $this->assertTrue($result['canManage']);
    }

    public function testNormalUserPreviewCannotSeeDraftCourseSpecs()
    {
        $resource = $this->buildGoodResource(false);

        $result = $resource->get($this->buildRequest(['preview' => 1, 'targetId' => 2]), 3);

        $this->assertEmpty($result['specs']);
        $this->assertFalse($result['canManage']);
    }

    public function testGuestPreviewCannotSeeDraftCourseSpecs()
    {
        $resource = $this->buildGoodResource(false, false);

        $result = $resource->get($this->buildRequest(['preview' => 1, 'targetId' => 2]), 3);

        $this->assertEmpty($result['specs']);
        $this->assertFalse($result['canManage']);
        $this->assertArrayNotHasKey('isFavorite', $result);
    }

    public function testNormalRequestCannotSeeDraftCourseSpecs()
    {
        $resource = $this->buildGoodResource(true);

        $result = $resource->get($this->buildRequest(['targetId' => 2]), 3);

        $this->assertEmpty($result['specs']);
        $this->assertTrue($result['canManage']);
    }

    private function buildGoodResource($canManage, $isLogin = true)
    {
        $goods = [
            'id' => 3,
            'type' => 'course',
            'productId' => 4,
            'title' => 'draft course goods',
            'summary' => '',
            'images' => [],
            'creator' => ['id' => 1],
            'hitNum' => 0,
            'status' => 'created',
        ];
        $product = [
            'id' => 4,
            'targetType' => 'course',
            'targetId' => 1,
            'target' => ['id' => 1, 'status' => 'draft'],
        ];
        $draftSpec = [
            'id' => 5,
            'goodsId' => 3,
            'targetId' => 2,
            'title' => 'default plan',
            'status' => 'draft',
            'services' => [],
            'teacherIds' => [],
        ];
        $course = [
            'id' => 2,
            'courseSetId' => 1,
            'taskDisplay' => 1,
            'teacherIds' => [],
            'hidePrice' => 0,
        ];
        $courseSet = ['id' => 1, 'status' => 'draft', 'studentNum' => 0];

        $goodsService = $this->getMockBuilder(\stdClass::class)
            ->setMethods([
                'getGoods',
                'convertGoodsPrice',
                'getGoodsEntityFactory',
                'findGoodsSpecsByGoodsId',
                'findPublishedGoodsSpecsByGoodsId',
                'convertSpecsPrice',
                'hitGoods',
                'getGoodsSpecsByGoodsIdAndTargetId',
                'hitGoodsSpecs',
            ])
            ->getMock();
        $goodsService->method('getGoods')->with(3)->willReturn($goods);
        $goodsService->method('convertGoodsPrice')->willReturnArgument(0);
        $goodsService->method('getGoodsEntityFactory')->willReturn($this->buildGoodsEntityFactory($canManage));
        $goodsService->method('findGoodsSpecsByGoodsId')->with(3)->willReturn([$draftSpec]);
        $goodsService->method('findPublishedGoodsSpecsByGoodsId')->with(3)->willReturn([]);
        $goodsService->method('convertSpecsPrice')->willReturnArgument(1);
        $goodsService->method('hitGoods')->with(3)->willReturn(true);
        $goodsService->method('getGoodsSpecsByGoodsIdAndTargetId')->with(3, 2)->willReturn($draftSpec);
        $goodsService->method('hitGoodsSpecs')->willReturn(true);

        $productService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getProduct'])
            ->getMock();
        $productService->method('getProduct')->with(4)->willReturn($product);

        $courseSetService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getCourseSet'])
            ->getMock();
        $courseSetService->method('getCourseSet')->with(1)->willReturn($courseSet);

        $courseService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getCourse'])
            ->getMock();
        $courseService->method('getCourse')->with(2)->willReturn($course);

        $courseMemberService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getCourseMember'])
            ->getMock();
        $courseMemberService->method('getCourseMember')->willReturn(null);

        $favoriteService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getUserFavorite'])
            ->getMock();
        $favoriteService->method('getUserFavorite')->willReturn(null);

        $settingService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['get'])
            ->getMock();
        $settingService->method('get')->willReturn([]);

        $services = [
            'Goods:GoodsService' => $goodsService,
            'Product:ProductService' => $productService,
            'Course:CourseSetService' => $courseSetService,
            'Course:CourseService' => $courseService,
            'Course:MemberService' => $courseMemberService,
            'Favorite:FavoriteService' => $favoriteService,
            'System:SettingService' => $settingService,
        ];

        $biz = $this->buildBiz($services, $this->buildCurrentUser($isLogin));

        return new Good($this->buildContainer($courseSet), $biz);
    }

    private function buildGoodsEntityFactory($canManage)
    {
        $entity = $this->getMockBuilder(\stdClass::class)
            ->setMethods([
                'canManageTarget',
                'getManageUrl',
                'isSpecsMember',
                'isSpecsTeacher',
                'buySpecsAccess',
                'hasCertificate',
                'getSpecsTeacherIds',
                'isSpecHidePrice',
            ])
            ->getMock();
        $entity->method('canManageTarget')->willReturn($canManage);
        $entity->method('getManageUrl')->willReturn('/manage');
        $entity->method('isSpecsMember')->willReturn(false);
        $entity->method('isSpecsTeacher')->willReturn(false);
        $entity->method('buySpecsAccess')->willReturn(['code' => 'success']);
        $entity->method('hasCertificate')->willReturn(false);
        $entity->method('getSpecsTeacherIds')->willReturn([]);
        $entity->method('isSpecHidePrice')->willReturn(0);

        $factory = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['create'])
            ->getMock();
        $factory->method('create')->with('course')->willReturn($entity);

        return $factory;
    }

    private function buildBiz(array $services, CurrentUser $user)
    {
        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service', 'offsetGet'])
            ->getMock();
        $biz->method('service')->willReturnCallback(function ($alias) use ($services) {
            return isset($services[$alias]) ? $services[$alias] : null;
        });
        $biz->method('offsetGet')->with('user')->willReturn($user);

        return $biz;
    }

    private function buildCurrentUser($isLogin = true)
    {
        $user = $this->getMockBuilder(CurrentUser::class)->getMock();
        $user->method('isLogin')->willReturn($isLogin);
        $user->method('getId')->willReturn(1);

        return $user;
    }

    private function buildContainer(array $courseSet)
    {
        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $container->method('get')->willReturnCallback(function ($id) use ($courseSet) {
            if ('router' === $id) {
                return new GoodTestRouter();
            }
            if ('api.util.oc' === $id) {
                return new GoodTestObjectCombinationUtil($courseSet);
            }
            if ('api.plugin.config.manager' === $id) {
                return new GoodTestPluginConfigurationManager();
            }

            return null;
        });

        return $container;
    }

    private function buildRequest(array $query)
    {
        return new ApiRequest('/api/goods/3', 'GET', $query);
    }
}

class GoodTestRouter
{
    public function generate($route, $parameters = [], $referenceType = null)
    {
        return '/mock-url';
    }
}

class GoodTestObjectCombinationUtil
{
    private $courseSet;

    public function __construct(array $courseSet)
    {
        $this->courseSet = $courseSet;
    }

    public function single(&$data, $fields, $targetType = null)
    {
        if ('courseSet' === $targetType) {
            $data['target'] = $this->courseSet;
        }
    }

    public function multiple(&$data, $fields)
    {
    }
}

class GoodTestPluginConfigurationManager
{
    public function isPluginInstalled($code)
    {
        return false;
    }
}
