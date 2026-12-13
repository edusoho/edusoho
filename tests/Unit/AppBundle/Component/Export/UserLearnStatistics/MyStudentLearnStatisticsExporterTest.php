<?php

namespace Tests\Unit\AppBundle\Component\Export\UserLearnStatistics;

use AppBundle\Common\ReflectionUtils;
use AppBundle\Component\Export\UserLearnStatistics\MyStudentLearnStatisticsExporter;
use Biz\BaseTestCase;

class MyStudentLearnStatisticsExporterTest extends BaseTestCase
{
    public function testBuildConditionForcesCurrentStaffScope()
    {
        self::$appKernel->getContainer()->set('biz', $this->getBiz());
        $this->createService('System:SettingService')->set('magic', ['enable_org' => 0]);

        $exporter = new MyStudentLearnStatisticsExporter(self::$appKernel->getContainer(), [
            'associatedStaffId' => 999,
        ]);
        $conditions = ReflectionUtils::getProperty($exporter, 'conditions');

        $this->assertEquals($this->getCurrentUser()->getId(), $conditions['associatedStaffId']);
        $this->assertTrue($conditions['isStudent']);
        $this->assertEquals(0, $conditions['destroyed']);
    }

    /**
     * @expectedException \Biz\User\UserException
     * @expectedExceptionMessage exception.user.student_association_permission_denied
     */
    public function testBuildConditionRejectsOrgOutsideCurrentScope()
    {
        self::$appKernel->getContainer()->set('biz', $this->getBiz());
        $this->createService('System:SettingService')->set('magic', ['enable_org' => 1]);

        new MyStudentLearnStatisticsExporter(self::$appKernel->getContainer(), ['orgCode' => '2.']);
    }

    public function testCanExportRequiresMyStudentStatisticsPermission()
    {
        self::$appKernel->getContainer()->set('biz', $this->getBiz());
        $exporter = new MyStudentLearnStatisticsExporter(self::$appKernel->getContainer(), []);

        $this->getCurrentUser()->setPermissions([]);
        $this->assertFalse($exporter->canExport());

        $this->getCurrentUser()->setPermissions(['admin_v2_my_student_learn_statistics' => true]);
        $this->assertTrue($exporter->canExport());
    }
}
