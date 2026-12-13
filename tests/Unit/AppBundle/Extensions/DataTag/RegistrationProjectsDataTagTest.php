<?php

namespace Tests\Unit\AppBundle\Extensions\DataTag;

use AppBundle\Extensions\DataTag\RegistrationProjectsDataTag;
use Biz\BaseTestCase;

class RegistrationProjectsDataTagTest extends BaseTestCase
{
    public function testGetDataReturnsLatestTwoPublishedProjects()
    {
        $this->getTypeConfigService()->setModuleEnabled(true);
        $first = $this->createPublishedRegistration('first-project', 'First');
        $second = $this->createPublishedRegistration('second-project', 'Second');
        $third = $this->createPublishedRegistration('third-project', 'Third');

        $data = (new RegistrationProjectsDataTag())->getData(['typeCode' => 'jobs', 'locale' => 'en']);

        $this->assertSame('Career Development', $data['type']['displayName']);
        $this->assertSame([$third['id'], $second['id']], array_column($data['projects'], 'id'));
        $this->assertSame('Third', $data['projects'][0]['displayTitle']);
        $this->assertNotContains($first['id'], array_column($data['projects'], 'id'));
    }

    public function testGetDataIgnoresDisabledModuleAndType()
    {
        $tag = new RegistrationProjectsDataTag();
        $this->assertSame([], $tag->getData(['typeCode' => 'jobs', 'locale' => 'zh_CN']));

        $this->getTypeConfigService()->setModuleEnabled(true);
        $this->getTypeConfigService()->updateType('jobs', ['enabled' => false]);

        $this->assertSame([], $tag->getData(['typeCode' => 'jobs', 'locale' => 'zh_CN']));
    }

    public function testGetDataReturnsEnabledTypeWithoutProjects()
    {
        $this->getTypeConfigService()->setModuleEnabled(true);

        $data = (new RegistrationProjectsDataTag())->getData(['typeCode' => 'jobs', 'locale' => 'zh_CN']);

        $this->assertSame('职业发展', $data['type']['displayName']);
        $this->assertSame([], $data['projects']);
    }

    private function createPublishedRegistration($slug, $title)
    {
        $registration = $this->getRegistrationService()->createRegistration([
            'typeCode' => 'jobs',
            'slug' => $slug,
            'title' => ['zh' => $title, 'en' => $title],
            'subtitle' => ['zh' => '机构', 'en' => 'Organization'],
            'summary' => ['zh' => '项目简介', 'en' => 'Project summary'],
            'content' => ['zh' => '<p>项目详情</p>', 'en' => '<p>Project details</p>'],
            'location' => ['zh' => '上海', 'en' => 'Shanghai'],
            'coverFileId' => 0,
            'deadline' => time() + 86400,
            'quota' => 0,
            'applyEnabled' => true,
        ]);

        return $this->getRegistrationService()->publishRegistration($registration['id']);
    }

    private function getTypeConfigService()
    {
        return $this->createService('Registration:RegistrationTypeConfigService');
    }

    private function getRegistrationService()
    {
        return $this->createService('Registration:RegistrationService');
    }
}
