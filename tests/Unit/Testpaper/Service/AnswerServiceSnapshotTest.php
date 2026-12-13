<?php

namespace Tests\Unit\Testpaper\Service;

use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\Framework\Dao\Connection;
use Codeages\Biz\Framework\Service\Exception\InvalidArgumentException;
use Codeages\Biz\ItemBank\ItemBankServiceProvider;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

class AnswerServiceSnapshotTest extends TestCase
{
    private $biz;
    private $db;

    protected function setUp()
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => Connection::class]);
        $this->biz = new Biz(['db' => $this->db, 'debug' => true]);
        $this->biz->register(new ItemBankServiceProvider());
        $this->createFixture();
    }

    protected function tearDown()
    {
        $this->db->close();
    }

    /**
     * @dataProvider snapshotResponses
     */
    public function testSubmitUsesOldSnapshotWhenTeacherChangesPaper($assessmentId, $sectionId, $submittedCount)
    {
        $record = $this->service()->submitAnswer($this->response($assessmentId, $sectionId, $submittedCount));
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);
        $questions = $this->db->fetchAll('SELECT * FROM biz_answer_question_report WHERE answer_record_id = 3');

        $this->assertSame('finished', $record['status']);
        $this->assertEquals(5, $record['assessment_id']);
        $this->assertEquals(40, $report['score']);
        $this->assertEquals(40, $report['total_score']);
        $this->assertEquals(20, $report['right_question_count']);
        $this->assertCount(20, $questions);
        foreach ($questions as $question) {
            $this->assertEquals(5, $question['assessment_id']);
            $this->assertEquals(7, $question['section_id']);
            $this->assertSame('right', $question['status']);
            $this->assertEquals(2, $question['score']);
        }
    }

    public function snapshotResponses()
    {
        return [
            'original paper, no submitted answers' => [3, 3, 0],
            'original paper, partial answers' => [3, 3, 19],
            'original paper, complete answers' => [3, 3, 20],
            'snapshot, no submitted answers' => [5, 7, 0],
            'snapshot, partial answers' => [5, 7, 19],
            'snapshot, complete answers' => [5, 7, 20],
        ];
    }

    public function testPartialSubmissionKeepsLatestAnswersInsteadOfOverwritingWithSavedAnswers()
    {
        $response = $this->response(3, 3, 19);
        $response['section_responses'][0]['item_responses'][0]['question_responses'][0]['response'] = ['B'];
        $record = $this->service()->submitAnswer($response);
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);

        $this->assertEquals(38, $report['score']);
        $this->assertEquals(40, $report['total_score']);
        $this->assertSame('["B"]', $this->db->fetchColumn('SELECT response FROM biz_answer_question_report WHERE question_id = 21'));
        $this->assertSame('wrong', $this->db->fetchColumn('SELECT status FROM biz_answer_question_report WHERE question_id = 21'));
    }

    public function testLegitimateZeroScoreStillCompletesWithPositiveTotalScore()
    {
        $response = $this->response(3, 3, 20);
        foreach ($response['section_responses'][0]['item_responses'] as &$item) {
            $item['question_responses'][0]['response'] = ['B'];
        }
        $record = $this->service()->submitAnswer($response);
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);

        $this->assertSame('finished', $record['status']);
        $this->assertEquals(0, $report['score']);
        $this->assertEquals(40, $report['total_score']);
    }

    public function testSubmissionWithoutSnapshotKeepsCurrentPaperScoring()
    {
        $this->db->update('biz_answer_record', ['assessment_id' => 3], ['id' => 3]);
        $record = $this->service()->submitAnswer($this->response(3, 8, 20));
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);

        $this->assertSame('finished', $record['status']);
        $this->assertEquals(100, $report['score']);
        $this->assertEquals(100, $report['total_score']);
    }

    public function testSubjectiveQuestionStillWaitsForManualReview()
    {
        $this->db->update('biz_question', ['answer_mode' => 'rich_text'], ['id' => 21]);
        $this->db->update('biz_item', ['type' => 'essay'], ['id' => 21]);
        $record = $this->service()->submitAnswer($this->response(5, 7, 20));
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);

        $this->assertSame('reviewing', $record['status']);
        $this->assertEquals(40, $report['total_score']);
        $this->assertSame('reviewing', $this->db->fetchColumn('SELECT status FROM biz_answer_question_report WHERE question_id = 21'));
    }

    public function testAutoSubmitStillUsesTheAnswerRecordSnapshot()
    {
        $response = $this->service()->buildAutoSubmitAssessmentResponse(3);
        $record = $this->service()->submitAnswer($response);
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);

        $this->assertSame('finished', $record['status']);
        $this->assertEquals(40, $report['score']);
        $this->assertEquals(40, $report['total_score']);
    }

    public function testSaveAnswerStillConvertsTheOriginalSectionToTheSnapshot()
    {
        $response = $this->response(3, 3, 1);
        $response['section_responses'][0]['item_responses'][0]['question_responses'][0]['response'] = ['B'];
        $this->service()->saveAnswer($response);
        $question = $this->db->fetchAssoc('SELECT * FROM biz_answer_question_report WHERE question_id = 21');

        $this->assertEquals(5, $question['assessment_id']);
        $this->assertEquals(7, $question['section_id']);
        $this->assertSame('["B"]', $question['response']);
        $this->assertSame('doing', $this->db->fetchColumn('SELECT status FROM biz_answer_record WHERE id = 3'));
    }

    public function testPartialSubmissionWithShuffledOptionsRestoresCanonicalSavedAndNewAnswers()
    {
        $this->db->update('biz_answer_record', ['is_options_seq_random' => 1], ['id' => 3]);
        $sequences = [];
        for ($id = 21; $id <= 40; ++$id) {
            $sequences[$id] = ['B', 'A'];
        }
        $this->db->insert('biz_answer_random_seq_record', ['answer_record_id' => 3, 'items_random_seq' => '[]', 'options_random_seq' => json_encode($sequences)]);
        $response = $this->response(3, 3, 1);
        $response['section_responses'][0]['item_responses'][0]['question_responses'][0]['response'] = ['B'];
        $record = $this->service()->submitAnswer($response);
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);

        $this->assertEquals(40, $report['score']);
        $this->assertEquals(20, $report['right_question_count']);
        $this->assertSame(['["A"]'], array_values(array_unique(array_column($this->db->fetchAll('SELECT response FROM biz_answer_question_report'), 'response'))));
    }

    /**
     * @dataProvider unmatchedResponses
     */
    public function testUnmatchedSubmittedStructureIsScoredBySnapshotInsteadOfRejected($case)
    {
        $response = $this->response(5, 7, 20);
        if ('unmapped original section' === $case) {
            $response = $this->response(3, 8, 20);
        } elseif ('invalid snapshot section' === $case) {
            $response['section_responses'][0]['section_id'] = 8;
        } elseif ('invalid item' === $case) {
            $response['section_responses'][0]['item_responses'][0]['item_id'] = 999;
        } elseif ('invalid question' === $case) {
            $response['section_responses'][0]['item_responses'][0]['question_responses'][0]['question_id'] = 999;
        } elseif ('duplicate question' === $case) {
            $response['section_responses'][0]['item_responses'][19] = $response['section_responses'][0]['item_responses'][0];
        }

        $record = $this->service()->submitAnswer($response);
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);
        $questions = $this->db->fetchAll('SELECT * FROM biz_answer_question_report WHERE answer_record_id = 3');

        $this->assertSame('finished', $record['status']);
        $this->assertEquals(40, $report['score']);
        $this->assertEquals(40, $report['total_score']);
        $this->assertEquals(20, $report['right_question_count']);
        $this->assertCount(20, $questions);
        $this->assertSame([7], array_values(array_unique(array_map('intval', array_column($questions, 'section_id')))));
        $this->assertSame(range(21, 40), array_values(array_unique(array_map('intval', array_column($questions, 'question_id')))));
    }

    public function unmatchedResponses()
    {
        return [['unmapped original section'], ['invalid snapshot section'], ['invalid item'], ['invalid question'], ['duplicate question']];
    }

    public function testAnswerSubmittedWithChangedStructureIsStillCountedByQuestionId()
    {
        $response = $this->response(3, 8, 20);
        $response['section_responses'][0]['item_responses'][0]['question_responses'][0]['response'] = ['B'];

        $record = $this->service()->submitAnswer($response);
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);

        $this->assertSame('finished', $record['status']);
        $this->assertEquals(38, $report['score']);
        $this->assertEquals(40, $report['total_score']);
        $this->assertSame('["B"]', $this->db->fetchColumn('SELECT response FROM biz_answer_question_report WHERE question_id = 21'));
        $this->assertSame('wrong', $this->db->fetchColumn('SELECT status FROM biz_answer_question_report WHERE question_id = 21'));
    }

    public function testSavedAnswersUnderChangedStructureSurviveSubmission()
    {
        $this->db->exec('DELETE FROM biz_answer_question_report');
        $saveResponse = $this->response(3, 8, 20);
        $saveResponse['section_responses'][0]['item_responses'][0]['question_responses'][0]['response'] = ['B'];
        $this->service()->saveAnswer($saveResponse);

        $record = $this->service()->submitAnswer($this->response(3, 8, 0));
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);
        $questions = $this->db->fetchAll('SELECT * FROM biz_answer_question_report WHERE answer_record_id = 3');

        $this->assertSame('finished', $record['status']);
        $this->assertEquals(38, $report['score']);
        $this->assertEquals(40, $report['total_score']);
        $this->assertCount(20, $questions);
        $this->assertSame([7], array_values(array_unique(array_map('intval', array_column($questions, 'section_id')))));
        $this->assertSame('["B"]', $this->db->fetchColumn('SELECT response FROM biz_answer_question_report WHERE question_id = 21'));
    }

    public function testSubmissionWithoutAnyAnswerStillCompletesWithSnapshotTotal()
    {
        $this->db->exec('DELETE FROM biz_answer_question_report');

        $record = $this->service()->submitAnswer($this->response(5, 7, 0));
        $report = $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$record['answer_report_id']]);

        $this->assertSame('finished', $record['status']);
        $this->assertEquals(0, $report['score']);
        $this->assertEquals(40, $report['total_score']);
        $this->assertCount(20, $this->db->fetchAll('SELECT * FROM biz_answer_question_report WHERE answer_record_id = 3'));
    }

    private function response($assessmentId, $sectionId, $count)
    {
        $items = [];
        for ($id = 21; $id < 21 + $count; ++$id) {
            $items[] = ['item_id' => $id, 'question_responses' => [['question_id' => $id, 'response' => ['A']]]];
        }

        return ['assessment_id' => $assessmentId, 'answer_record_id' => 3, 'used_time' => 373, 'section_responses' => $items ? [['section_id' => $sectionId, 'item_responses' => $items]] : []];
    }

    private function service()
    {
        return $this->biz->service('ItemBank:Answer:AnswerService');
    }

    private function createFixture()
    {
        $tables = [
            'biz_answer_record' => 'id INTEGER PRIMARY KEY, user_id INT, assessment_id INT, answer_scene_id INT, answer_report_id INT DEFAULT 0, status TEXT, begin_time INT, end_time INT DEFAULT 0, used_time INT DEFAULT 0, exam_mode INT DEFAULT 0, exercise_mode INT DEFAULT 0, isTag INT DEFAULT 0, is_items_seq_random INT DEFAULT 0, is_options_seq_random INT DEFAULT 0, created_time INT, updated_time INT',
            'biz_answer_report' => 'id INTEGER PRIMARY KEY, user_id INT, answer_record_id INT, answer_scene_id INT, assessment_id INT, score FLOAT DEFAULT 0, total_score FLOAT DEFAULT 0, objective_score FLOAT DEFAULT 0, subjective_score FLOAT DEFAULT 0, right_question_count INT DEFAULT 0, right_rate FLOAT DEFAULT 0, review_time INT, created_time INT, updated_time INT',
            'biz_answer_question_report' => 'id INTEGER PRIMARY KEY, identify TEXT, answer_record_id INT, assessment_id INT, section_id INT, item_id INT, question_id INT, score FLOAT DEFAULT 0, total_score FLOAT DEFAULT 0, status TEXT, response TEXT, comment TEXT DEFAULT "", revise TEXT DEFAULT "[]", created_time INT, updated_time INT',
            'biz_assessment' => 'id INTEGER PRIMARY KEY, name TEXT, question_count INT, total_score FLOAT',
            'biz_assessment_snapshot' => 'id INTEGER PRIMARY KEY, origin_assessment_id INT, snapshot_assessment_id INT, sections_snapshot TEXT',
            'biz_assessment_section' => 'id INTEGER PRIMARY KEY, assessment_id INT, name TEXT, seq INT, total_score FLOAT',
            'biz_assessment_section_item' => 'id INTEGER PRIMARY KEY, assessment_id INT, section_id INT, item_id INT, seq INT, score FLOAT, question_count INT, question_scores TEXT, score_rule TEXT',
            'biz_answer_scene' => 'id INTEGER PRIMARY KEY, name TEXT, need_score INT, manual_marking INT, limited_time INT DEFAULT 30, last_review_time INT, updated_time INT, updated_user_id INT',
            'biz_answer_random_seq_record' => 'id INTEGER PRIMARY KEY, answer_record_id INT, items_random_seq TEXT, options_random_seq TEXT',
            'biz_item' => 'id INTEGER PRIMARY KEY, type TEXT, material TEXT DEFAULT "", is_deleted INT DEFAULT 0',
            'biz_question' => 'id INTEGER PRIMARY KEY, item_id INT, answer_mode TEXT, answer TEXT, response_points TEXT, is_deleted INT DEFAULT 0',
            'biz_item_attachment' => 'id INTEGER PRIMARY KEY, target_id INT, target_type TEXT, is_deleted INT DEFAULT 0',
        ];
        foreach ($tables as $table => $fields) {
            $this->db->exec("CREATE TABLE $table ($fields)");
        }
        $this->db->insert('biz_answer_record', ['id' => 3, 'user_id' => 9, 'assessment_id' => 5, 'answer_scene_id' => 1, 'status' => 'doing', 'begin_time' => time() - 463, 'created_time' => time() - 463]);
        $this->db->insert('biz_answer_scene', ['id' => 1, 'name' => 'Exam', 'need_score' => 1, 'manual_marking' => 1]);
        $this->db->insert('biz_assessment', ['id' => 5, 'name' => 'Old snapshot', 'question_count' => 20, 'total_score' => 40]);
        $this->db->insert('biz_assessment', ['id' => 3, 'name' => 'Edited paper', 'question_count' => 20, 'total_score' => 100]);
        $this->db->insert('biz_assessment_snapshot', ['id' => 1, 'origin_assessment_id' => 3, 'snapshot_assessment_id' => 5, 'sections_snapshot' => '{"3":"7"}']);
        $this->db->insert('biz_assessment_section', ['id' => 7, 'assessment_id' => 5, 'name' => '单选题', 'seq' => 1, 'total_score' => 40]);
        $this->db->insert('biz_assessment_section', ['id' => 8, 'assessment_id' => 3, 'name' => '单选题', 'seq' => 1, 'total_score' => 100]);
        for ($id = 21; $id <= 40; ++$id) {
            foreach ([[5, 7, 2], [3, 8, 5]] as $paper) {
                list($assessmentId, $sectionId, $score) = $paper;
                $rule = [['question_id' => $id, 'seq' => $id - 20, 'rule' => [['name' => 'all_right', 'score' => $score], ['name' => 'no_answer', 'score' => 0], ['name' => 'wrong', 'score' => 0]]]];
                $this->db->insert('biz_assessment_section_item', ['assessment_id' => $assessmentId, 'section_id' => $sectionId, 'item_id' => $id, 'seq' => $id - 20, 'score' => $score, 'question_count' => 1, 'question_scores' => json_encode([['question_id' => $id, 'score' => $score]]), 'score_rule' => json_encode($rule)]);
            }
            $this->db->insert('biz_item', ['id' => $id, 'type' => 'single_choice']);
            $this->db->insert('biz_question', ['id' => $id, 'item_id' => $id, 'answer_mode' => 'single_choice', 'answer' => '["A"]', 'response_points' => '[{"radio":{"val":"A","text":"A"}},{"radio":{"val":"B","text":"B"}}]']);
            $this->db->insert('biz_answer_question_report', ['id' => $id, 'identify' => '3_'.$id, 'answer_record_id' => 3, 'assessment_id' => 5, 'section_id' => 7, 'item_id' => $id, 'question_id' => $id, 'status' => 'reviewing', 'response' => '["A"]', 'created_time' => 110, 'updated_time' => 120]);
        }
    }
}
