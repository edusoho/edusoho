<?php

namespace Tests\Unit\Registration\Service;

use Biz\BaseTestCase;
use Biz\Registration\Form\DefaultSchemaFactory;
use Biz\Registration\RegistrationException;

class RegistrationServiceTest extends BaseTestCase
{
    public function testCreateUsesEnabledTypeAndDefaultSchema()
    {
        $registration = $this->getRegistrationService()->createRegistration($this->createFields());

        $this->assertSame('draft', $registration['status']);
        $this->assertSame(['name', 'nationality', 'email', 'school'], array_column($registration['formSchema']['fields'], 'key'));
        $this->assertSame('<p>Content</p>', $registration['content']['en']);
        $this->assertSame('Title', $registration['title']['en']);
        $this->assertSame(64, strlen($registration['schemaHash']));
    }

    public function testCreatePurifiesRichTextContent()
    {
        $registration = $this->getRegistrationService()->createRegistration($this->createFields([
            'content' => [
                'zh' => '<p onclick="alert(1)">正文</p><script>alert(1)</script>',
                'en' => '<p>Content</p><img src="x" onerror="alert(1)">',
            ],
        ]));

        $this->assertNotFalse(strpos($registration['content']['zh'], '<p>正文</p>'));
        $this->assertFalse(strpos($registration['content']['zh'], '<script'));
        $this->assertFalse(strpos($registration['content']['zh'], 'onclick'));
        $this->assertFalse(strpos($registration['content']['en'], 'onerror'));
    }

    public function testCreateRejectsIncompleteRequiredContent()
    {
        $this->setExpectedException(RegistrationException::class, 'exception.registration.config_invalid');
        $this->getRegistrationService()->createRegistration($this->createFields([
            'summary' => ['zh' => '摘要', 'en' => ''],
        ]));
    }

    public function testCreateRejectsExpiredDeadline()
    {
        $this->setExpectedException(RegistrationException::class, 'exception.registration.deadline_reached');
        $this->getRegistrationService()->createRegistration($this->createFields([
            'deadline' => time() - 1,
        ]));
    }

    public function testDisabledTypeCannotCreateOrPublish()
    {
        $this->getTypeConfigService()->updateType('events', ['enabled' => false]);

        try {
            $this->getRegistrationService()->createRegistration($this->createFields(['typeCode' => 'events']));
            $this->fail('Disabled type should not create a project.');
        } catch (RegistrationException $e) {
            $this->assertSame('exception.registration.type_disabled', $e->getMessage());
        }

        $registration = $this->getRegistrationService()->createRegistration($this->createFields());
        $this->getTypeConfigService()->updateType('jobs', ['enabled' => false]);

        $this->setExpectedException(RegistrationException::class, 'exception.registration.type_disabled');
        $this->getRegistrationService()->publishRegistration($registration['id']);
    }

    public function testProjectLifecycleAndApplyStatus()
    {
        $service = $this->getRegistrationService();
        $registration = $service->createRegistration($this->createFields());

        $this->assertSame('disabled', $service->getApplyStatus($registration['id']));
        $this->getTypeConfigService()->setModuleEnabled(true);
        $registration = $service->publishRegistration($registration['id']);
        $this->assertSame('open', $service->getApplyStatus($registration['id']));

        $registration = $service->offlineRegistration($registration['id']);
        $this->assertSame('offline', $registration['status']);
        $registration = $service->deleteRegistration($registration['id']);
        $this->assertGreaterThan(0, $registration['deletedTime']);
        $this->assertNull($service->getRegistration($registration['id']));
    }

    public function testUpdateCanDisableFrontendApplication()
    {
        $service = $this->getRegistrationService();
        $registration = $service->createRegistration($this->createFields());

        $updated = $service->updateRegistration($registration['id'], ['applyEnabled' => false]);

        $this->assertSame(0, (int) $updated['applyEnabled']);
        $this->assertSame('disabled', $service->getApplyStatus($registration['id']));
    }

    public function testUpdateRejectsIncompleteRequiredContent()
    {
        $service = $this->getRegistrationService();
        $registration = $service->createRegistration($this->createFields());

        $this->setExpectedException(RegistrationException::class, 'exception.registration.config_invalid');
        $service->updateRegistration($registration['id'], [
            'title' => ['zh' => '标题', 'en' => ''],
        ]);
    }

    public function testFindRegistrationsForRecordsIncludesSoftDeletedProjects()
    {
        $service = $this->getRegistrationService();
        $registration = $service->createRegistration($this->createFields());
        $service->deleteRegistration($registration['id']);

        $projects = $service->findRegistrationsByIdsForRecords([$registration['id']]);

        $this->assertCount(1, $projects);
        $this->assertSame($registration['id'], $projects[0]['id']);
        $this->assertGreaterThan(0, $projects[0]['deletedTime']);
        $this->assertSame(64, strlen($projects[0]['schemaHash']));
    }

