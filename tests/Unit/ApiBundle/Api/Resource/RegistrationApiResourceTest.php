<?php

namespace Tests\Unit\ApiBundle\Api\Resource;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Exception\ErrorCode;
use ApiBundle\Api\Resource\Registration\Registration;
use ApiBundle\Api\Resource\RegistrationApiResource;
use ApiBundle\Api\Resource\RegistrationTypeSort\RegistrationTypeSort;
use Biz\Content\Service\FileService;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationService;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class RegistrationApiResourceTest extends TestCase
{
    public function testAcceptsValidSiteToken()
    {
        $resource = $this->createResource(true);

        $resource->validate(new ApiRequest('/api/registration', 'POST', [], [], new HeaderBag([
            'X-CSRF-Token' => 'valid-token',
        ])));

        $this->assertTrue(true);
    }

    public function testRejectsMissingSiteToken()
    {
        $resource = $this->createResource(false);

        try {
            $resource->validate(new ApiRequest('/api/registration', 'POST', [], [], new HeaderBag()));
            $this->fail('Expected invalid CSRF token exception.');
        } catch (AccessDeniedHttpException $e) {
            $this->assertSame(ErrorCode::CSRF_TOKEN_INVALID, $e->getCode());
        }
    }

    public function testRegistrationResponseNormalizesApplyEnabledToBoolean()
    {
        $registrationService = $this->getMockBuilder(RegistrationService::class)->getMock();
        $registrationService->method('getRegistration')->willReturnCallback(function ($id) {
            return [
                'id' => $id,
                'coverFileId' => 0,
                'registeredCount' => 0,
                'applyEnabled' => 1 === (int) $id ? '0' : '1',
            ];
        });
        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service'])
            ->getMock();
        $biz->method('service')->with('Registration:RegistrationService')->willReturn($registrationService);
        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $resource = new Registration($container, $biz);

        $disabled = $resource->get(new ApiRequest('/api/registration/1', 'GET'), 1);
        $enabled = $resource->get(new ApiRequest('/api/registration/2', 'GET'), 2);

        $this->assertFalse($disabled['applyEnabled']);
        $this->assertTrue($enabled['applyEnabled']);
    }

    public function testRegistrationSearchReindexesAndDeduplicatesCoverFileIds()
    {
        $registrations = [
            ['id' => 1, 'coverFileId' => 9516, 'registeredCount' => 0, 'applyEnabled' => '1'],
            ['id' => 2, 'coverFileId' => 0, 'registeredCount' => 0, 'applyEnabled' => '1'],
            ['id' => 3, 'coverFileId' => 9514, 'registeredCount' => 0, 'applyEnabled' => '1'],
            ['id' => 4, 'coverFileId' => 9516, 'registeredCount' => 0, 'applyEnabled' => '1'],
        ];

        $registrationService = $this->getMockBuilder(RegistrationService::class)->getMock();
        $registrationService->method('searchRegistrations')->willReturn($registrations);
        $registrationService->method('countRegistrations')->willReturn(count($registrations));

        $fileService = $this->getMockBuilder(FileService::class)->getMock();
        $fileService->expects($this->once())
            ->method('getFilesByIds')
            ->with([9516, 9514])
            ->willReturn([]);

        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service'])
            ->getMock();
        $biz->method('service')->willReturnCallback(function ($alias) use ($registrationService, $fileService) {
            return 'Registration:RegistrationService' === $alias ? $registrationService : $fileService;
        });

        $resource = new Registration($this->getMockBuilder(ContainerInterface::class)->getMock(), $biz);
        $result = $resource->search(new ApiRequest('/api/registrations', 'GET', [
            'typeCode' => 'jobs',
            'offset' => 0,
            'limit' => 20,
        ]));

        $this->assertSame(4, $result['total']);
    }

    public function testPagingParametersAreNormalized()
    {
        $resource = new TestRegistrationApiResource(
            $this->getMockBuilder(ContainerInterface::class)->getMock(),
            new Biz()
        );

        $this->assertSame([0, 10], $resource->getPaging(new ApiRequest('/api/registrations', 'GET', [
            'offset' => -100,
            'limit' => -50,
        ])));
        $this->assertSame([0, 10], $resource->getPaging(new ApiRequest('/api/registrations', 'GET', [
            'offset' => 'invalid',
            'limit' => 'invalid',
        ])));
        $this->assertSame([20, 100], $resource->getPaging(new ApiRequest('/api/registrations', 'GET', [
            'offset' => 20,
            'limit' => 200,
        ])));
    }

    public function testRejectsNonArrayFormSchema()
    {
        $resource = new Registration($this->createCsrfContainer(true), new Biz());

        try {
            $resource->update(new ApiRequest('/api/registration/1', 'PATCH', [], [
                'formSchema' => 'invalid',
                'schemaHash' => str_repeat('a', 64),
            ], new HeaderBag(['X-CSRF-Token' => 'valid-token'])), 1);
            $this->fail('Expected invalid registration configuration exception.');
        } catch (RegistrationException $e) {
            $this->assertSame(RegistrationException::REGISTRATION_CONFIG_INVALID, $e->getCode());
        }
    }

    public function testRejectsNonArrayTypeCodes()
    {
        $resource = new RegistrationTypeSort($this->createCsrfContainer(true), new Biz());

        try {
            $resource->add(new ApiRequest('/api/registration_type_sort', 'POST', [], [
                'typeCodes' => 'events',
            ], new HeaderBag(['X-CSRF-Token' => 'valid-token'])));
            $this->fail('Expected invalid registration configuration exception.');
        } catch (RegistrationException $e) {
            $this->assertSame(RegistrationException::REGISTRATION_CONFIG_INVALID, $e->getCode());
        }
    }

    private function createResource($valid)
    {
        return new TestRegistrationApiResource($this->createCsrfContainer($valid), new Biz());
    }

    private function createCsrfContainer($valid)
    {
        $tokenManager = $this->getMockBuilder(CsrfTokenManagerInterface::class)->getMock();
        $tokenManager->expects($this->once())
            ->method('isTokenValid')
            ->with($this->callback(function (CsrfToken $token) use ($valid) {
                return 'site' === $token->getId()
                    && ($valid ? 'valid-token' === $token->getValue() : '' === $token->getValue());
            }))
            ->willReturn($valid);

        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $container->method('get')->with('security.csrf.token_manager')->willReturn($tokenManager);

        return $container;
    }
}

class TestRegistrationApiResource extends RegistrationApiResource
{
    public function validate(ApiRequest $request)
    {
        $this->assertCsrfToken($request);
    }

    public function getPaging(ApiRequest $request)
    {
        return $this->getOffsetAndLimit($request);
    }
}
