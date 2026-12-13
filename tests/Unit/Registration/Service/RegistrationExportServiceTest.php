<?php

namespace Tests\Unit\Registration\Service;

use Biz\BaseTestCase;
use Biz\Registration\Job\RegistrationExportJob;
use Mockery;

class RegistrationExportServiceTest extends BaseTestCase
{
    public function testCreateTaskFreezesRecordIdsAndUsesDatabaseQueue()
    {
        $this->createService('Registration:RegistrationTypeConfigService')->setModuleEnabled(true);
        $registration = $this->createService('Registration:RegistrationService')->createRegistration([
            'typeCode' => 'events',
            'slug' => 'export-event',
            'title' => ['zh' => '导出活动', 'en' => 'Export event'],
            'summary' => ['zh' => '活动摘要', 'en' => 'Event summary'],
            'content' => ['zh' => '<p>活动正文</p>', 'en' => '<p>Event content</p>'],
            'deadline' => time() + 86400,
        ]);
        $registration = $this->createService('Registration:RegistrationService')->publishRegistration($registration['id']);
        $record = $this->createService('Registration:RegistrationRecordService')->createRecord(
            $registration['id'],
            $this->getCurrentUser()->getId(),
            [
                'schemaHash' => $registration['schemaHash'],
                'values' => [
                    'name' => 'Alice',
                    'nationality' => 'China',
                    'email' => 'alice@example.com',
                    'school' => 'Fudan University',
                    'wechat' => 'alice-wechat',
                ],
                'files' => [],
                'consent' => true,
            ]
        );

        $this->mockBiz('Queue:QueueService')
            ->shouldReceive('pushJob')
            ->once()
            ->with(Mockery::on(function ($job) use ($record) {
                return $job instanceof RegistrationExportJob
                    && $job->getBody()['tokenId'] > 0
                    && [$record['id']] === $job->getBody()['recordIds'];
            }), 'database');

        $exportService = $this->createService('Registration:RegistrationExportService');
        $task = $exportService->createExportTask([$record['recordNo']]);

        $this->assertSame('pending', $task['status']);
        $this->assertSame(1, $task['recordCount']);
        $this->assertSame(0, $task['attachmentCount']);
        $this->assertNotEmpty($task['token']);
        $this->assertSame($task, $exportService->getExportTask($task['token']));

        $exportService->updateExportTask($task['token'], ['status' => 'finished']);
        $exportService->recordExportDownload($task['token']);
        $exportService->recordExportDownload($task['token']);
        $this->assertSame('finished', $exportService->getExportTask($task['token'])['status']);
    }
}