    public function testSaveFormSchemaChecksHashAndLocksAfterRegistration()
    {
        $service = $this->getRegistrationService();
        $registration = $service->createRegistration($this->createFields());
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][0]['required'] = false;

        $updated = $service->saveFormSchema($registration['id'], $schema, $registration['schemaHash']);
        $this->assertFalse($updated['formSchema']['fields'][0]['required']);

        try {
            $service->saveFormSchema($registration['id'], $schema, $registration['schemaHash']);
            $this->fail('A stale schema hash should be rejected.');
        } catch (RegistrationException $e) {
            $this->assertSame('exception.registration.form_schema_changed', $e->getMessage());
        }

        $this->createRecord($registration['id'], 99);
        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_schema_locked');
        $service->saveFormSchema($registration['id'], $schema, $updated['schemaHash']);
    }

    public function testSaveFormSchemaRejectsIncompleteField()
    {
        $service = $this->getRegistrationService();
        $registration = $service->createRegistration($this->createFields());
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][] = [
            'key' => 'short_bio',
            'scope' => 'custom',
            'type' => 'textarea',
            'label' => ['zh' => '简介', 'en' => ''],
            'required' => false,
            'enabled' => true,
            'config' => ['maxLength' => 500],
        ];

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_validation_failed');
        $service->saveFormSchema($registration['id'], $schema, $registration['schemaHash']);
    }

    public function testRecountAndAlreadyRegisteredStatus()
    {
        $service = $this->getRegistrationService();
        $registration = $service->createRegistration($this->createFields(['quota' => 1]));
        $this->getTypeConfigService()->setModuleEnabled(true);
        $service->publishRegistration($registration['id']);
        $this->createRecord($registration['id'], 99);

        $this->assertSame('already_registered', $service->getApplyStatus($registration['id'], 99));
        $this->assertSame(1, $service->recountRegisteredCounts());
        $this->assertSame('full', $service->getApplyStatus($registration['id']));
        $this->assertSame(1, (int) $service->getRegistration($registration['id'])['registeredCount']);
    }

    public function testSearchAndWritesUseSelectedOrganization()
    {
        $this->createService('System:SettingService')->set('magic', ['enable_org' => 1]);
        $rootProject = $this->getRegistrationService()->createRegistration($this->createFields());
        $childOrg = $this->createService('Org:OrgService')->createOrg(['name' => 'Child', 'code' => 'child']);
        $this->selectOrg($childOrg);
        $childProject = $this->getRegistrationService()->createRegistration($this->createFields(['slug' => 'child-project']));

        $this->assertSame($childOrg['id'], (int) $childProject['orgId']);
        $this->assertSame(1, $this->getRegistrationService()->countRegistrations([]));
        $this->assertSame(2, $this->getRegistrationService()->countRegistrations([], false));
        $this->assertNull($this->getRegistrationService()->getRegistration($rootProject['id']));
    }

    private function createFields(array $fields = [])
    {
        return array_merge([
            'typeCode' => 'jobs',
            'slug' => 'international-role',
            'title' => ['zh' => '<b>标题</b>', 'en' => '<b>Title</b>'],
            'subtitle' => ['zh' => '机构', 'en' => 'Organization'],
            'summary' => ['zh' => '摘要', 'en' => 'Summary'],
            'content' => ['zh' => '<p>正文</p>', 'en' => '<p>Content</p>'],
            'location' => ['zh' => '上海', 'en' => 'Shanghai'],
            'deadline' => time() + 86400,
        ], $fields);
    }

    private function createRecord($registrationId, $userId)
    {
        return $this->createDao('Registration:RegistrationRecordDao')->create([
            'registrationId' => $registrationId,
            'userId' => $userId,
            'applicantName' => 'Applicant',
            'formData' => ['name' => 'Applicant'],
            'attachmentMap' => [],
            'submittedIp' => '127.0.0.1',
        ]);
    }

    private function selectOrg(array $org)
    {
        $user = $this->getCurrentUser();
        $data = $user->toArray();
        $data['selectOrg'] = $org;
        $user->fromArray($data);
        $this->getBiz()['user'] = $user;
    }

    private function getRegistrationService()
    {
        return $this->createService('Registration:RegistrationService');
    }

    private function getTypeConfigService()
    {
        return $this->createService('Registration:RegistrationTypeConfigService');
    }
}
