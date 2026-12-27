<?php

namespace Tests\Unit\ApiBundle\Api;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\PathParser;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

class PathParserTest extends \PHPUnit_Framework_TestCase
{
    public function testParseWithOneLevel()
    {
        $parser = new PathParser();
        $request = new ApiRequest('/courses/1', 'GET');
        $pathMeta = $parser->parse($request);

        $this->assertEquals('ApiBundle\Api\Resource\Course\Course', $pathMeta->getResourceClassName());
        $this->assertEquals(array(1), $pathMeta->getSlugs());
        $this->assertEquals('get', $pathMeta->getResMethod());
    }

    public function testParseWithTwoLevel()
    {
        $parser = new PathParser();
        $request = new ApiRequest('/courses/1/reviews/2', 'PATCH');
        $pathMeta = $parser->parse($request);

        $this->assertEquals('ApiBundle\Api\Resource\Course\CourseReview', $pathMeta->getResourceClassName());
        $this->assertEquals(array(1, 2), $pathMeta->getSlugs());
        $this->assertEquals('update', $pathMeta->getResMethod());
    }

    public function testParseWithThreeLevel()
    {
        $parser = new PathParser();
        $request = new ApiRequest('/courses/1/threads/2/posts/3', 'DELETE');
        $pathMeta = $parser->parse($request);

        $this->assertEquals('ApiBundle\\Api\\Resource\\Course\\CourseThreadPost', $pathMeta->getResourceClassName());
        $this->assertEquals(array(1, 2, 3), $pathMeta->getSlugs());
        $this->assertEquals('remove', $pathMeta->getResMethod());
    }

    public function testParseAdminDataDataset()
    {
        $parser = new PathParser();
        $request = new ApiRequest('/api/admin_data/users', 'GET');
        $pathMeta = $parser->parse($request);

        $this->assertEquals('ApiBundle\\Api\\Resource\\AdminDatum\\AdminDatum', $pathMeta->getResourceClassName());
        $this->assertEquals(['users'], $pathMeta->getSlugs());
        $this->assertEquals('get', $pathMeta->getResMethod());
    }

    public function testParseRejectsUnsupportedSingleResourceMethod()
    {
        $parser = new PathParser();
        $request = new ApiRequest('/api/admin_data/users', 'POST');
        $pathMeta = $parser->parse($request);

        try {
            $pathMeta->getResMethod();
            $this->fail('Expected unsupported method to throw an exception.');
        } catch (MethodNotAllowedHttpException $exception) {
            $this->assertEquals(405, $exception->getStatusCode());
            $this->assertEquals(12, $exception->getCode());
            $this->assertEquals('exception.common_not_allowed_method', $exception->getMessage());
            $this->assertEquals('GET, PATCH, PUT, DELETE', $exception->getHeaders()['Allow']);
        }
    }

    public function testParseWithPluginResourceName()
    {
        $parser = new PathParser();
        $request = new ApiRequest('/plugins/vip/vip_levels', 'GET');
        $pathMeta = $parser->parse($request);

        $this->assertEquals('VipPlugin\\Api\\Resource\\VipLevel\\VipLevel', $pathMeta->getResourceClassName());
        $this->assertEquals(array(), $pathMeta->getSlugs());
        $this->assertEquals('search', $pathMeta->getResMethod());
    }

    public function testParseWithPluginResourceNameTwoLevel()
    {
        $parser = new PathParser();
        $request = new ApiRequest('/plugins/vip/vip_levels/1/members', 'GET');
        $pathMeta = $parser->parse($request);

        $this->assertEquals('VipPlugin\\Api\\Resource\\VipLevel\\VipLevelMember', $pathMeta->getResourceClassName());
        $this->assertEquals(array(1), $pathMeta->getSlugs());
        $this->assertEquals('search', $pathMeta->getResMethod());
    }

