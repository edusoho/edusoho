<?php

namespace Tests\Unit\ApiBundle\EventListener;

use ApiBundle\EventListener\ExceptionListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

class ExceptionListenerTest extends TestCase
{
    public function testRedactsRegistrationRequestBodyFromErrorContext()
    {
        $request = Request::create('/api/registration/1/record', 'POST', [
            'values' => ['name' => 'Alice'],
        ]);

        $parameters = $this->getRequestParameters($request);

        $this->assertSame('[redacted]', $parameters['body']);
    }

    public function testKeepsOtherApiRequestBodyInErrorContext()
    {
        $request = Request::create('/api/courses', 'POST', ['title' => 'Course']);

        $parameters = $this->getRequestParameters($request);

        $this->assertSame(['title' => 'Course'], $parameters['body']);
    }

    /**
     * @dataProvider userBatchCreatePathProvider
     */
    public function testRedactsUserBatchCreateRequestBodyFromErrorContext($path)
    {
        $request = Request::create($path, 'POST', [
            ['nickname' => 'user01', 'initialPassword' => 'Example123!'],
        ]);

        $parameters = $this->getRequestParameters($request);

        $this->assertSame('[redacted]', $parameters['body']);
    }

    public function userBatchCreatePathProvider()
    {
        return [
            'normal' => ['/api/user_batch_create'],
            'trailing slash' => ['/api/user_batch_create/'],
            'repeated slashes' => ['/api//user_batch_create//'],
            'pluralized resource' => ['/api/user_batch_creates'],
            'repeated api prefix' => ['/api/api/user_batch_create'],
            'hyphenated resource' => ['/api/user-batch-create'],
            'camel case resource' => ['/api/userBatchCreate'],
            'extra path segment' => ['/api/user_batch_create/extra'],
        ];
    }

    public function testKeepsUserBatchCreateLikeRequestBodyInErrorContext()
    {
        $body = [['nickname' => 'user01', 'initialPassword' => 'Example123!']];
        $request = Request::create('/api/user_batch_creates_extra', 'POST', $body);

        $parameters = $this->getRequestParameters($request);

        $this->assertSame($body, $parameters['body']);
    }

    public function testRedactsBatchContainerPayloadFromErrorContext()
    {
        $request = Request::create('/api/batch', 'POST', [
            'batch' => '[{"method":"POST","relative_url":"/api/user_batch_create","body":"[{\"initialPassword\":\"Example123!\"}]"}]',
        ]);

        $parameters = $this->getRequestParameters($request);

        $this->assertSame('[redacted]', $parameters['body']['batch']);
    }

    /**
     * @dataProvider certificateRecordKeywordProvider
     */
    public function testRedactsCertificateRecordKeywordFromErrorContext($path, $keywordType, $keyword)
    {
        $query = [
            'status' => 'valid',
            'keywordType' => $keywordType,
            'keyword' => $keyword,
            'offset' => '20',
            'limit' => '10',
        ];
        $request = Request::create($path, 'GET', $query);

        $parameters = $this->getRequestParameters($request);

        $query['keyword'] = '[redacted]';
        $this->assertSame($query, $parameters['query']);
        $this->assertSame($keyword, $request->query->get('keyword'));
    }

    public function certificateRecordKeywordProvider()
    {
        return [
            'list by name' => ['/api/certificates/12/records', 'truename', 'Alice'],
            'list by mobile' => ['/api/certificates/12/records', 'verifiedMobile', '13800000000'],
            'list by email' => ['/api/certificates/12/records', 'email', 'alice@example.com'],
            'trailing slash' => ['/api/certificates/12/records/', 'email', 'alice@example.com'],
            'detail' => ['/api/certificates/12/records/34', 'email', 'alice@example.com'],
            'repeated slash list' => ['/api//certificates/12/records', 'email', 'alice@example.com'],
            'repeated slash detail' => ['/api/certificates//12//records///34//', 'email', 'alice@example.com'],
            'invalid certificate id' => ['/api/certificates/invalid/records', 'email', 'alice@example.com'],
            'invalid keyword' => ['/api/certificates/12/records', 'email', ['alice@example.com']],
        ];
    }

    public function testKeepsCertificateRecordQueryWithoutKeywordInErrorContext()
    {
        $query = ['status' => 'valid', 'offset' => '0', 'limit' => '10'];
        $request = Request::create('/api/certificates/12/records', 'GET', $query);

        $parameters = $this->getRequestParameters($request);

        $this->assertSame($query, $parameters['query']);
    }

    /**
     * @dataProvider otherApiPathProvider
     */
    public function testKeepsOtherApiQueryInErrorContext($path)
    {
        $query = ['keyword' => 'Course', 'limit' => '10'];
        $request = Request::create($path, 'GET', $query);

        $parameters = $this->getRequestParameters($request);

        $this->assertSame($query, $parameters['query']);
    }

    public function otherApiPathProvider()
    {
        return [
            ['/api/courses'],
            ['/api/certificate_records/34'],
            ['/api/certificates'],
            ['/api/certificates/12'],
            ['/api/certificates/12/records_count'],
        ];
    }

    public function testRedactsSensitiveHeadersFromErrorContext()
    {
        $request = Request::create('/api/courses');
        $request->headers->set('Authorization', 'Bearer secret-token');
        $request->headers->set('Cookie', 'PHPSESSID=secret-session');
        $request->headers->set('X-CSRF-Token', 'secret-csrf-token');
        $request->headers->set('X-Auth-Token', 'secret-auth-token');
        $request->headers->set('Access-Token', 'secret-access-token');
        $request->headers->set('Accept', 'application/json');

        $parameters = $this->getRequestParameters($request);

        $this->assertSame(['[redacted]'], $parameters['header']['authorization']);
        $this->assertSame(['[redacted]'], $parameters['header']['cookie']);
        $this->assertSame(['[redacted]'], $parameters['header']['x-csrf-token']);
        $this->assertSame(['[redacted]'], $parameters['header']['x-auth-token']);
        $this->assertSame(['[redacted]'], $parameters['header']['access-token']);
        $this->assertSame(['application/json'], $parameters['header']['accept']);
    }

    private function getRequestParameters(Request $request)
    {
        $listener = new ExceptionListener($this->getMockBuilder(ContainerInterface::class)->getMock());
        $method = new \ReflectionMethod($listener, 'getRequestParameters');
        $method->setAccessible(true);

        return $method->invoke($listener, $request);
    }
}
