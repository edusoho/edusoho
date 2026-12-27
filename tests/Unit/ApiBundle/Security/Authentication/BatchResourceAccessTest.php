<?php

namespace Tests\Unit\ApiBundle\Security\Authentication;

use ApiBundle\Api\Exception\ErrorCode;
use ApiBundle\Api\Resource\Classroom\ClassroomStudentBatchAdd;
use ApiBundle\Api\Resource\ClassroomBatchCreate\ClassroomBatchCreate;
use ApiBundle\Api\Resource\FieldFilterFactory;
use ApiBundle\Api\Resource\ResourceProxy;
use ApiBundle\Api\Resource\UserBatchCreate\UserBatchCreate;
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

class BatchResourceAccessTest extends TestCase
{
    public function testSuperAdminCanAccessAllBatchEndpoints()
    {
        foreach ($this->getResourceClasses() as $resourceClass) {
            foreach (['add', 'search', 'remove'] as $method) {
                list($provider, $resource) = $this->createAuthentication(
                    $resourceClass,
                    ['ROLE_USER', 'ROLE_SUPER_ADMIN'],
                    'authenticated'
                );

                $this->assertNull($provider->authenticate($resource, $method));
            }
        }
    }

    public function testNonSuperAdminCannotAccessBatchEndpoints()
    {
        $roleSets = [
            ['ROLE_USER'],
            ['ROLE_USER', 'ROLE_ADMIN'],
            ['ROLE_USER', 'ROLE_TEACHER'],
        ];

        foreach ($this->getResourceClasses() as $resourceClass) {
            foreach (['add', 'search', 'remove'] as $method) {
                foreach ($roleSets as $roles) {
                    list($provider, $resource) = $this->createAuthentication($resourceClass, $roles, 'authenticated');

                    try {
                        $provider->authenticate($resource, $method);
                        $this->fail('Expected permission denied.');
                    } catch (UserException $e) {
                        $this->assertSame(403, (int) $e->getStatusCode());
                        $this->assertSame(UserException::PERMISSION_DENIED, $e->getCode());
                    }
                }
            }
        }
    }

    public function testUnauthenticatedRequestsAreRejected()
    {
        foreach ($this->getResourceClasses() as $resourceClass) {
            foreach (['missing', 'anonymous'] as $tokenType) {
                list($provider, $resource) = $this->createAuthentication($resourceClass, [], $tokenType);

                try {
                    $provider->authenticate($resource, 'add');
                    $this->fail('Expected unauthorized.');
                } catch (UnauthorizedHttpException $e) {
                    $this->assertSame(401, $e->getStatusCode());
                    $this->assertSame(ErrorCode::UNAUTHORIZED, $e->getCode());
                }
            }
        }
    }

    private function getResourceClasses()
    {
        return [
            UserBatchCreate::class,
            ClassroomBatchCreate::class,
            ClassroomStudentBatchAdd::class,
        ];
    }

    private function createAuthentication($resourceClass, array $roles, $tokenType)
    {
        $user = new CurrentUser();
        $user->fromArray([
            'id' => 'authenticated' === $tokenType ? 1 : 0,
            'roles' => $roles,
        ]);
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
