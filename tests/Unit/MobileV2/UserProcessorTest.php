<?php

namespace Tests\Unit\MobileV2;

use Biz\User\CurrentUser;
use Biz\User\Service\MessageService;
use Biz\User\Service\UserService;
use Codeages\Biz\Pay\Service\AccountService;
use Symfony\Component\HttpFoundation\Request;
use Topxia\MobileBundleV2\Controller\MobileBaseController;
use Topxia\MobileBundleV2\Processor\Impl\UserProcessorImpl;

class UserProcessorTest extends \PHPUnit_Framework_TestCase
{
    public function testConversationRequiresAuthenticationBeforeQuerying()
    {
        $processor = $this->createProcessor(['fromId' => 20, 'toId' => 10], null);
        $processor->expects($this->never())->method('getMessageService');
        $processor->controller->expects($this->never())->method('getUserService');

        $this->assertSame([
            'error' => ['name' => 'not_login', 'message' => '您尚未登录！'],
        ], $processor->getConversationIdByFromIdAndToId());
    }

    public function testConversationRejectsReplacingBothParticipantsBeforeQuerying()
    {
        $processor = $this->createProcessor(['fromId' => 20, 'toId' => 30]);
        $processor->expects($this->never())->method('getMessageService');
        $processor->controller->expects($this->never())->method('getUserService');

        $this->assertAccessDenied($processor->getConversationIdByFromIdAndToId());
    }

    /**
     * @dataProvider invalidParticipantProvider
     */
    public function testConversationRejectsInvalidParticipantIds($fromId, $toId)
    {
        $processor = $this->createProcessor(['fromId' => $fromId, 'toId' => $toId]);
        $processor->expects($this->never())->method('getMessageService');
        $processor->controller->expects($this->never())->method('getUserService');

        $this->assertSame([
            'error' => ['name' => 'error', 'message' => '用户参数错误'],
        ], $processor->getConversationIdByFromIdAndToId());
    }

    public function invalidParticipantProvider()
    {
        return [
            'missing sender' => [null, 10],
            'zero recipient' => [10, 0],
            'negative sender' => [-20, 10],
            'array sender' => [[20], 10],
            'non-numeric recipient' => [10, '20-other'],
        ];
    }

    /**
     * @dataProvider authorizedParticipantProvider
     */
    public function testConversationUsesCurrentUsersCopyAndReturnsOnlyNecessaryFields($fromId, $toId)
    {
        $processor = $this->createProcessor(['fromId' => $fromId, 'toId' => $toId]);
        $this->expectConversation($processor, [
            'id' => '101',
            'fromId' => '20',
            'toId' => '10',
            'latestMessageContent' => 'private message content',
            'latestMessageUserId' => 20,
            'latestMessageTime' => 1234567890,
            'messageNum' => 8,
            'unreadNum' => 3,
        ]);
        $this->expectOtherUser($processor, [
            'id' => 20,
            'nickname' => '对话用户',
            'destroyed' => 0,
            'email' => 'private@example.com',
        ]);

        $this->assertSame([
            'id' => '101',
            'fromId' => '20',
            'toId' => '10',
            'fromUserName' => '对话用户',
        ], $processor->getConversationIdByFromIdAndToId());
    }

    public function authorizedParticipantProvider()
    {
        return [
            'current user in recipient parameter' => ['20', '10'],
            'current user in sender parameter' => ['10', '20'],
        ];
    }

    /**
     * @dataProvider invalidConversationProvider
     */
    public function testConversationValidatesStoredOwnerAndPeer($conversation)
    {
        $processor = $this->createProcessor(['fromId' => 20, 'toId' => 10]);
        $this->expectConversation($processor, $conversation);
        $processor->controller->expects($this->never())->method('getUserService');

        $this->assertAccessDenied($processor->getConversationIdByFromIdAndToId());
    }

    public function invalidConversationProvider()
    {
        return [
            'different owner' => [['id' => 101, 'fromId' => 20, 'toId' => 30, 'latestMessageContent' => 'private']],
            'other participants copy' => [['id' => 101, 'fromId' => 10, 'toId' => 20, 'latestMessageContent' => 'private']],
            'different peer' => [['id' => 101, 'fromId' => 30, 'toId' => 10, 'latestMessageContent' => 'private']],
            'missing ownership fields' => [['id' => 101, 'latestMessageContent' => 'private']],
        ];
    }

    /**
     * @dataProvider emptyConversationProvider
     */
    public function testMissingConversationKeepsEmptyResponse($conversation)
    {
        $processor = $this->createProcessor(['fromId' => 20, 'toId' => 10]);
        $this->expectConversation($processor, $conversation);
        $processor->controller->expects($this->never())->method('getUserService');

        $this->assertSame($conversation, $processor->getConversationIdByFromIdAndToId());
    }

    public function emptyConversationProvider()
    {
        return [
            'null' => [null],
            'empty array' => [[]],
        ];
    }

    /**
     * @dataProvider destroyedUserProvider
     */
    public function testConversationKeepsDestroyedAccountDisplayName($otherUser)
    {
        $processor = $this->createProcessor(['fromId' => 20, 'toId' => 10]);
        $this->expectConversation($processor, ['id' => 101, 'fromId' => 20, 'toId' => 10]);
        $this->expectOtherUser($processor, $otherUser);

        $this->assertSame([
            'id' => 101,
            'fromId' => 20,
            'toId' => 10,
            'fromUserName' => '账号已注销',
        ], $processor->getConversationIdByFromIdAndToId());
    }

