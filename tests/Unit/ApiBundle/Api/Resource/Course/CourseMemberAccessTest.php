<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Course;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Course\CourseMember;
use ApiBundle\Api\Resource\FieldFilterFactory;
use ApiBundle\Api\Resource\ResourceProxy;
use ApiBundle\Api\Util\AssetHelper;
use ApiBundle\Api\Util\ObjectCombinationUtil;
use ApiBundle\Security\Authentication\DefaultResourceAuthenticationProvider;
use Biz\Course\CourseException;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\LearningDataAnalysisService;
use Biz\Course\Service\MemberService;
use Biz\Course\Service\StudentLearningDataService;
use Biz\System\Service\LogService;
use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use Codeages\Biz\Framework\Context\Biz;
use Doctrine\Common\Annotations\AnnotationReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

class CourseMemberAccessTest extends TestCase
{
    private $members;
    private $courses;
    private $students;
    private $logs;
    private $container;
    private $proxy;

    protected function setUp()
    {
        global $kernel;
        AssetHelper::setContainer($kernel->getContainer());
        $user = new CurrentUser();
        $user->fromArray(['id' => 17, 'roles' => ['ROLE_USER']]);
        $this->courses = $this->createMock(CourseService::class);
        $this->members = $this->createMock(MemberService::class);
        $this->students = $this->createMock(StudentLearningDataService::class);
        $this->logs = $this->createMock(LogService::class);
        $analysis = $this->createMock(LearningDataAnalysisService::class);
        $analysis->method('makeProgress')->willReturn(['percent' => 65]);
        $analysis->method('fillCourseProgress')->willReturnCallback(function ($members) {
            foreach ($members as &$member) {
                $member['learningProgressPercent'] = 65;
            }

            return $members;
        });
        $users = $this->createMock(UserService::class);
        $users->method('findUsersByIds')->willReturn([17 => [
            'id' => 17, 'nickname' => 'student', 'smallAvatar' => '', 'mediumAvatar' => '',
            'largeAvatar' => '', 'destroyed' => 0, 'verifiedMobile' => '', 'email' => 'private@example.org',
        ]]);
        $biz = $this->getMockBuilder(Biz::class)->setMethods(['service'])->getMock();
        $biz['user'] = $user;
        $biz->method('service')->willReturnMap([
            ['Course:StudentLearningDataService', $this->students],
            ['Course:MemberService', $this->members], ['Course:CourseService', $this->courses],
            ['Course:LearningDataAnalysisService', $analysis], ['User:UserService', $users], ['System:LogService', $this->logs],
        ]);
        $this->container = new Container();
        $this->container->set('security.token_storage', new TokenStorage());
        $this->container->set('annotation_reader', $reader = new AnnotationReader());
        $this->container->set('api.util.oc', new ObjectCombinationUtil($biz));
        $this->container->set('biz', $biz);
        $this->proxy = new ResourceProxy(new FieldFilterFactory($reader), new CourseMember($this->container, $biz));
    }

    public function testAnonymousListAndDetailRequireAuthentication()
    {
        $provider = new DefaultResourceAuthenticationProvider($this->container);
        foreach (['search', 'get'] as $method) {
            try {
                $provider->authenticate($this->proxy, $method);
                $this->fail($method.' allowed anonymous access');
            } catch (UnauthorizedHttpException $e) {
                $this->assertEquals(401, $e->getStatusCode());
            }
        }
    }

    public function testOnlyOwnRowAndTotalReachStudent()
    {
        $this->ordinaryMember($this->row(), true);
        $this->members->expects($this->never())->method('searchMembers');
        $this->members->expects($this->never())->method('countMembers');
        $list = $this->proxy->search(new ApiRequest('courses/5/members', 'GET'), 5);
        $this->assertSame(1, $list['paging']['total']);
        $this->assertCount(1, $list['data']);
        $this->assertSame(65, $list['data'][0]['learningProgressPercent']);
        $detail = $this->proxy->get(new ApiRequest('course/5/member/17', 'GET'), 5, '17');
        foreach ([$list['data'][0], $detail] as $row) {
            $this->assertSame(17, $row['user']['id']);
            $this->assertSame(0, $row['deadline']);
            foreach (['noteLastUpdateTime', 'lastLearnTime', 'lastViewTime', 'finishedTime'] as $field) {
                $this->assertSame(date('c', 0), $row[$field]);
            }
            foreach (['remark', 'joinedChannel', 'joinedChannelText'] as $field) {
                $this->assertArrayNotHasKey($field, $row);
            }
            foreach (['verifiedMobile', 'encryptedMobile', 'email'] as $field) {
                $this->assertArrayNotHasKey($field, $row['user']);
            }
        }
        $next = $this->proxy->search(new ApiRequest('courses/5/members', 'GET', ['offset' => 1]), 5);
        $this->assertSame([], $next['data']);
        $this->assertSame(1, $next['paging']['total']);
    }

