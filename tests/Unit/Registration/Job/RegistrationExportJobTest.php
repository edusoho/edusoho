<?php

namespace Tests\Unit\Registration\Job;

use Biz\Registration\Job\RegistrationExportJob;
use Codeages\Biz\Framework\Queue\Job;

class RegistrationExportJobTest extends \PHPUnit_Framework_TestCase
{
    public function testTransientFailureIsRequeuedToDatabase()
    {
        $service = new FakeExportService();
        $queue = new FakeQueueService();
        $job = new TestableRegistrationExportJob([
            'token' => 'token',
            'tokenId' => 99,
            'recordIds' => [1],
        ], ['timeout' => 21600]);
        $logService = new FakeLogService();
        $job->dependencies($service, new FailingArchiveBuilder(), $queue, $logService);

        $this->assertSame(Job::FINISHED, $job->execute());
        $this->assertSame('database', $queue->queueName);
        $this->assertSame(1, $queue->job->getBody()['attempt']);
        $this->assertSame('retrying', $service->changes[1]['status']);
        $this->assertCount(1, $logService->messages);
        $this->assertFalse(strpos($logService->messages[0], '/private/export/task-99'));
        $this->assertNotFalse(strpos($logService->messages[0], 'Temporary storage failure'));
        $this->assertNotFalse(strpos($logService->messages[0], 'RegistrationExportJobTest.php:'));
    }

    public function testThirdTransientFailureBecomesStableFailure()
    {
        $service = new FakeExportService();
        $queue = new FakeQueueService();
        $job = new TestableRegistrationExportJob([
            'token' => 'token',
            'tokenId' => 99,
            'recordIds' => [1],
            'attempt' => 2,
        ], ['timeout' => 21600]);
        $job->dependencies($service, new FailingArchiveBuilder(), $queue, new FakeLogService());

        $result = $job->execute();

        $this->assertSame(Job::FAILED, $result[0]);
        $this->assertNull($queue->job);
        $this->assertSame('failed', $service->changes[1]['status']);
        $this->assertSame('EXPORT_FAILED', $service->changes[1]['error']['code']);
    }
}

class TestableRegistrationExportJob extends RegistrationExportJob
{
    private $exportService;
    private $archiveBuilder;
    private $queueService;
    private $logService;

    public function dependencies($exportService, $archiveBuilder, $queueService, $logService)
    {
        $this->exportService = $exportService;
        $this->archiveBuilder = $archiveBuilder;
        $this->queueService = $queueService;
        $this->logService = $logService;
    }

    protected function getExportService()
    {
        return $this->exportService;
    }

    protected function getArchiveBuilder()
    {
        return $this->archiveBuilder;
    }

    protected function getQueueService()
    {
        return $this->queueService;
    }

    protected function getLogService()
    {
        return $this->logService;
    }
}

class FakeExportService
{
    public $changes = [];

    public function updateExportTask($token, array $changes)
    {
        $this->changes[] = $changes;

        return [
            'id' => 99,
            'data' => [
                'locale' => 'zh_CN',
                'recordCount' => 1,
                'attachmentCount' => 0,
                'progress' => [
                    'records' => ['processed' => 0, 'total' => 1],
                    'attachments' => ['processed' => 0, 'total' => 0],
                ],
            ],
        ];
    }
}

class FailingArchiveBuilder
{
    public function build(array $token, array $recordIds, $callback)
    {
        throw new \RuntimeException('Temporary storage failure: /private/export/task-99');
    }
}

class FakeQueueService
{
    public $job;
    public $queueName;

    public function pushJob($job, $queueName)
    {
        $this->job = $job;
        $this->queueName = $queueName;
    }
}

class FakeLogService
{
    public $messages = [];

    public function error($module, $action, $message, $data = null)
    {
        $this->messages[] = $message;
    }
}
