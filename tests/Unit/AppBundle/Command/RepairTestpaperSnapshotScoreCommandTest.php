<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\RepairTestpaperSnapshotScoreCommand;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\Framework\Dao\Connection;
use Codeages\Biz\ItemBank\ItemBankServiceProvider;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class RepairTestpaperSnapshotScoreCommandTest extends TestCase
{
    private $admin;
    private $db;
    private $database;
    private $logs;

    protected function setUp()
    {
        $socket = getenv('EDUSOHO_REPAIR_TEST_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set EDUSOHO_REPAIR_TEST_SOCKET to run against an isolated local MySQL schema.');
        }
        $params = ['driver' => 'pdo_mysql', 'unix_socket' => $socket, 'user' => 'root', 'charset' => 'utf8mb4', 'wrapperClass' => Connection::class];
        $this->admin = DriverManager::getConnection($params);
        $this->database = 'codex_snapshot_score_test_'.bin2hex(random_bytes(6));
        $this->admin->exec('CREATE DATABASE '.$this->database);
        $this->db = DriverManager::getConnection(array_merge($params, ['dbname' => $this->database]));
        $this->logs = sys_get_temp_dir().'/'.$this->database;
        mkdir($this->logs, 0700);
        $this->createFixture();
    }

    protected function tearDown()
    {
        if ($this->db) {
            $this->db->close();
        }
        if ($this->admin && $this->database) {
            $this->admin->exec('DROP DATABASE '.$this->database);
            $this->admin->close();
        }
        if ($this->logs) {
            foreach (glob($this->logs.'/*') as $file) {
                unlink($file);
            }
            rmdir($this->logs);
        }
    }

    public function testPreviewGradesTheOldSnapshotWithoutWriting()
    {
        $before = $this->readAnswer();
        list($code, $display) = $this->runCommand();

        $this->assertSame(0, $code, $display);
        $this->assertContains('40.0/40.0', $display);
        $this->assertContains('20/20', $display);
        $this->assertContains('60.0', $display);
        $this->assertSame($before, $this->readAnswer());
        $this->assertSame([], glob($this->logs.'/*'));
    }

    public function testApplyPreservesAnswersIdentityTimesAndGradeAndBacksUpOriginalData()
    {
        $before = $this->readAnswer();
        list($code, $display) = $this->runCommand(true);
        $after = $this->readAnswer();

        $this->assertSame(0, $code, $display);
        $this->assertSame($before['record'], $after['record']);
        foreach (['id', 'answer_record_id', 'assessment_id', 'user_id', 'grade', 'review_time', 'review_user_id', 'created_time'] as $field) {
            $this->assertSame($before['report'][$field], $after['report'][$field], $field);
        }
        $this->assertEquals(40, $after['report']['score']);
        $this->assertEquals(40, $after['report']['total_score']);
        $this->assertEquals(40, $after['report']['objective_score']);
        $this->assertEquals(0, $after['report']['subjective_score']);
        $this->assertEquals(20, $after['report']['right_question_count']);
        $this->assertEquals(100, $after['report']['right_rate']);
        foreach ($after['questions'] as $index => $question) {
            $this->assertSame('right', $question['status']);
            $this->assertEquals(2, $question['score']);
            $this->assertEquals(2, $question['total_score']);
            foreach (['id', 'response', 'created_time', 'section_id', 'item_id', 'identify'] as $field) {
                $this->assertSame($before['questions'][$index][$field], $question[$field], $field);
            }
        }
        $backups = glob($this->logs.'/*');
        $this->assertCount(1, $backups);
        $backup = json_decode(file_get_contents($backups[0]), true);
        $this->assertSame($before, $backup['before']);
        $this->assertSame(0600, fileperms($backups[0]) & 0777);
        $this->assertSame(1, $this->runCommand(true)[0]);
        $this->assertSame($after, $this->readAnswer());
    }

    public function testUsesSnapshotRulesAndDoesNotAwardFullMarksToWrongOrBlankAnswers()
    {
        $this->db->update('biz_answer_question_report', ['response' => '["B"]'], ['question_id' => 21]);
        $this->db->update('biz_answer_question_report', ['response' => '[]'], ['question_id' => 22]);
        list($code, $display) = $this->runCommand(true);
        $after = $this->readAnswer();

        $this->assertSame(0, $code, $display);
        $this->assertEquals(36, $after['report']['score']);
        $this->assertEquals(40, $after['report']['total_score']);
        $this->assertEquals(18, $after['report']['right_question_count']);
        $this->assertSame('wrong', $after['questions'][0]['status']);
        $this->assertSame('no_answer', $after['questions'][1]['status']);
    }

    public function testRollsBackQuestionUpdatesWhenReportUpdateFails()
    {
        $this->db->exec("CREATE TRIGGER reject_report_update BEFORE UPDATE ON biz_answer_report FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test failure'");
        $before = $this->readAnswer();
        list($code, $display) = $this->runCommand(true);

        $this->assertSame(1, $code, $display);
        $this->assertSame($before, $this->readAnswer());
        $this->assertFalse($this->db->isTransactionActive());
    }

    /**
     * @dataProvider fractionalScores
     */
    public function testUsesFractionalSnapshotScoresInsteadOfHardcodedIncidentScores($questionScore, $totalScore)
    {
        $this->db->update('biz_assessment', ['total_score' => $totalScore], ['id' => 5]);
        $this->db->update('biz_assessment_section', ['total_score' => $totalScore], ['id' => 7]);
        foreach ($this->db->fetchAll('SELECT * FROM biz_assessment_section_item') as $item) {
            $rules = json_decode($item['score_rule'], true);
            $rules[0]['rule'][0]['score'] = $questionScore;
            $this->db->update('biz_assessment_section_item', ['score' => $questionScore, 'question_scores' => json_encode([['question_id' => $item['item_id'], 'score' => $questionScore]]), 'score_rule' => json_encode($rules)], ['id' => $item['id']]);
        }
        list($code, $display) = $this->runCommand(true);

        $this->assertSame(0, $code, $display);
        $this->assertEquals($totalScore, $this->readAnswer()['report']['score']);
        $this->assertEquals($totalScore, $this->readAnswer()['report']['total_score']);
    }

    public function fractionalScores()
    {
        return [[0.5, 10], [1.1, 22]];
    }

    public function testScanFindsOtherCandidatesAndSeparatesRepairableAndIncompleteAnswers()
    {
        $this->copyAnswer(4);
        $this->db->delete('biz_answer_question_report', ['answer_record_id' => 4, 'question_id' => 21]);
        $this->copyAnswer(5);
        $this->db->update('biz_answer_report', ['total_score' => 40], ['id' => 5]);
        $before = $this->db->fetchAll('SELECT * FROM biz_answer_question_report ORDER BY id');
        list($code, $display) = $this->runCommand(false, ['--scan' => true]);

        $this->assertSame(0, $code, $display);
        $this->assertContains('候选2份', $display);
        $this->assertContains('可自动修复1份', $display);
        $this->assertContains('需人工核查1份', $display);
        $this->assertContains('答案数量不完整', $display);
        $this->assertContains('学员甲', $display);
        $this->assertSame($before, $this->db->fetchAll('SELECT * FROM biz_answer_question_report ORDER BY id'));
        $this->assertEquals(0, $this->db->fetchColumn('SELECT total_score FROM biz_answer_report WHERE id = 2'));
        $this->assertSame([], glob($this->logs.'/*'));
    }

    public function testScanCannotApplyRepairs()
    {
        $before = $this->readAnswer();
        list($code, $display) = $this->runCommand(true, ['--scan' => true]);

        $this->assertSame(1, $code, $display);
        $this->assertSame($before, $this->readAnswer());
        $this->assertSame([], glob($this->logs.'/*'));
    }

    public function testScanCanContinueAfterAnAnswerRecordId()
    {
        $this->copyAnswer(4);
        list($code, $display) = $this->runCommand(false, ['--scan' => true, '--after-id' => 3]);

        $this->assertSame(0, $code, $display);
        $this->assertContains('候选1份', $display);
        $this->assertContains('可自动修复1份', $display);
    }

    public function testScanReportsTheCursorWhenThereAreMoreThanOneHundredCandidates()
    {
        for ($id = 4; $id <= 103; ++$id) {
            $this->db->exec("INSERT INTO biz_answer_record SELECT $id, user_id, assessment_id, answer_scene_id, 2, status, begin_time, end_time, used_time, created_time, updated_time FROM biz_answer_record WHERE id = 3");
        }
        list($code, $display) = $this->runCommand(false, ['--scan' => true]);

        $this->assertSame(0, $code, $display);
        $this->assertContains('本批候选100份', $display);
        $this->assertContains('--after-id=102', $display);
        list($code, $display) = $this->runCommand(false, ['--scan' => true, '--after-id' => 102]);
        $this->assertSame(0, $code, $display);
        $this->assertContains('本批候选1份', $display);
    }

    /**
     * @dataProvider unsafeAnswers
     */
    public function testRefusesUnsafeRepairs($sql)
    {
        $this->db->exec($sql);
        $before = $this->readAnswer();
        list($code, $display) = $this->runCommand(true);

        $this->assertSame(1, $code, $display);
        $this->assertSame($before, $this->readAnswer());
        $this->assertSame([], glob($this->logs.'/*'));
    }

    public function unsafeAnswers()
    {
        return [
            'active record' => ["UPDATE biz_answer_record SET status = 'doing'"],
            'not a snapshot' => ['DELETE FROM biz_assessment_snapshot'],
            'report belongs to another learner' => ['UPDATE biz_answer_report SET user_id = 99'],
            'already graded report' => ['UPDATE biz_answer_report SET total_score = 40'],
            'manually reviewed report' => ['UPDATE biz_answer_report SET review_user_id = 8'],
            'partially graded questions' => ["UPDATE biz_answer_question_report SET status = 'right' WHERE question_id = 21"],
            'missing question' => ['DELETE FROM biz_answer_question_report WHERE question_id = 21'],
            'extra question' => ['UPDATE biz_answer_question_report SET question_id = 99 WHERE question_id = 21'],
            'duplicate question' => ['UPDATE biz_answer_question_report SET question_id = 22 WHERE question_id = 21'],
            'wrong section' => ['UPDATE biz_answer_question_report SET section_id = 8 WHERE question_id = 21'],
            'invalid response' => ["UPDATE biz_answer_question_report SET response = 'null' WHERE question_id = 21"],
            'object response' => ["UPDATE biz_answer_question_report SET response = '{}' WHERE question_id = 21"],
            'subjective question' => ["UPDATE biz_question SET answer_mode = 'rich_text' WHERE id = 21"],
            'missing reference question' => ['DELETE FROM biz_question WHERE id = 21'],
            'inconsistent snapshot total' => ['UPDATE biz_assessment SET total_score = 100 WHERE id = 5'],
            'nontransactional report' => ['ALTER TABLE biz_answer_report ENGINE = MyISAM'],
        ];
    }

    private function runCommand($apply = false, array $options = [])
    {
        $biz = new Biz(['db' => $this->db, 'debug' => true]);
        $biz->register(new ItemBankServiceProvider());
        $container = new ContainerBuilder();
        $container->set('biz', $biz);
        $container->setParameter('kernel.logs_dir', $this->logs);
        $command = new RepairTestpaperSnapshotScoreCommand();
        $command->setContainer($container);
        $tester = new CommandTester($command);
        $arguments = isset($options['--scan']) ? [] : ['recordId' => '3'];
        $code = $tester->execute(array_merge($arguments, $options, $apply ? ['--apply' => true] : []));

        return [$code, $tester->getDisplay()];
    }

    private function copyAnswer($recordId)
    {
        $before = $this->readAnswer();
        $record = $before['record'];
        $record['id'] = $recordId;
        $record['answer_report_id'] = $recordId;
        $this->db->insert('biz_answer_record', $record);
        $report = $before['report'];
        $report['id'] = $recordId;
        $report['answer_record_id'] = $recordId;
        $this->db->insert('biz_answer_report', $report);
        foreach ($before['questions'] as $question) {
            $question['id'] += 100 * $recordId;
            $question['answer_record_id'] = $recordId;
            $question['identify'] = $recordId.'_'.$question['question_id'];
            $this->db->insert('biz_answer_question_report', $question);
        }
    }

    private function readAnswer()
    {
        return [
            'record' => $this->db->fetchAssoc('SELECT * FROM biz_answer_record WHERE id = 3'),
            'report' => $this->db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = 2'),
            'questions' => $this->db->fetchAll('SELECT * FROM biz_answer_question_report ORDER BY id'),
        ];
    }

    private function createFixture()
    {
        $tables = [
            '`user`' => 'id INT PRIMARY KEY, nickname VARCHAR(64)',
            'biz_answer_record' => 'id INT PRIMARY KEY, user_id INT, assessment_id INT, answer_scene_id INT, answer_report_id INT, status VARCHAR(32), begin_time INT, end_time INT, used_time INT, created_time INT, updated_time INT',
            'biz_answer_report' => 'id INT PRIMARY KEY, user_id INT, answer_record_id INT, assessment_id INT, score FLOAT DEFAULT 0, total_score FLOAT DEFAULT 0, objective_score FLOAT DEFAULT 0, subjective_score FLOAT DEFAULT 0, right_question_count INT DEFAULT 0, right_rate FLOAT DEFAULT 0, grade VARCHAR(32), review_user_id INT DEFAULT 0, review_time INT, created_time INT, updated_time INT',
            'biz_answer_question_report' => 'id INT PRIMARY KEY, identify VARCHAR(64), answer_record_id INT, assessment_id INT, section_id INT, item_id INT, question_id INT, score FLOAT DEFAULT 0, total_score FLOAT DEFAULT 0, status VARCHAR(32), response TEXT, created_time INT, updated_time INT, KEY(answer_record_id)',
            'biz_assessment' => 'id INT PRIMARY KEY, name VARCHAR(64), question_count INT, total_score FLOAT',
            'biz_assessment_snapshot' => 'id INT PRIMARY KEY, origin_assessment_id INT, snapshot_assessment_id INT, sections_snapshot TEXT',
            'biz_assessment_section' => 'id INT PRIMARY KEY, assessment_id INT, seq INT, total_score FLOAT',
            'biz_assessment_section_item' => 'id INT PRIMARY KEY, assessment_id INT, section_id INT, item_id INT, seq INT, score FLOAT, question_count INT, question_scores TEXT, score_rule TEXT',
            'biz_answer_scene' => 'id INT PRIMARY KEY, need_score INT, pass_score FLOAT',
            'biz_item' => 'id INT PRIMARY KEY, type VARCHAR(32), is_deleted INT DEFAULT 0',
            'biz_question' => 'id INT PRIMARY KEY, item_id INT, answer_mode VARCHAR(32), answer TEXT, response_points TEXT, is_deleted INT DEFAULT 0',
        ];
        foreach ($tables as $table => $fields) {
            $this->db->exec("CREATE TABLE $table ($fields) ENGINE=InnoDB");
        }
        $this->db->insert('`user`', ['id' => 9, 'nickname' => '学员甲']);
        $this->db->insert('biz_answer_record', ['id' => 3, 'user_id' => 9, 'assessment_id' => 5, 'answer_scene_id' => 1, 'answer_report_id' => 2, 'status' => 'finished', 'begin_time' => 100, 'end_time' => 563, 'used_time' => 373, 'created_time' => 100, 'updated_time' => 563]);
        $this->db->insert('biz_answer_report', ['id' => 2, 'user_id' => 9, 'assessment_id' => 5, 'answer_record_id' => 3, 'grade' => 'unpassed', 'review_time' => 563, 'created_time' => 563, 'updated_time' => 563]);
        $this->db->insert('biz_assessment', ['id' => 5, 'name' => 'Old snapshot', 'question_count' => 20, 'total_score' => 40]);
        $this->db->insert('biz_assessment', ['id' => 3, 'name' => 'Edited paper', 'question_count' => 20, 'total_score' => 100]);
        $this->db->insert('biz_assessment_snapshot', ['id' => 1, 'origin_assessment_id' => 3, 'snapshot_assessment_id' => 5, 'sections_snapshot' => '{"3":"7"}']);
        $this->db->insert('biz_assessment_section', ['id' => 7, 'assessment_id' => 5, 'seq' => 1, 'total_score' => 40]);
        $this->db->insert('biz_assessment_section', ['id' => 8, 'assessment_id' => 3, 'seq' => 1, 'total_score' => 100]);
        $this->db->insert('biz_answer_scene', ['id' => 1, 'need_score' => 1, 'pass_score' => 60]);
        for ($id = 21; $id <= 40; ++$id) {
            $rule = [['question_id' => $id, 'seq' => $id - 20, 'rule' => [['name' => 'all_right', 'score' => 2], ['name' => 'no_answer', 'score' => 0], ['name' => 'wrong', 'score' => 0]]]];
            $this->db->insert('biz_assessment_section_item', ['id' => $id, 'assessment_id' => 5, 'section_id' => 7, 'item_id' => $id, 'seq' => $id - 20, 'score' => 2, 'question_count' => 1, 'question_scores' => json_encode([['question_id' => $id, 'score' => 2]]), 'score_rule' => json_encode($rule)]);
            $this->db->insert('biz_item', ['id' => $id, 'type' => 'single_choice']);
            $this->db->insert('biz_question', ['id' => $id, 'item_id' => $id, 'answer_mode' => 'single_choice', 'answer' => '["A"]', 'response_points' => '[{"radio":{"val":"A","text":"A"}},{"radio":{"val":"B","text":"B"}}]']);
            $this->db->insert('biz_answer_question_report', ['id' => $id, 'identify' => '3_'.$id, 'answer_record_id' => 3, 'assessment_id' => 5, 'section_id' => 7, 'item_id' => $id, 'question_id' => $id, 'status' => 'reviewing', 'response' => '["A"]', 'created_time' => 110, 'updated_time' => 120]);
        }
    }
}
