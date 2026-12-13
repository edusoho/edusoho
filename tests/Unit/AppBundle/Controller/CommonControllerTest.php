<?php

namespace Tests\Unit\AppBundle\Controller;

use AppBundle\Controller\CommonController;
use Biz\User\CurrentUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class CommonControllerTest extends TestCase
{
    public function testMobileQrcodeMarksTokenAsQrcodeClient()
    {
        $currentUser = new CurrentUser();
        $currentUser->fromArray([
            'id' => 6,
            'nickname' => 'test-user',
            'email' => 'test@example.com',
            'roles' => ['ROLE_USER'],
        ]);
        $tokenService = new FakeTokenService();
        $controller = new TestableCommonController($currentUser, $tokenService);

        $response = $controller->mobileQrcodeAction(Request::create('https://example.com/mobile/qrcode'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertSame('mobile_login', $tokenService->type);
        $this->assertSame([
            'userId' => 6,
            'duration' => 3600 * 24 * 30,
            'times' => 1,
            'data' => ['client' => 'qrcode'],
        ], $tokenService->fields);
    }
}

class TestableCommonController extends CommonController
{
    private $currentUser;
    private $tokenService;

    public function __construct(CurrentUser $currentUser, $tokenService)
    {
        $this->currentUser = $currentUser;
        $this->tokenService = $tokenService;
    }

    protected function getCurrentUser()
    {
        return $this->currentUser;
    }

    protected function getTokenService()
    {
        return $this->tokenService;
    }
}

class FakeTokenService
{
    public $type;
    public $fields;

    public function makeToken($type, array $fields)
    {
        $this->type = $type;
        $this->fields = $fields;

        return ['token' => 'qrcode-token'];
    }
}
