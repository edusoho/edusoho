<?php

namespace Tests\Unit\Registration\Service;

use Biz\BaseTestCase;
use Biz\Registration\RegistrationException;
use Biz\Registration\RegistrationSettings;

class RegistrationTypeConfigServiceTest extends BaseTestCase
{
    public function testDefaultTypesAndModuleSwitch()
    {
        $service = $this->getTypeConfigService();

        $this->assertFalse($service->isModuleEnabled());
        $this->assertSame(['jobs', 'events', 'study'], array_column($service->findTypes(), 'typeCode'));
        $this->assertTrue($service->setModuleEnabled(true));
        $this->assertTrue($service->isModuleEnabled());
    }

    public function testCreateTypeGeneratesUniqueCodeAndPreservesOtherSettings()
    {
        $setting = RegistrationSettings::defaults();
        $setting['custom_key'] = 'kept';
        $this->getSettingService()->set('registration', $setting);

        $first = $this->getTypeConfigService()->createType($this->typeFields('社区服务', 'Community Events'));
        $second = $this->getTypeConfigService()->createType($this->typeFields('社区活动', 'Community Events'));

        $this->assertSame('community-events', $first['typeCode']);
        $this->assertSame('community-events-2', $second['typeCode']);
        $this->assertSame('kept', $this->getSettingService()->get('registration')['custom_key']);
    }

    public function testUpdateAndSortTypes()
    {
        $service = $this->getTypeConfigService();

        $updated = $service->updateType('events', ['enabled' => false]);
        $types = $service->sortTypes(['study', 'jobs', 'events']);

        $this->assertFalse($updated['enabled']);
        $this->assertSame(['study', 'jobs', 'events'], array_column($types, 'typeCode'));
        $this->assertSame(['study', 'jobs'], array_column($service->findTypes(true), 'typeCode'));
    }

    public function testTypeCodeCannotBeChanged()
    {
        $this->setExpectedException(RegistrationException::class, 'exception.registration.config_invalid');
        $this->getTypeConfigService()->updateType('events', ['typeCode' => 'renamed']);
    }

    public function testDeleteTypeDoesNotRestoreDefault()
    {
        $service = $this->getTypeConfigService();

        $this->assertTrue($service->deleteType('jobs'));
        $this->assertSame(['events', 'study'], array_column($service->findTypes(), 'typeCode'));
        $this->assertArrayNotHasKey('jobs', $this->getSettingService()->get('registration')['types']);
    }

    public function testDeleteReferencedTypeIsRejected()
    {
        $this->createRegistration('jobs');

        $this->setExpectedException(RegistrationException::class, 'exception.registration.type_in_use');
        $this->getTypeConfigService()->deleteType('jobs');
    }

    public function testLockedWriteReadsLatestSettingRow()
    {
        $service = $this->getTypeConfigService();
        $this->getSettingService()->set('registration', RegistrationSettings::defaults());
        $service->findTypes();

        $latest = RegistrationSettings::defaults();
        $latest['external_key'] = 'latest';
        $this->getBiz()['db']->update('setting', ['value' => serialize($latest)], ['name' => 'registration']);

        $service->setModuleEnabled(true);

        $this->assertSame('latest', $this->getSettingService()->get('registration')['external_key']);
    }

    private function typeFields($zh, $en)
    {
        return [
            'name' => ['zh' => $zh, 'en' => $en],
            'description' => ['zh' => '说明', 'en' => 'Description'],
            'enabled' => true,
        ];
    }

    private function createRegistration($typeCode)
    {
        return $this->createDao('Registration:RegistrationDao')->create([
            'typeCode' => $typeCode,
            'slug' => 'test-registration',
            'title' => ['zh' => '测试', 'en' => 'Test'],
            'subtitle' => ['zh' => '', 'en' => ''],
            'summary' => ['zh' => '', 'en' => ''],
            'content' => ['zh' => '', 'en' => ''],
            'location' => ['zh' => '', 'en' => ''],
            'formSchema' => ['fields' => []],
            'creator' => 1,
        ]);
    }

    private function getTypeConfigService()
    {
        return $this->createService('Registration:RegistrationTypeConfigService');
    }

    private function getSettingService()
    {
        return $this->createService('System:SettingService');
    }
}
