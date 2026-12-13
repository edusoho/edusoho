<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\TechSupportCourseTaskLearnTraceCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class TechSupportCourseTaskLearnTraceCommandTest extends TestCase
{
    public function testConsoleTimelineContainsOldLearnLogAndProgressMetadata()
    {
        $command = new TestableCourseTaskLearnTraceCommand();
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            'student' => '毛文超',
            'taskId' => 10471,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertContains('毛文超 (#8)', $tester->getDisplay());
        $this->assertContains('finish', $tester->getDisplay());
        $this->assertContains('00:00:20', $tester->getDisplay());
        $this->assertContains('Chrome/120', $tester->getDisplay());
        $this->assertContains('如需导出完整元数据', $tester->getDisplay());
    }

    public function testInvalidDateReturnsFailure()
    {
        $command = new TestableCourseTaskLearnTraceCommand();
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            'student' => '8',
            'taskId' => 10471,
            '--from' => 'not-a-date',
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertContains('不是有效时间', $tester->getDisplay());
    }

    public function testExportWritesHtmlJsonAndCsvMetadata()
    {
        $command = new TestableCourseTaskLearnTraceCommand();
        $tester = new CommandTester($command);
        $exportDir = sys_get_temp_dir().'/edusoho-task-trace-test-'.uniqid();

        $exitCode = $tester->execute([
            'student' => '8',
            'taskId' => 10471,
            '--export-dir' => $exportDir,
        ]);

        $this->assertSame(0, $exitCode);
        $files = glob($exportDir.'/*');
        $this->assertCount(3, $files);
        $this->assertNotEmpty(glob($exportDir.'/*.html'));
        $this->assertNotEmpty(glob($exportDir.'/*.json'));
        $this->assertNotEmpty(glob($exportDir.'/*.csv'));
        $this->assertContains('Chrome/120', file_get_contents(reset(glob($exportDir.'/*.json'))));

        foreach ($files as $file) {
            unlink($file);
        }
        rmdir($exportDir);
    }
}

class TestableCourseTaskLearnTraceCommand extends TechSupportCourseTaskLearnTraceCommand
{
    protected function initServiceKernel()
    {
    }

    protected function loadContext($student, $taskId)
    {
        return [
            'user' => ['id' => 8, 'nickname' => '毛文超'],
            'task' => ['id' => 10471, 'title' => '测试视频', 'length' => 120, 'activityId' => 99, 'courseId' => 1528],
            'activity' => ['id' => 99, 'finishType' => 'end', 'finishData' => 0],
            'video' => ['finishType' => 'end', 'finishDetail' => 0],
            'course' => ['enableFinish' => 0],
        ];
    }

    protected function buildReport(array $context, $from, $to)
    {
        $row = $this->normalizeActivityLearnLog('activity_learn_log', [
            'id' => 10,
            'event' => 'finish',
            'createdTime' => 1700000020,
            'learnedTime' => 20,
            'watchTime' => 20,
            'data' => json_encode([
                'userAgent' => 'Mozilla/5.0 Chrome/120',
                'data' => ['playerMsg' => ['currentTime' => 20]],
            ]),
        ]);

        return [
            'generatedAt' => 1700000020,
            'filters' => ['from' => $from, 'to' => $to],
            'student' => ['id' => 8, 'nickname' => '毛文超'],
            'task' => $context['task'],
            'activity' => $context['activity'],
            'video' => $context['video'],
            'course' => $context['course'],
            'summary' => [
                'taskStatus' => 'finish',
                'taskStartedAt' => '2023-11-14 22:13:00',
                'taskFinishedAt' => '2023-11-14 22:13:20',
                'taskResultLearnTime' => 20,
                'taskResultWatchTime' => 20,
                'taskLength' => 120,
                'finishType' => 'end',
                'finishData' => 0,
                'enableFinish' => 0,
                'timelineCount' => 1,
                'finishEventCount' => 1,
                'reportedLearnDuration' => 20,
                'reportedWatchDuration' => 20,
                'maxReportedProgress' => 20,
                'userAgents' => ['Mozilla/5.0 Chrome/120'],
                'availableSources' => ['activity_learn_log'],
            ],
            'timeline' => [$row],
            'sources' => ['activity_learn_log' => [$row]],
        ];
    }
}
