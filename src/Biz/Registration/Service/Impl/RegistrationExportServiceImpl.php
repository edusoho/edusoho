<?php

namespace Biz\Registration\Service\Impl;

use Biz\BaseService;
use Biz\File\Service\UploadFileService;
use Biz\Registration\Export\RegistrationExportStorage;
use Biz\Registration\Job\RegistrationExportJob;
use Biz\Registration\RegistrationException;
use Biz\Registration\RegistrationSettings;
use Biz\Registration\Service\RegistrationExportService;
use Biz\Registration\Service\RegistrationRecordService;
use Biz\System\Service\LogService;
use Biz\User\Service\TokenService;
use Codeages\Biz\Framework\Queue\Service\QueueService;

class RegistrationExportServiceImpl extends BaseService implements RegistrationExportService
{
    const TOKEN_TYPE = 'registration_record_export';
    const MAX_RECORDS = 10000;
    const TOKEN_DURATION = 86400;

    public function createExportTask(array $recordNos)
    {
        $this->assertExportPermission();
        $recordNos = array_values(array_unique(array_filter(array_map(function ($recordNo) {
            return is_string($recordNo) ? trim($recordNo) : '';
        }, $recordNos))));
        if (!$recordNos) {
            throw RegistrationException::EXPORT_SELECTION_INVALID();
        }
        if (count($recordNos) > self::MAX_RECORDS) {
            throw RegistrationException::EXPORT_LIMIT_EXCEEDED();
        }

        $records = $this->getRecordService()->findRecordsByNos($recordNos);
        if (count($records) !== count($recordNos)) {
            throw RegistrationException::EXPORT_SELECTION_INVALID();
        }

        $fileIds = [];
        $attachmentCount = 0;
        foreach ($records as $record) {
            foreach ($record['attachmentMap'] as $fileId) {
                if (!is_numeric($fileId) || (int) $fileId <= 0) {
                    throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
                }
                ++$attachmentCount;
                $fileIds[] = (int) $fileId;
            }
        }
        $fileIds = array_values(array_unique($fileIds));
        $files = $fileIds ? $this->getUploadFileService()->findFilesByIds($fileIds) : [];
        if (count($files) !== count($fileIds) || array_filter($files, function ($file) {
            return 'ok' !== $file['status'];
        })) {
            throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
        }

        $originalBytes = array_sum(array_map(function ($file) {
            return (int) $file['fileSize'];
        }, $files));
        $settings = $this->getSettings();
        if ($originalBytes > $settings['export_attachment_limit_bytes']) {
            throw RegistrationException::EXPORT_LIMIT_EXCEEDED();
        }

        $data = [
            'status' => 'pending',
            'recordIds' => array_values(array_map('intval', array_column($records, 'id'))),
            'recordCount' => count($records),
            'attachmentCount' => $attachmentCount,
            'originalBytes' => $originalBytes,
            'locale' => $this->getCurrentUser()->getLocale(),
            'progress' => [
                'records' => ['processed' => 0, 'total' => count($records)],
                'attachments' => ['processed' => 0, 'total' => $attachmentCount],
            ],
            'result' => null,
            'error' => null,
        ];
        $token = $this->getTokenService()->makeToken(self::TOKEN_TYPE, [
            'userId' => $this->getCurrentUser()->getId(),
            'duration' => self::TOKEN_DURATION,
            'times' => 0,
            'data' => $data,
        ]);

        try {
            $job = new RegistrationExportJob([
                'token' => $token['token'],
                'tokenId' => (int) $token['id'],
                'recordIds' => $data['recordIds'],
            ], ['timeout' => $settings['export_job_timeout_seconds']]);
            $this->getQueueService()->pushJob($job, 'database');
        } catch (\Throwable $e) {
            $this->getTokenService()->destoryToken($token['token']);
            throw $e;
        }

        $this->getLogService()->info('registration', 'record_export', sprintf(
            '创建报名导出任务，记录数：%d，附件数：%d',
            $data['recordCount'],
            $data['attachmentCount']
        ));

        return $this->toPublicTask($token);
    }

    public function getExportTask($token)
    {
        $this->assertExportPermission();
        $tokenData = $this->getTokenService()->verifyToken(self::TOKEN_TYPE, $token);
        if (!$tokenData || (int) $tokenData['userId'] !== (int) $this->getCurrentUser()->getId()) {
            throw RegistrationException::RECORD_ACCESS_DENIED();
        }

        return $this->toPublicTask($tokenData);
    }

