<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class TechSupportClassroomLearnAnomalyCommand extends BaseCommand
{
    protected function configure()
    {
        $this
            ->setName('tech-support:classroom-learn-anomaly')
            ->setDescription('只读批量排查班级学员：已完成但学习时长远低于要求时长的必修禁拖拽视频任务，并生成每学员每任务的详情流水')
            ->addArgument('classroomId', InputArgument::REQUIRED, '班级ID')
            ->addArgument('studentsFile', InputArgument::REQUIRED, '学员昵称文件（txt，一行一个昵称）')
            ->addOption('export-dir', 'o', InputOption::VALUE_REQUIRED, '导出目录（必填），生成主报告 HTML、CSV、JSON 和 traces/ 子文件夹')
            ->addOption('ratio', 'r', InputOption::VALUE_REQUIRED, '容忍比例：学习时长 < 要求时长×ratio 即异常，默认 0.8', '0.8');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $classroomId = (int) $input->getArgument('classroomId');
        $exportDir = trim((string) $input->getOption('export-dir'));

        try {
            if ($classroomId <= 0) {
                throw new \InvalidArgumentException('classroomId 必须是大于 0 的整数。');
            }
            if ('' === $exportDir) {
                throw new \InvalidArgumentException('请通过 --export-dir/-o 指定导出目录。');
            }
            $ratio = $this->parseRatio($input->getOption('ratio'));
            $classroom = $this->loadClassroom($classroomId);
            $nicknames = $this->loadNicknames((string) $input->getArgument('studentsFile'));
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>'.$e->getMessage().'</error>');

            return 1;
        }

        $report = $this->buildReport($classroom, $nicknames, $ratio, $output);
        $this->renderConsoleSummary($output, $report);

        $this->generateTraces($report, $exportDir, $output);

        try {
            $files = $this->exportReport($report, $exportDir);
        } catch (\RuntimeException $e) {
            $output->writeln('<error>导出失败：'.$e->getMessage().'</error>');

            return 1;
        }

        $output->writeln('<info>报告已导出：</info>');
        foreach ($files as $file) {
            $output->writeln('  '.$file);
        }

        return 0;
    }

    protected function loadClassroom($classroomId)
    {
        $classroom = $this->getBiz()['db']->fetchAssoc('SELECT * FROM classroom WHERE id = ?', [$classroomId]);
        if (empty($classroom)) {
            throw new \InvalidArgumentException(sprintf('未找到班级 #%d。', $classroomId));
        }

        return $classroom;
    }

    protected function loadNicknames($studentsFile)
    {
        if (!is_file($studentsFile) || !is_readable($studentsFile)) {
            throw new \InvalidArgumentException(sprintf('学员名单文件不存在或不可读：%s', $studentsFile));
        }
        $lines = file($studentsFile, FILE_IGNORE_NEW_LINES);
        if (false === $lines) {
            throw new \InvalidArgumentException(sprintf('学员名单文件读取失败：%s', $studentsFile));
        }

        $nicknames = [];
        foreach ($lines as $index => $line) {
            if (0 === $index) {
                $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
            }
            $nickname = trim($line);
            if ('' === $nickname || isset($nicknames[$nickname])) {
                continue;
            }
            $nicknames[$nickname] = true;
        }

        if (empty($nicknames)) {
            throw new \InvalidArgumentException(sprintf('学员名单为空：%s', $studentsFile));
        }

        return array_keys($nicknames);
    }

    protected function buildReport(array $classroom, array $nicknames, $ratio, OutputInterface $output)
    {
        $db = $this->getBiz()['db'];
        $classroomId = (int) $classroom['id'];

        $usersByNickname = $this->matchUsers($nicknames);
        $matchedUsers = [];
        $notFound = [];
        $duplicated = [];
        foreach ($nicknames as $nickname) {
            $users = isset($usersByNickname[$nickname]) ? $usersByNickname[$nickname] : [];
            if (empty($users)) {
                $notFound[] = $nickname;
                continue;
            }
            if (count($users) > 1) {
                $duplicated[] = $nickname;
            }
            foreach ($users as $user) {
                if (!isset($matchedUsers[$user['id']])) {
                    $matchedUsers[$user['id']] = [
                        'id' => (int) $user['id'],
                        'nickname' => $nickname,
                    ];
                }
            }
        }
        $output->writeln(sprintf('<info>名单 %d 人：匹配用户 %d，未找到 %d。</info>', count($nicknames), count($matchedUsers), count($notFound)));

        $courses = $this->loadClassroomCourses($classroomId);
        $tasks = $this->loadTasks(array_keys($courses));
        $output->writeln(sprintf('<info>班级课程 %d 门，符合口径的必修禁拖拽视频任务 %d 个。</info>', count($courses), count($tasks)));

        $students = [];
        if (!empty($matchedUsers) && !empty($tasks)) {
            $results = $this->loadTaskResults(array_keys($matchedUsers), array_keys($tasks));
            foreach ($matchedUsers as $userId => $user) {
                $students[] = $this->buildStudentStat($user, $tasks, isset($results[$userId]) ? $results[$userId] : [], $ratio);
            }
        }

        usort($students, function ($left, $right) {
            if ($left['anomalyCount'] === $right['anomalyCount']) {
                return strcmp($left['nickname'], $right['nickname']);
            }

            return $left['anomalyCount'] < $right['anomalyCount'] ? 1 : -1;
        });

        $anomalyRecordCount = 0;
        $anomalyStudentCount = 0;
        $anomalyCourseIds = [];
        foreach ($students as $student) {
            $anomalyRecordCount += $student['anomalyCount'];
            if ($student['anomalyCount'] > 0) {
                ++$anomalyStudentCount;
                foreach ($student['anomalies'] as $anomaly) {
                    $anomalyCourseIds[$anomaly['courseId']] = true;
                }
            }
        }

        return [
            'generatedAt' => time(),
            'ratio' => $ratio,
            'classroom' => ['id' => $classroomId, 'title' => (string) $classroom['title']],
            'courses' => $courses,
            'tasks' => array_values($tasks),
            'students' => $students,
            'notFound' => $notFound,
            'summary' => [
                'rosterCount' => count($nicknames),
                'matchedUserCount' => count($matchedUsers),
                'notFoundCount' => count($notFound),
                'duplicatedCount' => count($duplicated),
                'courseCount' => count($courses),
                'taskCount' => count($tasks),
                'anomalyStudentCount' => $anomalyStudentCount,
                'anomalyRecordCount' => $anomalyRecordCount,
                'anomalyCourseCount' => count($anomalyCourseIds),
            ],
        ];
    }

    protected function matchUsers(array $nicknames)
    {
        $placeholders = implode(',', array_fill(0, count($nicknames), '?'));
        $rows = $this->getBiz()['db']->fetchAll(
            sprintf('SELECT id, nickname FROM `user` WHERE nickname IN (%s) ORDER BY id ASC', $placeholders),
            $nicknames
        );

        $usersByNickname = [];
        foreach ($rows as $row) {
            $usersByNickname[$row['nickname']][] = $row;
        }

        return $usersByNickname;
    }

    protected function loadClassroomCourses($classroomId)
    {
        $rows = $this->getBiz()['db']->fetchAll(
            'SELECT c.id, c.title FROM classroom_courses cc INNER JOIN course_v8 c ON c.id = cc.courseId WHERE cc.classroomId = ? ORDER BY cc.courseId ASC',
            [$classroomId]
        );

        $courses = [];
        foreach ($rows as $row) {
            $courses[(int) $row['id']] = ['id' => (int) $row['id'], 'title' => (string) $row['title']];
        }

        return $courses;
    }

    protected function loadTasks(array $courseIds)
    {
        if (empty($courseIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($courseIds), '?'));

        $rows = $this->getBiz()['db']->fetchAll(
            sprintf(
                "SELECT t.id, t.courseId, t.title, t.length
                 FROM course_task t
                 INNER JOIN activity a ON a.id = t.activityId
                 LEFT JOIN activity_video v ON v.id = a.mediaId
                 WHERE t.courseId IN (%s)
                   AND t.type = 'video'
                   AND t.isOptional = 0
                   AND t.status = 'published'
                   AND t.length > 0
                   AND ((a.finishType = 'end' AND a.finishData IS NOT NULL AND a.finishData NOT IN ('', '0'))
                     OR (v.finishType = 'end' AND v.finishDetail IS NOT NULL AND v.finishDetail NOT IN ('', '0')))
                 ORDER BY t.courseId ASC, t.seq ASC, t.id ASC",
                $placeholders
            ),
            $courseIds
        );

        $tasks = [];
        foreach ($rows as $row) {
            $tasks[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'courseId' => (int) $row['courseId'],
                'title' => (string) $row['title'],
                'length' => (int) $row['length'],
            ];
        }

        return $tasks;
    }

    protected function loadTaskResults(array $userIds, array $taskIds)
    {
        $userPlaceholders = implode(',', array_fill(0, count($userIds), '?'));
        $taskPlaceholders = implode(',', array_fill(0, count($taskIds), '?'));

        $rows = $this->getBiz()['db']->fetchAll(
            sprintf(
                'SELECT userId, courseTaskId, status, time, watchTime, finishedTime FROM course_task_result WHERE userId IN (%s) AND courseTaskId IN (%s)',
                $userPlaceholders,
                $taskPlaceholders
            ),
            array_merge($userIds, $taskIds)
        );

        $best = [];
        foreach ($rows as $row) {
            $key = $row['userId'].'-'.$row['courseTaskId'];
            if (!isset($best[$key]) || $this->isBetterResult($row, $best[$key])) {
                $best[$key] = $row;
            }
        }

        $results = [];
        foreach ($best as $row) {
            $results[(int) $row['userId']][(int) $row['courseTaskId']] = $row;
        }

        return $results;
    }

    protected function buildStudentStat(array $user, array $tasks, array $userResults, $ratio)
    {
        $finishedTotal = 0;
        $anomalies = [];
        foreach ($tasks as $task) {
            $result = isset($userResults[$task['id']]) ? $userResults[$task['id']] : null;
            if (empty($result) || 'finish' !== $result['status']) {
                continue;
            }
            ++$finishedTotal;
            $learnTime = (int) $result['time'];
            if ($learnTime < $task['length'] * $ratio) {
                $anomalies[] = [
                    'taskId' => $task['id'],
                    'courseId' => $task['courseId'],
                    'taskTitle' => $task['title'],
                    'length' => $task['length'],
                    'time' => $learnTime,
                    'watchTime' => (int) $result['watchTime'],
                    'finishedTime' => empty($result['finishedTime']) ? 0 : (int) $result['finishedTime'],
                    'percent' => round($learnTime * 100 / max(1, $task['length']), 1),
                    'traceFile' => '',
                ];
            }
        }

        usort($anomalies, function ($left, $right) {
            if ($left['percent'] === $right['percent']) {
                return $left['taskId'] < $right['taskId'] ? -1 : 1;
            }

            return $left['percent'] < $right['percent'] ? -1 : 1;
        });

        $anomalyLearnSum = 0;
        $anomalyRequiredSum = 0;
        foreach ($anomalies as $anomaly) {
            $anomalyLearnSum += $anomaly['time'];
            $anomalyRequiredSum += $anomaly['length'];
        }

        return [
            'id' => $user['id'],
            'nickname' => $user['nickname'],
            'taskTotal' => count($tasks),
            'finishedTotal' => $finishedTotal,
            'anomalyCount' => count($anomalies),
            'anomalyLearnSum' => $anomalyLearnSum,
            'anomalyRequiredSum' => $anomalyRequiredSum,
            'anomalies' => $anomalies,
        ];
    }

    protected function generateTraces(array &$report, $exportDir, OutputInterface $output)
    {
        $tracesDir = rtrim($exportDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'traces';
        if (!is_dir($tracesDir) && !@mkdir($tracesDir, 0775, true) && !is_dir($tracesDir)) {
            throw new \RuntimeException(sprintf('无法创建 traces 目录 %s', $tracesDir));
        }

        $totalAnomalies = $report['summary']['anomalyRecordCount'];
        if (0 === $totalAnomalies) {
            return;
        }

        $generated = 0;
        $output->writeln(sprintf('<info>正在生成 %d 条异常任务的详情流水……</info>', $totalAnomalies));

        foreach ($report['students'] as &$student) {
            foreach ($student['anomalies'] as &$anomaly) {
                ++$generated;
                $traceFile = sprintf('u%d-t%d.html', $student['id'], $anomaly['taskId']);
                $tracePath = $tracesDir.DIRECTORY_SEPARATOR.$traceFile;
                try {
                    $context = $this->loadTraceContext($student['id'], $anomaly['taskId']);
                    $traceReport = $this->buildTraceReport($context, null, null);
                    if (false === file_put_contents($tracePath, $this->renderTraceHtml($traceReport))) {
                        throw new \RuntimeException('写入失败');
                    }
                    $anomaly['traceFile'] = 'traces/'.$traceFile;
                } catch (\Exception $e) {
                    $output->writeln(sprintf('<comment>  [%d/%d] 生成失败 %s(#%d) 任务#%d：%s</comment>', $generated, $totalAnomalies, $student['nickname'], $student['id'], $anomaly['taskId'], $e->getMessage()));
                    continue;
                }

                if (0 === $generated % 50 || $generated === $totalAnomalies) {
                    $output->writeln(sprintf('  [%d/%d] 流水生成中……', $generated, $totalAnomalies));
                }
            }
        }
        unset($student, $anomaly);

        $output->writeln(sprintf('<info>详情流水生成完成：%d/%d。</info>', $generated, $totalAnomalies));
    }

    protected function renderConsoleSummary(OutputInterface $output, array $report)
    {
        $summary = $report['summary'];
        $output->writeln(sprintf(
            '<info>异常学员 %d 人，异常记录 %d 条，涉及课程 %d 门。</info>',
            $summary['anomalyStudentCount'],
            $summary['anomalyRecordCount'],
            $summary['anomalyCourseCount']
        ));

        $shown = 0;
        foreach ($report['students'] as $student) {
            if (0 === $student['anomalyCount']) {
                continue;
            }
            $output->writeln(sprintf(
                '  %s (#%d)：异常 %d 个任务，完成 %d/%d',
                $student['nickname'],
                $student['id'],
                $student['anomalyCount'],
                $student['finishedTotal'],
                $student['taskTotal']
            ));
            if (++$shown >= 20) {
                $remaining = $summary['anomalyStudentCount'] - $shown;
                if ($remaining > 0) {
                    $output->writeln(sprintf('  …… 其余 %d 名异常学员详见导出报告', $remaining));
                }
                break;
            }
        }
    }

    protected function exportReport(array $report, $exportDir)
    {
        if (!is_dir($exportDir) && !@mkdir($exportDir, 0775, true) && !is_dir($exportDir)) {
            throw new \RuntimeException(sprintf('无法创建目录 %s', $exportDir));
        }
        if (!is_writable($exportDir)) {
            throw new \RuntimeException(sprintf('目录不可写 %s', $exportDir));
        }

        $baseName = sprintf('classroom-learn-anomaly-c%d-%s', $report['classroom']['id'], date('Ymd-His'));
        $dir = rtrim($exportDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $htmlFile = $dir.$baseName.'.html';
        $csvFile = $dir.$baseName.'.csv';
        $jsonFile = $dir.$baseName.'.json';

        if (false === file_put_contents($htmlFile, $this->renderHtml($report))) {
            throw new \RuntimeException('HTML 写入失败');
        }

        $json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (false === $json || false === file_put_contents($jsonFile, $json)) {
            throw new \RuntimeException('JSON 写入失败');
        }

        $this->writeCsv($report, $csvFile);

        return [$htmlFile, $csvFile, $jsonFile];
    }

    protected function writeCsv(array $report, $csvFile)
    {
        $fp = @fopen($csvFile, 'w');
        if (false === $fp) {
            throw new \RuntimeException('CSV 写入失败');
        }
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, ['学员', '用户ID', '课程', '任务ID', '任务', '要求时长', '要求时长秒', '学习时长', '学习时长秒', '观看时长秒', '完成度%', '完成时间', '详情流水']);
        foreach ($report['students'] as $student) {
            foreach ($student['anomalies'] as $anomaly) {
                fputcsv($fp, [
                    $student['nickname'],
                    $student['id'],
                    $this->courseTitle($report, $anomaly['courseId']),
                    $anomaly['taskId'],
                    $anomaly['taskTitle'],
                    $this->formatDuration($anomaly['length']),
                    $anomaly['length'],
                    $this->formatDuration($anomaly['time']),
                    $anomaly['time'],
                    $anomaly['watchTime'],
                    $anomaly['percent'],
                    empty($anomaly['finishedTime']) ? '' : date('Y-m-d H:i:s', $anomaly['finishedTime']),
                    $anomaly['traceFile'],
                ]);
            }
        }
        fclose($fp);
    }

    protected function renderHtml(array $report)
    {
        $summary = $report['summary'];
        $ratioPercent = (int) round($report['ratio'] * 100);

        $summaryRows = '';
        $detailSections = '';
        $cleanStudents = [];
        foreach ($report['students'] as $student) {
            if (0 === $student['anomalyCount']) {
                $cleanStudents[] = $student;
                continue;
            }
            $summaryRows .= $this->renderStudentSummaryRow($student);
            $detailSections .= $this->renderStudentDetailSection($report, $student);
        }

        if ('' === $summaryRows) {
            $summaryRows = '<tr><td colspan="5">恭喜，名单内学员均无异常。</td></tr>';
            $detailSections = '';
        }

        $notFoundHtml = '';
        if (!empty($report['notFound'])) {
            $items = '';
            foreach ($report['notFound'] as $nickname) {
                $items .= '<li><code>'.htmlspecialchars($nickname, ENT_QUOTES, 'UTF-8').'</code></li>';
            }
            $notFoundHtml = '<div class="panel"><h2>未找到昵称（'.count($report['notFound']).'）</h2><ul class="name-list">'.$items.'</ul></div>';
        }

        $cleanHtml = '';
        if (!empty($cleanStudents)) {
            $items = '';
            foreach ($cleanStudents as $student) {
                $items .= '<li>'.htmlspecialchars($student['nickname'], ENT_QUOTES, 'UTF-8').' (#'.$student['id'].')</li>';
            }
            $cleanHtml = '<details class="panel"><summary>无异常学员（'.count($cleanStudents).'），点击展开</summary><ul class="name-list">'.$items.'</ul></details>';
        }

        $taskEmptyNotice = '';
        if (0 === $summary['taskCount']) {
            $taskEmptyNotice = '<div class="panel warn">该班级下没有符合口径的任务（必修 + 视频 + 禁拖拽进度条 + 已发布 + 有时长），未执行学习时长比对。</div>';
        }

        return '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>班级学习时长异常报告</title>'
            .'<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;margin:28px;color:#24324a;background:#f5f7fb}'
            .'h1{margin:0 0 6px}h2{font-size:17px}.muted{color:#718096}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:22px 0}'
            .'.card,.panel{background:#fff;border:1px solid #e6eaf0;border-radius:10px;padding:16px;margin-bottom:18px}.value{font-size:22px;font-weight:650;margin-top:8px}'
            .'.warn{background:#fffaf0;border-color:#f6d9a8;color:#975a16}'
            .'table{width:100%;border-collapse:collapse;background:#fff;font-size:13px}th,td{border:1px solid #e5e9f0;padding:8px;text-align:left;vertical-align:top}'
            .'th{background:#edf2f7;position:sticky;top:0}a{color:#3182ce;text-decoration:none}'
            .'.bar{height:14px;background:#edf1f6;border-radius:7px;overflow:hidden;min-width:80px}.bar span{display:block;height:100%;background:#e53e3e}'
            .'.low{color:#c53030;font-weight:650}.name-list{columns:4;list-style:none;padding-left:0}.name-list li{break-inside:avoid;padding:2px 0}'
            .'details summary{cursor:pointer;font-weight:650}</style></head><body>'
            .'<h1>'.htmlspecialchars($report['classroom']['title'], ENT_QUOTES, 'UTF-8').' — 学习时长异常报告</h1>'
            .'<div class="muted">班级 #'.$report['classroom']['id'].' · 生成于 '.date('Y-m-d H:i:s', $report['generatedAt']).' · 只读查询</div>'
            .'<div class="panel"><strong>统计口径：</strong>必修视频任务（已发布、有时长、完成方式为「看到最后」且勾选「任务未完成时禁止拖拽进度条」）；任务已完成（status=finish）但学习时长 &lt; 要求时长 × '.$ratioPercent.'% 判定为异常。</div>'
            .'<div class="cards">'
            .$this->htmlCard('名单学员', $summary['rosterCount'])
            .$this->htmlCard('匹配用户', $summary['matchedUserCount'])
            .$this->htmlCard('未找到', $summary['notFoundCount'])
            .$this->htmlCard('统计任务', $summary['taskCount'])
            .$this->htmlCard('异常学员', $summary['anomalyStudentCount'])
            .$this->htmlCard('异常记录', $summary['anomalyRecordCount'])
            .$this->htmlCard('涉及课程', $summary['anomalyCourseCount'])
            .'</div>'
            .$taskEmptyNotice
            .'<div class="panel"><h2>学员异常汇总（按异常数降序）</h2><table><thead><tr><th>学员</th><th>异常任务数</th><th>已完成/任务总数</th><th>异常任务时长（实际/要求）</th></tr></thead><tbody>'
            .$summaryRows.'</tbody></table></div>'
            .$detailSections
            .$notFoundHtml
            .$cleanHtml
            .'</body></html>';
    }

    protected function renderStudentSummaryRow(array $student)
    {
        $nickname = htmlspecialchars($student['nickname'], ENT_QUOTES, 'UTF-8');

        return '<tr>'
            .'<td><a href="#u'.$student['id'].'">'.$nickname.'</a> (#'.$student['id'].')</td>'
            .'<td class="low">'.$student['anomalyCount'].'</td>'
            .'<td>'.$student['finishedTotal'].'/'.$student['taskTotal'].'</td>'
            .'<td>'.$this->formatDuration($student['anomalyLearnSum']).' / '.$this->formatDuration($student['anomalyRequiredSum']).'</td>'
            .'</tr>';
    }

    protected function renderStudentDetailSection(array $report, array $student)
    {
        $rows = '';
        foreach ($student['anomalies'] as $anomaly) {
            $gap = $anomaly['time'] - $anomaly['length'];
            $traceLink = '';
            if (!empty($anomaly['traceFile'])) {
                $traceLink = '<a href="'.htmlspecialchars($anomaly['traceFile'], ENT_QUOTES, 'UTF-8').'" target="_blank">查看流水</a>';
            } else {
                $traceLink = '--';
            }
            $rows .= '<tr>'
                .'<td>'.htmlspecialchars($this->courseTitle($report, $anomaly['courseId']), ENT_QUOTES, 'UTF-8').'</td>'
                .'<td>'.htmlspecialchars($anomaly['taskTitle'], ENT_QUOTES, 'UTF-8').' (#'.$anomaly['taskId'].')</td>'
                .'<td>'.$this->formatDuration($anomaly['length']).'</td>'
                .'<td>'.$this->formatDuration($anomaly['time']).'</td>'
                .'<td>'.$this->formatDuration($anomaly['watchTime']).'</td>'
                .'<td class="low">'.$gap.'s</td>'
                .'<td><div class="bar"><span style="width:'.min(100, $anomaly['percent']).'%"></span></div>'.$anomaly['percent'].'%</td>'
                .'<td>'.(empty($anomaly['finishedTime']) ? '--' : date('Y-m-d H:i:s', $anomaly['finishedTime'])).'</td>'
                .'<td>'.$traceLink.'</td>'
                .'</tr>';
        }

        return '<div class="panel" id="u'.$student['id'].'"><h2>'
            .htmlspecialchars($student['nickname'], ENT_QUOTES, 'UTF-8').' (#'.$student['id'].')'
            .' <span class="muted">共 '.$student['anomalyCount'].' 个异常任务</span>'
            .'</h2><table><thead><tr><th>课程</th><th>任务</th><th>要求时长</th><th>学习时长</th><th>观看时长</th><th>缺口</th><th>完成度</th><th>完成时间</th><th>详情流水</th></tr></thead><tbody>'
            .$rows.'</tbody></table></div>';
    }

    protected function courseTitle(array $report, $courseId)
    {
        return isset($report['courses'][$courseId]) ? $report['courses'][$courseId]['title'] : '课程 #'.$courseId;
    }

    protected function isBetterResult(array $candidate, array $current)
    {
        $candidateFinish = 'finish' === $candidate['status'] ? 1 : 0;
        $currentFinish = 'finish' === $current['status'] ? 1 : 0;
        if ($candidateFinish !== $currentFinish) {
            return $candidateFinish > $currentFinish;
        }

        return (int) $candidate['time'] > (int) $current['time'];
    }

    protected function parseRatio($value)
    {
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException(sprintf('--ratio 必须是数字：%s', $value));
        }
        $ratio = (float) $value;
        if ($ratio <= 0 || $ratio > 1) {
            throw new \InvalidArgumentException('--ratio 必须在 (0, 1] 之间，例如 0.8。');
        }

        return $ratio;
    }

    private function formatDuration($seconds)
    {
        $seconds = max(0, (int) round($seconds));

        return sprintf('%02d:%02d:%02d', floor($seconds / 3600), floor(($seconds % 3600) / 60), $seconds % 60);
    }

    private function htmlCard($label, $value)
    {
        return '<div class="card"><div class="muted">'.htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8').'</div><div class="value">'.htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8').'</div></div>';
    }

    // ---- 以下为单学员单任务流水查询方法（内联，与上方批量逻辑共用） ----

    protected function loadTraceContext($student, $taskId)
    {
        $db = $this->getBiz()['db'];
        if (ctype_digit((string) $student)) {
            $users = $db->fetchAll('SELECT * FROM `user` WHERE id = ?', [(int) $student]);
        } else {
            $users = $db->fetchAll('SELECT * FROM `user` WHERE nickname = ? ORDER BY id ASC', [(string) $student]);
        }

        if (empty($users)) {
            throw new \InvalidArgumentException(sprintf('未找到学员"%s"。', $student));
        }
        if (count($users) > 1) {
            $ids = implode(', ', array_column($users, 'id'));
            throw new \InvalidArgumentException(sprintf('昵称"%s"对应多个用户（ID：%s），请改用用户ID。', $student, $ids));
        }

        $user = reset($users);
        $task = $db->fetchAssoc('SELECT * FROM course_task WHERE id = ?', [$taskId]);
        if (empty($task)) {
            throw new \InvalidArgumentException(sprintf('未找到任务 #%d。', $taskId));
        }

        $activity = [];
        if (!empty($task['activityId']) && $this->tableExists('activity')) {
            $activity = $db->fetchAssoc('SELECT * FROM activity WHERE id = ?', [(int) $task['activityId']]) ?: [];
        }

        $video = [];
        if (!empty($activity['mediaId']) && $this->tableExists('activity_video')) {
            $video = $db->fetchAssoc('SELECT * FROM activity_video WHERE id = ?', [(int) $activity['mediaId']]) ?: [];
        } elseif (!empty($activity['mediaId']) && $this->tableExists('video_activity')) {
            $video = $db->fetchAssoc('SELECT * FROM video_activity WHERE id = ?', [(int) $activity['mediaId']]) ?: [];
        }

        $course = [];
        if (!empty($task['courseId']) && $this->tableExists('course_v8')) {
            $course = $db->fetchAssoc('SELECT * FROM course_v8 WHERE id = ?', [(int) $task['courseId']]) ?: [];
        }

        return [
            'user' => $user,
            'task' => $task,
            'activity' => $activity,
            'video' => $video,
            'course' => $course,
        ];
    }

    protected function buildTraceReport(array $context, $from, $to)
    {
        $userId = (int) $context['user']['id'];
        $taskId = (int) $context['task']['id'];
        $activityId = empty($context['task']['activityId']) ? 0 : (int) $context['task']['activityId'];
        $courseId = empty($context['task']['courseId']) ? 0 : (int) $context['task']['courseId'];

        $sources = [];
        $timeline = [];

        $taskResults = $this->fetchSingleTaskResults($userId, $taskId);
        $sources['course_task_result'] = $taskResults;
        foreach ($taskResults as $row) {
            $timeline[] = $this->traceNormalizeTaskResult($row);
        }

        foreach ($this->traceFindActivityLearnLogTables() as $table) {
            $rows = $this->traceFetchActivityLearnLogs($table, $userId, $taskId, $activityId, $from, $to);
            $sources[$table] = $rows;
            foreach ($rows as $row) {
                $timeline[] = $this->traceNormalizeActivityLearnLog($table, $row);
            }
        }

        if ($this->tableExists('activity_learn_record')) {
            $rows = $this->traceFetchVisualizationRecords('activity_learn_record', $userId, $taskId, $activityId, $from, $to);
            $sources['activity_learn_record'] = $rows;
            foreach ($rows as $row) {
                $timeline[] = $this->traceNormalizeLearnRecord($row);
            }
        }

        if ($this->tableExists('activity_video_watch_record')) {
            $rows = $this->traceFetchVisualizationRecords('activity_video_watch_record', $userId, $taskId, $activityId, $from, $to);
            $sources['activity_video_watch_record'] = $rows;
            foreach ($rows as $row) {
                $timeline[] = $this->traceNormalizeWatchRecord($row);
            }
        }

        if ($this->tableExists('xapi_activity_watch_log')) {
            $rows = $this->traceFetchXapiWatchLogs($userId, $taskId, $activityId, $courseId, $from, $to);
            $sources['xapi_activity_watch_log'] = $rows;
            foreach ($rows as $row) {
                $timeline[] = $this->traceNormalizeXapiWatchLog($row);
            }
        }

        foreach (['xapi_statement', 'xapi_statement_archive'] as $xapiTable) {
            if ($this->tableExists($xapiTable)) {
                $rows = $this->traceFetchXapiStatements($xapiTable, $userId, $taskId, $activityId, $from, $to);
                $sources[$xapiTable] = $rows;
                foreach ($rows as $row) {
                    $timeline[] = $this->traceNormalizeXapiStatement($xapiTable, $row);
                }
            }
        }

        usort($timeline, function ($left, $right) {
            if ($left['timestamp'] === $right['timestamp']) {
                return strcmp($left['source'].'-'.$left['recordId'], $right['source'].'-'.$right['recordId']);
            }

            return $left['timestamp'] < $right['timestamp'] ? -1 : 1;
        });

        return [
            'generatedAt' => time(),
            'filters' => ['from' => $from, 'to' => $to],
            'student' => $this->sanitizeUser($context['user']),
            'task' => $context['task'],
            'activity' => $context['activity'],
            'video' => $context['video'],
            'course' => $context['course'],
            'summary' => $this->buildTraceSummary($context, $taskResults, $timeline, $sources),
            'timeline' => $timeline,
            'sources' => $sources,
        ];
    }

    protected function renderTraceHtml(array $report)
    {
        $summary = $report['summary'];
        $taskLength = max(1, (int) $summary['taskLength']);
        $progressPercent = null === $summary['maxReportedProgress'] ? 0 : min(100, round($summary['maxReportedProgress'] * 100 / $taskLength, 2));
        $rows = '';
        foreach ($report['timeline'] as $row) {
            $rows .= '<tr>';
            foreach ([
                $row['reportedAt'] ?: '--',
                $row['source'].' #'.$row['recordId'],
                $row['event'],
                $row['learnDuration'] ? $this->formatDuration($row['learnDuration']) : '--',
                $row['watchDuration'] ? $this->formatDuration($row['watchDuration']) : '--',
                null === $row['progress'] ? '--' : $this->formatDuration($row['progress']),
                $row['flowSign'],
                $row['userAgent'],
                json_encode($row['raw'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ] as $cell) {
                $rows .= '<td>'.htmlspecialchars((string) $cell, ENT_QUOTES, 'UTF-8').'</td>';
            }
            $rows .= '</tr>';
        }

        $uaItems = '';
        foreach ($summary['userAgents'] as $ua) {
            $uaItems .= '<li><code>'.htmlspecialchars($ua, ENT_QUOTES, 'UTF-8').'</code></li>';
        }
        if ('' === $uaItems) {
            $uaItems = '<li>未采集</li>';
        }

        return '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>任务学习轨迹</title>'
            .'<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;margin:28px;color:#24324a;background:#f5f7fb}'
            .'h1{margin:0 0 6px}.muted{color:#718096}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:22px 0}'
            .'.card,.panel{background:#fff;border:1px solid #e6eaf0;border-radius:10px;padding:16px}.value{font-size:22px;font-weight:650;margin-top:8px}'
            .'.bar{height:18px;background:#edf1f6;border-radius:9px;overflow:hidden}.bar span{display:block;height:100%;background:#3182ce}'
            .'table{width:100%;border-collapse:collapse;background:#fff;font-size:13px}th,td{border:1px solid #e5e9f0;padding:8px;text-align:left;vertical-align:top}'
            .'th{background:#edf2f7;position:sticky;top:0}td:last-child{max-width:460px;word-break:break-all}code{word-break:break-all}</style></head><body>'
            .'<h1>'.htmlspecialchars($report['student']['nickname'].' - '.($report['task']['title'] ?? ''), ENT_QUOTES, 'UTF-8').'</h1>'
            .'<div class="muted">学员 #'.$report['student']['id'].' · 任务 #'.$report['task']['id'].' · 生成于 '.date('Y-m-d H:i:s', $report['generatedAt']).'</div>'
            .'<div class="cards">'
            .$this->htmlCard('任务状态', $summary['taskStatus'])
            .$this->htmlCard('任务长度', $this->formatDuration($summary['taskLength']))
            .$this->htmlCard('结果学习时长', $this->formatDuration($summary['taskResultLearnTime']))
            .$this->htmlCard('结果观看时长', $this->formatDuration($summary['taskResultWatchTime']))
            .$this->htmlCard('完成事件数', $summary['finishEventCount'])
            .$this->htmlCard('轨迹记录数', $summary['timelineCount'])
            .'</div><div class="panel"><h2>可识别播放进度</h2><div class="bar"><span style="width:'.$progressPercent.'%"></span></div>'
            .'<p>'.$progressPercent.'% · '.(null === $summary['maxReportedProgress'] ? '未采集进度字段' : $this->formatDuration($summary['maxReportedProgress']).' / '.$this->formatDuration($summary['taskLength'])).'</p></div>'
            .'<div class="panel"><h2>User-Agent</h2><ul>'.$uaItems.'</ul></div>'
            .'<h2>上报时间线</h2><table><thead><tr><th>上报时间</th><th>来源</th><th>事件</th><th>学习增量</th><th>观看增量</th><th>播放进度</th><th>flowSign</th><th>User-Agent</th><th>原始数据</th></tr></thead><tbody>'
            .$rows.'</tbody></table></body></html>';
    }

    protected function fetchSingleTaskResults($userId, $taskId)
    {
        if (!$this->tableExists('course_task_result')) {
            return [];
        }

        return $this->getBiz()['db']->fetchAll(
            'SELECT * FROM course_task_result WHERE userId = ? AND courseTaskId = ? ORDER BY id ASC',
            [$userId, $taskId]
        );
    }

    protected function traceFindActivityLearnLogTables()
    {
        $rows = $this->getBiz()['db']->fetchAll("SHOW TABLES LIKE 'activity\\_learn\\_log%'");
        $tables = [];
        foreach ($rows as $row) {
            $table = (string) reset($row);
            if (preg_match('/^activity_learn_log(?:_\\d{4}_\\d{2})?$/', $table)) {
                $tables[] = $table;
            }
        }
        sort($tables);

        return $tables;
    }

    protected function traceFetchActivityLearnLogs($table, $userId, $taskId, $activityId, $from, $to)
    {
        $conditions = ['userId = ?'];
        $parameters = [$userId];
        if ($activityId > 0) {
            $conditions[] = 'activityId = ?';
            $parameters[] = $activityId;
        } elseif ($this->columnExists($table, 'courseTaskId')) {
            $conditions[] = 'courseTaskId = ?';
            $parameters[] = $taskId;
        } else {
            return [];
        }
        $this->appendTimeConditions($conditions, $parameters, 'createdTime', $from, $to);

        return $this->getBiz()['db']->fetchAll(
            sprintf('SELECT * FROM `%s` WHERE %s ORDER BY createdTime ASC, id ASC', $table, implode(' AND ', $conditions)),
            $parameters
        );
    }

    protected function traceFetchVisualizationRecords($table, $userId, $taskId, $activityId, $from, $to)
    {
        $conditions = ['userId = ?', '(taskId = ? OR activityId = ?)'];
        $parameters = [$userId, $taskId, $activityId];
        $this->appendTimeConditions($conditions, $parameters, 'startTime', $from, $to);

        return $this->getBiz()['db']->fetchAll(
            sprintf('SELECT * FROM `%s` WHERE %s ORDER BY startTime ASC, id ASC', $table, implode(' AND ', $conditions)),
            $parameters
        );
    }

    protected function traceFetchXapiWatchLogs($userId, $taskId, $activityId, $courseId, $from, $to)
    {
        $conditions = ['user_id = ?', '(task_id = ? OR activity_id = ?)'];
        $parameters = [$userId, $taskId, $activityId];
        if ($courseId > 0) {
            $conditions[] = 'course_id = ?';
            $parameters[] = $courseId;
        }
        $this->appendTimeConditions($conditions, $parameters, 'created_time', $from, $to);

        return $this->getBiz()['db']->fetchAll(
            'SELECT * FROM xapi_activity_watch_log WHERE '.implode(' AND ', $conditions).' ORDER BY created_time ASC, id ASC',
            $parameters
        );
    }

    protected function traceFetchXapiStatements($table, $userId, $taskId, $activityId, $from, $to)
    {
        $conditions = [
            'user_id = ?',
            'target_id IN (?, ?)',
        ];
        $parameters = [$userId, $taskId, $activityId];
        $this->appendTimeConditions($conditions, $parameters, 'created_time', $from, $to);

        return $this->getBiz()['db']->fetchAll(
            sprintf('SELECT * FROM `%s` WHERE %s ORDER BY created_time ASC, id ASC', $table, implode(' AND ', $conditions)),
            $parameters
        );
    }

    protected function traceNormalizeTaskResult(array $row)
    {
        $timestamp = !empty($row['finishedTime']) ? (int) $row['finishedTime'] : (int) ($row['updatedTime'] ?? $row['createdTime']);

        return $this->traceCreateTimelineRow(
            'course_task_result',
            $row['id'],
            'task_result:'.($row['status'] ?? 'unknown'),
            $timestamp,
            (int) ($row['time'] ?? 0),
            (int) ($row['watchTime'] ?? 0),
            null,
            '',
            '',
            $row
        );
    }

    protected function traceNormalizeActivityLearnLog($table, array $row)
    {
        $data = $this->decodeData($row['data'] ?? null);

        return $this->traceCreateTimelineRow(
            $table,
            $row['id'],
            (string) ($row['event'] ?? 'unknown'),
            (int) ($row['createdTime'] ?? 0),
            (int) ($row['learnedTime'] ?? 0),
            (int) ($row['watchTime'] ?? $this->findFirstNumericValue($data, ['watchTime'])),
            $this->extractProgress($data),
            $this->extractUserAgent($data),
            (string) ($row['flowSign'] ?? ''),
            $row
        );
    }

    protected function traceNormalizeLearnRecord(array $row)
    {
        $events = [1 => 'start', 2 => 'doing', 3 => 'finish'];
        $data = $this->decodeData($row['data'] ?? null);
        $event = isset($events[(int) $row['event']]) ? $events[(int) $row['event']] : 'event:'.$row['event'];

        return $this->traceCreateTimelineRow(
            'activity_learn_record',
            $row['id'],
            $event,
            (int) ($row['endTime'] ?? $row['createdTime']),
            (int) ($row['duration'] ?? 0),
            0,
            $this->extractProgress($data),
            $this->extractUserAgent($data),
            (string) ($row['flowSign'] ?? ''),
            $row
        );
    }

    protected function traceNormalizeWatchRecord(array $row)
    {
        $data = $this->decodeData($row['data'] ?? null);

        return $this->traceCreateTimelineRow(
            'activity_video_watch_record',
            $row['id'],
            'watching',
            (int) ($row['endTime'] ?? $row['createdTime']),
            0,
            (int) ($row['duration'] ?? 0),
            $this->extractProgress($data),
            $this->extractUserAgent($data),
            (string) ($row['flowSign'] ?? ''),
            $row
        );
    }

    protected function traceNormalizeXapiWatchLog(array $row)
    {
        return $this->traceCreateTimelineRow(
            'xapi_activity_watch_log',
            $row['id'],
            'xapi_watching',
            (int) ($row['updated_time'] ?? $row['created_time']),
            0,
            (int) ($row['watched_time'] ?? 0),
            null,
            '',
            '',
            $row
        );
    }

    protected function traceNormalizeXapiStatement($table, array $row)
    {
        $data = $this->decodeData($row['data'] ?? null);

        return $this->traceCreateTimelineRow(
            $table,
            $row['id'],
            'xapi:'.($row['verb'] ?? 'unknown'),
            (int) ($row['occur_time'] ?? $row['created_time'] ?? 0),
            0,
            $this->findFirstNumericValue($data, ['watched_time', 'watchTime']),
            $this->extractProgress($data),
            $this->extractUserAgent($data),
            '',
            $row
        );
    }

    protected function traceCreateTimelineRow($source, $recordId, $event, $timestamp, $learnDuration, $watchDuration, $progress, $userAgent, $flowSign, array $raw)
    {
        return [
            'timestamp' => (int) $timestamp,
            'reportedAt' => $timestamp > 0 ? date('Y-m-d H:i:s', $timestamp) : '',
            'source' => $source,
            'recordId' => (int) $recordId,
            'event' => $event,
            'learnDuration' => (int) $learnDuration,
            'watchDuration' => (int) $watchDuration,
            'progress' => null === $progress ? null : (float) $progress,
            'userAgent' => $userAgent,
            'flowSign' => $flowSign,
            'raw' => $raw,
        ];
    }

    protected function buildTraceSummary(array $context, array $taskResults, array $timeline, array $sources)
    {
        $result = empty($taskResults) ? [] : end($taskResults);
        $userAgents = [];
        $finishEvents = 0;
        $reportedLearnDuration = 0;
        $reportedWatchDuration = 0;
        $maxProgress = null;
        foreach ($timeline as $row) {
            $reportedLearnDuration += $row['learnDuration'];
            $reportedWatchDuration += $row['watchDuration'];
            if (false !== strpos(strtolower($row['event']), 'finish')) {
                ++$finishEvents;
            }
            if (null !== $row['progress']) {
                $maxProgress = null === $maxProgress ? $row['progress'] : max($maxProgress, $row['progress']);
            }
            if ('' !== $row['userAgent']) {
                $userAgents[$row['userAgent']] = true;
            }
        }

        return [
            'taskStatus' => $result['status'] ?? 'none',
            'taskStartedAt' => empty($result['createdTime']) ? '' : date('Y-m-d H:i:s', $result['createdTime']),
            'taskFinishedAt' => empty($result['finishedTime']) ? '' : date('Y-m-d H:i:s', $result['finishedTime']),
            'taskResultLearnTime' => (int) ($result['time'] ?? 0),
            'taskResultWatchTime' => (int) ($result['watchTime'] ?? 0),
            'taskLength' => (int) ($context['task']['length'] ?? $context['activity']['length'] ?? 0),
            'finishType' => $context['activity']['finishType'] ?? $context['video']['finishType'] ?? '',
            'finishData' => $context['activity']['finishData'] ?? $context['video']['finishDetail'] ?? '',
            'enableFinish' => $context['course']['enableFinish'] ?? null,
            'timelineCount' => count($timeline),
            'finishEventCount' => $finishEvents,
            'reportedLearnDuration' => $reportedLearnDuration,
            'reportedWatchDuration' => $reportedWatchDuration,
            'maxReportedProgress' => $maxProgress,
            'userAgents' => array_keys($userAgents),
            'availableSources' => array_keys(array_filter($sources, function ($rows) {
                return !empty($rows);
            })),
        ];
    }

    protected function extractUserAgent($data)
    {
        if (!is_array($data)) {
            return '';
        }
        foreach (['userAgent', 'user_agent'] as $key) {
            if (!empty($data[$key]) && is_string($data[$key])) {
                return $data[$key];
            }
        }
        foreach (['header', 'headers'] as $headerKey) {
            if (!empty($data[$headerKey]['user-agent'])) {
                $value = $data[$headerKey]['user-agent'];

                return is_array($value) ? (string) reset($value) : (string) $value;
            }
        }
        foreach ($data as $value) {
            if (is_array($value)) {
                $userAgent = $this->extractUserAgent($value);
                if ('' !== $userAgent) {
                    return $userAgent;
                }
            }
        }

        return '';
    }

    protected function extractProgress($data)
    {
        if (!is_array($data)) {
            return null;
        }

        $paths = [
            ['data', 'events', 'finish', 'data', 'playerMsg', 'currentTime'],
            ['events', 'finish', 'data', 'playerMsg', 'currentTime'],
            ['finish', 'data', 'playerMsg', 'currentTime'],
            ['data', 'playerMsg', 'currentTime'],
            ['playerMsg', 'currentTime'],
            ['data', 'lastLearnTime'],
            ['lastLearnTime'],
            ['currentTime'],
        ];
        foreach ($paths as $path) {
            $value = $this->arrayPath($data, $path);
            if (is_numeric($value)) {
                return (float) $value;
            }
        }

        return null;
    }

    protected function decodeData($data)
    {
        if (is_array($data)) {
            return $data;
        }
        if (!is_string($data) || '' === trim($data)) {
            return [];
        }
        $decoded = json_decode($data, true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function tableExists($table)
    {
        $row = $this->getBiz()['db']->fetchAssoc(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );

        return !empty($row);
    }

    protected function columnExists($table, $column)
    {
        $row = $this->getBiz()['db']->fetchAssoc(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        return !empty($row);
    }

    private function appendTimeConditions(array &$conditions, array &$parameters, $column, $from, $to)
    {
        if (null !== $from) {
            $conditions[] = $column.' >= ?';
            $parameters[] = $from;
        }
        if (null !== $to) {
            $conditions[] = $column.' <= ?';
            $parameters[] = $to;
        }
    }

    private function arrayPath(array $data, array $path)
    {
        $value = $data;
        foreach ($path as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }

    private function findFirstNumericValue($data, array $keys)
    {
        if (!is_array($data)) {
            return 0;
        }
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_numeric($data[$key])) {
                return (int) $data[$key];
            }
        }
        foreach ($data as $value) {
            if (is_array($value)) {
                $found = $this->findFirstNumericValue($value, $keys);
                if ($found) {
                    return $found;
                }
            }
        }

        return 0;
    }

    private function sanitizeUser(array $user)
    {
        return [
            'id' => (int) $user['id'],
            'nickname' => (string) ($user['nickname'] ?? ''),
        ];
    }
}
