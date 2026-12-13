<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class RepairTestpaperSnapshotScoreCommand extends BaseCommand
{
    protected function configure()
    {
        $this->setName('fix-data:testpaper-snapshot-score')
            ->setDescription('修复试卷快照转换异常导致的已交卷零总分报告（工单119399）')
            ->addArgument('recordId', InputArgument::OPTIONAL, '答题记录ID；默认仅预览')
            ->addOption('scan', null, InputOption::VALUE_NONE, '只读扫描同类异常候选，每批最多100份')
            ->addOption('after-id', null, InputOption::VALUE_REQUIRED, '扫描ID大于此值的答卷，用于继续下一批', '0')
            ->addOption('apply', null, InputOption::VALUE_NONE, '备份后在事务中写入修复结果')
            ->setHelp('仅处理旧快照上已完成、报告总分和得分均为0、所有逐题记录仍为reviewing的客观题答卷。保留答案、ID、交卷时间、grade和课时完成状态，不发送通知。');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $recordId = $input->getArgument('recordId');
        $scan = $input->getOption('scan');
        if ($scan && ($recordId || $input->getOption('apply'))) {
            $output->writeln('<error>--scan只读，不可与recordId或--apply同时使用。</error>');

            return 1;
        }
        if (!$scan && (!ctype_digit((string) $recordId) || $recordId < 1)) {
            $output->writeln('<error>recordId必须为正整数。</error>');

            return 1;
        }
        $afterId = (string) $input->getOption('after-id');
        if (!ctype_digit($afterId) || (!$scan && '0' !== $afterId)) {
            $output->writeln('<error>--after-id仅用于扫描，必须为非负整数。</error>');

            return 1;
        }
        $biz = $this->getBiz();
        $db = $biz['db'];
        $apply = $input->getOption('apply');
        try {
            $database = $db->fetchAssoc('SELECT DATABASE() AS database_name, @@hostname AS mysql_host, @@port AS mysql_port');
            $output->writeln(OutputFormatter::escape(sprintf('数据库：%s；MySQL：%s:%s', $database['database_name'], $database['mysql_host'], $database['mysql_port'])));
            if ($scan) {
                return $this->scan($afterId, $output);
            }
            if ($apply) {
                $engines = $db->fetchAll("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('biz_answer_record', 'biz_answer_report', 'biz_answer_question_report')");
                if (3 !== count($engines) || array_filter($engines, function ($table) { return 'InnoDB' !== $table['ENGINE']; })) {
                    throw new \RuntimeException('答卷、报告和逐题表必须全部使用InnoDB。');
                }
                $db->beginTransaction();
            }
            $repair = $this->prepareRepair($recordId, $apply ? ' FOR UPDATE' : '');
            $record = $repair['before']['record'];
            $report = $repair['before']['report'];
            $snapshot = $repair['snapshot'];
            $assessment = $repair['assessment'];
            $scene = $repair['scene'];
            $questionUpdates = $repair['questions'];
            $reportUpdate = $repair['report'];
            $output->writeln(OutputFormatter::escape(sprintf('答卷=%s；用户=%s；报告=%s；原卷=%s；旧快照=%s；原grade=%s', $recordId, $record['user_id'], $report['id'], $snapshot['origin_assessment_id'], $assessment['id'], $report['grade'])));
            $output->writeln(sprintf('重新评分：%.1f/%.1f；答对：%d/%d；正确率：%.1f%%', $reportUpdate['score'], $reportUpdate['total_score'], $reportUpdate['right_question_count'], count($questionUpdates), $reportUpdate['right_rate']));
            $output->writeln(sprintf('当前通过线：%.1f；保留原grade、通过线及课时完成状态。', $scene['pass_score']));
            if ($scene['pass_score'] > $assessment['total_score']) {
                $output->writeln('<comment>通过线高于旧卷满分，通过标准需要单独确认。</comment>');
            }
            if (!$apply) {
                $output->writeln('当前为预览模式，未写入任何数据。核对数据库和答卷后，加 --apply 执行。');

                return 0;
            }

            $backup = $this->backup(['database' => $database] + $repair, $recordId);
            $output->writeln('修复前备份：'.OutputFormatter::escape($backup));
            foreach ($questionUpdates as $id => $fields) {
                $biz->dao('ItemBank:Answer:AnswerQuestionReportDao')->update($id, $fields);
            }
            // 服务层update不接受total_score，使用DAO并保留其缓存失效处理。
            $biz->dao('ItemBank:Answer:AnswerReportDao')->update($report['id'], $reportUpdate);
            foreach ($questionUpdates as $id => $fields) {
                $this->verifyUpdate($fields, $db->fetchAssoc('SELECT * FROM biz_answer_question_report WHERE id = ?', [$id]));
            }
            $this->verifyUpdate($reportUpdate, $db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?', [$report['id']]));
            $db->commit();
            $output->writeln(sprintf('<info>修复已提交：逐题%d条，报告1条。请核对学员成绩页面。</info>', count($questionUpdates)));

            return 0;
        } catch (\Throwable $e) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }
            $output->writeln('<error>未提交修复：'.OutputFormatter::escape($e->getMessage()).'</error>');

            return 1;
        }
    }

    private function scan($afterId, OutputInterface $output)
    {
        $db = $this->getBiz()['db'];
        $candidates = $db->fetchAll("SELECT /*+ MAX_EXECUTION_TIME(10000) */ r.id, r.user_id, r.assessment_id, u.nickname
            FROM biz_answer_record r
            JOIN biz_answer_report p ON p.id = r.answer_report_id
            LEFT JOIN `user` u ON u.id = r.user_id
            WHERE r.id > ? AND r.status = 'finished' AND p.score = 0 AND p.total_score = 0
            ORDER BY r.id LIMIT 101", [$afterId]);
        $hasMore = count($candidates) > 100;
        $candidates = array_slice($candidates, 0, 100);
        $repairable = 0;
        foreach ($candidates as $candidate) {
            try {
                $repair = $this->prepareRepair($candidate['id'], '');
                $result = sprintf('可自动修复：%.1f/%.1f，答对%d题', $repair['report']['score'], $repair['report']['total_score'], $repair['report']['right_question_count']);
                if ($repair['scene']['pass_score'] > $repair['assessment']['total_score']) {
                    $result .= '；通过线高于旧卷满分，保留grade';
                }
                ++$repairable;
            } catch (\RuntimeException $e) {
                $result = '需人工核查：'.$e->getMessage();
            }
            $output->writeln(OutputFormatter::escape(sprintf('答卷=%s；用户=%s（%s）；快照=%s；%s', $candidate['id'], $candidate['user_id'], $candidate['nickname'], $candidate['assessment_id'], $result)));
        }
        $output->writeln(sprintf('本批候选%d份；可自动修复%d份；需人工核查%d份。扫描未写入任何数据。', count($candidates), $repairable, count($candidates) - $repairable));
        if ($hasMore) {
            $last = end($candidates);
            $output->writeln(sprintf('还有候选未扫描，请继续：fix-data:testpaper-snapshot-score --scan --after-id=%s', $last['id']));
        }

        return 0;
    }

    private function prepareRepair($recordId, $lock)
    {
        $db = $this->getBiz()['db'];
        $record = $db->fetchAssoc('SELECT * FROM biz_answer_record WHERE id = ?'.$lock, [$recordId]);
        if (!$record || 'finished' !== $record['status']) {
            throw new \RuntimeException('答卷不存在或尚未完成，拒绝修复。');
        }
        $report = $db->fetchAssoc('SELECT * FROM biz_answer_report WHERE id = ?'.$lock, [$record['answer_report_id']]);
        if (!$report || $report['answer_record_id'] != $recordId || $report['user_id'] != $record['user_id'] || $report['assessment_id'] != $record['assessment_id']
            || 0 != $report['score'] || 0 != $report['total_score'] || 0 != $report['objective_score'] || 0 != $report['subjective_score']
            || 0 != $report['right_question_count'] || 0 != $report['review_user_id']) {
            throw new \RuntimeException('报告归属不符、已评分或已人工批阅，拒绝修复。');
        }
        $snapshot = $db->fetchAssoc('SELECT * FROM biz_assessment_snapshot WHERE snapshot_assessment_id = ?'.$lock, [$record['assessment_id']]);
        $assessment = $db->fetchAssoc('SELECT * FROM biz_assessment WHERE id = ?'.$lock, [$record['assessment_id']]);
        $scene = $db->fetchAssoc('SELECT * FROM biz_answer_scene WHERE id = ?', [$record['answer_scene_id']]);
        if (!$snapshot || $snapshot['origin_assessment_id'] == $record['assessment_id'] || !$assessment || $assessment['total_score'] <= 0 || !$scene || 1 != $scene['need_score']) {
            throw new \RuntimeException('缺少有效的计分场次或旧试卷快照，拒绝修复。');
        }
        $questions = $db->fetchAll('SELECT * FROM biz_answer_question_report WHERE answer_record_id = ? ORDER BY id'.$lock, [$recordId]);
        list($questionUpdates, $reportUpdate) = $this->calculateRepair($record, $assessment, $questions);

        return ['before' => ['record' => $record, 'report' => $report, 'questions' => $questions], 'snapshot' => $snapshot, 'assessment' => $assessment, 'scene' => $scene, 'questions' => $questionUpdates, 'report' => $reportUpdate];
    }

    private function calculateRepair(array $record, array $assessment, array $savedQuestions)
    {
        $biz = $this->getBiz();
        $service = $this->createService('ItemBank:Assessment:AssessmentService');
        $expected = $service->findAssessmentQuestions($assessment['id']);
        if (!$expected || count($expected) != $assessment['question_count'] || count($savedQuestions) !== count($expected)) {
            throw new \RuntimeException('旧快照题数或已存答案数量不完整，拒绝修复。');
        }
        $references = $this->createService('ItemBank:Item:ItemService')->findQuestionsByQuestionIdsIncludeDeleted(array_keys($expected));
        $saved = [];
        $sections = [];
        foreach ($savedQuestions as $question) {
            $id = $question['question_id'];
            if (!isset($expected[$id], $references[$id]) || isset($saved[$id]) || $question['assessment_id'] != $assessment['id']
                || $question['section_id'] != $expected[$id]['section_id'] || $question['item_id'] != $expected[$id]['item_id']
                || $record['id'].'_'.$id !== $question['identify'] || 'reviewing' !== $question['status'] || 0 != $question['score'] || 0 != $question['total_score']) {
                throw new \RuntimeException('逐题记录重复、归属不符、缺失参考题目或已评分，拒绝修复。');
            }
            if ($biz['answer_mode_factory']->create($references[$id]['answer_mode'])->isSubjective()) {
                throw new \RuntimeException('含主观题，需要人工批阅，拒绝自动修复。');
            }
            $response = json_decode($question['response']);
            if (!is_array($response) || array_values($response) !== $response || array_filter($response, function ($value) { return !is_string($value); })) {
                throw new \RuntimeException('已存答案不是有效的JSON字符串数组，拒绝修复。');
            }
            $saved[$id] = $question;
            $sections[$question['section_id']][$question['item_id']][] = ['question_id' => $id, 'response' => $response];
        }
        $responses = [];
        foreach ($sections as $sectionId => $items) {
            $itemResponses = [];
            foreach ($items as $itemId => $questions) {
                $itemResponses[] = ['item_id' => $itemId, 'question_responses' => $questions];
            }
            $responses[] = ['section_id' => $sectionId, 'item_responses' => $itemResponses];
        }
        // 数据库存的是原始选项顺序；客户端答案包装会再次打乱选项，不能用于重判。
        $result = $service->review($assessment['id'], $responses);
        $updates = [];
        $summary = ['score' => 0, 'total_score' => 0, 'objective_score' => 0, 'subjective_score' => 0, 'right_question_count' => 0];
        foreach ($result['section_reports'] as $section) {
            foreach ($section['item_reports'] as $item) {
                foreach ($item['question_reports'] as $question) {
                    $id = $question['id'];
                    if (!isset($saved[$id]) || isset($updates[$saved[$id]['id']]) || !in_array($question['status'], ['right', 'wrong', 'no_answer', 'part_right'], true)
                        || !is_numeric($question['score']) || !is_numeric($question['total_score']) || !is_finite((float) $question['score'])
                        || $question['score'] < 0 || $question['score'] > $question['total_score'] || $question['total_score'] != $expected[$id]['score']) {
                        throw new \RuntimeException('评分结果不完整或分值异常，拒绝修复。');
                    }
                    $updates[$saved[$id]['id']] = ['status' => $question['status'], 'score' => $question['score'], 'total_score' => $question['total_score']];
                    $summary['score'] += $question['score'];
                    $summary['total_score'] += $question['total_score'];
                    $summary['right_question_count'] += 'right' === $question['status'] ? 1 : 0;
                }
            }
        }
        if (count($updates) !== count($expected) || abs($summary['total_score'] - $assessment['total_score']) > 0.01) {
            throw new \RuntimeException('评分未覆盖全部题目或总分与旧快照不符，拒绝修复。');
        }
        $summary['objective_score'] = $summary['score'];
        $summary['right_rate'] = round($summary['right_question_count'] / count($expected) * 100, 1);

        return [$updates, $summary];
    }

    private function backup(array $data, $recordId)
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $directory = $this->getContainer()->getParameter('kernel.logs_dir');
        if (false === $json || !is_dir($directory) || !is_writable($directory)) {
            throw new \RuntimeException('无法生成备份或日志目录不可写，拒绝修复。');
        }
        $file = tempnam($directory, 'snapshot-score-'.$recordId.'-');
        if (false === $file || file_put_contents($file, $json, LOCK_EX) !== strlen($json)) {
            throw new \RuntimeException('写入修复前备份失败，拒绝修复。');
        }

        return $file;
    }

    private function verifyUpdate(array $expected, array $actual)
    {
        foreach ($expected as $field => $value) {
            $matches = isset($actual[$field]) && (is_numeric($value) && is_numeric($actual[$field])
                ? abs($actual[$field] - $value) < 0.0001
                : $actual[$field] === $value);
            if (!$matches) {
                throw new \RuntimeException('写入核对失败，事务将回滚。');
            }
        }
    }
}
