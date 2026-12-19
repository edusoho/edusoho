<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Course;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Classroom\ClassroomMember;
use ApiBundle\Api\Resource\CourseSet\CourseSetLatestMember;
use ApiBundle\Api\Resource\CourseSet\CourseSetMember;
use ApiBundle\Api\Resource\FieldFilterFactory;
use ApiBundle\Api\Resource\ItemBankExercise\ItemBankExerciseMember;
use ApiBundle\Api\Resource\ResourceProxy;
use ApiBundle\Api\Util\AssetHelper;
use ApiBundle\Api\Util\ObjectCombinationUtil;
use ApiBundle\Security\Authentication\DefaultResourceAuthenticationProvider;
use Biz\Classroom\Service\ClassroomService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MemberService;
use Biz\Goods\Service\GoodsService;
use Biz\ItemBankExercise\Service\ExerciseService;
use Biz\Product\Service\ProductService;
use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use Codeages\Biz\Framework\Context\Biz;
use Doctrine\Common\Annotations\AnnotationReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

class MemberListAccessTest extends TestCase
{
    private $biz;
    private $container;

    protected function setUp()
    {
        global $kernel;
        AssetHelper::setContainer($kernel->getContainer());
        $this->biz = new Biz();
        $this->biz['user'] = (new CurrentUser())->fromArray(['id' => 17, 'roles' => ['ROLE_USER']]);
        $this->container = new Container();
        $this->container->set('security.token_storage', new TokenStorage());
        $this->container->set('annotation_reader', new AnnotationReader());
        $this->container->set('api.util.oc', new ObjectCombinationUtil($this->biz));
        $this->container->set('biz', $this->biz);
    }

    private function proxy($class)
    {
        return new ResourceProxy(new FieldFilterFactory($this->container->get('annotation_reader')), new $class($this->container, $this->biz));
    }

    public function lists()
    {
        return [
            [ClassroomMember::class, 'Classroom:ClassroomService', ClassroomService::class, 'tryManageClassroom'],
            [CourseSetMember::class, 'Course:CourseSetService', CourseSetService::class, 'tryManageCourseSet'],
            [ItemBankExerciseMember::class, 'ItemBankExercise:ExerciseService', ExerciseService::class, 'tryManageExercise'],
        ];
    }

    /**
     * @dataProvider lists
     */
    public function testRosterRequiresAuthentication($resource)
    {
        $this->expectException(UnauthorizedHttpException::class);
        (new DefaultResourceAuthenticationProvider($this->container))->authenticate($this->proxy($resource), 'search');
    }

    /**
     * @dataProvider lists
     */
    public function testManagementCheckedBeforeFiltersOrCounts($resource, $alias, $service, $check)
    {
        $guard = $this->biz['@'.$alias] = $this->createMock($service);
        $guard->expects($this->once())->method($check)->with(5)->willThrowException(new AccessDeniedHttpException());
        $this->expectException(AccessDeniedHttpException::class);
        $this->proxy($resource)->search(new ApiRequest('/', 'GET', ['userKeyword' => 'student']), 5);
    }

    /**
     * @dataProvider lists
     */
    public function testManagerCanPageThroughRoster($resource, $alias, $service, $check)
    {
        $guard = $this->biz['@'.$alias] = $this->createMock($service);
        $guard->expects($this->once())->method($check)->with(5);
        if (ClassroomMember::class === $resource) {
            $guard->method('getClassroom')->willReturn(['id' => 5]);
            $guard->method('searchMembers')->willReturn([]);
            $guard->method('searchMemberCount')->willReturn(2);
            $this->biz['@User:UserService'] = $this->createMock(UserService::class);
        } elseif (CourseSetMember::class === $resource) {
            $members = $this->biz['@Course:MemberService'] = $this->createMock(MemberService::class);
            $members->method('searchMembers')->willReturn([]);
            $members->method('countMembers')->willReturn(2);
        } else {
            $members = $this->biz['@ItemBankExercise:ExerciseMemberService'] = $this->createMock(\Biz\ItemBankExercise\Service\ExerciseMemberService::class);
            $members->method('search')->willReturn([]);
            $members->method('count')->willReturn(2);
        }
        $page = $this->proxy($resource)->search(new ApiRequest('/', 'GET', ['offset' => 2, 'limit' => 2]), 5);
        $this->assertSame([], $page['data']);
        $this->assertSame(['total' => 2, 'offset' => 2, 'limit' => 2], $page['paging']);
    }

