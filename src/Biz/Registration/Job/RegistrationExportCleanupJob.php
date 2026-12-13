<?php

namespace Biz\Registration\Job;

use Biz\Registration\Export\RegistrationExportStorage;
use Biz\Registration\RegistrationSettings;
use Biz\System\Service\LogService;
use Codeages\Biz\Framework\Scheduler\AbstractJob;

class RegistrationExportCleanupJob extends AbstractJob
{
    const TEMP_ATTACHMENT_RETENTION_SECONDS = 86400;

    const TEMP_ATTACHMENT_BATCH_SIZE = 100;

    public function execute()
    {
        $settings = $this->biz->service('System:SettingService')->get('registration', []);
        $settings = RegistrationSettings::fillDefaults(is_array($settings) ? $settings : []);
        $defaults = RegistrationSettings::defaults();
        $retentionHours = (int) $settings['export_retention_hours'];
        $jobTimeout = (int) $settings['export_job_timeout_seconds'];
        $retentionHours = $retentionHours > 0 ? $retentionHours : $defaults['export_retention_hours'];
        $jobTimeout = $jobTimeout > 0 ? $jobTimeout : $defaults['export_job_timeout_seconds'];

        $storage = new RegistrationExportStorage($this->biz['topxia.upload.private_directory']);
        $this->logFailures('result', $storage->cleanupExpired('result', $retentionHours * 3600)['failed']);
        $this->logFailures('tmp', $storage->cleanupExpired('tmp', $jobTimeout)['failed']);
        $this->cleanupExpiredAttachments();
    }

    protected function cleanupExpiredAttachments()
    {
        $expiredBefore = time() - self::TEMP_ATTACHMENT_RETENTION_SECONDS;
        $files = $this->getUploadFileService()->searchUploadFiles([
            'targetType' => 'registration.record.temp',
            'endDate' => $expiredBefore,
            'endCount' => 1,
        ], ['createdTime' => 'ASC'], 0, self::TEMP_ATTACHMENT_BATCH_SIZE);
        $failedCount = 0;

        foreach ($files as $file) {
            try {
                if (!$this->deleteExpiredAttachment($file['id'], $expiredBefore)) {
                    ++$failedCount;
                }
            } catch (\Throwable $e) {
                ++$failedCount;
            }
        }

        if ($failedCount) {
            $this->getLogService()->error(
                'registration',
                'record_attachment_cleanup',
                sprintf('清理未提交的报名附件失败，失败数量：%d', $failedCount)
            );
        }
    }

    private function deleteExpiredAttachment($fileId, $expiredBefore)
    {
        $connection = $this->biz['db'];
        $connection->beginTransaction();
        try {
            $file = $this->getUploadFileDao()->get($fileId, ['lock' => true]);
            if (!$this->isExpiredAttachment($file, $expiredBefore)) {
                $connection->commit();

                return true;
            }

            $this->getUploadFileService()->deleteFile($fileId);
            $deleted = !$this->getUploadFileDao()->get($fileId);
            if ($deleted) {
                $connection->commit();
            } else {
                $connection->rollBack();
            }

            return $deleted;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    private function isExpiredAttachment($file, $expiredBefore)
    {
        return $file
            && 'registration.record.temp' === $file['targetType']
            && (int) $file['usedCount'] < 1
            && (int) $file['createdTime'] < $expiredBefore;
    }

    private function logFailures($type, array $failures)
    {
        if ($failures) {
            $this->getLogService()->error(
                'registration',
                'record_export_cleanup',
                sprintf('清理报名导出目录失败，目录类型：%s，失败数量：%d', $type, count($failures))
            );
        }
    }

    /**
     * @return LogService
     */
    protected function getLogService()
    {
        return $this->biz->service('System:LogService');
    }

    private function getUploadFileService()
    {
        return $this->biz->service('File:UploadFileService');
    }

    private function getUploadFileDao()
    {
        return $this->biz->dao('File:UploadFileDao');
    }
}
