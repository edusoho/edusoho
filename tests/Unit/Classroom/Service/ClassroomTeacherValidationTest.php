<?php

namespace Tests\Unit\Classroom\Service;

use Biz\Classroom\ClassroomException;
use Biz\Classroom\Dao\ClassroomDao;
use Biz\Classroom\Dao\ClassroomMemberDao;
use Biz\Classroom\Service\Impl\ClassroomServiceImpl;
use Biz\Course\Service\MemberService;
use Biz\Goods\Mediator\ClassroomGoodsMediator;
use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class ClassroomTeacherValidationTest extends TestCase
{
    private $service;
    private $classroomDao;
    private $memberDao;
    private $userService;
    private $courseMemberService;
    private $goodsMediator;
    private $dispatcher;
    private $classroom;
    private $users;
    private $members;

    protected function setUp()
    {
        $this->classroom = [
            'id' => 42,
            'title' => 'Original classroom',
            'teacherIds' => [11, 22],
            'status' => 'draft',
            'expiryMode' => 'forever',
        ];
        $this->users = [
            11 => ['id' => 11, 'roles' => ['ROLE_USER', 'ROLE_TEACHER']],
            22 => ['id' => 22, 'roles' => ['ROLE_USER']],
            33 => ['id' => 33, 'roles' => ['ROLE_USER', 'ROLE_TEACHER']],
        ];
        $this->members = [
            ['id' => 101, 'classroomId' => 42, 'userId' => 11, 'role' => ['teacher']],
            ['id' => 102, 'classroomId' => 42, 'userId' => 22, 'role' => ['student', 'teacher']],
            ['id' => 103, 'classroomId' => 42, 'userId' => 33, 'role' => ['student']],
        ];

        $user = new CurrentUser();
        $user->fromArray(['id' => 99, 'roles' => ['ROLE_USER', 'ROLE_ADMIN']]);
        $biz = new Biz(['user' => $user]);

        $this->classroomDao = $this->getMockBuilder(ClassroomDao::class)->getMock();
        $this->classroomDao->method('get')->willReturnCallback(function ($id) {
            return 42 === (int) $id ? $this->classroom : null;
        });
        $biz['@Classroom:ClassroomDao'] = $this->classroomDao;

        $this->memberDao = $this->getMockBuilder(ClassroomMemberDao::class)->getMock();
        $this->memberDao->method('findTeachersByClassroomId')->willReturnCallback(function ($classroomId) {
            return array_values(array_filter($this->members, function ($member) use ($classroomId) {
                return $member['classroomId'] === (int) $classroomId && in_array('teacher', $member['role'], true);
            }));
        });
        $this->memberDao->method('findByClassroomIdAndUserIds')->willReturnCallback(function ($classroomId, $userIds) {
            return array_values(array_filter($this->members, function ($member) use ($classroomId, $userIds) {
                return $member['classroomId'] === (int) $classroomId && in_array($member['userId'], $userIds);
            }));
        });
        $biz['@Classroom:ClassroomMemberDao'] = $this->memberDao;

        $this->userService = $this->getMockBuilder(UserService::class)->getMock();
        $this->userService->method('findUsersByIds')->willReturnCallback(function ($ids) {
            return array_intersect_key($this->users, array_flip($ids));
        });
        $this->userService->method('getUser')->willReturnCallback(function ($id) {
            return isset($this->users[$id]) ? $this->users[$id] : null;
        });
        $biz['@User:UserService'] = $this->userService;
        $this->courseMemberService = $this->getMockBuilder(MemberService::class)->getMock();
        $biz['@Course:MemberService'] = $this->courseMemberService;

        $settings = $this->mockMethods(['get']);
        $settings->method('get')->with('magic')->willReturn([]);
        $biz['@System:SettingService'] = $settings;
        $htmlHelper = $this->mockMethods(['purify']);
        $htmlHelper->method('purify')->willReturnArgument(0);
        $biz['html_helper'] = $htmlHelper;

        $this->goodsMediator = $this->getMockBuilder(ClassroomGoodsMediator::class)
            ->disableOriginalConstructor()
            ->setMethods(['onCreate', 'onUpdateNormalData'])
            ->getMock();
        $biz['goods.mediator.classroom'] = $this->goodsMediator;
        $this->dispatcher = $this->getMockBuilder(EventDispatcherInterface::class)->getMock();
        $biz['dispatcher'] = $this->dispatcher;

        $this->service = $this->getMockBuilder(ClassroomServiceImpl::class)
            ->setConstructorArgs([$biz])
            ->setMethods(['updateClassroomTags', 'changePicture', 'findActiveCoursesByClassroomId'])
            ->getMock();
    }

    /**
     * @dataProvider validTeacherIds
     */
    public function testValidatesAndNormalizesTeacherIds($teacherIds, array $expected)
    {
        $this->assertSame($expected, $this->service->validateTeacherIds($teacherIds, 42));
    }

    public function validTeacherIds()
    {
        return [
            'integer IDs' => [[11, 22], [11, 22]],
            'form strings preserve order' => [['22', '11'], [22, 11]],
            'duplicates preserve first occurrence' => [['22', 11, 22, '11'], [22, 11]],
            'sparse integer keys become a list' => [[2 => '22', 9 => '11'], [22, 11]],
            'empty list' => [[], []],
        ];
    }

    /**
     * @dataProvider malformedTeacherIds
     */
    public function testRejectsMalformedTeacherIdsBeforeUserLookup($teacherIds)
    {
        $this->userService->expects($this->never())->method('findUsersByIds');
        $this->expectNoWrites();

        $this->assertTeacherError(ClassroomException::INVALID_TEACHER_IDS, function () use ($teacherIds) {
            $this->service->validateTeacherIds($teacherIds, 42);
        });
    }

    public function malformedTeacherIds()
    {
        return [
            'reported serialized string' => ["['11']"],
            'JSON encoded list' => ['["11"]'],
            'comma separated string' => ['11,22'],
            'scalar integer' => [11],
            'null' => [null],
            'boolean' => [false],
            'object' => [new \stdClass()],
            'associative array' => [['teacher' => 11]],
            'mixed array keys' => [[11, 'teacher' => 22]],
            'nested list' => [[[11]]],
            'nested object' => [[new \stdClass()]],
            'null element' => [[null]],
            'boolean element' => [[true]],
            'integral float' => [[11.0]],
            'fraction' => [[11.5]],
            'zero' => [[0]],
            'negative integer' => [[-11]],
            'empty element' => [['']],
            'zero string' => [['0']],
            'negative string' => [['-11']],
            'signed string' => [['+11']],
            'decimal string' => [['11.0']],
            'exponent string' => [['11e0']],
            'whitespace string' => [[' 11 ']],
            'non-numeric suffix' => [['11abc']],
            'same-length integer overflow' => [[str_repeat('9', strlen((string) PHP_INT_MAX))]],
            'long integer overflow' => [[((string) PHP_INT_MAX).'0']],
        ];
    }

    public function testRejectsMissingUserEvenWhenClassroomMemberExists()
    {
        unset($this->users[22]);
        $this->expectNoWrites();

        $this->assertTeacherError(ClassroomException::TEACHER_NOT_FOUND, function () {
            $this->service->validateTeacherIds([11, 22], 42);
        });
    }

    public function testRejectsGlobalTeacherWhoIsOnlyAStudentInTheClassroom()
    {
        $this->expectNoWrites();

        $this->assertTeacherError(ClassroomException::NOT_CLASSROOM_TEACHER, function () {
            $this->service->validateTeacherIds([33], 42);
        });
    }

    public function testPreservesHistoricalClassroomTeacherWithoutGlobalTeacherRole()
    {
        $this->assertSame([22], $this->service->validateTeacherIds(['22'], 42));
    }

    public function testRejectsTeacherFromAnotherClassroom()
    {
        $this->expectNoWrites();

        $this->assertTeacherError(ClassroomException::NOT_CLASSROOM_TEACHER, function () {
            $this->service->validateTeacherIds([11], 43);
        });
    }

    public function testNewClassroomCannotImportAnotherClassroomsTeachers()
    {
        $this->expectNoWrites();

        $this->assertTeacherError(ClassroomException::NOT_CLASSROOM_TEACHER, function () {
            $this->service->validateTeacherIds([11]);
        });
    }

    /**
     * @dataProvider rejectedWrites
     */
    public function testRejectsInvalidTeachersBeforeAnyWrite($method, $teacherIds, $expectedCode)
    {
        $this->expectNoWrites();
        $fields = ['title' => 'Changed classroom', 'teacherIds' => $teacherIds];
        if ('updateClassroomInfo' === $method) {
            $fields['tagIds'] = [5];
            $fields['covers'] = $this->covers();
        }

        $this->assertTeacherError($expectedCode, function () use ($method, $fields) {
            if ('addClassroom' === $method) {
                $this->service->addClassroom($fields);
            } else {
                $this->service->{$method}(42, $fields);
            }
        });
    }

    public function rejectedWrites()
    {
        $cases = [
            'serialized list' => ["['11']", ClassroomException::INVALID_TEACHER_IDS],
            'explicit null' => [null, ClassroomException::INVALID_TEACHER_IDS],
            'false' => [false, ClassroomException::INVALID_TEACHER_IDS],
            'empty string' => ['', ClassroomException::INVALID_TEACHER_IDS],
            'missing user' => [[11, 99999], ClassroomException::TEACHER_NOT_FOUND],
            'non-teacher member' => [[33], ClassroomException::NOT_CLASSROOM_TEACHER],
        ];
        $data = [];
        foreach (['addClassroom', 'updateClassroom', 'updateClassroomInfo'] as $method) {
            foreach ($cases as $name => $case) {
                $data[$method.' '.$name] = [$method, $case[0], $case[1]];
            }
        }
        $data['creation with an existing teacher'] = ['addClassroom', [11], ClassroomException::NOT_CLASSROOM_TEACHER];

        return $data;
    }

    /**
     * @dataProvider creationFields
     */
    public function testCreatesClassroomWithEmptyTeachers(array $fields)
    {
        $fields['title'] = 'New classroom';
        $this->classroomDao->expects($this->once())->method('create')
            ->with($this->callback(function ($createdFields) {
                $this->assertSame([], $createdFields['teacherIds']);

                return true;
            }))
            ->willReturnCallback(function ($createdFields) {
                return array_merge(['id' => 42], $createdFields);
            });
        $this->goodsMediator->expects($this->once())->method('onCreate');

        $classroom = $this->service->addClassroom($fields);

        $this->assertSame([], $classroom['teacherIds']);
    }

    public function creationFields()
    {
        return [
            'omitted teachers' => [[]],
            'explicit empty teachers' => [['teacherIds' => []]],
        ];
    }

    /**
     * @dataProvider validTeacherIds
     */
    public function testUpdatesClassroomWithNormalizedTeacherIds($teacherIds, array $expected)
    {
        $this->classroomDao->expects($this->once())->method('update')
            ->with(42, ['teacherIds' => $expected])
            ->willReturn(array_merge($this->classroom, ['teacherIds' => $expected]));

        $classroom = $this->service->updateClassroom(42, ['teacherIds' => $teacherIds]);

        $this->assertSame($expected, $classroom['teacherIds']);
    }

    /**
     * @dataProvider updateMethods
     */
    public function testUnrelatedUpdatePreservesTeachers($method)
    {
        $this->userService->expects($this->never())->method('findUsersByIds');
        $this->classroomDao->expects($this->once())->method('update')
            ->with(42, ['title' => 'Changed classroom'])
            ->willReturn(array_merge($this->classroom, ['title' => 'Changed classroom']));

        $classroom = $this->service->{$method}(42, ['title' => 'Changed classroom']);

        $this->assertSame([11, 22], $classroom['teacherIds']);
        $this->assertSame('Changed classroom', $classroom['title']);
    }

    public function updateMethods()
    {
        return [['updateClassroom'], ['updateClassroomInfo']];
    }

    public function testUpdateClassroomInfoUsesTheSameTeacherValidation()
    {
        $this->service->expects($this->once())->method('updateClassroomTags')->with(42, [5]);
        $this->service->expects($this->once())->method('changePicture')->with(42, $this->covers());
        $this->classroomDao->expects($this->once())->method('update')
            ->with(42, ['teacherIds' => [22, 11]])
            ->willReturn(array_merge($this->classroom, ['teacherIds' => [22, 11]]));

        $classroom = $this->service->updateClassroomInfo(42, [
            'teacherIds' => ['22', '11', 22],
            'tagIds' => [5],
            'covers' => $this->covers(),
        ]);

        $this->assertSame([22, 11], $classroom['teacherIds']);
    }

    /**
     * @dataProvider invalidCourseTeachers
     */
    public function testRejectsInvalidCourseTeachersBeforeChangingMembers(array $teacherIds, $expectedCode)
    {
        $this->useCourseTeachers($teacherIds);
        $this->expectNoWrites();

        $this->assertTeacherError($expectedCode, function () {
            $this->service->updateClassroomTeachers(42);
        });
    }

    public function invalidCourseTeachers()
    {
        return [
            'missing teacher after a valid student member' => [[33, 99999], ClassroomException::TEACHER_NOT_FOUND],
            'serialized ID after a valid student member' => [[33, "['11']"], ClassroomException::INVALID_TEACHER_IDS],
            'zero ID after a valid student member' => [[33, 0], ClassroomException::INVALID_TEACHER_IDS],
            'nested ID after a valid student member' => [[33, [11]], ClassroomException::INVALID_TEACHER_IDS],
        ];
    }

    public function testRejectsMissingCourseTeacherBeforeDeletingPreviousTeachers()
    {
        unset($this->users[22]);
        $this->useCourseTeachers([22]);
        $this->expectNoWrites();

        $this->assertTeacherError(ClassroomException::TEACHER_NOT_FOUND, function () {
            $this->service->updateClassroomTeachers(42);
        });
    }

    public function testCourseTeacherRefreshNormalizesStringsAndDuplicates()
    {
        $this->useCourseTeachers(['22', '11', 22]);
        foreach (['create', 'update', 'delete'] as $method) {
            $this->memberDao->expects($this->never())->method($method);
        }
        $this->classroomDao->expects($this->once())->method('update')
            ->with(42, ['teacherIds' => [22, 11]])
            ->willReturn(array_merge($this->classroom, ['teacherIds' => [22, 11]]));

        $this->service->updateClassroomTeachers(42);
    }

    /**
     * @dataProvider malformedStoredTeachers
     */
    public function testCourseTeacherRefreshReplacesMalformedStoredTeachers($teacherIds)
    {
        $this->classroom['teacherIds'] = $teacherIds;
        $this->useCourseTeachers([11, 22]);
        foreach (['create', 'update', 'delete'] as $method) {
            $this->memberDao->expects($this->never())->method($method);
        }
        $this->classroomDao->expects($this->once())->method('update')
            ->with(42, ['teacherIds' => [11, 22]])
            ->willReturn(array_merge($this->classroom, ['teacherIds' => [11, 22]]));

        $this->service->updateClassroomTeachers(42);
    }

    public function malformedStoredTeachers()
    {
        return [
            'serialized list' => ["['11']"],
            'encoded JSON list' => ['["11","22"]'],
            'scalar ID' => [11],
            'null' => [null],
        ];
    }

    public function testCourseTeacherRefreshCanPromoteAnExistingStudentMember()
    {
        $this->useCourseTeachers([11, 22, 33]);
        $promotedMember = array_merge($this->members[2], ['role' => ['student', 'teacher']]);
        $this->memberDao->expects($this->never())->method('create');
        $this->memberDao->expects($this->never())->method('delete');
        $this->memberDao->expects($this->once())->method('update')
            ->with(103, $promotedMember)
            ->willReturnCallback(function ($id, $member) {
                $this->members[2] = $member;

                return $member;
            });
        $this->classroomDao->expects($this->once())->method('update')
            ->with(42, ['teacherIds' => [11, 22, 33]])
            ->willReturn(array_merge($this->classroom, ['teacherIds' => [11, 22, 33]]));

        $this->service->updateClassroomTeachers(42);
    }

    public function testCourseTeacherRefreshCanAddANewMemberWithoutGlobalTeacherRole()
    {
        $this->users[44] = ['id' => 44, 'roles' => ['ROLE_USER']];
        $this->useCourseTeachers([11, 22, 44]);
        $this->memberDao->expects($this->never())->method('update');
        $this->memberDao->expects($this->never())->method('delete');
        $this->memberDao->expects($this->once())->method('create')
            ->with($this->callback(function ($member) {
                $this->assertSame(42, $member['classroomId']);
                $this->assertSame(44, $member['userId']);
                $this->assertSame(['teacher'], $member['role']);

                return true;
            }))
            ->willReturnCallback(function ($member) {
                $member['id'] = 104;
                $this->members[] = $member;

                return $member;
            });
        $this->classroomDao->expects($this->once())->method('update')
            ->with(42, ['teacherIds' => [11, 22, 44]])
            ->willReturn(array_merge($this->classroom, ['teacherIds' => [11, 22, 44]]));

        $this->service->updateClassroomTeachers(42);
    }

    private function useCourseTeachers(array $teacherIds)
    {
        $this->service->method('findActiveCoursesByClassroomId')->with(42)->willReturn([['id' => 71]]);
        $this->courseMemberService->method('findCourseTeachers')->with(71)->willReturn(array_map(function ($userId) {
            return ['userId' => $userId];
        }, $teacherIds));
    }

    private function expectNoWrites()
    {
        $this->classroomDao->expects($this->never())->method('create');
        $this->classroomDao->expects($this->never())->method('update');
        foreach (['create', 'update', 'delete'] as $method) {
            $this->memberDao->expects($this->never())->method($method);
        }
        $this->service->expects($this->never())->method('updateClassroomTags');
        $this->service->expects($this->never())->method('changePicture');
        $this->goodsMediator->expects($this->never())->method('onCreate');
        $this->goodsMediator->expects($this->never())->method('onUpdateNormalData');
        $this->dispatcher->expects($this->never())->method('dispatch');
    }

    private function assertTeacherError($code, callable $operation)
    {
        try {
            $operation();
            $this->fail('Expected invalid classroom teachers to be rejected.');
        } catch (ClassroomException $exception) {
            $this->assertSame($code, $exception->getCode());
            $this->assertSame(400, (int) $exception->getStatusCode());
            $this->assertNotSame('exception.common_error', $exception->getMessage());
        }
    }

    private function covers()
    {
        return [
            ['id' => 81, 'type' => 'small'],
            ['id' => 82, 'type' => 'middle'],
            ['id' => 83, 'type' => 'large'],
        ];
    }

    private function mockMethods(array $methods)
    {
        return $this->getMockBuilder(\stdClass::class)->setMethods($methods)->getMock();
    }
}
