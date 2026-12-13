<?php

namespace Tests\Unit\Registration\Service;

use Biz\BaseTestCase;
use Biz\Registration\RegistrationException;

class RegistrationRecordServiceTest extends BaseTestCase
{
    public function testPrefillAndCreateRecord()
    {
        $registration = $this->createPublishedRegistration();
        $userId = $this->getCurrentUser()->getId();
        $this->createService('User:UserService')->updateUserProfile($userId, [
            'truename' => 'Alice',
            'school' => 'Fudan University',
        ]);

        $prefill = $this->getRecordService()->getPrefillData($registration['id'], $userId);
        $this->assertSame('Alice', $prefill['name']);
        $this->assertSame('admin@admin.com', $prefill['email']);
        $this->assertSame('Fudan University', $prefill['school']);

        $record = $this->getRecordService()->createRecord(
            $registration['id'],
            $userId,
            $this->submission($registration['schemaHash'])
        );

        $this->assertStringStartsWith('REG-'.date('ymd').'-', $record['recordNo']);
        $this->assertSame('Alice', $record['applicantName']);
        $this->assertSame('alice@example.com', $record['formData']['email']);
        $this->assertSame(1, (int) $this->getRegistrationService()->getRegistration($registration['id'])['registeredCount']);
    }

    public function testPrefillsImportedUserFieldsOutsideBaseSection()
    {
        $registration = $this->createPublishedRegistration();
        $schema = $registration['formSchema'];
        $schema['fields'][] = [
            'key' => 'profile_weixin',
            'scope' => 'custom',
            'section' => 'registration',
            'profileSource' => 'weixin',
            'type' => 'text',
            'label' => ['zh' => '微信', 'en' => 'Weixin'],
            'required' => false,
            'enabled' => true,
            'config' => ['maxLength' => 255],
        ];
        $schema['fields'][] = [
            'key' => 'profile_selectfield1',
            'scope' => 'custom',
            'section' => 'registration',
            'profileSource' => 'selectField1',
            'type' => 'select',
            'label' => ['zh' => '区域', 'en' => 'Region'],
            'required' => false,
            'enabled' => true,
            'config' => ['options' => [
                ['value' => 'option_1', 'label' => ['zh' => '华东', 'en' => 'East China']],
                ['value' => 'option_2', 'label' => ['zh' => '华南', 'en' => 'South China']],
            ]],
        ];
        $registration = $this->getRegistrationService()->saveFormSchema($registration['id'], $schema, $registration['schemaHash']);
        $userId = $this->getCurrentUser()->getId();
        $this->createService('User:UserService')->updateUserProfile($userId, [
            'weixin' => 'alice-wechat',
            'selectField1' => '华东',
        ]);

        $prefill = $this->getRecordService()->getPrefillData($registration['id'], $userId);

        $this->assertSame('alice-wechat', $prefill['profile_weixin']);
        $this->assertSame('option_1', $prefill['profile_selectfield1']);
    }

    public function testPrefillsDefaultFieldsFromMatchingCustomUserFields()
    {
        $registration = $this->createPublishedRegistration();
        $nationalityField = $this->createService('User:UserFieldService')->addUserField([
            'field_type' => 'varchar',
            'field_title' => '国籍',
            'field_seq' => 1,
            'field_enabled' => 1,
        ]);
        $schoolField = $this->createService('User:UserFieldService')->addUserField([
            'field_type' => 'varchar',
            'field_title' => '学校',
            'field_seq' => 2,
            'field_enabled' => 1,
        ]);
        $userId = $this->getCurrentUser()->getId();
        $this->createService('User:UserService')->updateUserProfile($userId, [
            $nationalityField['fieldName'] => 'China',
            $schoolField['fieldName'] => 'Custom University',
            'school' => 'Legacy University',
        ]);

        $prefill = $this->getRecordService()->getPrefillData($registration['id'], $userId);

        $this->assertSame('China', $prefill['nationality']);
        $this->assertSame('Custom University', $prefill['school']);
    }

    public function testDuplicateSubmissionIsRejectedBeforeFullStatus()
    {
        $registration = $this->createPublishedRegistration(['quota' => 1]);
        $userId = $this->getCurrentUser()->getId();
        $this->getRecordService()->createRecord($registration['id'], $userId, $this->submission($registration['schemaHash']));

        $this->setExpectedException(RegistrationException::class, 'exception.registration.already_registered');
        $this->getRecordService()->createRecord($registration['id'], $userId, $this->submission($registration['schemaHash']));
    }

