<?php

namespace Tests\Unit\AppBundle\Controller\File;

use AppBundle\Controller\File\AttachmentController;
use AppBundle\Controller\UploadFileController;
use Biz\File\Service\AttachmentAccessService;
use Biz\File\Service\UploadFileService;
use Biz\System\Service\LogService;
use Biz\User\CurrentUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class AttachmentDownloadControllerTest extends TestCase
{
    private $controller;
    private $files;
    private $access;
    private $user;

    protected function setUp()
    {
        $this->user = new CurrentUser();
        $this->user->fromArray(['id' => 7]);
        $this->files = $this->createMock(UploadFileService::class);
        $this->access = $this->createMock(AttachmentAccessService::class);
        $this->controller = $this->getMockBuilder(AttachmentController::class)
            ->setMethods(['getUser', 'getUploadFileService', 'createService', 'getLogService', 'render', 'forward'])
            ->getMock();
        $this->controller->method('getUser')->willReturn($this->user);
        $this->controller->method('getUploadFileService')->willReturn($this->files);
        $this->controller->method('getLogService')->willReturn($this->createMock(LogService::class));
        $this->controller->method('createService')->willReturn($this->access);
    }

    public function testLegacyPreviewDenialsDoNotRenderOrForward()
    {
        $this->controller->expects($this->never())->method('render');
        $this->controller->expects($this->never())->method('forward');
        $request = Request::create('/');
        foreach (['previewAction', 'playerAction', 'fileShowAction'] as $action) {
            $this->assertSame(403, $this->controller->{$action}($request, 18)->getStatusCode());
        }
        $this->user['id'] = 0;
        foreach (['previewAction', 'playerAction', 'fileShowAction'] as $action) {
            $this->assertSame(401, $this->controller->{$action}($request, 18)->getStatusCode());
        }
    }

    public function testLegacyPreviewAndPlayerBothCheckReference()
    {
        $this->access->expects($this->exactly(2))->method('getFileForPreview')->with(18)->willReturn(['globalId' => 'allowed']);
        $request = Request::create('/');
        $this->controller->expects($this->once())->method('render')->willReturn(new Response('preview'));
        $this->controller->expects($this->once())->method('forward')->with('AppBundle:MaterialLib/GlobalFilePlayer:player', [
            'request' => $request, 'globalId' => 'allowed',
        ])->willReturn(new Response('player'));
        $this->assertSame('preview', $this->controller->previewAction($request, 18)->getContent());
        $this->assertSame('player', $this->controller->playerAction($request, 18)->getContent());
    }

    public function testAnonymousDownloadReturns401WithoutResolvingAnyFile()
    {
        $this->user['id'] = 0;
        $this->controller->expects($this->never())->method('forward');
        $this->files->expects($this->never())->method('getUseFile');
        $this->assertSame(401, $this->controller->downloadAction(Request::create('/download'), 18)->getStatusCode());
    }

    public function testDeniedDownloadNeverForwardsOrSigns()
    {
        $this->controller->expects($this->never())->method('forward');
        $this->files->expects($this->never())->method('getDownloadMetas');
        $response = $this->controller->downloadAction(Request::create('/download'), 18);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertFalse($response->headers->has('Location'));
        $this->assertSame('', $response->getContent());
    }

    public function testDownloadForwardsOnlyTheAuthorizedFile()
    {
        $request = Request::create('/download');
        $this->access->expects($this->once())->method('getAttachmentForDownload')->with(18)
            ->willReturn(['id' => 18, 'fileId' => 207, 'targetType' => 'course.thread']);
        $this->controller->expects($this->once())->method('forward')
            ->with('AppBundle:UploadFile:download', ['request' => $request, 'fileId' => 207])
            ->willReturn(new Response('file'));
        $this->assertSame('file', $this->controller->downloadAction($request, 18)->getContent());
    }

    public function testLocalFileUsesAttachmentResponseAndRetainsItsName()
    {
        $request = Request::create('/download');
        $path = tempnam(sys_get_temp_dir(), 'attachment-test-');
        try {
            file_put_contents($path, 'local test');
            $this->files->expects($this->once())->method('getFile')->with(207)->willReturn([
                'id' => 207, 'storage' => 'local', 'fullpath' => $path, 'filename' => '课程.txt', 'ext' => 'txt',
            ]);
            $this->files->expects($this->never())->method('getDownloadMetas');
            $response = $this->downloadThroughUploadController($request);
            $this->assertInstanceOf(BinaryFileResponse::class, $response);
            $this->assertContains(urlencode('课程.txt'), $response->headers->get('Content-Disposition'));
            $this->assertSame('local test', file_get_contents($response->getFile()->getPathname()));
        } finally {
            unlink($path);
        }
    }

    public function testAuthorizedCloudDownloadUsesOriginalSigningService()
    {
        $request = Request::create('https://www.example.org/download');
        $this->files->expects($this->once())->method('getFile')->with(207)
            ->willReturn(['id' => 207, 'storage' => 'cloud']);
        $this->files->expects($this->once())->method('getDownloadMetas')->with(207, true)
            ->willReturn(['url' => 'https://cdn.example.org/signed']);
        $response = $this->downloadThroughUploadController($request);
        $this->assertTrue($response->isRedirect('https://cdn.example.org/signed'));
    }

    private function downloadThroughUploadController(Request $request)
    {
        $this->access->expects($this->once())->method('getAttachmentForDownload')->with(18)
            ->willReturn(['id' => 18, 'fileId' => 207, 'targetType' => 'course.thread']);
        $uploads = $this->getMockBuilder(UploadFileController::class)
            ->setMethods(['getUploadFileService', 'getLogService'])->getMock();
        $uploads->method('getUploadFileService')->willReturn($this->files);
        $uploads->method('getLogService')->willReturn($this->createMock(LogService::class));
        $this->controller->expects($this->once())->method('forward')
            ->willReturnCallback(function ($name, $parameters) use ($uploads) {
                $this->assertSame('AppBundle:UploadFile:download', $name);

                return $uploads->downloadAction($parameters['request'], $parameters['fileId']);
            });

        return $this->controller->downloadAction($request, 18);
    }

    public function testMaterialUsesOriginalCourseDownloadRules()
    {
        $this->access->expects($this->once())->method('getAttachmentForDownload')->with(18)
            ->willReturn(['id' => 18, 'fileId' => 207, 'targetType' => 'courseMaterial', 'courseId' => 8, 'targetId' => 71]);
        $this->controller->expects($this->once())->method('forward')
            ->with('AppBundle:Course/Material:download', ['courseId' => 8, 'materialId' => 71])
            ->willReturn(new Response('file'));
        $this->assertSame('file', $this->controller->downloadAction(Request::create('/download'), 18)->getContent());
    }
}
