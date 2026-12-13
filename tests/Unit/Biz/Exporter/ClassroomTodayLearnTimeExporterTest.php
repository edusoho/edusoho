<?php

namespace Tests\Unit\Biz\Exporter;

use Biz\Exporter\ClassroomTodayLearnTimeExporter;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;

class ClassroomTodayLearnTimeExporterTest extends TestCase
{
    private $filePath;

    protected function tearDown()
    {
        if ($this->filePath && file_exists($this->filePath)) {
            unlink($this->filePath);
        }
    }

    public function testExporterRefreshesTodayAndBuildsClassroomLearnTimeExcel()
    {
        $this->filePath = sys_get_temp_dir().'/classroom_today_learn_time_exporter_'.uniqid().'.xls';
        $biz = new Biz();
        $biz['topxia.upload.private_directory'] = sys_get_temp_dir();
        $exporter = new TestableClassroomTodayLearnTimeExporter($biz);
        $progress = [];
        $exporter->setProgressCallback(function ($processedCount, $memberCount) use (&$progress) {
            $progress = [$processedCount, $memberCount];
        });

        $writer = $exporter->exporter(['classroomId' => 61], 0);
        $writer->save($this->filePath);

        $this->assertSame(strtotime(date('Y-m-d')), $exporter->refreshedDay);
        $this->assertSame(1, $exporter->getProcessedCount());
        $this->assertSame([1, 1], $progress);
        $this->assertStringStartsWith('classroom_61_today_learn_time_', $exporter->getExportFileName());

        $excel = \PHPExcel_IOFactory::load($this->filePath);
        $sheet = $excel->getActiveSheet();
        $this->assertSame('用户名', $sheet->getCell('A1')->getValue());
        $this->assertSame('课程累加学习时长（分）', $sheet->getCell('D1')->getValue());
        $this->assertSame('student-a', $sheet->getCell('A2')->getValue());
        $this->assertSame('13800138000', $sheet->getCell('B2')->getValue());
        $this->assertSame(\PHPExcel_Cell_DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
        $this->assertEquals(3, $sheet->getCell('D2')->getValue());
        $this->assertSame('50%', $sheet->getCell('E2')->getValue());
    }
}

class TestableClassroomTodayLearnTimeExporter extends ClassroomTodayLearnTimeExporter
{
    public $refreshedDay;

    protected function refreshTodayLearnData($today)
    {
        $this->refreshedDay = $today;
    }

    protected function getClassroomService()
    {
        return new FakeClassroomService();
    }

    protected function getUserService()
    {
        return new FakeUserService();
    }

    protected function getCoursePlanLearnDataDailyStatisticsService()
    {
        return new FakeCoursePlanLearnDataDailyStatisticsService();
    }
}

class FakeClassroomService
{
    public function getClassroom($classroomId)
    {
        return 61 === $classroomId ? [
            'id' => 61,
            'title' => '测试班级',
            'compulsoryTaskNum' => 4,
        ] : null;
    }

    public function findCoursesByClassroomId($classroomId)
    {
        return [['id' => 101], ['id' => 102]];
    }

    public function searchMemberCount($conditions)
    {
        return 1;
    }

    public function searchMembers($conditions, $orderBy, $start, $limit, array $columns = [])
    {
        if ($start > 0) {
            return [];
        }

        return [[
            'userId' => 1001,
            'createdTime' => strtotime('2026-07-01 10:00:00'),
            'learnedCompulsoryTaskNum' => 2,
        ]];
    }
}

class FakeUserService
{
    public function findUsersByIds(array $userIds)
    {
        return [[
            'id' => 1001,
            'nickname' => 'student-a',
            'verifiedMobile' => '13800138000',
        ]];
    }
}

class FakeCoursePlanLearnDataDailyStatisticsService
{
    public function sumLearnedTimeGroupByUserId(array $conditions)
    {
        return [[
            'userId' => 1001,
            'learnedTime' => 180,
        ]];
    }
}