    public function testParseRegistrationRoutes()
    {
        $routes = [
            ['GET', '/api/registration_setting', 'RegistrationSetting\\RegistrationSetting', 'search', []],
            ['POST', '/api/registration_setting', 'RegistrationSetting\\RegistrationSetting', 'add', []],
            ['GET', '/api/registration_types', 'RegistrationType\\RegistrationType', 'search', []],
            ['POST', '/api/registration_type', 'RegistrationType\\RegistrationType', 'add', []],
            ['PATCH', '/api/registration_type/jobs', 'RegistrationType\\RegistrationType', 'update', ['jobs']],
            ['POST', '/api/registration_type_sort', 'RegistrationTypeSort\\RegistrationTypeSort', 'add', []],
            ['GET', '/api/registrations', 'Registration\\Registration', 'search', []],
            ['PATCH', '/api/registration/1', 'Registration\\Registration', 'update', [1]],
            ['POST', '/api/registration/1/publish', 'Registration\\RegistrationPublish', 'add', [1]],
            ['POST', '/api/registration/1/offline', 'Registration\\RegistrationOffline', 'add', [1]],
            ['POST', '/api/registration/1/file_finish', 'Registration\\RegistrationFileFinish', 'add', [1]],
            ['POST', '/api/registration/1/record', 'Registration\\RegistrationRecord', 'add', [1]],
            ['GET', '/api/registration_records', 'RegistrationRecord\\RegistrationRecord', 'search', []],
            ['GET', '/api/registration_record/REG-260819-000001', 'RegistrationRecord\\RegistrationRecord', 'get', ['REG-260819-000001']],
            ['GET', '/api/registration_record/REG-260819-000001/file/resume', 'RegistrationRecord\\RegistrationRecordFile', 'get', ['REG-260819-000001', 'resume']],
            ['POST', '/api/registration_record_export', 'RegistrationRecordExport\\RegistrationRecordExport', 'add', []],
            ['GET', '/api/registration_record_export/token', 'RegistrationRecordExport\\RegistrationRecordExport', 'get', ['token']],
            ['GET', '/api/registration_record_export_download/token', 'RegistrationRecordExportDownload\\RegistrationRecordExportDownload', 'get', ['token']],
        ];

        $parser = new PathParser();
        foreach ($routes as $route) {
            list($method, $path, $resource, $resourceMethod, $slugs) = $route;
            $pathMeta = $parser->parse(new ApiRequest($path, $method));

            $this->assertEquals('ApiBundle\\Api\\Resource\\'.$resource, $pathMeta->getResourceClassName());
            $this->assertEquals($resourceMethod, $pathMeta->getResMethod());
            $this->assertEquals($slugs, $pathMeta->getSlugs());
        }
    }

    public function testParseBatchRoutes()
    {
        $routes = [
            ['POST', '/api/user_batch_create', 'UserBatchCreate\\UserBatchCreate', 'add', []],
            ['POST', '/api/classroom_batch_create', 'ClassroomBatchCreate\\ClassroomBatchCreate', 'add', []],
            ['POST', '/api/classrooms/2001/student_batch_add', 'Classroom\\ClassroomStudentBatchAdd', 'add', ['2001']],
            ['GET', '/api/user_batch_create', 'UserBatchCreate\\UserBatchCreate', 'search', []],
            ['DELETE', '/api/classroom_batch_create', 'ClassroomBatchCreate\\ClassroomBatchCreate', 'remove', []],
            ['GET', '/api/classrooms/2001/student_batch_add', 'Classroom\\ClassroomStudentBatchAdd', 'search', ['2001']],
        ];

        $parser = new PathParser();
        foreach ($routes as $route) {
            list($method, $path, $resource, $resourceMethod, $slugs) = $route;
            $pathMeta = $parser->parse(new ApiRequest($path, $method));

            $this->assertEquals('ApiBundle\\Api\\Resource\\'.$resource, $pathMeta->getResourceClassName());
            $this->assertEquals($resourceMethod, $pathMeta->getResMethod());
            $this->assertEquals($slugs, $pathMeta->getSlugs());
        }
    }

    /**
     * @dataProvider unsupportedBatchMethodProvider
     */
    public function testRejectsUnsupportedBatchMethods($method, $path)
    {
        $parser = new PathParser();
        $pathMeta = $parser->parse(new ApiRequest($path, $method));

        try {
            $pathMeta->getResMethod();
            $this->fail('Expected method not allowed.');
        } catch (MethodNotAllowedHttpException $exception) {
            $this->assertEquals(405, $exception->getStatusCode());
            $this->assertEquals(12, $exception->getCode());
        }
    }

    public function unsupportedBatchMethodProvider()
    {
        return [
            ['PUT', '/api/user_batch_create'],
            ['PATCH', '/api/user_batch_create'],
            ['PUT', '/api/classroom_batch_create'],
            ['PATCH', '/api/classroom_batch_create'],
            ['PUT', '/api/classrooms/2001/student_batch_add'],
            ['PATCH', '/api/classrooms/2001/student_batch_add'],
        ];
    }

    /**
     * @expectedException \Biz\Common\CommonException
     */
    public function testParseWithException()
    {
        $parser = new PathParser();
        $request = new ApiRequest('/', 'GET');
        $pathMeta = $parser->parse($request);
        $pathMeta->getResourceClassName();
    }
}
