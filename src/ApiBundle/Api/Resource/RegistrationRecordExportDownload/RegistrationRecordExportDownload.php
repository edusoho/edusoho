<?php

namespace ApiBundle\Api\Resource\RegistrationRecordExportDownload;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\Registration\Service\RegistrationExportService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class RegistrationRecordExportDownload extends AbstractResource
{
    /**
     * @Access(permissions="admin_v2_registration_record_export")
     */
    public function get(ApiRequest $request, $token)
    {
        $file = $this->getExportService()->getExportDownload($token);
        $response = BinaryFileResponse::create($file['path'], 200, [], false);
        $response->headers->set('Content-Type', 'application/zip');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file['fileName']);

        $this->getExportService()->recordExportDownload($token);

        return $response;
    }

    /**
     * @return RegistrationExportService
     */
    private function getExportService()
    {
        return $this->service('Registration:RegistrationExportService');
    }
}
