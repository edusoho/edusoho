<?php

namespace Tests\Unit\Registration\Dao;

use Tests\Unit\Base\BaseDaoTestCase;

class RegistrationDaoTest extends BaseDaoTestCase
{
    public function testGetByTypeCodeAndSlug()
    {
        $registration = $this->mockDataObject();

        $found = $this->getDao()->getByTypeCodeAndSlug('jobs', 'international-role');

        $this->assertEquals($registration['id'], $found['id']);
        $this->assertSame('国际岗位', $found['title']['zh']);
    }

    public function testGetForUpdateAndWaveRegisteredCount()
    {
        $registration = $this->mockDataObject();

        $locked = $this->getDao()->getForUpdate($registration['id']);
        $this->getDao()->waveRegisteredCount($registration['id'], 1);
        $updated = $this->getDao()->get($registration['id']);

        $this->assertEquals($registration['id'], $locked['id']);
        $this->assertSame(1, (int) $updated['registeredCount']);
    }

    protected function getDefaultMockFields()
    {
        return [
            'typeCode' => 'jobs',
            'slug' => 'international-role',
            'title' => ['zh' => '国际岗位', 'en' => 'International Role'],
            'subtitle' => ['zh' => '测试机构', 'en' => 'Test Organization'],
            'summary' => ['zh' => '摘要', 'en' => 'Summary'],
            'content' => ['zh' => '<p>正文</p>', 'en' => '<p>Content</p>'],
            'location' => ['zh' => '上海', 'en' => 'Shanghai'],
            'deadline' => time() + 86400,
            'formSchema' => ['fields' => []],
            'creator' => 1,
        ];
    }
}
