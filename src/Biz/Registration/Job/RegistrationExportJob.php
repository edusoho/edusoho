<?php

namespace Biz\Registration\Job;

use Biz\Registration\Export\RegistrationExportArchiveBuilder;
use Biz\Registration\Export\RegistrationExportStorage;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationExportService;
use Biz\System\Service\LogService;
use Codeages\Biz\Framework\Queue\AbstractJob;
use Codeages\Biz\Framework\Queue\Service\QueueService;

class RegistrationExportJob extends AbstractJob
{
    const MAX_RETRIES = 2;

    public function execute()
    {
        try {
            return $this->executeTask();
        } catch (\Throwable $e) {
            $body = $this->getBody();
            if (is_array($body) && !empty($body['token'])) {
                try {
                    $this->failTask($body['token'], 'EXPORT_FAILED', 'The export task failed unexpectedly.');
                } catch (\Throwable $ignored) {
                }
            }
            try {
                $this->logFailure($e, is_array($body) ? $body : [], false);
            } catch (\Throwable $ignored) {
            }

            return [self::FAILED, 'EXPORT_FAILED'];
        }
    }

    private function executeTask()
    {
        $body = $this->getBody();
        if (!is_array($body) || empty($body['token']) || empty($body['tokenId']) || empty($body['recordIds'])
            || !is_array($body['recordIds'])) {
            return [self::FAILED, 'Registration export job body is invalid.'];
        }

        $token = $this->getExportService()->updateExportTask($body['token'], [
            'status' => 'processing',
            'result' => null,
            'error' => null,
        ]);
        if (!$token) {
            return self::FINISHED;
        }
        if ((int) $token['id'] !== (int) $body['tokenId']) {
            $this->failTask($body['token'], 'EXPORT_SELECTION_INVALID', $this->message($token, '导出任务无效。', 'The export task is invalid.'));

            return [self::FAILED, 'Registration export token does not match the job body.'];
        }

        $progress = $token['data']['progress'];
        try {
            $result = $this->getArchiveBuilder()->build(
                $token,
                $body['recordIds'],
                function ($phase, $processed) use ($body, &$progress) {
                    $progress[$phase]['processed'] = (int) $processed;
                    if (!$this->getExportService()->updateExportTask($body['token'], ['progress' => $progress])) {
                        throw RegistrationException::EXPORT_SELECTION_INVALID();
                    }
                }
            );
            $updated = $this->getExportService()->updateExportTask($body['token'], [
                'status' => 'finished',
                'progress' => [
                    'records' => ['processed' => $token['data']['recordCount'], 'total' => $token['data']['recordCount']],
                    'attachments' => ['processed' => $token['data']['attachmentCount'], 'total' => $token['data']['attachmentCount']],
                ],
                'result' => [
                    'fileName' => $result['fileName'],
                    'size' => $result['fileSize'],
                    'downloadUrl' => '/admin/v2/registration/records/export/'.rawurlencode($body['token']).'/download',
                ],
                'error' => null,
            ]);
            if (!$updated) {
                $this->getExportStorage()->removeResultDirectory($token['id']);

                return [self::FAILED, 'Registration export token expired before completion.'];
            }

            return self::FINISHED;
        } catch (RegistrationException $e) {
            $error = $this->registrationError($e, $token);
            $this->failTask($body['token'], $error['code'], $error['message']);
            $this->logFailure($e, $body, false);

            return [self::FAILED, $error['code']];
        } catch (\Throwable $e) {
            $attempt = isset($body['attempt']) ? (int) $body['attempt'] : 0;
            if ($attempt < self::MAX_RETRIES && $this->queueRetry($body, $token, $attempt + 1)) {
                $this->logFailure($e, $body, true);

                return self::FINISHED;
            }

            $this->failTask(
                $body['token'],
                'EXPORT_FAILED',
                $this->message($token, '导出文件生成失败，请重新发起导出。', 'The export failed. Please start a new export.')
            );
            $this->logFailure($e, $body, false);

            return [self::FAILED, 'EXPORT_FAILED'];
        }
    }

    private function queueRetry(array $body, array $token, $attempt)
    {
        $progress = $token['data']['progress'];
        $progress['records']['processed'] = 0;
        $progress['attachments']['processed'] = 0;
        $updated = $this->getExportService()->updateExportTask($body['token'], [
            'status' => 'retrying',
            'progress' => $progress,
            'result' => null,
            'error' => [
                'code' => 'EXPORT_RETRYING',
                'message' => $this->message($token, '导出暂时失败，正在重试。', 'The export is being retried.'),
            ],
        ]);
        if (!$updated) {
            return false;
        }
        $body['attempt'] = $attempt;
        try {
            $job = new self($body, ['timeout' => $this->getMetadata('timeout')]);
            $this->getQueueService()->pushJob($job, 'database');

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function failTask($token, $code, $message)
    {
        $this->getExportService()->updateExportTask($token, [
            'status' => 'failed',
            'result' => null,
            'error' => ['code' => $code, 'message' => $message],
        ]);
    }

    private function registrationError(RegistrationException $exception, array $token)
    {
        if (RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE === $exception->getCode()) {
            return [
                'code' => 'EXPORT_ATTACHMENT_UNAVAILABLE',
                'message' => $this->message($token, '附件缺失或无法读取。', 'An attachment is missing or unreadable.'),
            ];
        }

        return [
            'code' => 'EXPORT_SELECTION_INVALID',
            'message' => $this->message($token, '导出记录已失效，请重新选择。', 'The selected records are no longer available.'),
        ];
    }

    private function message(array $token, $zh, $en)
    {
        $locale = isset($token['data']['locale']) ? $token['data']['locale'] : 'zh_CN';

        return 0 === strpos(strtolower((string) $locale), 'en') ? $en : $zh;
    }

    private function logFailure(\Throwable $exception, array $body, $willRetry)
    {
        try {
            $this->getLogService()->error('registration', 'record_export_job', sprintf(
                '报名导出任务%s，Token ID：%d，异常类型：%s，错误码：%d，异常信息：%s，位置：%s:%d',
                $willRetry ? '重试' : '失败',
                isset($body['tokenId']) ? (int) $body['tokenId'] : 0,
                get_class($exception),
                (int) $exception->getCode(),
                $this->sanitizeExceptionMessage($exception->getMessage()),
                basename($exception->getFile()),
                $exception->getLine()
            ));
        } catch (\Throwable $ignored) {
        }
    }

    private function sanitizeExceptionMessage($message)
    {
        $message = preg_replace('#(?:[A-Za-z]:[\\\\/]|/)[^\s,;]*#', '[path]', (string) $message);
        $message = preg_replace('/\s+/', ' ', trim($message));

        return substr($message, 0, 500);
    }

    protected function getArchiveBuilder()
    {
        return new RegistrationExportArchiveBuilder($this->biz, $this->getExportStorage());
    }

    private function getExportStorage()
    {
        return new RegistrationExportStorage($this->biz['topxia.upload.private_directory']);
    }

    /**
     * @return RegistrationExportService
     */
    protected function getExportService()
    {
        return $this->biz->service('Registration:RegistrationExportService');
    }

    /**
     * @return QueueService
     */
    protected function getQueueService()
    {
        return $this->biz->service('Queue:QueueService');
    }

    /**
     * @return LogService
     */
    protected function getLogService()
    {
        return $this->biz->service('System:LogService');
    }
}
