<?php

namespace AppBundle\Command;

use AppBundle\Common\ArrayToolkit;
use Biz\ItemBankExercise\Service\AssessmentExerciseRecordService;
use Biz\ItemBankExercise\Service\ChapterExerciseRecordService;
use Biz\ItemBankExercise\Service\ExerciseService;
use Biz\User\Service\UserService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Service\ItemService;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class QuestionBankAnswerReportCommand extends BaseCommand
{
    const BATCH_SIZE = 200;

    protected function configure()
    {
        $this
            ->setName('question-bank:answer-report')
            ->setDescription('导出题库练习答题记录报告（Excel，每练习一个工作表）')
            ->addArgument('exerciseIds', InputArgument::REQUIRED, '练习ID列表，逗号分隔（URL中item_bank_exercise后的数字）')
            ->addOption('user-ids', null, InputOption::VALUE_REQUIRED, '学员用户ID列表，逗号分隔（不指定则导出全部学员）')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Excel输出路径', 'question_bank_answer_report.xls');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $exerciseIds = array_map('intval', explode(',', $input->getArgument('exerciseIds')));
        $exerciseIds = array_filter($exerciseIds, function ($id) { return $id > 0; });

        if (empty($exerciseIds)) {
            $output->writeln('<error>练习ID列表不能为空。</error>');

            return 1;
        }

        $userIdsStr = $input->getOption('user-ids');
        $userIds = [];
        if ($userIdsStr) {
            $userIds = array_map('intval', explode(',', $userIdsStr));
            $userIds = array_filter($userIds, function ($id) { return $id > 0; });
        }

        $excelPath = $input->getOption('output');

        // 验证练习
        $exercises = $this->getExerciseService()->findByIds($exerciseIds);
        if (empty($exercises)) {
            $output->writeln('<error>未找到任何指定的练习。</error>');

            return 1;
        }
        $exercises = ArrayToolkit::index($exercises, 'id');

        $output->writeln(sprintf('<info>共 %d 个练习待导出，%s</info>', count($exercises), empty($userIds) ? '导出全部学员' : sprintf('仅导出 %d 位指定学员', count($userIds))));

        $objPHPExcel = new \PHPExcel();
        $objPHPExcel->removeSheetByIndex(0);

        $sheetIndex = 0;
        $totalRows = 0;

        foreach ($exercises as $exercise) {
            $exerciseId = $exercise['id'];
            $exerciseTitle = $exercise['title'];

            $output->writeln(sprintf('<info>正在处理练习: %s (ID: %d)</info>', $exerciseTitle, $exerciseId));

            // 通过练习专用记录表查找答题记录ID
            $answerRecordIds = $this->collectAnswerRecordIds($exerciseId, $userIds, $output);

            if (empty($answerRecordIds)) {
                $output->writeln(sprintf('<comment>  练习 %s 无符合条件的答题记录，跳过。</comment>', $exerciseTitle));
                continue;
            }

            $output->writeln(sprintf('<comment>  共 %d 条答题记录</comment>', count($answerRecordIds)));

            // 获取答题记录详情并打印状态
            $allAnswerRecords = $this->getAnswerRecordService()->findByIds($answerRecordIds);
            foreach ($allAnswerRecords as $ar) {
                $output->writeln(sprintf('<comment>  答题记录ID=%d, userId=%d, status=%s, assessmentId=%d</comment>', $ar['id'], $ar['user_id'], $ar['status'], $ar['assessment_id']));
            }
            unset($allAnswerRecords);

            // 创建工作表
            $sheetTitle = mb_substr($exerciseTitle ?: "练习{$exerciseId}", 0, 31);
            $sheet = new \PHPExcel_Worksheet($objPHPExcel, $sheetTitle);
            $objPHPExcel->addSheet($sheet);
            $objPHPExcel->setActiveSheetIndex($sheetIndex);

            // 写入表头
            $header = $this->buildHeader();
            $col = 0;
            foreach ($header as $headerCell) {
                $sheet->setCellValueByColumnAndRow($col, 1, $headerCell);
                ++$col;
            }
            $lastCol = \PHPExcel_Cell::stringFromColumnIndex(count($header) - 1);
            $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);

            // 分批处理答题记录ID
            $rowNum = 2;
            $sheetRowCount = 0;
            $chunkedIds = array_chunk($answerRecordIds, self::BATCH_SIZE);
            $batchIndex = 0;

            foreach ($chunkedIds as $batchIds) {
                $batchIndex++;
                $output->writeln(sprintf(
                    '<comment>  批次 %d: 第 %d - %d 条答题记录</comment>',
                    $batchIndex,
                    ($batchIndex - 1) * self::BATCH_SIZE + 1,
                    ($batchIndex - 1) * self::BATCH_SIZE + count($batchIds)
                ));

                // 获取答题记录详情
                $answerRecords = $this->getAnswerRecordService()->findByIds($batchIds);
                $answerRecordMap = ArrayToolkit::index($answerRecords, 'id');

                // 批量获取答题题目报告
                $questionReports = $this->getAnswerQuestionReportService()->search(
                    ['answer_record_ids' => $batchIds],
                    [],
                    0,
                    PHP_INT_MAX
                );

                if (empty($questionReports)) {
                    $output->writeln(sprintf('<comment>  批次 %d: 无题目答题报告，跳过。</comment>', $batchIndex));
                    unset($answerRecords, $answerRecordMap, $questionReports);
                    continue;
                }

                // 批量获取题目详情
                $questionIds = array_column($questionReports, 'question_id');
                $questions = [];
                if (!empty($questionIds)) {
                    $questions = $this->getItemService()->findQuestionsByQuestionIds($questionIds);
                    $questions = ArrayToolkit::index($questions, 'id');
                }

                // 批量获取试卷名称
                $batchAssessmentIds = array_filter(array_column($answerRecords, 'assessment_id'));
                $assessmentMap = [];
                if (!empty($batchAssessmentIds)) {
                    $assessments = $this->getAssessmentService()->searchAssessments(
                        ['ids' => $batchAssessmentIds],
                        [],
                        0,
                        count($batchAssessmentIds),
                        ['id', 'name']
                    );
                    foreach ($assessments as $a) {
                        $assessmentMap[$a['id']] = $a['name'];
                    }
                }

                // 批量获取用户信息
                $batchUserIds = array_column($answerRecords, 'user_id');
                $users = $this->getUserService()->findUsersByIds($batchUserIds);
                $profiles = $this->getUserService()->findUserProfilesByIds($batchUserIds);

                // 写入行数据
                foreach ($questionReports as $report) {
                    $answerRecordId = $report['answer_record_id'];
                    $answerRecord = $answerRecordMap[$answerRecordId] ?? null;
                    if (empty($answerRecord)) {
                        continue;
                    }

                    $userId = $answerRecord['user_id'];
                    $user = $users[$userId] ?? [];
                    $profile = $profiles[$userId] ?? [];

                    $questionId = $report['question_id'];
                    $question = $questions[$questionId] ?? [];

                    $row = $this->buildRow($user, $profile, $question, $report, $answerRecord, $assessmentMap);

                    $col = 0;
                    foreach ($row as $cellValue) {
                        $sheet->setCellValueByColumnAndRow($col, $rowNum, $cellValue);
                        ++$col;
                    }
                    ++$rowNum;
                    ++$sheetRowCount;
                }

                unset($answerRecords, $answerRecordMap, $questionReports, $questions, $users, $profiles, $assessmentMap);
            }

            // 设置列宽
            $colCount = count($header);
            for ($i = 0; $i < $colCount; ++$i) {
                $colLetter = \PHPExcel_Cell::stringFromColumnIndex($i);
                $sheet->getColumnDimension($colLetter)->setWidth(18);
            }
            $sheet->getColumnDimension('A')->setWidth(10);
            $sheet->getColumnDimension('D')->setWidth(10);
            $sheet->getColumnDimension('E')->setWidth(30);

            $output->writeln(sprintf('<comment>  练习 %s 完成，共 %d 行数据</comment>', $exerciseTitle, $sheetRowCount));
            $totalRows += $sheetRowCount;

            ++$sheetIndex;
        }

        if ($sheetIndex === 0) {
            $output->writeln('<error>没有任何练习包含答题记录数据。</error>');

            return 1;
        }

        $objWriter = new \PHPExcel_Writer_Excel5($objPHPExcel);
        $objWriter->save($excelPath);

        $output->writeln(sprintf('<info>报告已导出到: %s</info>', $excelPath));
        $output->writeln(sprintf('<info>共 %d 个工作表，%d 行数据。</info>', $sheetIndex, $totalRows));

        return 0;
    }

    /**
     * 从练习的章节记录和试卷记录表中收集所有答题记录ID
     * DAO仅支持userId=单值条件，不支持userId IN数组，
     * 因此先按exerciseId查全部记录，再在answer_record层按userId过滤
     */
    protected function collectAnswerRecordIds($exerciseId, $userIds, OutputInterface $output)
    {
        $rawAnswerRecordIds = [];

        // 章节练习记录（按exerciseId查全部）
        $chapterConditions = ['exerciseId' => $exerciseId];
        $chapterTotal = $this->getChapterExerciseRecordService()->count($chapterConditions);
        $output->writeln(sprintf('<comment>  章节记录总数: %d</comment>', $chapterTotal));
        if ($chapterTotal > 0) {
            $chapterRecords = $this->getChapterExerciseRecordService()->search(
                $chapterConditions,
                ['createdTime' => 'ASC'],
                0,
                $chapterTotal,
                ['answerRecordId', 'userId']
            );
            foreach ($chapterRecords as $record) {
                if ($record['answerRecordId'] > 0) {
                    $rawAnswerRecordIds[$record['answerRecordId']] = $record['userId'];
                }
            }
        }

        // 试卷练习记录（按exerciseId查全部）
        $assessmentConditions = ['exerciseId' => $exerciseId];
        $assessmentTotal = $this->getAssessmentExerciseRecordService()->count($assessmentConditions);
        $output->writeln(sprintf('<comment>  试卷记录总数: %d</comment>', $assessmentTotal));
        if ($assessmentTotal > 0) {
            $assessmentRecords = $this->getAssessmentExerciseRecordService()->search(
                $assessmentConditions,
                ['createdTime' => 'ASC'],
                0,
                $assessmentTotal,
                ['answerRecordId', 'userId']
            );
            foreach ($assessmentRecords as $record) {
                if ($record['answerRecordId'] > 0) {
                    $rawAnswerRecordIds[$record['answerRecordId']] = $record['userId'];
                }
            }
        }

        $output->writeln(sprintf('<comment>  收集到答题记录ID总数: %d</comment>', count($rawAnswerRecordIds)));

        // 按userId过滤（如果指定了学员）
        if (!empty($userIds)) {
            $filteredIds = [];
            foreach ($rawAnswerRecordIds as $answerRecordId => $recordUserId) {
                if (in_array($recordUserId, $userIds)) {
                    $filteredIds[] = $answerRecordId;
                }
            }
            $output->writeln(sprintf('<comment>  过滤后(userId匹配)答题记录数: %d</comment>', count($filteredIds)));
            return array_unique($filteredIds);
        }

        return array_unique(array_keys($rawAnswerRecordIds));
    }

    protected function buildHeader()
    {
        return [
            '用户ID', '用户昵称', '手机号',
            '题目ID', '题干', '正确答案',
            '学员答案',
            '得分', '满分', '正确情况',
            '答题开始时间', '答题结束时间', '答题用时(秒)', '答题状态',
            '试卷ID', '试卷名称',
        ];
    }

    protected function buildRow($user, $profile, $question, $report, $answerRecord, $assessmentMap)
    {
        $userId = $user['id'] ?? $answerRecord['user_id'];
        $nickname = $user['nickname'] ?? '';
        $phone = $user['verifiedMobile'] ?? '';
        if (empty($phone)) {
            $phone = $profile['mobile'] ?? '';
        }

        $questionId = $question['id'] ?? $report['question_id'];
        $questionNotFound = empty($question);
        $stem = $questionNotFound ? '题目已删除' : $this->stripHtml($question['stem'] ?? '');
        $correctAnswer = $questionNotFound ? '' : $this->formatAnswer($question['answer'] ?? '', $question['answer_mode'] ?? '');
        $studentAnswer = $this->formatResponse($report['response'] ?? '', $questionNotFound ? '' : $question['answer_mode'] ?? '');

        $score = $report['score'] ?? 0;
        $totalScore = $report['total_score'] ?? 0;
        $statusText = $this->translateStatus($report['status'] ?? '');

        $beginTime = !empty($answerRecord['begin_time']) ? date('Y-m-d H:i:s', $answerRecord['begin_time']) : '';
        $endTime = !empty($answerRecord['end_time']) ? date('Y-m-d H:i:s', $answerRecord['end_time']) : '';
        $usedTime = $answerRecord['used_time'] ?? 0;
        $recordStatus = $this->translateRecordStatus($answerRecord['status'] ?? '');

        $assessmentId = $answerRecord['assessment_id'] ?? 0;
        $assessmentName = $assessmentMap[$assessmentId] ?? '';

        return [
            $userId, $nickname, $phone,
            $questionId, $stem, $correctAnswer,
            $studentAnswer,
            $score, $totalScore, $statusText,
            $beginTime, $endTime, $usedTime, $recordStatus,
            $assessmentId, $assessmentName,
        ];
    }

    protected function stripHtml($text)
    {
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        if (mb_strlen($text) > 200) {
            $text = mb_substr($text, 0, 200) . '...';
        }

        return $text;
    }

    protected function formatAnswer($answer, $answerMode)
    {
        if (empty($answer)) {
            return '';
        }

        if (is_string($answer)) {
            $answer = json_decode($answer, true);
            if (!is_array($answer)) {
                return $answer;
            }
        }

        return $this->formatAnswerArray($answer, $answerMode);
    }

    protected function formatResponse($response, $answerMode)
    {
        if (empty($response)) {
            return '';
        }

        if (is_string($response)) {
            $response = json_decode($response, true);
            if (!is_array($response)) {
                return $response;
            }
        }

        return $this->formatAnswerArray($response, $answerMode);
    }

    protected function formatAnswerArray($data, $answerMode)
    {
        switch ($answerMode) {
            case 'single_choice':
            case 'choice':
            case 'uncertain_choice':
                return implode(',', $data);
            case 'true_false':
                return $data ? '正确' : '错误';
            case 'text':
            case 'rich_text':
                if (is_array($data)) {
                    return implode(';', array_map(function ($v) { return is_array($v) ? implode(',', $v) : $v; }, $data));
                }
                return (string) $data;
            default:
                if (is_array($data)) {
                    return json_encode($data, JSON_UNESCAPED_UNICODE);
                }
                return (string) $data;
        }
    }

    protected function translateStatus($status)
    {
        $map = [
            'right' => '正确',
            'wrong' => '错误',
            'no_answer' => '未作答',
            'part_right' => '部分正确',
            'reviewing' => '待批阅',
        ];

        return $map[$status] ?? $status;
    }

    protected function translateRecordStatus($status)
    {
        $map = [
            'finished' => '已完成',
            'reviewing' => '待批阅',
            'paused' => '已暂停',
            'doing' => '答题中',
        ];

        return $map[$status] ?? $status;
    }

    /**
     * @return ExerciseService
     */
    protected function getExerciseService()
    {
        return $this->createService('ItemBankExercise:ExerciseService');
    }

    /**
     * @return ChapterExerciseRecordService
     */
    protected function getChapterExerciseRecordService()
    {
        return $this->createService('ItemBankExercise:ChapterExerciseRecordService');
    }

    /**
     * @return AssessmentExerciseRecordService
     */
    protected function getAssessmentExerciseRecordService()
    {
        return $this->createService('ItemBankExercise:AssessmentExerciseRecordService');
    }

    /**
     * @return AssessmentService
     */
    protected function getAssessmentService()
    {
        return $this->createService('ItemBank:Assessment:AssessmentService');
    }

    /**
     * @return AnswerRecordService
     */
    protected function getAnswerRecordService()
    {
        return $this->createService('ItemBank:Answer:AnswerRecordService');
    }

    /**
     * @return AnswerQuestionReportService
     */
    protected function getAnswerQuestionReportService()
    {
        return $this->createService('ItemBank:Answer:AnswerQuestionReportService');
    }

    /**
     * @return ItemService
     */
    protected function getItemService()
    {
        return $this->createService('ItemBank:Item:ItemService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }
}