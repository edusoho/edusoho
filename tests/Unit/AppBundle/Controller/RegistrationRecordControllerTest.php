<?php

namespace Tests\Unit\AppBundle\Controller;

use AppBundle\Controller\RegistrationRecordController;
use Biz\File\Service\UploadFileService;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationRecordService;
use Biz\System\Service\LogService;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

class RegistrationRecordControllerTest extends TestCase
{
    public function testDownloadCloudAttachmentRedirectsToHttpsUrl()
    {
        $recordService = $this->getMockBuilder(RegistrationRecordService::class)->getMock();
        $recordService->expects($this->once())
            ->method('getRecordAttachment')
            ->with('REG-260821-000002', 'resume')
            ->willReturn([
                'id' => 844,
                'storage' => 'cloud',
            ]);

        $uploadFileService = $this->getMockBuilder(UploadFileService::class)->getMock();
        $uploadFileService->expects($this->once())
            ->method('getDownloadMetas')
            ->with(844, true)
            ->willReturn(['url' => 'https://play.qiqiuyun.net/sdk_api/download']);

        $logService = $this->getMockBuilder(LogService::class)->getMock();
        $logService->expects($this->once())->method('info');

        $controller = $this->createController($recordService, $uploadFileService, $logService);

        $response = $controller->downloadAttachmentAction(
            Request::create('/registration-records/REG-260821-000002/files/resume/download'),
            'REG-260821-000002',
            'resume'
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('https://play.qiqiuyun.net/sdk_api/download', $response->getTargetUrl());
    }

    public function testCloudDownloadFailureReturnsAttachmentUnavailable()
    {
        $recordService = $this->getMockBuilder(RegistrationRecordService::class)->getMock();
        $recordService->method('getRecordAttachment')->willReturn([
            'id' => 844,
            'storage' => 'cloud',
        ]);

        $uploadFileService = $this->getMockBuilder(UploadFileService::class)->getMock();
        $uploadFileService->method('getDownloadMetas')->will($this->throwException(new \RuntimeException('cloud error')));

        $logService = $this->getMockBuilder(LogService::class)->getMock();
        $controller = $this->createController($recordService, $uploadFileService, $logService);

        try {
            $controller->downloadAttachmentAction(
                Request::create('/registration-records/REG-260821-000002/files/resume/download'),
                'REG-260821-000002',
                'resume'
            );
            $this->fail('Expected unavailable attachment exception.');
        } catch (RegistrationException $e) {
            $this->assertSame(RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE, $e->getCode());
        }
    }

    private function createController($recordService, $uploadFileService, $logService)
    {
        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service'])
            ->getMock();
        $biz->method('service')->willReturnCallback(function ($alias) use ($recordService, $uploadFileService, $logService) {
            $services = [
                'Registration:RegistrationRecordService' => $recordService,
                'File:UploadFileService' => $uploadFileService,
                'System:LogService' => $logService,
            ];

            return $services[$alias];
        });

        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $container->method('get')->with('biz')->willReturn($biz);
        $controller = new RegistrationRecordController();
        $controller->setContainer($container);

        return $controller;
    }
}
