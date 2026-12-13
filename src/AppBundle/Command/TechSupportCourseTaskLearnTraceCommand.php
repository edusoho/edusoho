<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class TechSupportCourseTaskLearnTraceCommand extends BaseCommand
{
    protected function configure()
    {
        $this
            ->setName('tech-support:course-task-learn-trace')
            ->setDescription('只读查询一个学员在指定任务下的学习、观看、完成及客户端上报轨迹')
            ->addArgument('student', InputArgument::REQUIRED, '学员ID或完整昵称')
            ->addArgument('taskId', InputArgument::REQUIRED, '课程任务ID')
            ->addOption('export-dir', 'o', InputOption::VALUE_REQUIRED, '导出目录；设置后生成 HTML、JSON、CSV')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, '只展示该时间之后的数据，例如 2026-07-01 00:00:00')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, '只展示该时间之前的数据，例如 2026-07-31 23:59:59');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $taskId = (int) $input->getArgument('taskId');
        if ($taskId <= 0) {
            $output->writeln('<error>taskId 必须是大于 0 的整数。</error>');

            return 1;
        }

        try {
            $from = $this->parseDateOption($input->getOption('from'), 'from');
            $to = $this->parseDateOption($input->getOption('to'), 'to');
            $context = $this->loadContext($input->getArgument('student'), $taskId);
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>'.$e->getMessage().'</error>');

            return 1;
        }

        $report = $this->buildReport($context, $from, $to);
        $this->renderConsoleReport($output, $report);

        $exportDir = trim((string) $input->getOption('export-dir'));
        if ('' !== $exportDir) {
            try {
                $files = $this->exportReport($report, $exportDir);
            } catch (\RuntimeException $e) {
                $output->writeln('<error>导出失败：'.$e->getMessage().'</error>');

                return 1;
            }

            $output->writeln('<info>元数据已导出：</info>');
            foreach ($files as $file) {
                $output->writeln('  '.$file);
            }
        } else {
            $output->writeln('<comment>如需导出完整元数据和 HTML 报告，请增加 --export-dir=/path/to/output。</comment>');
        }

        return 0;
    }

    protected function loadContext($student, $taskId)
    {
        $db = $this->getBiz()['db'];
        if (ctype_digit((string) $student)) {
            $users = $db->fetchAll('SELECT * FROM `user` WHERE id = ?', [(int) $student]);
        } else {
            $users = $db->fetchAll('SELECT * FROM `user` WHERE nickname = ? ORDER BY id ASC', [(string) $student]);
        }

        if (empty($users)) {
            throw new \InvalidArgumentException(sprintf('未找到学员\342\200\234%s\342\200\235。', $student));
        }
        if (count($users) > 1) {
            $ids = implode(', ', array_column($users, 'id'));
            throw new \InvalidArgumentException(sprintf('昵称\342\200\234%s\342\200\235对应多个用户（ID：%s），请改用用户ID。', $student, $ids));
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

    protected function buildReport(array $context, $from, $to)
    {
        $userId = (int) $context['user']['id'];
        $taskId = (int) $context['task']['id'];
        $activityId = empty($context['task']['activityId']) ? 0 : (int) $context['task']['activityId'];
        $courseId = empty($context['task']['courseId']) ? 0 : (int) $context['task']['courseId'];

        $sources = [];
        $timeline = [];

        $taskResults = $this->fetchTaskResults($userId, $taskId);
        $sources['course_task_result'] = $taskResults;
        foreach ($taskResults as $row) {
            $timeline[] = $this->normalizeTaskResult($row);
        }

        foreach ($this->findActivityLearnLogTables() as $table) {
            $rows = $this->fetchActivityLearnLogs($table, $userId, $taskId, $activityId, $from, $to);
            $sources[$table] = $rows;
            foreach ($rows as $row) {
                $timeline[] = $this->normalizeActivityLearnLog($table, $row);
            }
        }

        if ($this->tableExists('activity_learn_record')) {
            $rows = $this->fetchVisualizationRecords('activity_learn_record', $userId, $taskId, $activityId, $from, $to);
            $sources['activity_learn_record'] = $rows;
            foreach ($rows as $row) {
                $timeline[] = $this->normalizeLearnRecord($row);
            }
        }

        if ($this->tableExists('activity_video_watch_record')) {
            $rows = $this->fetchVisualizationRecords('activity_video_watch_record', $userId, $taskId, $activityId, $from, $to);
            $sources['activity_video_watch_record'] = $rows;
            foreach ($rows as $row) {
                $timeline[] = $this->normalizeWatchRecord($row);
            }
        }

        if ($this->tableExists('xapi_activity_watch_log')) {
            $rows = $this->fetchXapiWatchLogs($userId, $taskId, $activityId, $courseId, $from, $to);
            $sources['xapi_activity_watch_log'] = $rows;
            foreach ($rows as $row) {
                $timeline[] = $this->normalizeXapiWatchLog($row);
            }
        }

        foreach (['xapi_statement', 'xapi_statement_archive'] as $xapiTable) {
            if ($this->tableExists($xapiTable)) {
                $rows = $this->fetchXapiStatements($xapiTable, $userId, $taskId, $activityId, $from, $to);
                $sources[$xapiTable] = $rows;
                foreach ($rows as $row) {
                    $timeline[] = $this->normalizeXapiStatement($xapiTable, $row);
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
            'summary' => $this->buildSummary($context, $taskResults, $timeline, $sources),
            'timeline' => $timeline,
            'sources' => $sources,
        ];
    }

    protected function fetchTaskResults($userId, $taskId)
    {
        if (!$this->tableExists('course_task_result')) {
            return [];
        }

        return $this->getBiz()['db']->fetchAll(
            'SELECT * FROM course_task_result WHERE userId = ? AND courseTaskId = ? ORDER BY id ASC',
            [$userId, $taskId]
        );
    }

    protected function findActivityLearnLogTables()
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

    protected function fetchActivityLearnLogs($table, $userId, $taskId, $activityId, $from, $to)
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

    protected function fetchVisualizationRecords($table, $userId, $taskId, $activityId, $from, $to)
    {
        $conditions = ['userId = ?', '(taskId = ? OR activityId = ?)'];
        $parameters = [$userId, $taskId, $activityId];
        $this->appendTimeConditions($conditions, $parameters, 'startTime', $from, $to);

        return $this->getBiz()['db']->fetchAll(
            sprintf('SELECT * FROM `%s` WHERE %s ORDER BY startTime ASC, id ASC', $table, implode(' AND ', $conditions)),
            $parameters
        );
    }

    protected function fetchXapiWatchLogs($userId, $taskId, $activityId, $courseId, $from, $to)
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

    protected function fetchXapiStatements($table, $userId, $taskId, $activityId, $from, $to)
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

    protected function normalizeTaskResult(array $row)
    {
        $timestamp = !empty($row['finishedTime']) ? (int) $row['finishedTime'] : (int) ($row['updatedTime'] ?? $row['createdTime']);

        return $this->createTimelineRow(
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

    protected function normalizeActivityLearnLog($table, array $row)
    {
        $data = $this->decodeData($row['data'] ?? null);

        return $this->createTimelineRow(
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

    protected function normalizeLearnRecord(array $row)
    {
        $events = [1 => 'start', 2 => 'doing', 3 => 'finish'];
        $data = $this->decodeData($row['data'] ?? null);
        $event = isset($events[(int) $row['event']]) ? $events[(int) $row['event']] : 'event:'.$row['event'];

        return $this->createTimelineRow(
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

    protected function normalizeWatchRecord(array $row)
    {
        $data = $this->decodeData($row['data'] ?? null);

        return $this->createTimelineRow(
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

    protected function normalizeXapiWatchLog(array $row)
    {
        return $this->createTimelineRow(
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

    protected function normalizeXapiStatement($table, array $row)
    {
        $data = $this->decodeData($row['data'] ?? null);

        return $this->createTimelineRow(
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

    protected function createTimelineRow($source, $recordId, $event, $timestamp, $learnDuration, $watchDuration, $progress, $userAgent, $flowSign, array $raw)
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

    protected function buildSummary(array $context, array $taskResults, array $timeline, array $sources)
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

    protected function renderConsoleReport(OutputInterface $output, array $report)
    {
        $summary = $report['summary'];
        $output->writeln(sprintf(
            '<info>学员：%s (#%d)；任务：%s (#%d)</info>',
            $report['student']['nickname'],
            $report['student']['id'],
            $report['task']['title'] ?? '',
            $report['task']['id']
        ));
        $output->writeln(sprintf(
            '任务状态=%s；视频长度=%s；完成条件=%s/%s；结果学习时长=%s；结果观看时长=%s',
            $summary['taskStatus'],
            $this->formatDuration($summary['taskLength']),
            $summary['finishType'] ?: '未知',
            '' === (string) $summary['finishData'] ? '未知' : $summary['finishData'],
            $this->formatDuration($summary['taskResultLearnTime']),
            $this->formatDuration($summary['taskResultWatchTime'])
        ));
        $output->writeln(sprintf(
            '开始=%s；完成=%s；完成事件=%d；可识别最大播放进度=%s；UA种类=%d',
            $summary['taskStartedAt'] ?: '--',
            $summary['taskFinishedAt'] ?: '--',
            $summary['finishEventCount'],
            null === $summary['maxReportedProgress'] ? '未采集' : $this->formatDuration($summary['maxReportedProgress']),
            count($summary['userAgents'])
        ));
        $output->writeln('');

        $headers = ['上报时间', '来源', '事件', '学习增量', '观看增量', '播放进度', 'UserAgent'];
        $rows = [$headers];
        foreach ($report['timeline'] as $row) {
            $rows[] = [
                $row['reportedAt'] ?: '--',
                $this->shortSource($row['source']),
                $row['event'],
                $row['learnDuration'] ? $this->formatDuration($row['learnDuration']) : '--',
                $row['watchDuration'] ? $this->formatDuration($row['watchDuration']) : '--',
                null === $row['progress'] ? '--' : $this->formatDuration($row['progress']),
                $this->truncate($row['userAgent'], 54),
            ];
        }

        if (1 === count($rows)) {
            $output->writeln('<comment>没有查询到该学员在此任务下的轨迹记录。</comment>');
        } else {
            $this->printTable($output, $rows);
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

        $baseName = sprintf('task-learn-trace-u%d-t%d-%s', $report['student']['id'], $report['task']['id'], date('Ymd-His'));
        $jsonFile = rtrim($exportDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$baseName.'.json';
        $csvFile = rtrim($exportDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$baseName.'.csv';
        $htmlFile = rtrim($exportDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$baseName.'.html';

        $json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (false === $json || false === file_put_contents($jsonFile, $json)) {
            throw new \RuntimeException('JSON 写入失败');
        }

        $fp = @fopen($csvFile, 'w');
        if (false === $fp) {
            throw new \RuntimeException('CSV 写入失败');
        }
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, ['上报时间', '时间戳', '来源表', '记录ID', '事件类型', '学习增量秒', '观看增量秒', '播放进度秒', 'flowSign', 'UserAgent', '原始数据JSON']);
        foreach ($report['timeline'] as $row) {
            fputcsv($fp, [
                $row['reportedAt'],
                $row['timestamp'],
                $row['source'],
                $row['recordId'],
                $row['event'],
                $row['learnDuration'],
                $row['watchDuration'],
                $row['progress'],
                $row['flowSign'],
                $row['userAgent'],
                json_encode($row['raw'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }
        fclose($fp);

        if (false === file_put_contents($htmlFile, $this->renderHtml($report))) {
            throw new \RuntimeException('HTML 写入失败');
        }

        return [$htmlFile, $jsonFile, $csvFile];
    }

    protected function renderHtml(array $report)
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

    private function parseDateOption($value, $name)
    {
        if (null === $value || '' === trim((string) $value)) {
            return null;
        }
        $timestamp = strtotime($value);
        if (false === $timestamp) {
            throw new \InvalidArgumentException(sprintf('--%s 不是有效时间：%s', $name, $value));
        }

        return $timestamp;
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

    private function shortSource($source)
    {
        $map = [
            'course_task_result' => '任务结果',
            'activity_learn_record' => '学习轨迹',
            'activity_video_watch_record' => '观看轨迹',
            'xapi_activity_watch_log' => 'xAPI观看',
            'xapi_statement' => 'xAPI事件',
            'xapi_statement_archive' => 'xAPI归档',
        ];
        if (isset($map[$source])) {
            return $map[$source];
        }
        if (0 === strpos($source, 'activity_learn_log')) {
            return '活动日志';
        }

        return $source;
    }

    private function printTable(OutputInterface $output, array $rows)
    {
        $widths = [];
        foreach ($rows as $row) {
            foreach ($row as $index => $cell) {
                $widths[$index] = min(56, max($widths[$index] ?? 0, mb_strwidth((string) $cell, 'UTF-8')));
            }
        }
        foreach ($rows as $rowIndex => $row) {
            $line = '';
            foreach ($row as $index => $cell) {
                $cell = $this->truncate((string) $cell, $widths[$index]);
                $padding = max(1, $widths[$index] - mb_strwidth($cell, 'UTF-8') + 2);
                $line .= $cell.str_repeat(' ', $padding);
            }
            $output->writeln($line);
            if (0 === $rowIndex) {
                $output->writeln(str_repeat('-', min(220, mb_strwidth($line, 'UTF-8'))));
            }
        }
    }

    private function truncate($value, $width)
    {
        $value = str_replace(["\r", "\n"], ' ', (string) $value);
        if (mb_strwidth($value, 'UTF-8') <= $width) {
            return $value;
        }

        return mb_strimwidth($value, 0, max(1, $width - 1), '…', 'UTF-8');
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
}
