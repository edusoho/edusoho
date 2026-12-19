<?php

namespace Tests\Unit\AppBundle\Controller\File;

use AppBundle\Component\File\AttachmentSessionSigner;
use AppBundle\Component\File\CloudAttachmentResponse;
use AppBundle\Controller\File\AttachmentController;
use Biz\File\Service\AttachmentAccessService;
use Biz\File\Service\UploadFileService;
use Biz\System\Service\LogService;
use Biz\User\CurrentUser;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response as CloudResponse;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class AttachmentControllerTest extends TestCase
{
    private $controller;
    private $files;
    private $access;
    private $user;
    private $session;

    protected function setUp()
    {
        $this->user = new CurrentUser();
        $this->user->fromArray(['id' => 8]);
        $this->files = $this->createMock(UploadFileService::class);
        $this->session = new Session(new MockArraySessionStorage());
        $this->controller = $this->getMockBuilder(AttachmentController::class)
            ->setMethods(['getCurrentUser', 'getUploadFileService', 'createService', 'getLogService', 'allowPreview', 'generateUrl', 'render', 'getCloudAttachmentResponse'])
            ->getMock();
        $this->controller->method('getCurrentUser')->willReturn($this->user);
        $this->controller->method('getUploadFileService')->willReturn($this->files);
        $this->controller->method('getLogService')->willReturn($this->createMock(LogService::class));
        $this->controller->method('createService')->willReturnCallback(function ($name) {
            $this->assertSame('File:AttachmentAccessService', $name);

            return $this->access;
        });
    }

    public function testAnonymousPreviewNeverSigns()
    {
        $this->user['id'] = 0;
        $this->files->expects($this->never())->method('getDownloadMetas');
        $response = $this->controller->directVideoPreviewAction(Request::create('/preview'), 23);
        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('', $response->getContent());
    }

    public function testRejectedOrThrottledPreviewNeverIssuesToken()
    {
        $this->access = $this->createMock(AttachmentAccessService::class);
        $this->controller->method('allowPreview')->willReturnOnConsecutiveCalls(true, false);
        $this->controller->expects($this->never())->method('generateUrl');
        $this->files->expects($this->never())->method('getDownloadMetas');
        $this->assertSame(403, $this->controller->directVideoPreviewAction(Request::create('/preview'), 23)->getStatusCode());
        $this->assertSame(429, $this->controller->directVideoPreviewAction(Request::create('/preview'), 23)->getStatusCode());
    }

    public function testAuthorizedPreviewOnlyRendersLocalPlayer()
    {
        $this->access = $this->createMock(AttachmentAccessService::class);
        $this->controller->method('allowPreview')->willReturn(true);
        $this->access->expects($this->once())->method('getVideoForPreview')->with(23, 51, false)
            ->willReturn(['fileId' => 23, 'id' => 51]);
        $this->files->expects($this->never())->method('getDownloadMetas');
        $this->controller->method('generateUrl')->with('attachment_video_stream', $this->callback(function ($parameters) {
            $context = AttachmentSessionSigner::verify($this->session, 'attachment_video', 8, $parameters['token']);

            return 23 === $parameters['id'] && ['fileId' => 23, 'useId' => 51, 'admin' => false] === $context;
        }))->willReturn('/stream');
        $this->controller->expects($this->once())->method('render')->with('attachment/direct-video-preview.html.twig', ['url' => '/stream'])->willReturn(new Response());
        $request = Request::create('/preview?useId=51');
        $request->setSession($this->session);
        $response = $this->controller->directVideoPreviewAction($request, 23);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testPlaybackReauthorizesAndRenewsCloudUrlForEachRange()
    {
        $this->controller->method('allowPreview')->willReturn(true);
        $this->access = $this->createMock(AttachmentAccessService::class);
        $this->access->expects($this->exactly(3))->method('getVideoForPreview')->with(23, 51, true)
            ->willReturnOnConsecutiveCalls(['fileId' => 23], ['fileId' => 23], null);
        $token = AttachmentSessionSigner::sign($this->session, 'attachment_video', 8, ['fileId' => 23, 'useId' => 51, 'admin' => true]);
        $base = 'https://play.qiqiuyun.net/sdk_api/download?signature=';
        $this->files->expects($this->exactly(2))->method('getDownloadMetas')->with(23, true)
            ->willReturnOnConsecutiveCalls(['url' => $base.'first'], ['url' => $base.'second']);
        $mock = new MockHandler([
            new CloudResponse(206, ['Content-Range' => 'bytes 0-2/20'], 'abc'),
            new CloudResponse(206, ['Content-Range' => 'bytes 14-16/20'], 'xyz'),
        ]);
        $this->controller->method('getCloudAttachmentResponse')->willReturn(new CloudAttachmentResponse(new Client(['handler' => $mock])));
        foreach (['first' => '0-2', 'second' => '14-16'] as $signature => $range) {
            $request = Request::create('/stream', 'GET', ['token' => $token]);
            $request->setSession($this->session);
            $request->headers->set('Range', 'bytes='.$range);
            $response = $this->controller->videoStreamAction($request, 23);
            $this->assertSame(206, $response->getStatusCode());
            $this->assertSame('bytes '.$range.'/20', $response->headers->get('Content-Range'));
            $this->assertSame($base.$signature, (string) $mock->getLastRequest()->getUri());
            $this->assertSame('bytes='.$range, $mock->getLastRequest()->getHeaderLine('Range'));
        }
        $this->assertSame(403, $this->controller->videoStreamAction($request, 23)->getStatusCode());
    }

    public function testSeekAfterFiveMinuteCloudExpiryUsesTheSamePlayerSession()
    {
        $this->controller->method('allowPreview')->willReturn(true);
        $this->access = $this->createMock(AttachmentAccessService::class);
        $this->access->method('getVideoForPreview')->with(23, 51, false)->willReturn(['fileId' => 23]);
        $token = AttachmentSessionSigner::sign($this->session, 'attachment_video', 8, ['fileId' => 23, 'useId' => 51, 'admin' => false]);
        $clock = 0;
        $this->files->expects($this->exactly(6))->method('getDownloadMetas')->with(23, true)->willReturnCallback(function () use (&$clock) {
            return ['url' => 'https://play.qiqiuyun.net/sdk_api/download?expires='.($clock + 300)];
        });
        $cloud = new MockHandler();
        $this->controller->method('getCloudAttachmentResponse')->willReturn(new CloudAttachmentResponse(new Client(['handler' => $cloud])));
        foreach ([0, 299, 300, 301, 600, 3600] as $clock) {
            $cloud->append(function ($request) use (&$clock) {
                parse_str($request->getUri()->getQuery(), $query);
                if ($clock >= $query['expires']) {
                    return new CloudResponse(403);
                }

                return new CloudResponse(206, ['Content-Range' => 'bytes 3-5/20'], 'xyz');
            });
            $request = Request::create('/stream', 'GET', ['token' => $token]);
            $request->setSession($this->session);
            $request->headers->set('Range', 'bytes=3-5');
            $response = $this->controller->videoStreamAction($request, 23);
            $this->assertSame(206, $response->getStatusCode());
            $this->assertSame('bytes 3-5/20', $response->headers->get('Content-Range'));
        }
    }

    public function testMissingSessionOtherUserWrongFileAndRevokedAccessNeverSign()
    {
        $this->access = $this->createMock(AttachmentAccessService::class);
        $this->controller->method('allowPreview')->willReturn(true);
        $this->files->expects($this->never())->method('getDownloadMetas');
        $this->access->expects($this->once())->method('getVideoForPreview')->with(23, 51, false)->willReturn(null);
        $context = ['fileId' => 23, 'useId' => 51, 'admin' => false];
        foreach ([[8, 23, false], [7, 23, true], [8, 22, true], [8, 23, true]] as list($userId, $fileId, $hasSession)) {
            $token = AttachmentSessionSigner::sign($this->session, 'attachment_video', $userId, $context);
            $request = Request::create('/stream', 'GET', ['token' => $token]);
            if ($hasSession) {
                $request->setSession($this->session);
            }
            $this->assertSame(403, $this->controller->videoStreamAction($request, $fileId)->getStatusCode());
        }
    }
}
