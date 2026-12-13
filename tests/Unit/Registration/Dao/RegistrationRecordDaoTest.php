<?php

namespace Tests\Unit\Registration\Dao;

use Tests\Unit\Base\BaseDaoTestCase;

class RegistrationRecordDaoTest extends BaseDaoTestCase
{
    public function testGetByRecordNoAndRegistrationUser()
    {
        $record = $this->mockDataObject();

        $byRecordNo = $this->getDao()->getByRecordNo('REG00000001');
        $byUser = $this->getDao()->getByRegistrationIdAndUserId(10, 20);

        $this->assertEquals($record['id'], $byRecordNo['id']);
        $this->assertEquals($record['id'], $byUser['id']);
        $this->assertSame('Alice', $byUser['formData']['name']);
    }

    public function testFindByIds()
    {
        $first = $this->mockDataObject();
        $second = $this->mockDataObject([
            'recordNo' => 'REG00000002',
            'registrationId' => 11,
            'userId' => 21,
        ]);

        $records = $this->getDao()->findByIds([$second['id'], $first['id']]);

        $actualIds = array_column($records, 'id');
        $expectedIds = [$first['id'], $second['id']];
        sort($actualIds);
        sort($expectedIds);

        $this->assertCount(2, $records);
        $this->assertEquals($expectedIds, $actualIds);
    }

    public function testFindByRecordNosAndKeyword()
    {
        $first = $this->mockDataObject();
        $second = $this->mockDataObject([
            'recordNo' => 'REG00000002',
            'registrationId' => 11,
            'userId' => 21,
            'applicantName' => 'Bob',
        ]);

        $records = $this->getDao()->findByRecordNos([$second['recordNo'], $first['recordNo']]);
        $this->assertCount(2, $records);
        $this->assertCount(1, $this->getDao()->search([
            'recordNoKeyword' => '00000002',
            'applicantNameKeyword' => '%00000002%',
        ], ['id' => 'ASC'], 0, 10));
        $this->assertCount(1, $this->getDao()->search([
            'recordNoKeyword' => 'Alice',
            'applicantNameKeyword' => '%Alice%',
        ], ['id' => 'ASC'], 0, 10));
    }

    protected function getDefaultMockFields()
    {
        return [
            'recordNo' => 'REG00000001',
            'registrationId' => 10,
            'userId' => 20,
            'applicantName' => 'Alice',
            'formData' => ['name' => 'Alice', 'email' => 'alice@example.com'],
            'attachmentMap' => ['resume' => 100],
            'submittedIp' => '127.0.0.1',
        ];
    }
}
