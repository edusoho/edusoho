<?php

namespace Tests\Unit\ApiBundle\Api\Resource;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationRecord\RegistrationRecordFile;
use Biz\File\Service\UploadFileService;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationRecordService;
use Biz\System\Service\LogService;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

class RegistrationRecordFileTest extends TestCase
{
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

        $resource = new RegistrationRecordFile(
            $this->getMockBuilder(ContainerInterface::class)->getMock(),
            $biz
        );
        $httpRequest = Request::create('/api/registration_record/REG-260821-000002/file/resume');

        try {
            $resource->get(new ApiRequest(
                $httpRequest->getPathInfo(),
                'GET',
                [],
                [],
                null,
                $httpRequest
            ), 'REG-260821-000002', 'resume');
            $this->fail('Expected unavailable attachment exception.');
        } catch (RegistrationException $e) {
            $this->assertSame(RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE, $e->getCode());
        }
    }
}
