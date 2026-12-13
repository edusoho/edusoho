<?php

namespace Tests\Unit\AppBundle\Controller;

use AppBundle\Controller\SettingsController;
use Biz\System\Service\SettingService;
use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class SettingsApprovalAgreementTest extends TestCase
{
    /** @dataProvider rejectedConsent */
    public function testRejectsMissingOrInvalidConsentBeforeProcessingFiles($consent)
    {
        $controller = $this->controller(['enabled' => 1, 'title' => '自定义协议', 'content' => '<p>内容</p>']);
        $controller->users->expects($this->never())->method('applyUserApproval');
        $fields = null === $consent ? [] : ['agreementAccepted' => $consent];
        $controller->approvalSubmitAction(Request::create('/settings/approval/submit', 'POST', $fields));
        $this->assertSame(['user.settings.verification.agreement_required', ['%title%' => '自定义协议']], $controller->view['agreementError']);
        $this->assertSame('自定义协议', $controller->view['realNameAgreement']['title']);
        $this->assertArrayHasKey('profile', $controller->view);
        $this->assertArrayHasKey('approval', $controller->view);
    }

    public function rejectedConsent()
    {
        return [[null], ['0'], ['true'], [['1']]];
    }

    /** @dataProvider acceptedConsent */
    public function testAllowsSubmissionAndDoesNotPersistConsent($enabled, $consent)
    {
        $controller = $this->controller(['enabled' => $enabled]);
        $fields = ['truename' => '测试用户', 'idcard' => 'test-id'];
        if (null !== $consent) {
            $fields['agreementAccepted'] = $consent;
        }
        $paths = [tempnam(sys_get_temp_dir(), 'approval-front'), tempnam(sys_get_temp_dir(), 'approval-back')];
        try {
            foreach ($paths as $path) {
                file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aD1sAAAAASUVORK5CYII='));
            }
            $files = [
                'faceImg' => new UploadedFile($paths[0], 'front.png', 'image/png', null, null, true),
                'backImg' => new UploadedFile($paths[1], 'back.png', 'image/png', null, null, true),
            ];
            $controller->users->expects($this->once())->method('applyUserApproval')
                ->with(6, ['truename' => '测试用户', 'idcard' => 'test-id'], $files['faceImg'], $files['backImg'], '/tmp/approval');
            $response = $controller->approvalSubmitAction(Request::create('/settings/approval/submit', 'POST', $fields, [], $files));
            $this->assertSame(302, $response->getStatusCode());
        } finally {
            foreach ($paths as $path) {
                unlink($path);
            }
        }
    }

    public function acceptedConsent()
    {
        return [[1, '1'], [0, null], [0, '1']];
    }

    public function testMissingSettingsUsesDisabledDefault()
    {
        $controller = $this->controller([]);
        $controller->approvalSubmitAction(Request::create('/settings/approval/submit'));
        $this->assertSame(['enabled' => 0, 'title' => '实名认证协议', 'content' => ''], $controller->view['realNameAgreement']);
    }

    private function controller($agreement)
    {
        $users = $this->createMock(UserService::class);
        $users->method('getUserProfile')->willReturn(['idcard' => '123456789012345678']);
        $users->method('getLastestApprovalByUserIdAndStatus')->willReturn(['note' => 'retry']);
        $settings = $this->createMock(SettingService::class);
        $settings->method('get')->with('real_name_agreement', [])->willReturn($agreement);
        $controller = new ApprovalAgreementController($users, $settings);
        $container = new ContainerBuilder();
        $container->setParameter('topxia.upload.private_directory', '/tmp');
        $controller->setContainer($container);

        return $controller;
    }
}

class ApprovalAgreementController extends SettingsController
{
    public $users;
    public $settings;
    public $view;
    public $flash;

    public function __construct($users, $settings)
    {
        $this->users = $users;
        $this->settings = $settings;
    }

    protected function getCurrentUser()
    {
        $user = new CurrentUser();
        $user->fromArray(['id' => 6, 'approvalStatus' => 'approve_fail']);

        return $user;
    }

    protected function getUserService()
    {
        return $this->users;
    }

    protected function getSettingService()
    {
        return $this->settings;
    }

    public function render($view, array $parameters = [], Response $response = null)
    {
        $this->view = $parameters;

        return new Response();
    }

    protected function setFlashMessage($level, $message)
    {
        $this->flash = [$level, $message];
    }

    protected function trans($id, array $parameters = [], $domain = null, $locale = null)
    {
        return [$id, $parameters];
    }

    public function generateUrl($route, $parameters = [], $referenceType = 1)
    {
        return '/settings/approval/submit';
    }
}