    public function updateExportTask($token, array $changes)
    {
        $tokenData = $this->getTokenService()->verifyToken(self::TOKEN_TYPE, $token);
        if (!$tokenData || !is_array($tokenData['data'])) {
            return null;
        }

        $tokenData['data'] = array_replace($tokenData['data'], $changes);

        return $this->getTokenService()->verifyToken(self::TOKEN_TYPE, $token, $tokenData['data']);
    }

    public function getExportDownload($token)
    {
        $tokenData = $this->getOwnedToken($token);
        $data = $tokenData['data'];
        if ('finished' !== $data['status'] || !is_array($data['result'])
            || empty($data['result']['fileName']) || !isset($data['result']['size'])) {
            throw RegistrationException::EXPORT_SELECTION_INVALID();
        }

        try {
            $path = $this->getExportStorage()->getResultPath($tokenData['id'], $data['result']['fileName']);
        } catch (\InvalidArgumentException $e) {
            throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
        }
        if (!is_file($path) || !is_readable($path) || (int) filesize($path) !== (int) $data['result']['size']) {
            throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
        }

        return [
            'path' => $path,
            'fileName' => $data['result']['fileName'],
            'size' => (int) $data['result']['size'],
        ];
    }

    public function recordExportDownload($token)
    {
        $tokenData = $this->getOwnedToken($token);
        if ('finished' !== $tokenData['data']['status']) {
            throw RegistrationException::EXPORT_SELECTION_INVALID();
        }

        $this->getLogService()->info('registration', 'record_export_download', sprintf(
            '下载报名导出文件，记录数：%d，附件数：%d',
            $tokenData['data']['recordCount'],
            $tokenData['data']['attachmentCount']
        ));
    }

    private function toPublicTask(array $token)
    {
        $data = $token['data'];
        if ('finished' === $data['status'] && is_array($data['result'])) {
            $data['result']['downloadUrl'] = '/admin/v2/registration/records/export/'.rawurlencode($token['token']).'/download';
        }

        return [
            'token' => $token['token'],
            'status' => $data['status'],
            'recordCount' => $data['recordCount'],
            'attachmentCount' => $data['attachmentCount'],
            'originalBytes' => $data['originalBytes'],
            'progress' => $data['progress'],
            'result' => $data['result'],
            'error' => $data['error'],
            'expiredTime' => $token['expiredTime'],
        ];
    }

    private function assertExportPermission()
    {
        $user = $this->getCurrentUser();
        if (!$user->hasPermission('admin_v2_registration_record_export')
            || !$user->hasPermission('admin_v2_registration_record_download')
            || !$user->hasPermission('custom_export_permission')) {
            throw RegistrationException::RECORD_ACCESS_DENIED();
        }
    }

    private function getOwnedToken($token)
    {
        $this->assertExportPermission();
        $tokenData = $this->getTokenService()->verifyToken(self::TOKEN_TYPE, $token);
        if (!$tokenData || !is_array($tokenData['data'])
            || (int) $tokenData['userId'] !== (int) $this->getCurrentUser()->getId()) {
            throw RegistrationException::RECORD_ACCESS_DENIED();
        }

        return $tokenData;
    }

    private function getExportStorage()
    {
        return new RegistrationExportStorage($this->biz['topxia.upload.private_directory']);
    }

    private function getSettings()
    {
        $settings = $this->createService('System:SettingService')->get('registration', []);
        $settings = RegistrationSettings::fillDefaults(is_array($settings) ? $settings : []);

        $defaults = RegistrationSettings::defaults();
        $attachmentLimit = (int) $settings['export_attachment_limit_bytes'];
        $jobTimeout = (int) $settings['export_job_timeout_seconds'];

        return [
            'export_attachment_limit_bytes' => $attachmentLimit > 0 ? $attachmentLimit : $defaults['export_attachment_limit_bytes'],
            'export_job_timeout_seconds' => $jobTimeout > 0 ? $jobTimeout : $defaults['export_job_timeout_seconds'],
        ];
    }

    /**
     * @return RegistrationRecordService
     */
    private function getRecordService()
    {
        return $this->createService('Registration:RegistrationRecordService');
    }

    /**
     * @return UploadFileService
     */
    private function getUploadFileService()
    {
        return $this->createService('File:UploadFileService');
    }

    /**
     * @return TokenService
     */
    private function getTokenService()
    {
        return $this->createService('User:TokenService');
    }

    /**
     * @return QueueService
     */
    private function getQueueService()
    {
        return $this->createService('Queue:QueueService');
    }

    /**
     * @return LogService
     */
    private function getLogService()
    {
        return $this->createService('System:LogService');
    }
}
