<?php

namespace ApiBundle\Api\Resource\RegistrationRecord;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use AppBundle\Common\FileToolkit;
use Biz\File\Service\UploadFileService;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationRecordService;
use Biz\System\Service\LogService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

class RegistrationRecordFile extends AbstractResource
{
    /**
     * @Access(roles="ROLE_USER", permissions="admin_v2_registration_record_download")
     */
    public function get(ApiRequest $request, $recordNo, $fieldKey)
    {
        $file = $this->getRecordService()->getRecordAttachment($recordNo, $fieldKey);
        $this->getLogService()->info('registration', 'record_download', sprintf(
            '下载报名附件，报名编号：%s，字段：%s',
            $recordNo,
            $fieldKey
        ));

        if (in_array($file['storage'], ['cloud', 'supplier'], true)) {
            try {
                $download = $this->getUploadFileService()->getDownloadMetas(
                    $file['id'],
                    $request->getHttpRequest()->isSecure()
                );
            } catch (\Throwable $e) {
                throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
            }
            if (empty($download['url'])) {
                throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
            }

            return new RedirectResponse($download['url']);
        }

        if (empty($file['fullpath']) || !is_file($file['fullpath']) || !is_readable($file['fullpath'])) {
            throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
        }
        $response = BinaryFileResponse::create($file['fullpath'], 200, [], false);
        $response->trustXSendfileTypeHeader();
        $fileName = urlencode(str_replace(' ', '', $file['filename']));
        $response->headers->set('Content-Disposition', 'attachment; filename='.$fileName."; filename*=UTF-8''".$fileName);
        $mimeType = FileToolkit::getMimeTypeByExtension($file['ext']);
        if ($mimeType) {
            $response->headers->set('Content-Type', $mimeType);
        }

        return $response;
    }

    /**
     * @return RegistrationRecordService
     */
    private function getRecordService()
    {
        return $this->service('Registration:RegistrationRecordService');
    }

    /**
     * @return UploadFileService
     */
    private function getUploadFileService()
    {
        return $this->service('File:UploadFileService');
    }

    /**
     * @return LogService
     */
    private function getLogService()
    {
        return $this->service('System:LogService');
    }
}
