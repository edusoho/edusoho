<?php

namespace Tests\Unit\ApiBundle\Security\Authentication;

use ApiBundle\Api\Exception\ErrorCode;
use ApiBundle\Api\Resource\Certificate\CertificateRecord;
use ApiBundle\Api\Resource\CertificateRecord\CertificateRecord as PublicCertificateRecord;
use ApiBundle\Api\Resource\FieldFilterFactory;
use ApiBundle\Api\Resource\ResourceProxy;
use ApiBundle\Security\Authentication\DefaultResourceAuthenticationProvider;
use Biz\User\CurrentUser;
use Biz\User\UserException;
use Codeages\Biz\Framework\Context\Biz;
use Doctrine\Common\Annotations\AnnotationReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\AnonymousToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

class DefaultResourceAuthenticationProviderTest extends TestCase
{
    /**
     * @dataProvider administratorProvider
     */
    public function testAdministratorsCanAccessCertificateRecords($method, array $roles)
    {
        list($provider, $resource) = $this->createAuthentication(CertificateRecord::class, $roles, 'authenticated');

        $this->assertNull($provider->authenticate($resource, $method));
    }

    public function administratorProvider()
    {
        return [
            'administrator list' => ['search', ['ROLE_USER', 'ROLE_ADMIN']],
            'administrator detail' => ['get', ['ROLE_USER', 'ROLE_ADMIN']],
            'super administrator list' => ['search', ['ROLE_USER', 'ROLE_SUPER_ADMIN']],
            'super administrator detail' => ['get', ['ROLE_USER', 'ROLE_SUPER_ADMIN']],
        ];
    }

    /**
     * @dataProvider nonAdministratorProvider
     */
    public function testNonAdministratorsCannotAccessCertificateRecords($method, array $roles)
    {
        list($provider, $resource) = $this->createAuthentication(CertificateRecord::class, $roles, 'authenticated');

        try {
            $provider->authenticate($resource, $method);
            $this->fail('Expected certificate records to require an administrator role.');
        } catch (UserException $exception) {
            $this->assertEquals(403, $exception->getStatusCode());
            $this->assertSame(UserException::PERMISSION_DENIED, $exception->getCode());
        }
    }

    public function nonAdministratorProvider()
    {
        return [
            'teacher list' => ['search', ['ROLE_USER', 'ROLE_TEACHER']],
            'teacher detail' => ['get', ['ROLE_USER', 'ROLE_TEACHER']],
            'student list' => ['search', ['ROLE_USER']],
            'student detail' => ['get', ['ROLE_USER']],
        ];
    }

    /**
     * @dataProvider unauthenticatedProvider
     */
    public function testUnauthenticatedCertificateRequestsReturnUnauthorized($method, $tokenType)
    {
        list($provider, $resource) = $this->createAuthentication(CertificateRecord::class, [], $tokenType);

        try {
            $provider->authenticate($resource, $method);
            $this->fail('Expected certificate records to require authentication.');
        } catch (UnauthorizedHttpException $exception) {
            $this->assertSame(401, $exception->getStatusCode());
            $this->assertSame(ErrorCode::UNAUTHORIZED, $exception->getCode());
        }
    }

    public function unauthenticatedProvider()
    {
        return [
            'missing token list' => ['search', 'missing'],
            'missing token detail' => ['get', 'missing'],
            'anonymous token list' => ['search', 'anonymous'],
            'anonymous token detail' => ['get', 'anonymous'],
        ];
    }

    /**
     * @dataProvider publicCertificateRecordProvider
     */
    public function testExistingPublicCertificateRecordDoesNotRequireAuthentication($tokenType)
    {
        list($provider, $resource) = $this->createAuthentication(PublicCertificateRecord::class, ['ROLE_USER'], $tokenType);

        $this->assertNull($provider->authenticate($resource, 'get'));
    }

    public function publicCertificateRecordProvider()
    {
        return [
            ['missing'],
            ['anonymous'],
            ['authenticated'],
        ];
    }

    private function createAuthentication($resourceClass, array $roles, $tokenType)
    {
        $user = new CurrentUser();
        $user->fromArray(['id' => 'authenticated' === $tokenType ? 1 : 0, 'roles' => $roles]);
        $biz = new Biz();
        $biz['user'] = $user;

        $tokenStorage = new TokenStorage();
        if ('authenticated' === $tokenType) {
            $tokenStorage->setToken(new UsernamePasswordToken($user, 'password', 'api', $roles));
        } elseif ('anonymous' === $tokenType) {
            $tokenStorage->setToken(new AnonymousToken('secret', $user));
        }

        $reader = new AnnotationReader();
        $container = new Container();
        $container->set('annotation_reader', $reader);
        $container->set('security.token_storage', $tokenStorage);
        $container->set('biz', $biz);

        return [
            new DefaultResourceAuthenticationProvider($container),
            new ResourceProxy(new FieldFilterFactory($reader), new $resourceClass($container, $biz)),
        ];
    }
}
