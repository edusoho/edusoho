<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Certificate;

use ApiBundle\Api\Resource\Certificate\CertificateRecordFilter;
use PHPUnit\Framework\TestCase;

class CertificateRecordFilterTest extends TestCase
{
    public function testFilterKeepsOnlyTheDocumentedFieldsIncludingNestedObjects()
    {
        $data = $this->record();
        $data['user'] = [
            'id' => '1024', 'nickname' => 'student', 'truename' => '学员',
            'email' => 'private@example.test', 'verifiedMobile' => '13800000000', 'idcard' => 'private-idcard',
        ];
        $data['target'] = ['type' => 'course', 'id' => '88', 'title' => '培训', 'creator' => 999];
        $data['certificate'] = [
            'id' => '12', 'name' => '结业证书', 'targetType' => 'course', 'targetId' => '88',
            'description' => '完成培训后发放', 'templateId' => '6', 'code' => 'COURSE2026',
            'status' => 'published', 'expiryDay' => '0', 'autoIssue' => '0', 'creator' => 999,
        ];
        $data['image'] = [
            'mimeType' => 'image/png', 'encoding' => 'base64', 'data' => 'png-base64',
            'fileName' => '结业证书.png', 'sourcePath' => '/private/template.png',
        ];
        $data['qrcodeUrl'] = 'https://school.example/common/qrcode';

        (new CertificateRecordFilter())->filter($data);

        $this->assertSame(358, $data['id']);
        $this->assertSame(12, $data['certificateId']);
        $this->assertSame(['id' => 1024, 'nickname' => 'student', 'truename' => '学员'], $data['user']);
        $this->assertSame(['type' => 'course', 'id' => 88, 'title' => '培训'], $data['target']);
        $this->assertSame(12, $data['certificate']['id']);
        $this->assertSame(88, $data['certificate']['targetId']);
        $this->assertSame(6, $data['certificate']['templateId']);
        $this->assertSame(0, $data['certificate']['expiryDay']);
        $this->assertFalse($data['certificate']['autoIssue']);
        $this->assertSame([
            'mimeType' => 'image/png', 'encoding' => 'base64', 'data' => 'png-base64', 'fileName' => '结业证书.png',
        ], $data['image']);
        $this->assertArrayNotHasKey('creator', $data['certificate']);
        foreach (['userId', 'targetType', 'targetId', 'auditTime', 'auditUserId', 'rejectReason', 'email', 'verifiedMobile', 'idcard'] as $field) {
            $this->assertArrayNotHasKey($field, $data);
        }
    }

    /**
     * @dataProvider absentTimes
     */
    public function testMissingTimestampsBecomeNullInsteadOfEpochOrCurrentTime($time)
    {
        $data = $this->record();
        foreach (['issueTime', 'expiryTime', 'createdTime', 'updatedTime'] as $field) {
            $data[$field] = $time;
        }

        (new CertificateRecordFilter())->filter($data);

        foreach (['issueTime', 'expiryTime', 'createdTime', 'updatedTime'] as $field) {
            $this->assertNull($data[$field]);
        }
    }

    public function absentTimes()
    {
        return [[0], ['0'], [null], ['']];
    }

    public function testAllTimestampsUseIso8601AndPreserveLongTermExpiry()
    {
        $data = $this->record();

        (new CertificateRecordFilter())->filter($data);

        $this->assertSame(date('c', 1722470400), $data['issueTime']);
        $this->assertSame(date('c', 1722470400), $data['createdTime']);
        $this->assertSame(date('c', 1722470401), $data['updatedTime']);
        $this->assertNull($data['expiryTime']);
    }

    public function testRepeatedFilteringPreservesFormattedTimestamps()
    {
        $data = $this->record();
        $data['expiryTime'] = '1754006400';
        $filter = new CertificateRecordFilter();
        $filter->filter($data);
        $onceFiltered = $data;

        $filter->filter($data);

        $this->assertSame($onceFiltered, $data);
        $this->assertSame(date('c', 1754006400), $data['expiryTime']);
    }

    public function testPagedRecordsAreFilteredWithoutChangingPaging()
    {
        $data = [
            'data' => [$this->record(), $this->record()],
            'paging' => ['total' => 30, 'offset' => 10, 'limit' => 2],
        ];

        (new CertificateRecordFilter())->filters($data);

        $this->assertSame(['total' => 30, 'offset' => 10, 'limit' => 2], $data['paging']);
        foreach ($data['data'] as $record) {
            $this->assertSame(358, $record['id']);
            $this->assertNull($record['expiryTime']);
            $this->assertArrayNotHasKey('rejectReason', $record);
            $this->assertArrayNotHasKey('auditUserId', $record);
            $this->assertArrayNotHasKey('certificate', $record);
            $this->assertArrayNotHasKey('image', $record);
        }
    }

    private function record()
    {
        return [
            'id' => '358', 'certificateId' => '12', 'certificateCode' => 'COURSE2026104832',
            'user' => ['id' => '1024', 'nickname' => 'student', 'truename' => '学员'],
            'target' => ['type' => 'course', 'id' => '88', 'title' => '培训'], 'status' => 'valid',
            'issueTime' => '1722470400', 'expiryTime' => '0',
            'createdTime' => '1722470400', 'updatedTime' => '1722470401',
            'userId' => 1024, 'targetType' => 'course', 'targetId' => 88,
            'auditTime' => 1722470400, 'auditUserId' => 999, 'rejectReason' => 'internal-only',
            'email' => 'private@example.test', 'verifiedMobile' => '13800000000', 'idcard' => 'private-idcard',
        ];
    }
}
