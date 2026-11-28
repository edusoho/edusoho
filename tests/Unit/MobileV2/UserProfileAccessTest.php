<?php

namespace Tests\Unit\MobileV2;

use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use Codeages\Biz\Pay\Service\AccountService;
use Symfony\Component\HttpFoundation\Request;
use Topxia\MobileBundleV2\Controller\MobileBaseController;
use Topxia\MobileBundleV2\Processor\Impl\UserProcessorImpl;

class UserProfileAccessTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @dataProvider deniedProfiles
     */
    public function testDeniedBeforeReadingProfile($token, $tokenRecord, $currentUser, $parameters, $expectedError)
    {
        $processor = $this->createProcessor($token, $tokenRecord, $currentUser, $parameters);
        $processor->controller->expects($this->never())->method('getUserService');
        $result = $processor->getUserInfo();
        $this->assertSame($expectedError, $result['error']['name']);
    }

    public function deniedProfiles()
    {
        return [
            'no mobile credential' => ['', null, ['id' => 1], [], 'not_login'],
            'invalid mobile credential' => ['mobile', null, ['id' => 1], [], 'not_login'],
            'user mismatch' => ['mobile', ['userId' => 1], ['id' => 2], [], 'not_login'],
            'account locked' => ['mobile', ['userId' => 1], ['id' => 1, 'locked' => 1], [], 'not_login'],
            'account destroyed' => ['mobile', ['userId' => 1], ['id' => 1, 'destroyed' => 1], [], 'not_login'],
            'other profile' => ['mobile', ['userId' => 1], ['id' => 1], ['userId' => 2], 'access_denied'],
            'invalid profile ID' => ['mobile', ['userId' => 1], ['id' => 1], ['userId' => 0], 'error'],
        ];
    }

    /**
     * @dataProvider ownProfiles
     */
    public function testOwnProfileUsesTheExistingResponseFilter($parameters)
    {
        $processor = $this->createProcessor('mobile', ['userId' => 1], ['id' => 1], $parameters);
        $service = $this->createMock(UserService::class);
        $service->expects($this->once())->method('getUser')->with(1)->willReturn(['id' => 1]);
        $service->expects($this->once())->method('getUserProfile')->with(1)->willReturn(['signature' => 'intro']);
        $processor->controller->method('getUserService')->willReturn($service);
        $account = $this->createMock(AccountService::class);
        $account->method('isPayPasswordSetted')->with(1)->willReturn(false);
        $processor->method('getAccountService')->willReturn($account);
        $processor->controller->expects($this->once())->method('filterUser')
            ->with(['id' => 1, 'havePayPassword' => -1, 'signature' => 'intro'])->willReturn(['id' => 1]);
        $this->assertSame(['id' => 1], $processor->getUserInfo());
    }

    public function ownProfiles()
    {
        return [[[]], [['userId' => '1']]];
    }

    private function createProcessor($token, $tokenRecord, $currentUser, $parameters)
    {
        $processor = $this->getMockBuilder(UserProcessorImpl::class)
            ->disableOriginalConstructor()->setMethods(['getAccountService'])->getMock();
        $processor->request = new Request($parameters);
        $processor->controller = $this->createMock(MobileBaseController::class);
        $processor->controller->method('getToken')->willReturn($token);
        $processor->controller->method('getUserToken')->willReturn($tokenRecord);
        $processor->controller->method('getUser')->willReturn((new CurrentUser())->fromArray($currentUser));

        return $processor;
    }
}
