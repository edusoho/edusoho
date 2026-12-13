<?php

namespace Tests\Unit\Testpaper\Service;

use Biz\WrongBook\Dao\WrongQuestionDao;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\ItemBank\Answer\Dao\AnswerQuestionReportDao;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Answer\Service\Impl\AnswerServiceImpl;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentSectionItemService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Service\ItemService;
use Codeages\Biz\ItemBank\ItemBankServiceProvider;
use PHPUnit\Framework\TestCase;

class AnswerServiceScoreTest extends TestCase
{
    private $biz;
    private $service;
    private $db;
    private $record;
    private $report;
    private $questionReports;
    private $items;
    private $questions;
    private $events;

    protected function setUp()
    {
        $this->record = [
            'id' => 2113,
            'user_id' => 14,
            'assessment_id' => 2208,
            'answer_scene_id' => 2098,
            'answer_report_id' => 1919,
            'status' => 'finished',
        ];
        $this->report = [
            'id' => 1919,
            'answer_record_id' => 2113,
            'answer_scene_id' => 2098,
            'total_score' => 60,
            'score' => 30,
            'objective_score' => 30,
            'subjective_score' => 0,
        ];
        $this->questionReports = [];
        $this->items = [];
        $this->questions = [];
        $this->events = [];
        $rightIds = [14682, 14686, 14687, 14689, 14690, 14691];
        for ($offset = 0; $offset < 12; ++$offset) {
            $questionId = 14682 + $offset;
            $itemId = $offset < 10 ? 11392 : 11393 + $offset - 10;
            $isRight = in_array($questionId, $rightIds);
            $this->questionReports[27332 + $offset] = [
                'id' => 27332 + $offset,
                'identify' => '2113_'.$questionId,
                'answer_record_id' => 2113,
                'assessment_id' => 2208,
                'section_id' => 3043,
                'item_id' => $itemId,
                'question_id' => $questionId,
                'score' => $isRight ? 5 : 0,
                'total_score' => 5,
                'status' => $isRight ? 'right' : ($offset >= 10 ? 'reviewing' : (14688 === $questionId ? 'part_right' : 'wrong')),
                'response' => [$isRight ? 'correct' : 'different'],
                'revise' => [],
            ];
            $this->questions[$questionId] = [
                'id' => $questionId,
                'answer_mode' => $offset < 10 ? 'text' : 'rich_text',
                'answer' => ['correct'],
            ];
            if (!isset($this->items[$itemId])) {
                $this->items[$itemId] = [
                    'id' => $itemId + 30000,
                    'item_id' => $itemId,
                    'score' => $offset < 10 ? 50 : 5,
                    'question_scores' => [],
                    'score_rule' => [],
                ];
            }
            $this->items[$itemId]['question_scores'][] = ['question_id' => $questionId, 'score' => 5];
            $this->items[$itemId]['score_rule'][] = [
                'question_id' => $questionId,
                'rule' => [
                    ['name' => 'all_right', 'score' => 5],
                    ['name' => 'part_right', 'score_rule' => ['scoreType' => 'question', 'otherScore' => 1]],
                ],
            ];
        }

        $this->biz = new Biz();
        $this->biz->register(new ItemBankServiceProvider());
        $this->db = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['beginTransaction', 'commit', 'rollback'])->getMock();
        $this->biz['db'] = $this->db;
        $this->biz['dispatcher']->addListener('answer.finished', function ($event) {
            $this->events[] = $event->getSubject();
        });
        $this->configureServices();
        $this->service = new AnswerServiceImpl($this->biz);
    }

    public function testMaterialSubquestionUsesItsOwnConfiguredScore()
    {
        // The report may contain an obsolete full score; the paper configuration is authoritative.
        $this->questionReports[27333]['total_score'] = 50;
        $this->assertTrue($this->revise(14683));
        $this->assertEquals(5, $this->questionReports[27333]['score']);
        $this->assertSame('right', $this->questionReports[27333]['status']);
    }

    public function testDifferentSubquestionScoresAreMatchedByQuestionId()
    {
        $this->items[11392]['question_scores'][1]['score'] = 3.5;
        $this->items[11392]['question_scores'][3]['score'] = 7;
        $this->items[11392]['question_scores'] = array_reverse($this->items[11392]['question_scores']);

        $this->assertTrue($this->revise(14683));
        $this->assertTrue($this->revise(14685));
        $this->assertEquals(3.5, $this->questionReports[27333]['score']);
        $this->assertEquals(7, $this->questionReports[27335]['score']);
    }

    public function testStandaloneFillQuestionKeepsItsFullScore()
    {
        $this->items[11392]['score'] = 5;
        $this->items[11392]['question_scores'] = [$this->items[11392]['question_scores'][1]];

        $this->assertTrue($this->revise(14683));
        $this->assertEquals(5, $this->questionReports[27333]['score']);
    }

    public function testIncompleteQuestionStillReceivesZero()
    {
        $this->questions[14683]['answer'] = ['correct', 'second'];
        $this->questionReports[27333]['response'] = ['different', 'different'];

        $this->assertTrue($this->revise(14683, ['1', '0']));
        $this->assertEquals(0, $this->questionReports[27333]['score']);
        $this->assertSame('wrong', $this->questionReports[27333]['status']);
    }

    /**
     * @dataProvider optionScoreProvider
     */
    public function testOptionScoringKeepsExistingFullScoreLimit($otherScore, $expectedScore)
    {
        $this->items[11392]['score_rule'][1]['rule'][1]['score_rule'] = [
            'scoreType' => 'option',
            'otherScore' => $otherScore,
        ];
        $this->questions[14683]['answer'] = ['correct', 'second'];
        $this->questionReports[27333]['response'] = ['different', 'different'];
        $this->questionReports[27333]['score'] = 1;
        $this->questionReports[27333]['status'] = 'part_right';

        $this->assertTrue($this->revise(14683, ['1', '0']));
        $this->assertEquals($expectedScore, $this->questionReports[27333]['score']);
        $this->assertSame('part_right', $this->questionReports[27333]['status']);
    }

    public function optionScoreProvider()
    {
        return ['two points per blank' => [2, 2], 'exceeds full score' => [6, 1]];
    }

    /**
     * @dataProvider missingScoreProvider
     */
    public function testMissingQuestionScoreRollsBackWithoutWriting($missing)
    {
        if ('question' === $missing) {
            unset($this->items[11392]['question_scores'][1]);
        } elseif ('score' === $missing) {
            unset($this->items[11392]['question_scores'][1]['score']);
        } else {
            unset($this->items[11392]['question_scores']);
        }
        $before = $this->questionReports;
        $this->db->expects($this->once())->method('beginTransaction');
        $this->db->expects($this->once())->method('rollback');
        $this->db->expects($this->never())->method('commit');
        $this->biz['@ItemBank:Answer:AnswerQuestionReportDao']->expects($this->never())->method('update');
        $this->biz['@ItemBank:Answer:AnswerReportService']->expects($this->never())->method('update');

        $this->assertFalse($this->revise(14683));
        $this->assertSame($before, $this->questionReports);
        $this->assertSame([], $this->events);
    }

    public function missingScoreProvider()
    {
        return [['question'], ['score'], ['question_scores']];
    }

    public function testZeroPointFillQuestionIsValid()
    {
        $this->items[11392]['question_scores'][1]['score'] = 0;

        $this->assertTrue($this->revise(14683));
        $this->assertEquals(0, $this->questionReports[27333]['score']);
        $this->assertSame('right', $this->questionReports[27333]['status']);
    }

    /**
     * @dataProvider reviewScoreProvider
     */
    public function testReviewPreservesEachQuestionFullScore($firstFullScore, $secondFullScore, $firstScore, $secondScore)
    {
        $this->items[11393]['question_scores'][0]['score'] = $firstFullScore;
        $this->items[11394]['question_scores'][0]['score'] = $secondFullScore;

        $this->reviewSubjectiveQuestions($firstScore, $secondScore);

        $this->assertEquals($firstFullScore, $this->questionReports[27342]['total_score']);
        $this->assertEquals($secondFullScore, $this->questionReports[27343]['total_score']);
        $this->assertEquals($firstScore, $this->questionReports[27342]['score']);
        $this->assertEquals($secondScore, $this->questionReports[27343]['score']);
        $this->assertEquals($firstScore + $secondScore, $this->report['subjective_score']);
        $this->assertSame('finished', $this->record['status']);
    }

    public function reviewScoreProvider()
    {
        return ['customer paper' => [5, 5, 4, 4], 'different full scores' => [3.5, 7, 3, 6], 'zero-point question' => [0, 5, 0, 4]];
    }

    public function testCustomerPaperRemains48OutOf60AfterRepeatedCorrections()
    {
        $this->db->expects($this->exactly(4))->method('beginTransaction');
        $this->db->expects($this->exactly(4))->method('commit');
        $this->db->expects($this->never())->method('rollback');
        $this->reviewSubjectiveQuestions(4, 4);
        $this->questions[14683]['answer'] = array_fill(0, 5, 'correct');
        $this->questionReports[27333]['response'] = ['different', 'correct', 'correct', 'correct', 'correct'];
        $this->questions[14685]['answer'] = array_fill(0, 7, 'correct');
        $this->questionReports[27335]['response'] = ['correct', 'correct', 'correct', 'correct', 'correct', 'correct', 'different'];

        $this->assertTrue($this->revise(14683, ['1', '0', '0', '0', '0']));
        $this->assertTrue($this->revise(14685, ['0', '0', '0', '0', '0', '0', '1']));
        $this->assertTrue($this->revise(14683, ['1', '0', '0', '0', '0']));

        $this->assertEquals(5, $this->questionReports[27333]['score']);
        $this->assertEquals(5, $this->questionReports[27335]['score']);
        $this->assertEquals(48, $this->report['score']);
        $this->assertEquals(60, $this->report['total_score']);
        $this->assertEquals(40, $this->report['objective_score']);
        $this->assertEquals(8, $this->report['subjective_score']);
        $this->assertEquals(8, $this->report['right_question_count']);
        $this->assertEquals(66.7, $this->report['right_rate']);
        $this->assertCount(4, $this->events);
        $this->assertEquals(48, $this->events[3]['score']);
        foreach ($this->questionReports as $questionReport) {
            $this->assertLessThanOrEqual($questionReport['total_score'], $questionReport['score']);
        }
    }

    private function revise($questionId, array $answer = ['1'])
    {
        return $this->service->reviseFillAnswer(2113, [
            'item_id' => 11392,
            'question_id' => $questionId,
            'answer' => $answer,
        ]);
    }

    private function reviewSubjectiveQuestions($firstScore, $secondScore)
    {
        $this->record['status'] = 'reviewing';
        $this->service->review([
            'report_id' => 1919,
            'question_reports' => [
                ['id' => 27342, 'score' => $firstScore],
                ['id' => 27343, 'score' => $secondScore],
            ],
        ]);
    }

    private function mockService($alias, $interface)
    {
        $mock = $this->getMockBuilder($interface)->getMock();
        $this->biz['@'.$alias] = $mock;

        return $mock;
    }

    private function configureServices()
    {
        $records = $this->mockService('ItemBank:Answer:AnswerRecordService', AnswerRecordService::class);
        $records->method('get')->with(2113)->willReturnCallback(function () {
            return $this->record;
        });
        $records->method('update')->willReturnCallback(function ($id, $fields) {
            return $this->record = array_merge($this->record, $fields);
        });
        $reports = $this->mockService('ItemBank:Answer:AnswerReportService', AnswerReportService::class);
        $reports->method('getSimple')->with(1919)->willReturnCallback(function () {
            return $this->report;
        });
        $reports->method('update')->with(1919, $this->isType('array'))->willReturnCallback(function ($id, $fields) {
            return $this->report = array_merge($this->report, $fields);
        });
        $questions = $this->mockService('ItemBank:Answer:AnswerQuestionReportService', AnswerQuestionReportService::class);
        $questions->method('findByAnswerRecordId')->with(2113)->willReturnCallback(function () {
            return array_values($this->questionReports);
        });
        $questions->method('count')->willReturn(2);
        $questions->method('search')->willReturnCallback(function ($conditions) {
            return array_values(array_intersect_key($this->questionReports, array_flip($conditions['ids'])));
        });
        $questions->method('batchUpdate')->willReturnCallback(function ($rows) {
            foreach ($rows as $row) {
                $this->questionReports[$row['id']] = $row;
            }
        });
        $questionDao = $this->mockService('ItemBank:Answer:AnswerQuestionReportDao', AnswerQuestionReportDao::class);
        $questionDao->method('update')->willReturnCallback(function ($id, $fields) {
            return $this->questionReports[$id] = array_merge($this->questionReports[$id], $fields);
        });
        $this->mockService('WrongBook:WrongQuestionDao', WrongQuestionDao::class);
        $items = $this->mockService('ItemBank:Assessment:AssessmentSectionItemService', AssessmentSectionItemService::class);
        $items->method('getItemByAssessmentIdAndItemId')->willReturnCallback(function ($assessmentId, $itemId) {
            return $this->items[$itemId];
        });
        $itemService = $this->mockService('ItemBank:Item:ItemService', ItemService::class);
        $itemService->method('getQuestionIncludeDeleted')->willReturnCallback(function ($id) {
            return $this->questions[$id];
        });
        $itemService->method('findQuestionsByQuestionIdsIncludeDeleted')->willReturnCallback(function () {
            return $this->questions;
        });
        $assessments = $this->mockService('ItemBank:Assessment:AssessmentService', AssessmentService::class);
        $assessments->method('findAssessmentQuestions')->with(2208)->willReturnCallback(function () {
            $questions = [];
            foreach ($this->items as $item) {
                foreach ($item['question_scores'] as $question) {
                    $questions[$question['question_id']] = $question;
                }
            }

            return $questions;
        });
        $scenes = $this->mockService('ItemBank:Answer:AnswerSceneService', AnswerSceneService::class);
        $scenes->method('get')->willReturn(['id' => 2098, 'name' => 'test20 写作', 'need_score' => 1]);
    }
}