    /**
     * @dataProvider deniedCases
     */
    public function testDeniedRead($member, $active, $target, $query)
    {
        $this->ordinaryMember($member, $active);
        $this->members->expects($this->never())->method('searchMembers');
        $this->logs->expects($this->once())->method('warning');
        $request = new ApiRequest('courses/5/members', 'GET', $query);
        try {
            if ($target) {
                $this->proxy->get($request, 5, $target);
            } else {
                $this->proxy->search($request, 5);
            }
            $this->fail('Member read should have been denied');
        } catch (CourseException $e) {
            $this->assertEquals(403, $e->getStatusCode());
        }
    }

    public function deniedCases()
    {
        return [
            'non-member' => [null, false, null, []],
            'expired' => [$this->row(), false, 17, []],
            'locked' => [['locked' => 1] + $this->row(), true, 17, []],
            'other student' => [$this->row(), true, 19, []],
            'other student filter' => [$this->row(), true, null, ['userId' => 19]],
            'management filter' => [$this->row(), true, null, ['memberStatus' => 'exit']],
        ];
    }

    public function testManagerRetainsExistingListAndDetailFields()
    {
        $this->courses->expects($this->exactly(2))->method('tryManageCourse')->with(5)->willReturn(['id' => 5]);
        $this->members->method('searchMembers')->with(['courseId' => 5, 'locked' => 0])->willReturn([$this->row()]);
        $this->members->method('countMembers')->with(['courseId' => 5, 'locked' => 0])->willReturn(1);
        $this->members->method('getCourseMember')->with(5, 17)->willReturn($this->row());
        $list = $this->proxy->search(new ApiRequest('courses/5/members', 'GET'), 5);
        $detail = $this->proxy->get(new ApiRequest('courses/5/members/17', 'GET'), 5, 17);
        foreach ([$list['data'][0], $detail] as $row) {
            $this->assertSame('staff note', $row['remark']);
            $this->assertSame('free_join', $row['joinedChannel']);
            $this->assertArrayHasKey('verifiedMobile', $row['user']);
        }
    }

    public function testManagedStudentListKeepsProgressAndPaging()
    {
        $this->courses->expects($this->once())->method('tryManageCourse')->with(5)->willReturn(['id' => 5, 'compulsoryTaskNum' => 20]);
        $filters = ['memberStatus' => 'exited'];
        $this->students->expects($this->once())->method('searchStudents')->with(5, $filters, ['createdTime' => 'DESC'], 10, 10)
            ->willReturn([['learnedCompulsoryTaskNum' => 13, 'exitedAt' => 1234] + $this->row()]);
        $this->students->method('countStudents')->with(5, $filters)->willReturn(11);
        $this->logs->expects($this->once())->method('info');
        $result = $this->proxy->search(new ApiRequest('courses/5/members', 'GET', $filters + ['offset' => 10, 'limit' => 10]), 5);
        $this->assertSame(11, $result['paging']['total']);
        $this->assertSame(65, $result['data'][0]['learningProgressPercent']);
        $this->assertSame(1234, $result['data'][0]['exitedAt']);
        $this->assertSame('staff note', $result['data'][0]['remark']);
    }

    private function ordinaryMember($member, $active)
    {
        $this->courses->method('tryManageCourse')->with(5)->willThrowException(CourseException::FORBIDDEN_MANAGE_COURSE());
        $this->courses->method('getCourse')->with(5)->willReturn(['id' => 5]);
        $this->members->method('getCourseMember')->with(5, 17)->willReturn($member);
        $this->members->method('isMemberNonExpired')->willReturn($active);
    }

    private function row()
    {
        return [
            'id' => 21, 'courseId' => 5, 'userId' => 17, 'locked' => 0, 'deadline' => 0,
            'role' => 'student', 'remark' => 'staff note', 'joinedChannel' => 'free_join',
            'noteLastUpdateTime' => 0, 'lastLearnTime' => 0, 'lastViewTime' => 0, 'finishedTime' => 0,
        ];
    }
}
