<?php

namespace Tests\Unit\Registration\Job;

use Biz\BaseTestCase;
use Biz\Registration\Job\RegistrationExportCleanupJob;

class RegistrationExportCleanupJobTest extends BaseTestCase
{
    public function testCleanupOnlyDeletesExpiredUnsubmittedAttachments()
    {
        $expired = $this->createUploadFile(910001, 'registration.record.temp', 0, time() - 90000);
        $submitted = $this->createUploadFile(910002, 'registration.record.temp', 1, time() - 90000);
        $recent = $this->createUploadFile(910003, 'registration.record.temp', 0, time());
        $other = $this->createUploadFile(910004, 'course-activity', 0, time() - 90000);

        $job = new TestableRegistrationExportCleanupJob([], $this->getBiz());
        $job->cleanupExpiredAttachmentsForTest();

        $this->assertNull($this->getUploadFileDao()->get($expired['id']));
        $this->assertNotNull($this->getUploadFileDao()->get($submitted['id']));
        $this->assertNotNull($this->getUploadFileDao()->get($recent['id']));
        $this->assertNotNull($this->getUploadFileDao()->get($other['id']));
    }

    private function createUploadFile($id, $targetType, $usedCount, $createdTime)
    {
        return $this->getUploadFileDao()->create([
            'id' => $id,
            'globalId' => 0,
            'status' => 'ok',
            'hashId' => $targetType.'/1/test-'.$id.'.pdf',
            'targetId' => 1,
            'targetType' => $targetType,
            'filename' => 'test.pdf',
            'ext' => 'pdf',
            'convertHash' => 'ch-'.$targetType.'/1/test-'.$id.'.pdf',
            'storage' => 'local',
            'convertStatus' => 'none',
            'isPublic' => 0,
            'canDownload' => 0,
            'usedCount' => $usedCount,
            'updatedUserId' => 1,
            'createdUserId' => 1,
            'audioConvertStatus' => 'none',
            'mp4ConvertStatus' => 'none',
            'length' => 0,
            'type' => 'document',
            'fileSize' => 1024,
            'createdTime' => $createdTime,
            'updatedTime' => $createdTime,
        ]);
    }

    private function getUploadFileDao()
    {
        return $this->createDao('File:UploadFileDao');
    }
}

class TestableRegistrationExportCleanupJob extends RegistrationExportCleanupJob
{
    public function cleanupExpiredAttachmentsForTest()
    {
        $this->cleanupExpiredAttachments();
    }
}
