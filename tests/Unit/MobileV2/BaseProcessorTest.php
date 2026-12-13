<?php

namespace Tests\Unit\MobileV2;

use AppBundle\Twig\WebExtension;
use Biz\User\CurrentUser;
use Biz\User\Dao\TokenDao;
use Biz\User\Service\Impl\UserServiceImpl;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Topxia\MobileBundleV2\Controller\MobileBaseController;
use Topxia\MobileBundleV2\Processor\BaseProcessor;

class BaseProcessorTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @dataProvider supportedTokenProvider
     */
    public function testAuthenticationUsesTheMobileTokenInsteadOfAnExistingSession($source, $method, $expires)
    {
        $request = $this->createTokenRequest($source, $method);
        $token = $this->createTokenRecord(['expiredTime' => $expires ? time() + 3600 : 0]);
        $user = $this->createUser();
        list($processor, $controller, $tokenDao) = $this->createAuthenticationProcessor($request, $token, $user);
        $tokenDao->expects($this->once())->method('getByToken')->with('mobile-token');
        $controller->expects($this->once())->method('setCurrentUser')->with(17, $this->identicalTo($request));
        $controller->expects($this->once())->method('getUser');

        $this->assertSame($user, $processor->authenticate());
    }

    public function supportedTokenProvider()
    {
        return [
            'header GET' => ['header', 'GET', true],
            'header POST' => ['header', 'POST', true],
            'query GET' => ['query', 'GET', true],
            'cookie GET' => ['cookie', 'GET', true],
            'cookie POST' => ['cookie', 'POST', true],
            'non-expiring mobile token' => ['header', 'GET', false],
        ];
    }

    /**
     * @dataProvider absentOrMalformedTokenProvider
     */
    public function testAuthenticationRejectsMissingOrMalformedTokensWithoutUsingTheSession($source, $method, $value)
    {
        $request = $this->createTokenRequest($source, $method, $value);
        list($processor, $controller, $tokenDao) = $this->createAuthenticationProcessor($request);
        $tokenDao->expects($this->never())->method('getByToken');
        $controller->expects($this->never())->method('getUserService');
        $controller->expects($this->never())->method('setCurrentUser');
        $controller->expects($this->never())->method('getUser');

        $this->assertNull($processor->authenticate());
    }

    public function absentOrMalformedTokenProvider()
    {
        return [
            'no token' => ['none', 'GET', null],
            'empty header' => ['header', 'GET', ''],
            'array query token' => ['query', 'GET', ['mobile-token']],
            'array cookie token' => ['cookie', 'GET', ['mobile-token']],
            'POST query does not authenticate' => ['query', 'POST', 'mobile-token'],
            'POST body does not authenticate' => ['body', 'POST', 'mobile-token'],
        ];
    }

    /**
     * @dataProvider invalidTokenProvider
     */
    public function testAuthenticationRejectsInvalidTokensWithoutFallingBackToTheSession($tokenFields)
    {
        $request = $this->createTokenRequest('header', 'GET', 'invalid-token');
        // An invalid explicit token must not fall back to a valid token cookie, either.
        $request->cookies->set('token', 'other-valid-token');
        $token = null === $tokenFields ? null : $this->createTokenRecord($tokenFields);
        list($processor, $controller, $tokenDao) = $this->createAuthenticationProcessor($request, $token);
        $tokenDao->expects($this->once())->method('getByToken')->with('invalid-token');
        $controller->expects($this->never())->method('setCurrentUser');
        $controller->expects($this->never())->method('getUser');

        $this->assertNull($processor->authenticate());
    }

    public function invalidTokenProvider()
    {
        return [
            'unknown token' => [null],
            'expired token' => [['expiredTime' => 1]],
            'wrong token type' => [['type' => 'password_reset', 'userId' => 99]],
        ];
    }

    /**
     * @dataProvider invalidTokenUserProvider
     */
    public function testAuthenticationRejectsIneligibleOrMismatchedTokenUsers(array $userFields)
    {
        $request = $this->createTokenRequest('header', 'GET');
        $token = $this->createTokenRecord();
        $user = $this->createUser($userFields);
        list($processor, $controller, $tokenDao) = $this->createAuthenticationProcessor($request, $token, $user);
        $tokenDao->expects($this->once())->method('getByToken')->with('mobile-token');
        $controller->expects($this->once())->method('setCurrentUser')->with(17, $this->identicalTo($request));
        $controller->expects($this->once())->method('getUser');

        $this->assertNull($processor->authenticate());
    }

    public function invalidTokenUserProvider()
    {
        return [
            'missing user becomes anonymous' => [['id' => 0]],
            'locked user' => [['locked' => 1]],
            'destroyed user' => [['destroyed' => 1]],
            'token resolves to a different user' => [['id' => 18]],
            'existing session was not replaced' => [['id' => 99]],
        ];
    }

    public function testPublicTeacherFilterMasksEveryEmailAndPreservesPublicFieldsAndListKeys()
    {
        $teacher = [
            'id' => 17,
            'email' => 'private-teacher@example.test',
            'smallAvatar' => 'public://avatar-small.jpg',
            'mediumAvatar' => 'public://avatar-medium.jpg',
            'largeAvatar' => 'public://avatar-large.jpg',
            'nickname' => 'Course teacher',
            'roles' => ['ROLE_USER', 'ROLE_TEACHER'],
            'locked' => 0,
            'destroyed' => 0,
            'about' => 'Public biography',
            'title' => 'Teacher',
            'verifiedMobile' => '13800138000',
            'password' => 'private-password-hash',
        ];
        $destroyedTeacher = array_merge($teacher, [
            'id' => 18,
            'email' => 'another-private-teacher@example.test',
            'nickname' => 'Former teacher',
            'destroyed' => 1,
        ]);
        $processor = $this->createPublicFilterProcessor();

        $filtered = $processor->filterPublicUsers([17 => $teacher, 18 => $destroyedTeacher]);

        unset($teacher['verifiedMobile'], $teacher['password']);
        $teacher['email'] = '';
        $teacher['smallAvatar'] = 'https://school.example.test/avatar-small.jpg';
        $teacher['mediumAvatar'] = 'https://school.example.test/avatar-medium.jpg';
        $teacher['largeAvatar'] = 'https://school.example.test/avatar-large.jpg';
        $expectedDestroyedTeacher = array_merge($teacher, [
            'id' => 18, 'nickname' => '账号已注销', 'destroyed' => 1,
        ]);
        $this->assertSame([17 => $teacher, 18 => $expectedDestroyedTeacher], $filtered);
        $this->assertNotContains('private-teacher@example.test', json_encode($filtered));
        $this->assertNotContains('another-private-teacher@example.test', json_encode($filtered));
    }

    public function testPublicTeacherFilterProvidesTheLegacyEmptyEmailAndDefaultAvatars()
    {
        $processor = $this->createPublicFilterProcessor();

        $filtered = $processor->filterPublicUsers([[
            'id' => 17, 'nickname' => 'Classroom teacher', 'destroyed' => 0,
            'smallAvatar' => '', 'mediumAvatar' => '', 'largeAvatar' => '',
        ]]);

        $this->assertSame('', $filtered[0]['email']);
        $this->assertSame('Classroom teacher', $filtered[0]['nickname']);
        $this->assertSame('https://school.example.test/avatar.png', $filtered[0]['smallAvatar']);
        $this->assertSame('https://school.example.test/avatar.png', $filtered[0]['mediumAvatar']);
        $this->assertSame('https://school.example.test/avatar-large.png', $filtered[0]['largeAvatar']);
    }

    public function testPublicTeacherFilterAllowsAnEmptyTeacherList()
    {
        $this->assertSame([], $this->createPublicFilterProcessor()->filterPublicUsers([]));
    }

    private function createTokenRequest($source, $method, $value = 'mobile-token')
    {
        $request = Request::create('/mapi_v2/Course/coupon', $method);
        if ('header' === $source) {
            $request->headers->set('token', $value);
        } elseif ('query' === $source) {
            $request->query->set('token', $value);
        } elseif ('cookie' === $source) {
            $request->cookies->set('token', $value);
        } elseif ('body' === $source) {
            $request->request->set('token', $value);
        }

        return $request;
    }

    private function createAuthenticationProcessor(Request $request, $token = null, $resolvedUser = null)
    {
        $tokenDao = $this->getMockBuilder(TokenDao::class)->getMock();
        $tokenDao->method('getByToken')->willReturn($token);
        $userService = $this->getMockBuilder(UserServiceImpl::class)->disableOriginalConstructor()
            ->setMethods(['getUserTokenDao'])->getMock();
        $userService->method('getUserTokenDao')->willReturn($tokenDao);
        $controller = $this->getMockBuilder(MobileBaseController::class)
            ->setMethods(['getUserService', 'getUser', 'setCurrentUser'])->getMock();
        $controller->method('getUserService')->willReturn($userService);
        $currentUser = $this->createUser(['id' => 99, 'roles' => ['ROLE_USER', 'ROLE_ADMIN']]);
        $controller->method('getUser')->willReturnCallback(function () use (&$currentUser) {
            return $currentUser;
        });
        $controller->method('setCurrentUser')->willReturnCallback(function () use (&$currentUser, $resolvedUser) {
            $currentUser = $resolvedUser;
        });

        return [new BaseProcessorSecurityTestDouble($controller, $request), $controller, $tokenDao];
    }

    private function createPublicFilterProcessor()
    {
        $extension = $this->getMockBuilder(WebExtension::class)->disableOriginalConstructor()->setMethods(['getFurl'])->getMock();
        $extension->method('getFurl')->willReturnCallback(function ($path, $default) {
            return 'https://school.example.test/'.('' === $path ? $default : substr($path, strlen('public://')));
        });
        $container = new Container();
        $container->set('web.twig.extension', $extension);
        $controller = $this->getMockBuilder(MobileBaseController::class)->setMethods(['getUser', 'getUserToken'])->getMock();
        $controller->expects($this->never())->method('getUser');
        $controller->expects($this->never())->method('getUserToken');
        $controller->setContainer($container);

        return new BaseProcessorSecurityTestDouble($controller, Request::create('/mapi_v2/Course/getCourse'));
    }

    private function createTokenRecord(array $fields = [])
    {
        return array_merge([
            'id' => 1, 'token' => 'mobile-token', 'type' => 'mobile_login', 'expiredTime' => time() + 3600, 'userId' => 17,
        ], $fields);
    }

    private function createUser(array $fields = [])
    {
        $user = new CurrentUser();

        return $user->fromArray(array_merge(['id' => 17, 'roles' => ['ROLE_USER'], 'locked' => 0, 'destroyed' => 0], $fields));
    }
}

class BaseProcessorSecurityTestDouble extends BaseProcessor
{
    public function __construct(MobileBaseController $controller, Request $request)
    {
        $this->controller = $controller;
        $this->request = $request;
    }

    public function authenticate()
    {
        return $this->getAuthenticatedUser();
    }

    public function filterPublicUsers(array $users)
    {
        return $this->filterUsersFiled($users);
    }
}