    public function destroyedUserProvider()
    {
        return [
            'destroyed account' => [['id' => 20, 'nickname' => '原用户名', 'destroyed' => 1]],
            'missing account' => [null],
        ];
    }

    public function testGetUserInfoRequiresAuthenticationBeforeQuerying()
    {
        $processor = $this->createUserInfoProcessor(['userId' => 10], null);
        $processor->controller->expects($this->never())->method('getUserService');

        $this->assertSame([
            'error' => ['name' => 'not_login', 'message' => '您尚未登录！'],
        ], $processor->getUserInfo());
    }

    public function testGetUserInfoRejectsQueryingAnotherUser()
    {
        $processor = $this->createUserInfoProcessor(['userId' => 20], 10);
        $processor->controller->expects($this->never())->method('getUserService');

        $this->assertSame([
            'error' => ['name' => 'access_denied', 'message' => '无权访问该用户信息'],
        ], $processor->getUserInfo());
    }

    /**
     * @dataProvider invalidUserIdProvider
     */
    public function testGetUserInfoRejectsInvalidUserId($userId)
    {
        $processor = $this->createUserInfoProcessor(['userId' => $userId], 10);
        $processor->controller->expects($this->never())->method('getUserService');

        $this->assertSame([
            'error' => ['name' => 'error', 'message' => '用户参数错误'],
        ], $processor->getUserInfo());
    }

    public function invalidUserIdProvider()
    {
        return [
            'zero' => [0],
            'negative' => [-5],
            'array' => [[10]],
            'non-numeric' => ['10-other'],
        ];
    }

    /**
     * @dataProvider selfUserIdProvider
     */
    public function testGetUserInfoReturnsCurrentUsersProfile($parameters)
    {
        $processor = $this->createUserInfoProcessor($parameters, 10);
        $this->expectSelfUserInfo($processor);

        $this->assertSame(['id' => 10, 'nickname' => '当前用户'], $processor->getUserInfo());
    }

    public function selfUserIdProvider()
    {
        return [
            'missing userId defaults to current user' => [[]],
            'explicit own userId' => [['userId' => 10]],
            'own userId as string' => [['userId' => '10']],
        ];
    }

    private function createProcessor(array $parameters, $userId = 10)
    {
        $processor = $this->getMockBuilder(UserProcessorImpl::class)
            ->disableOriginalConstructor()
            ->setMethods(['getAuthenticatedUser', 'getMessageService'])
            ->getMock();
        $user = null === $userId ? null : (new CurrentUser())->fromArray(['id' => $userId]);
        $processor->expects($this->once())->method('getAuthenticatedUser')->willReturn($user);
        $processor->request = Request::create('/mapi_v2/User/getConversationIdByFromIdAndToId', 'GET', $parameters);
        $processor->controller = $this->getMockBuilder(MobileBaseController::class)
            ->disableOriginalConstructor()
            ->setMethods(['getUserService'])
            ->getMock();

        return $processor;
    }

    private function expectConversation($processor, $conversation)
    {
        $service = $this->getMockBuilder(MessageService::class)->getMock();
        $service->expects($this->once())->method('getConversationByFromIdAndToId')
            ->with(20, 10)->willReturn($conversation);
        $processor->expects($this->once())->method('getMessageService')->willReturn($service);
    }

    private function expectOtherUser($processor, $otherUser)
    {
        $service = $this->getMockBuilder(UserService::class)->getMock();
        $service->expects($this->once())->method('getUser')->with(20)->willReturn($otherUser);
        $processor->controller->expects($this->once())->method('getUserService')->willReturn($service);
    }

    private function createUserInfoProcessor(array $parameters, $authenticatedUserId)
    {
        $processor = $this->getMockBuilder(UserProcessorImpl::class)
            ->disableOriginalConstructor()
            ->setMethods(['getAuthenticatedUser', 'getAccountService'])
            ->getMock();
        $currentUser = null === $authenticatedUserId ? null : (new CurrentUser())->fromArray(['id' => $authenticatedUserId]);
        $processor->expects($this->once())->method('getAuthenticatedUser')->willReturn($currentUser);
        $processor->request = Request::create('/mapi_v2/User/getUserInfo', 'GET', $parameters);
        $processor->controller = $this->getMockBuilder(MobileBaseController::class)
            ->disableOriginalConstructor()
            ->setMethods(['getUserService', 'filterUser'])
            ->getMock();

        return $processor;
    }

    private function expectSelfUserInfo($processor)
    {
        $service = $this->getMockBuilder(UserService::class)->getMock();
        $service->expects($this->once())->method('getUser')->with(10)->willReturn([
            'id' => 10,
            'nickname' => '当前用户',
            'email' => 'private@example.test',
        ]);
        $service->expects($this->once())->method('getUserProfile')->with(10)->willReturn(['signature' => 'intro']);
        $processor->controller->expects($this->any())->method('getUserService')->willReturn($service);

        $accountService = $this->getMockBuilder(AccountService::class)->getMock();
        $accountService->expects($this->once())->method('isPayPasswordSetted')->with(10)->willReturn(false);
        $processor->expects($this->once())->method('getAccountService')->willReturn($accountService);

        $processor->controller->expects($this->once())->method('filterUser')
            ->with($this->callback(function ($user) {
                return 10 === $user['id']
                    && '当前用户' === $user['nickname']
                    && 'intro' === $user['signature']
                    && -1 === $user['havePayPassword'];
            }))
            ->willReturn(['id' => 10, 'nickname' => '当前用户']);
    }

    private function assertAccessDenied($response)
    {
        $this->assertSame([
            'error' => ['name' => 'access_denied', 'message' => '无权访问该私信会话'],
        ], $response);
    }
}
