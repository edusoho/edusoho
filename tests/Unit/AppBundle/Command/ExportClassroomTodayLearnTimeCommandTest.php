<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\ExportClassroomTodayLearnTimeCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class ExportClassroomTodayLearnTimeCommandTest extends TestCase
{
    private $filePath;

    protected function tearDown()
    {
        if ($this->filePath && file_exists($this->filePath)) {
            unlink($this->filePath);
        }
    }

    public function testExecuteUsesSharedExporterAndWritesFile()
    {
        $this->filePath = sys_get_temp_dir().'/classroom_today_learn_time_'.uniqid().'.xls';
        $command = new TestableExportClassroomTodayLearnTimeCommand();
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            'classroomId' => 61,
            '--output' => $this->filePath,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertFileExists($this->filePath);
        $this->assertSame(61, $command->exporter->classroomId);
        $this->assertContains('数据截至', $tester->getDisplay());
        $this->assertContains('已处理 1/1 名学员', $tester->getDisplay());
    }

    public function testExecuteDoesNotOverwriteExistingFileWithoutForce()
    {
        $this->filePath = tempnam(sys_get_temp_dir(), 'classroom_learn_time_');
        $command = new TestableExportClassroomTodayLearnTimeCommand();
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            'classroomId' => 61,
            '--output' => $this->filePath,
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertNull($command->refreshedDay);
        $this->assertContains('如需覆盖请添加 --force', $tester->getDisplay());
    }
}

class TestableExportClassroomTodayLearnTimeCommand extends ExportClassroomTodayLearnTimeCommand
{
    public $exporter;

    protected function initServiceKernel()
    {
    }

    protected function getClassroomService()
    {
        return new FakeClassroomService();
    }

    protected function createExporter()
    {
        $this->exporter = new FakeClassroomTodayLearnTimeExporter();

        return $this->exporter;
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
}

class FakeClassroomTodayLearnTimeExporter
{
    public $classroomId;

    private $progressCallback;

    public function setProgressCallback(callable $callback)
    {
        $this->progressCallback = $callback;
    }

    public function exporter(array $params, $save)
    {
        $this->classroomId = $params['classroomId'];
        call_user_func($this->progressCallback, 1, 1);

        return new \PHPExcel_Writer_Excel5(new \PHPExcel());
    }

    public function getProcessedCount()
    {
        return 1;
    }
}
