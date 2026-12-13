<?php

namespace Tests\Unit\Testpaper\Service;

use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Answer\Service\Impl\AnswerServiceImpl;
use Codeages\Biz\ItemBank\Item\Service\ItemService;
use PHPUnit\Framework\TestCase;

class AnswerServiceUsedTimeTest extends TestCase
{
    /**
     * @dataProvider simulationUsedTimeProvider
     */
    public function testSimulationUsesServerElapsedTime($usedTime, $isFinished)
    {
        list($record, $original) = $this->generateReport(0, $usedTime, 1816, $isFinished);

        $this->assertSame($record['end_time'] - $original['created_time'], $record['used_time']);
        $this->assertGreaterThanOrEqual(1816, $record['used_time']);
        $this->assertGreaterThan($original['used_time'], $record['used_time']);
    }

    public function simulationUsedTimeProvider()
    {
        return [
            'one second, finished' => [1, true],
            'string one second, finished' => ['1', true],
            'zero, finished' => [0, true],
            'excessive client time, finished' => [999999, true],
            'one second, reviewing' => [1, false],
            'string one second, reviewing' => ['1', false],
            'zero, reviewing' => [0, false],
            'excessive client time, reviewing' => [999999, false],
        ];
    }

    public function testSimulationAcceptsStringExamMode()
    {
        list($record, $original) = $this->generateReport('0', 1, 1816);

        $this->assertSame($record['end_time'] - $original['created_time'], $record['used_time']);
    }

    public function testAutoSubmitIncludesSchedulerDelayInsteadOfCappingAtTimeLimit()
    {
        list($record, $original) = $this->generateReport(0, 1800, 1925);

        $this->assertSame($record['end_time'] - $original['created_time'], $record['used_time']);
        $this->assertGreaterThan($original['limited_time'] * 60, $record['used_time']);
    }

    /**
     * @dataProvider practiceUsedTimeProvider
     */
    public function testPracticeKeepsExistingUsedTimeRules($usedTime)
    {
        list($record, $original) = $this->generateReport(1, $usedTime, 1816);

        $expected = $usedTime ?: $record['end_time'] - $original['created_time'];
        $this->assertSame($expected, $record['used_time']);
    }

    public function practiceUsedTimeProvider()
    {
        return [
            'nonzero client time' => [60],
            'string client time' => ['60'],
            'zero falls back to elapsed time' => [0],
        ];
    }

    private function generateReport($examMode, $usedTime, $elapsedTime, $isFinished = true)
    {
        $original = [
            'id' => 71,
            'user_id' => 59,
            'assessment_id' => 224,
            'answer_scene_id' => 4,
            'exam_mode' => $examMode,
            'limited_time' => 30,
            'created_time' => time() - $elapsedTime,
            'used_time' => 1716,
        ];
        $questions = [];
        for ($id = 1; $id <= 40; ++$id) {
            $totalScore = $id <= 36 ? 2 : ($id == 37 ? 16 : 4);
            $questions[] = [
                'question_id' => $id,
                'total_score' => $totalScore,
                'score' => $id <= 37 ? $totalScore : 0,
                'status' => $id <= 37 ? 'right' : ($id == 40 ? 'part_right' : 'wrong'),
            ];
        }

        $service = new TestableAnswerServiceUsedTime(new Biz());
        $service->itemService = $this->getMockBuilder(ItemService::class)->getMock();
        $service->itemService->method('findQuestionsByQuestionIdsIncludeDeleted')->willReturn([]);
        $service->answerReportService = $this->getMockBuilder(AnswerReportService::class)->getMock();
        $service->answerReportService->expects($this->once())->method('create')
            ->willReturnCallback(function ($report) {
                return array_merge($report, ['id' => 80]);
            });
        $writtenFields = null;
        $service->answerRecordService = $this->getMockBuilder(AnswerRecordService::class)->getMock();
        $service->answerRecordService->expects($this->once())->method('update')
            ->with(71, $this->isType('array'))
            ->willReturnCallback(function ($id, $fields) use ($original, &$writtenFields) {
                $writtenFields = $fields;

                return array_merge($original, $fields);
            });
        $service->answerSceneService = $this->getMockBuilder(AnswerSceneService::class)->getMock();
        $service->answerSceneService->expects($isFinished ? $this->once() : $this->never())
            ->method('get')->with(4)->willReturn(['id' => 4, 'name' => 'exam']);
        $service->answerSceneService->expects($isFinished ? $this->once() : $this->never())
            ->method('update');

        list($record, $report) = $service->generateReport($questions, $original, $usedTime, $isFinished);

        $this->assertSame($writtenFields['used_time'], $record['used_time']);
        $this->assertSame($writtenFields['end_time'], $record['end_time']);
        $this->assertSame($isFinished ? 'finished' : 'reviewing', $record['status']);
        $this->assertSame(80, $record['answer_report_id']);
        $this->assertSame(71, $report['answer_record_id']);
        $this->assertEquals(88, $report['score']);
        $this->assertEquals(100, $report['total_score']);
        $this->assertEquals(88, $report['objective_score']);
        $this->assertEquals(0, $report['subjective_score']);
        $this->assertSame($isFinished, $report['review_time'] > 0);
        $this->assertSame(37, $report['right_question_count']);

        return [$record, $original];
    }
}

class TestableAnswerServiceUsedTime extends AnswerServiceImpl
{
    public $answerRecordService;
    public $answerReportService;
    public $answerSceneService;
    public $itemService;

    public function generateReport($questions, $record, $usedTime, $isFinished)
    {
        return $this->generateAnswerReport($questions, $record, $usedTime, $isFinished);
    }

    protected function getAnswerRecordService()
    {
        return $this->answerRecordService;
    }

    protected function getAnswerReportService()
    {
        return $this->answerReportService;
    }

    protected function getAnswerSceneService()
    {
        return $this->answerSceneService;
    }

    protected function getItemService()
    {
        return $this->itemService;
    }
}