    public function testLastQuotaSlotCannotBeExceeded()
    {
        $registration = $this->createPublishedRegistration(['quota' => 1]);
        $this->getRecordService()->createRecord(
            $registration['id'],
            $this->getCurrentUser()->getId(),
            $this->submission($registration['schemaHash'])
        );
        $secondUser = $this->createService('User:UserService')->register([
            'nickname' => 'second-user',
            'email' => 'second-user@example.com',
            'password' => 'Second123!',
            'createdIp' => '127.0.0.1',
        ]);

        $this->setExpectedException(RegistrationException::class, 'exception.registration.full');
        $this->getRecordService()->createRecord(
            $registration['id'],
            $secondUser['id'],
            $this->submission($registration['schemaHash'], ['name' => 'Second User'])
        );
    }

    public function testStaleSchemaAndMissingConsentAreRejected()
    {
        $registration = $this->createPublishedRegistration();
        $submission = $this->submission(str_repeat('a', 64));

        try {
            $this->getRecordService()->createRecord($registration['id'], $this->getCurrentUser()->getId(), $submission);
            $this->fail('Stale schema hash should fail.');
        } catch (RegistrationException $e) {
            $this->assertSame('exception.registration.form_schema_changed', $e->getMessage());
        }

        $submission = $this->submission($registration['schemaHash']);
        $submission['consent'] = false;
        $this->setExpectedException(RegistrationException::class, 'exception.registration.consent_required');
        $this->getRecordService()->createRecord($registration['id'], $this->getCurrentUser()->getId(), $submission);
    }

    public function testSearchByApplicantNameOrRecordNumber()
    {
        $registration = $this->createPublishedRegistration();
        $record = $this->getRecordService()->createRecord(
            $registration['id'],
            $this->getCurrentUser()->getId(),
            $this->submission($registration['schemaHash'], ['name' => 'Alice 测试用户'])
        );

        $this->assertCount(1, $this->getRecordService()->searchRecords(['keyword' => 'Alice'], ['id' => 'ASC'], 0, 10));
        $this->assertCount(1, $this->getRecordService()->searchRecords(['keyword' => '测试'], ['id' => 'ASC'], 0, 10));
        $this->assertCount(1, $this->getRecordService()->searchRecords(['keyword' => substr($record['recordNo'], -6)], ['id' => 'ASC'], 0, 10));
        $this->assertCount(1, $this->getRecordService()->findRecordsByNos([$record['recordNo']]));
        $this->assertNull($this->getRecordService()->getRecordByNo('测试'));
        $this->assertSame([], $this->getRecordService()->findRecordsByNos(['测试']));
    }

    public function testBindingFailureRollsBackTransaction()
    {
        $registration = $this->createPublishedRegistration();
        $uploadFileService = $this->mockBiz('File:UploadFileService');
        $uploadFileService->shouldReceive('createUseFiles')->once()->andReturnUsing(function ($fileIds, $targetId) {
            $this->createDao('File:FileUsedDao')->create([
                'fileId' => 999,
                'targetType' => 'registration.record',
                'targetId' => $targetId,
                'type' => 'attachment',
                'createdTime' => time(),
            ]);
            throw new \RuntimeException('binding failed');
        });

        try {
            $this->getRecordService()->createRecord(
                $registration['id'],
                $this->getCurrentUser()->getId(),
                $this->submission($registration['schemaHash'])
            );
            $this->fail('Binding failure should roll back.');
        } catch (\RuntimeException $e) {
            $this->assertSame('binding failed', $e->getMessage());
        }

        // BaseTestCase wraps each test in an outer transaction, so the inner rollback marks it rollback-only.
        $this->assertTrue($this->getBiz()['db']->isRollbackOnly());
    }

    private function createPublishedRegistration(array $fields = [])
    {
        $this->createService('Registration:RegistrationTypeConfigService')->setModuleEnabled(true);
        $registration = $this->getRegistrationService()->createRegistration(array_merge([
            'typeCode' => 'events',
            'slug' => 'alumni-event',
            'title' => ['zh' => '校友活动', 'en' => 'Alumni event'],
            'subtitle' => ['zh' => '校友会', 'en' => 'Alumni association'],
            'summary' => ['zh' => '活动摘要', 'en' => 'Event summary'],
            'content' => ['zh' => '<p>活动正文</p>', 'en' => '<p>Event content</p>'],
            'location' => ['zh' => '上海', 'en' => 'Shanghai'],
            'deadline' => time() + 86400,
        ], $fields));

        return $this->getRegistrationService()->publishRegistration($registration['id']);
    }

    private function submission($schemaHash, array $values = [])
    {
        return [
            'schemaHash' => $schemaHash,
            'values' => array_merge([
                'name' => 'Alice',
                'nationality' => 'China',
                'email' => 'alice@example.com',
                'school' => 'Fudan University',
                'wechat' => 'alice-wechat',
            ], $values),
            'files' => [],
            'consent' => true,
        ];
    }

    private function getRegistrationService()
    {
        return $this->createService('Registration:RegistrationService');
    }

    private function getRecordService()
    {
        return $this->createService('Registration:RegistrationRecordService');
    }
}