    public function testStudentCanStillJoinClassroomAndExercise()
    {
        $this->container->set('api.util.oc', $this->createMock(ObjectCombinationUtil::class));
        $member = ['userId' => 17, 'role' => ['student']];
        $rooms = $this->biz['@Classroom:ClassroomService'] = $this->createMock(ClassroomService::class);
        $rooms->expects($this->never())->method('tryManageClassroom');
        $rooms->method('getClassroom')->with(5)->willReturn(['id' => 5, 'title' => 'classroom']);
        $rooms->method('getClassroomMember')->with(5, 17)->willReturnOnConsecutiveCalls(null, $member);
        $rooms->expects($this->once())->method('tryFreeJoin')->with(5);
        $this->biz['@System:LogService'] = $this->createMock(\Biz\System\Service\LogService::class);
        $classroom = new ClassroomMember($this->container, $this->biz);
        $this->assertSame(17, $classroom->add(new ApiRequest('/', 'POST'), 5)['userId']);

        $this->biz['@ItemBankExercise:ExerciseMemberService'] = $this->createMock(\Biz\ItemBankExercise\Service\ExerciseMemberService::class);
        $exercises = $this->biz['@ItemBankExercise:ExerciseService'] = $this->createMock(ExerciseService::class);
        $exercises->expects($this->never())->method('tryManageExercise');
        $exercises->expects($this->once())->method('freeJoinExercise')->with(8)->willReturn($member);
        $exercise = new ItemBankExerciseMember($this->container, $this->biz);
        $this->assertSame(17, $exercise->add(new ApiRequest('/', 'POST'), 8)['userId']);
    }

    public function testLatestMemberCardsHaveOnlyMaskedPublicFields()
    {
        $this->biz['user']->id = 0;
        $sets = $this->biz['@Course:CourseSetService'] = $this->createMock(CourseSetService::class);
        $sets->method('getCourseSet')->willReturn(['id' => 5, 'status' => 'published', 'parentId' => 0]);
        $products = $this->biz['@Product:ProductService'] = $this->createMock(ProductService::class);
        $products->method('getProductByTargetIdAndType')->with(5, 'course')->willReturn(['id' => 9]);
        $goods = $this->biz['@Goods:GoodsService'] = $this->createMock(GoodsService::class);
        $goods->method('getGoodsByProductId')->with(9)->willReturn(['status' => 'published', 'showable' => 1]);
        $members = $this->biz['@Course:MemberService'] = $this->createMock(MemberService::class);
        $members->expects($this->once())->method('findLatestStudentsByCourseSetId')->with(5, 0, 10)->willReturn([
            ['id' => 81, 'userId' => 17, 'remark' => 'private', 'learningProgressPercent' => 98],
        ]);
        $users = $this->biz['@User:UserService'] = $this->createMock(UserService::class);
        $users->method('findUsersByIds')->willReturn([17 => [
            'id' => 17, 'nickname' => '小明', 'smallAvatar' => '', 'mediumAvatar' => '', 'largeAvatar' => '',
            'destroyed' => 0, 'email' => 'private@example.org', 'verifiedMobile' => 'private',
        ]]);
        $proxy = $this->proxy(CourseSetLatestMember::class);
        (new DefaultResourceAuthenticationProvider($this->container))->authenticate($proxy, 'search');
        $list = $proxy->search(new ApiRequest('/', 'GET', ['limit' => 100]), 5);
        $this->assertSame(['user'], array_keys($list[0]));
        $this->assertSame(['nickname', 'avatar'], array_keys($list[0]['user']));
        $this->assertSame('小*', $list[0]['user']['nickname']);
        $this->assertSame([], $proxy->search(new ApiRequest('/', 'GET', ['offset' => 10]), 5));
    }

    public function testNoPublicListForPrivateCourseSets()
    {
        $sets = $this->biz['@Course:CourseSetService'] = $this->createMock(CourseSetService::class);
        $sets->method('getCourseSet')->willReturnOnConsecutiveCalls(
            null, ['status' => 'draft'], ['status' => 'published', 'parentId' => 1]
        );
        $proxy = $this->proxy(CourseSetLatestMember::class);
        foreach ([1, 2, 3] as $id) {
            $this->assertSame([], $proxy->search(new ApiRequest('/', 'GET'), $id));
        }
    }
}
