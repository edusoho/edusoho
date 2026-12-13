<?php

namespace Tests\Unit\AppBundle\Controller;

use AppBundle\Controller\AdminV2\Teach\ClassroomController;
use AppBundle\Controller\Classroom\ClassroomManageController;
use Biz\Classroom\ClassroomException;
use Biz\Classroom\Service\ClassroomService;
use Biz\Contract\Service\ContractService;
use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ClassroomTeacherValidationTest extends TestCase
{
    /**
     * @dataProvider invalidTeacherIds
     */
    public function testSetInfoRejectsTeacherOnlyRequestBeforeUpdatingVipOrContract($teacherIds, $code, $message)
    {
        $fields = ['teacherIds' => $teacherIds];
        $exception = new ClassroomException($code);
        $service = $this->getMockBuilder(ClassroomService::class)->getMock();
        $service->expects($this->once())->method('updateClassroomInfo')
            ->with(23, $this->identicalTo(array_merge($fields, ['service' => [], 'tagIds' => []])))
            ->will($this->throwException($exception));
        $controller = $this->createManageController($service);
        $controller->expects($this->never())->method('isPluginInstalled');
        $controller->expects($this->never())->method('setVipRight');
        $controller->expects($this->never())->method('createService');
        $controller->expects($this->once())->method('trans')->with($exception->getMessage())->willReturn($message);
        $request = Request::create('/classroom/23/manage/set_info', 'POST', $fields);
        $this->assertFalse($request->isXmlHttpRequest());

        $response = $controller->setInfoAction($request, 23);

        $this->assertTeacherError($response, $code, $message);
    }

    /**
     * @dataProvider validTeacherFields
     */
    public function testSetInfoPreservesValidAndOmittedTeacherIds($teacherFields)
    {
        $fields = array_merge(['title' => '班级', 'expiryMode' => 'forever'], $teacherFields);
        $service = $this->getMockBuilder(ClassroomService::class)->getMock();
        $service->expects($this->once())->method('updateClassroomInfo')
            ->with(23, $this->identicalTo(array_merge($fields, ['service' => [], 'tagIds' => [], 'expiryValue' => 0])));
        $contractService = $this->getMockBuilder(ContractService::class)->getMock();
        $contractService->expects($this->once())->method('unRelateContract')->with('classroom_23');
        $controller = $this->createManageController($service);
        $controller->expects($this->once())->method('isPluginInstalled')->with('Vip')->willReturn(false);
        $controller->expects($this->once())->method('createService')->with('Contract:ContractService')->willReturn($contractService);

        $response = $controller->setInfoAction(Request::create('/classroom/23/manage/set_info', 'POST', $fields), 23);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue(json_decode($response->getContent(), true));
    }

    /**
     * @dataProvider invalidTeacherIds
     */
    public function testTeachersRejectsInvalidIdsBeforeChangingHeadTeacher($teacherIds, $code, $message)
    {
        $exception = new ClassroomException($code);
        $service = $this->getMockBuilder(ClassroomService::class)->getMock();
        $service->expects($this->once())->method('validateTeacherIds')
            ->with($this->identicalTo($teacherIds), 23)
            ->will($this->throwException($exception));
        $service->expects($this->never())->method('addHeadTeacher');
        $service->expects($this->never())->method('updateClassroom');
        $service->expects($this->never())->method('findTeachers');
        $controller = $this->createManageController($service);
        $controller->expects($this->never())->method('setFlashMessage');
        $controller->expects($this->never())->method('render');
        $controller->expects($this->once())->method('trans')->with($exception->getMessage())->willReturn($message);
        $request = Request::create('/classroom/23/manage/teachers', 'POST', ['teacherIds' => $teacherIds, 'headTeacherId' => 9]);
        $this->assertFalse($request->isXmlHttpRequest());

        $response = $controller->teachersAction($request, 23);

        $this->assertTeacherError($response, $code, $message);
    }

    /**
     * @dataProvider validTeacherFields
     */
    public function testTeachersPreservesValidSelectionAndHeadTeacherOnlyChanges($teacherFields)
    {
        $service = $this->getMockBuilder(ClassroomService::class)->getMock();
        $expectedFields = [];
        if (array_key_exists('teacherIds', $teacherFields)) {
            $expectedFields['teacherIds'] = array_map('intval', $teacherFields['teacherIds']);
            $service->expects($this->once())->method('validateTeacherIds')
                ->with($this->identicalTo($teacherFields['teacherIds']), 23)
                ->willReturn($expectedFields['teacherIds']);
        } else {
            $service->expects($this->never())->method('validateTeacherIds');
        }
        $expectedFields['headTeacherId'] = 9;
        $service->expects($this->once())->method('addHeadTeacher')->with(23, 9);
        $service->expects($this->once())->method('updateClassroom')
            ->with(23, $this->identicalTo($expectedFields))
            ->willReturn(['id' => 23, 'headTeacherId' => 9]);
        $service->expects($this->once())->method('findTeachers')->with(23)->willReturn([]);
        $userService = $this->getMockBuilder(UserService::class)->getMock();
        $userService->expects($this->once())->method('findUsersByIds')->with([])->willReturn([]);
        $userService->expects($this->once())->method('getUser')->with(9)->willReturn(['id' => 9]);
        $controller = $this->createManageController($service);
        $controller->method('getUserService')->willReturn($userService);
        $controller->expects($this->once())->method('setFlashMessage')->with('success', 'site.save.success');
        $rendered = new Response('teachers');
        $controller->expects($this->once())->method('render')->with('classroom-manage/teachers.html.twig')->willReturn($rendered);
        $request = Request::create('/classroom/23/manage/teachers', 'POST', array_merge($teacherFields, ['headTeacherId' => 9]));

        $this->assertSame($rendered, $controller->teachersAction($request, 23));
    }

    /**
     * @dataProvider invalidTeacherIds
     */
    public function testCreatePreservesInvalidIdsForValidationAndReturnsError($teacherIds, $code, $message)
    {
        $fields = ['title' => '班级', 'orgCode' => '1.', 'teacherIds' => $teacherIds];
        $exception = new ClassroomException($code);
        $service = $this->getMockBuilder(ClassroomService::class)->getMock();
        $service->expects($this->once())->method('addClassroom')
            ->with($this->identicalTo($fields))
            ->will($this->throwException($exception));
        $controller = $this->createAdminController($service);
        $controller->expects($this->never())->method('generateUrl');
        $controller->expects($this->never())->method('render');
        $controller->expects($this->never())->method('setFlashMessage');
        $controller->expects($this->once())->method('trans')->with($exception->getMessage())->willReturn($message);
        $request = Request::create('/admin-v2/classroom/create', 'POST', array_merge($fields, ['creator' => 999]));
        $this->assertFalse($request->isXmlHttpRequest());

        $response = $controller->createAction($request);

        $this->assertTeacherError($response, $code, $message);
    }

    /**
     * @dataProvider newClassroomTeacherFields
     */
    public function testCreatePreservesEmptyOrOmittedTeacherIdsAndRedirects($teacherFields)
    {
        $fields = array_merge(['title' => '班级', 'orgCode' => '1.'], $teacherFields);
        $service = $this->getMockBuilder(ClassroomService::class)->getMock();
        $service->expects($this->once())->method('addClassroom')
            ->with($this->identicalTo($fields))
            ->willReturn(['id' => 23]);
        $controller = $this->createAdminController($service);
        $controller->expects($this->once())->method('generateUrl')
            ->with('classroom_manage', ['id' => 23])
            ->willReturn('/classroom/23/manage');
        $request = Request::create('/admin-v2/classroom/create', 'POST', array_merge($fields, ['creator' => 999]));

        $response = $controller->createAction($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/classroom/23/manage', $response->getTargetUrl());
    }

    /**
     * @dataProvider nonValidationExceptions
     */
    public function testActionsRethrowNonValidationExceptions($action, $serviceMethod, $code)
    {
        $exception = new ClassroomException($code);
        $service = $this->getMockBuilder(ClassroomService::class)->getMock();
        $service->expects($this->once())->method($serviceMethod)->will($this->throwException($exception));
        $controller = 'createAction' === $action ? $this->createAdminController($service) : $this->createManageController($service);
        $controller->expects($this->never())->method('trans');
        $request = Request::create('/', 'POST', ['title' => '班级', 'expiryMode' => 'forever', 'teacherIds' => ['3']]);

        try {
            $controller->$action($request, 23);
            $this->fail('Expected the original non-validation exception.');
        } catch (ClassroomException $e) {
            $this->assertSame($exception, $e);
        }
    }

    public function invalidTeacherIds()
    {
        return [
            'serialized array' => ["['1']", ClassroomException::INVALID_TEACHER_IDS, 'teacherIds 格式错误，请传入由正整数讲师 ID 组成的数组，不要传入 JSON 字符串'],
            'explicit null' => [null, ClassroomException::INVALID_TEACHER_IDS, 'teacherIds 格式错误，请传入由正整数讲师 ID 组成的数组，不要传入 JSON 字符串'],
            'unknown teacher' => [[999], ClassroomException::TEACHER_NOT_FOUND, 'teacherIds 中包含不存在的讲师，请检查讲师 ID'],
            'unrelated teacher' => [[3], ClassroomException::NOT_CLASSROOM_TEACHER, 'teacherIds 中包含非本班级课程讲师，班级讲师必须通过添加课程关联'],
        ];
    }

    public function validTeacherFields()
    {
        return [
            'existing selection' => [['teacherIds' => ['3', '4']]],
            'empty selection' => [['teacherIds' => []]],
            'omitted selection' => [[]],
        ];
    }

    public function newClassroomTeacherFields()
    {
        return [
            'empty selection' => [['teacherIds' => []]],
            'omitted selection' => [[]],
        ];
    }

    public function nonValidationExceptions()
    {
        return [
            'edit permission error' => ['setInfoAction', 'updateClassroomInfo', ClassroomException::FORBIDDEN_MANAGE_CLASSROOM],
            'edit internal error' => ['setInfoAction', 'updateClassroomInfo', ClassroomException::CHAIN_NOT_REGISTERED],
            'teachers permission error' => ['teachersAction', 'validateTeacherIds', ClassroomException::FORBIDDEN_MANAGE_CLASSROOM],
            'teachers internal error' => ['teachersAction', 'validateTeacherIds', ClassroomException::CHAIN_NOT_REGISTERED],
            'create permission error' => ['createAction', 'addClassroom', ClassroomException::FORBIDDEN_MANAGE_CLASSROOM],
            'create internal error' => ['createAction', 'addClassroom', ClassroomException::CHAIN_NOT_REGISTERED],
        ];
    }

    private function createManageController($service)
    {
        $service->expects($this->once())->method('tryManageClassroom')->with(23);
        $service->method('getClassroom')->willReturn(['id' => 23, 'headTeacherId' => 9]);
        $controller = $this->getMockBuilder(ClassroomManageController::class)
            ->setMethods(['getClassroomService', 'getUserService', 'createService', 'isPluginInstalled', 'setVipRight', 'setFlashMessage', 'render', 'trans'])
            ->getMock();
        $controller->method('getClassroomService')->willReturn($service);

        return $controller;
    }

    private function createAdminController($service)
    {
        $service->expects($this->once())->method('findClassroomByTitle')->with('班级')->willReturn(null);
        $user = $this->getMockBuilder(CurrentUser::class)->setMethods(['isLogin', 'isAdmin'])->getMock();
        $user->method('isLogin')->willReturn(true);
        $user->method('isAdmin')->willReturn(true);
        $controller = $this->getMockBuilder(ClassroomController::class)
            ->setMethods(['getClassroomService', 'getUser', 'generateUrl', 'render', 'setFlashMessage', 'trans'])
            ->getMock();
        $controller->method('getClassroomService')->willReturn($service);
        $controller->method('getUser')->willReturn($user);

        return $controller;
    }

    private function assertTeacherError(Response $response, $code, $message)
    {
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame(['error' => ['message' => $message, 'code' => $code]], json_decode($response->getContent(), true));
    }
}
