<?php

namespace AppBundle\Command;

use Biz\Live\Constant\LiveStatus;
use Biz\LiveStatistics\LiveTaskProgress;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class RepairLiveTaskDurationCommand extends BaseCommand
{
    const MIN_GAP_SECONDS = 1800;
    const WATCH_TO_TASK_RATIO = 3;
    const DISPLAY_LIMIT = 20;

    private $backup;
    private $progress;

    protected function configure()
    {
        $this->setName('tech-support:repair-live-task-duration')
            ->setDescription('为尚未完成直播任务的学员补记明显少计的学习时长')
            ->addOption('task-id', null, InputOption::VALUE_REQUIRED, '仅检查此任务')
            ->addOption('course-id', null, InputOption::VALUE_REQUIRED, '仅检查此教学计划')
            ->addOption('user-id', null, InputOption::VALUE_REQUIRED, '仅检查此学员')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, '开课日期下限，YYYY-MM-DD，含当天')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, '开课日期上限，YYYY-MM-DD，含当天')
            ->addOption('apply', null, InputOption::VALUE_NONE, '写入差额并按任务规则补记完成')
            ->setHelp('默认预览当前网校。仅处理未完成或无任务记录的学员。'.$this->shortfallDescription().'，才补到直播间实际有效秒数，并按任务规则判定完成。'
                .'优先核对已保存的观看明细，缺少明细时使用已同步的成员统计。'
                .'默认仅显示前 '.self::DISPLAY_LIMIT.' 条命中明细及总数，-v 显示全部命中，-vv 可查看归属或数据冲突的明细。'
                .'执行时写入本地变更前快照。新完成的任务走正常完成事件，按站点配置联动课程、班级和证书等，完成时间为补记时间。');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->progress = new LiveTaskProgress($this->getBiz());
        $filters = [];
        foreach (['task-id', 'course-id', 'user-id'] as $key) {
            $value = $input->getOption($key);
            if (null !== $value && !filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                throw new \InvalidArgumentException("--{$key} 必须是正整数");
            }
            $filters[$key] = (int) $value;
        }
        $filters['from'] = $this->dateBound($input->getOption('from'), false);
        $filters['to'] = $this->dateBound($input->getOption('to'), true);
        if ($filters['from'] && $filters['to'] && $filters['from'] >= $filters['to']) {
            throw new \InvalidArgumentException('--from 不能晚于 --to');
        }

        $apply = $input->getOption('apply');
        $db = $this->getBiz()['db'];
        $output->writeln('当前网校数据库 '.$db->getDatabase(), OutputInterface::OUTPUT_RAW);
        $output->writeln(($apply ? '执行补记' : '只读预览').'，仅处理未完成或无任务记录的学员，'.$this->shortfallDescription());
        $output->writeln('课程ID  任务ID  用户ID(昵称)  来源  直播秒数  任务秒数(旧 -> 新)  状态(旧 -> 新)');
        $tasks = $changes = $reviews = 0;
        $users = [];
        try {
            foreach ($this->tasks($filters) as $task) {
                ++$tasks;
                foreach ($this->findShortfalls($task, $filters['user-id'], $apply) as $userId => $evidence) {
                    if (isset($evidence['review'])) {
                        $change = $evidence;
                    } elseif ($apply) {
                        $db->beginTransaction();
                        try {
                            $change = $this->checkStudent($task, $userId, $evidence, true, $output);
                            $db->commit();
                        } catch (\Throwable $e) {
                            $db->rollBack();
                            throw $e;
                        }
                    } else {
                        $change = $this->checkStudent($task, $userId, $evidence, false, $output);
                    }
                    if (null === $change) {
                        continue;
                    }
                    if (isset($change['review'])) {
                        ++$reviews;
                        if ($output->isVeryVerbose()) {
                            $output->writeln("待核对 课程 {$task['courseId']} 任务 {$task['id']} 用户 {$userId}  {$change['review']}", OutputInterface::OUTPUT_RAW);
                        }
                        continue;
                    }
                    ++$changes;
                    $users[$userId] = true;
                    if ($changes <= self::DISPLAY_LIMIT || $output->isVerbose()) {
                        $output->writeln(sprintf('%d  %d  %d(%s)  %s  %d  %d -> %d  %s -> %s',
                            $task['courseId'], $task['id'], $userId, $change['nickname'], $evidence['source'], $evidence['seconds'],
                            $change['oldTime'], $change['time'], $change['oldStatus'], $change['status']), OutputInterface::OUTPUT_RAW);
                    }
                }
            }
        } finally {
            if (is_resource($this->backup)) {
                fclose($this->backup);
                $this->backup = null;
            }
        }

        if ($changes > self::DISPLAY_LIMIT && !$output->isVerbose()) {
            $output->writeln('上面显示前 '.self::DISPLAY_LIMIT.' 条命中明细');
        }
        $output->writeln(sprintf('检查任务 %d，%s %d 条，涉及 %d 名学员，待核对 %d 条',
            $tasks, $apply ? '已补记' : '可补记', $changes, count($users), $reviews));

        return 0;
    }

    private function shortfallDescription()
    {
        return sprintf('少记至少 %d 分钟，且任务已记时长不超过直播有效时长的 1/%d', self::MIN_GAP_SECONDS / 60, self::WATCH_TO_TASK_RATIO);
    }

    private function hasShortfall($taskSeconds, $watchSeconds)
    {
        return $watchSeconds - $taskSeconds >= self::MIN_GAP_SECONDS && $taskSeconds * self::WATCH_TO_TASK_RATIO <= $watchSeconds;
    }

    private function dateBound($value, $inclusiveEnd)
    {
        if (null === $value) {
            return 0;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Asia/Shanghai'));
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('日期格式必须为 YYYY-MM-DD');
        }

        return ($inclusiveEnd ? $date->modify('+1 day') : $date)->getTimestamp();
    }

    private function tasks(array $filters)
    {
        $sql = "SELECT t.id, t.courseId, l.liveId FROM course_task t
            JOIN activity a ON a.id = t.activityId AND a.mediaType = 'live'
            JOIN activity_live l ON l.id = a.mediaId
            WHERE t.type = 'live' AND l.liveId > 0 AND t.endTime > 0 AND t.endTime <= ? AND l.progressStatus <> ?";
        $params = [time(), LiveStatus::LIVING];
        foreach (['task-id' => 't.id = ?', 'course-id' => 't.courseId = ?', 'from' => 't.startTime >= ?', 'to' => 't.startTime < ?'] as $key => $clause) {
            if ($filters[$key]) {
                $sql .= ' AND '.$clause;
                $params[] = $filters[$key];
            }
        }
        $afterId = 0;
        do {
            $batch = $this->getBiz()['db']->fetchAll($sql.' AND t.id > ? ORDER BY t.id LIMIT 100', array_merge($params, [$afterId]));
            foreach ($batch as $task) {
                $afterId = $task['id'];
                yield $task;
            }
        } while (100 === count($batch));
    }

    private function findShortfalls(array $task, $onlyUserId, $apply)
    {
        $visitor = $this->createService('Live:LiveStatisticsService')->getVisitorStatisticsByLiveId($task['liveId']);
        $details = $visitor['data']['detail'] ?? [];
        $longVisitIds = [];
        foreach ($details as $row) {
            if (!empty($row['userId']) && is_numeric($row['learnTime'] ?? null) && $row['learnTime'] >= self::MIN_GAP_SECONDS) {
                $longVisitIds[(int) $row['userId']] = true;
            }
        }

        $people = [];
        $taskTimes = [];
        $finishedIds = [];
        $ids = [];
        $memberStats = [];
        $members = $this->studentDurations($task, $onlyUserId, array_keys($longVisitIds));
        while ($row = $members->fetch()) {
            if ('finish' === $row['taskStatus']) {
                $finishedIds[$row['userId']] = true;
                continue;
            }
            $taskTimes[$row['userId']] = (int) $row['taskTime'];
            $ids[$row['nickname']] = $row['userId'];
            if (null !== $row['statId']) {
                $memberStats[$row['userId']] = ['firstEnterTime' => $row['firstEnterTime'], 'watchDuration' => $row['watchDuration']];
            }
            if ($row['watchDuration'] > 0 || $row['firstEnterTime'] > 0) {
                $people[$row['userId']] = ['seconds' => max(0, (int) $row['watchDuration']), 'source' => '成员统计'];
            }
        }

        // learnTime 是各次在场时长之和。最早进入到最晚离开之间可能离开过直播间。
        foreach ($details as $row) {
            if (!isset($row['learnTime']) || !is_numeric($row['learnTime']) || $row['learnTime'] < 0) {
                continue;
            }
            $id = (int) ($row['userId'] ?? 0);
            if (isset($finishedIds[$id])) {
                continue;
            }
            $name = $row['nickname'] ?? '';
            $source = '观看明细';
            if (!isset($taskTimes[$id])) {
                // 旧直播间有独立的用户 ID。只有网校已同步到这名学员且进入时间吻合，才接受这条明细。
                $id = $ids[$name] ?? 0;
                if (!isset($memberStats[$id])) {
                    continue;
                }
                if (empty($row['firstJoin']) || $memberStats[$id]['firstEnterTime'] != $row['firstJoin']) {
                    $people[$id]['review'] = '旧直播用户的进入时间与成员统计不一致';
                    continue;
                }
                $source = '已同步观看明细';
            }
            $seconds = (int) $row['learnTime'];
            if (!$seconds && empty($row['firstJoin'])) {
                continue;
            }
            $existing = $people[$id] ?? null;
            if (isset($existing['review'])) {
                continue;
            }
            $people[$id] = ['seconds' => $seconds, 'source' => $source, 'nickname' => $name];
            // 成员表为整数秒，有的数据库写入小数时四舍五入；任务补记统一取已满的秒数。
            if ($existing && $existing['seconds'] !== $seconds && $existing['seconds'] !== (int) round($row['learnTime'])) {
                $people[$id]['review'] = sprintf('观看明细 %d 秒，成员统计 %d 秒', $seconds, $existing['seconds']);
            }
        }
        $reportVersion = $visitor ? ['id' => $visitor['id'], 'updatedTime' => $visitor['updatedTime']] : false;
        foreach ($people as $id => $evidence) {
            if (!$this->hasShortfall($taskTimes[$id], $evidence['seconds'] ?? 0)) {
                unset($people[$id]);
                continue;
            }
            $people[$id]['reportVersion'] = $reportVersion;
            $people[$id]['memberStat'] = $memberStats[$id] ?? false;
        }
        ksort($people, SORT_NUMERIC);
        foreach (array_chunk($people, 200, true) as $batch) {
            if (!$apply) {
                $ids = array_keys($batch);
                $targets = $this->progress->studentTasks($task['liveId'], $ids, false);
                $results = $this->progress->taskResults($task['id'], $ids, false);
            }
            foreach ($batch as $id => $evidence) {
                if (!$apply) {
                    $evidence['targets'] = $targets[$id] ?? [];
                    $evidence['before'] = $results[$id] ?? null;
                }
                yield $id => $evidence;
            }
        }
    }

    private function studentDurations(array $task, $onlyUserId, array $longVisitIds)
    {
        $sql = "SELECT m.userId, u.nickname, r.time AS taskTime, r.status AS taskStatus, d.id AS statId, d.firstEnterTime, d.watchDuration
            FROM course_member m JOIN user u ON u.id = m.userId
            LEFT JOIN course_task_result r ON r.courseTaskId = ? AND r.userId = m.userId
            LEFT JOIN live_statistics_member_data d ON d.userId = m.userId AND d.liveId = ?
            WHERE m.courseId = ? AND m.role = 'student'";
        $params = [$task['id'], $task['liveId'], $task['courseId']];
        $types = [];
        if ($onlyUserId) {
            $sql .= ' AND m.userId = ?';
            $params[] = $onlyUserId;
        } elseif (count($longVisitIds) <= 1000) {
            // 大场直接按课程读取，普通场次仅取可能达标的观看者与已同步的成员统计。
            $sql .= ' AND (d.watchDuration >= ?';
            $params[] = self::MIN_GAP_SECONDS;
            if ($longVisitIds) {
                $sql .= ' OR m.userId IN (?)';
                $types = array_fill(0, count($params), \PDO::PARAM_INT);
                $types[] = Connection::PARAM_INT_ARRAY;
                $params[] = $longVisitIds;
            }
            $sql .= ')';
        }

        return $this->getBiz()['db']->executeQuery($sql, $params, $types);
    }

    private function checkStudent(array $task, $userId, array $evidence, $apply, OutputInterface $output)
    {
        $targets = $apply ? ($this->progress->studentTasks($task['liveId'], [$userId], true)[$userId] ?? []) : $evidence['targets'];
        if (!isset($targets[$task['id']])) {
            return null;
        }
        $target = $targets[$task['id']];
        if ($userId == $target['anchorId'] || $target['endTime'] <= 0 || $target['endTime'] > time() || LiveStatus::LIVING === $target['progressStatus']) {
            return null;
        }
        $before = $apply ? ($this->progress->taskResults($task['id'], [$userId], true)[$userId] ?? null) : $evidence['before'];
        if ('finish' === ($before['status'] ?? null)) {
            return null;
        }
        if (count($targets) > 1) {
            return ['review' => '同一学员在本场直播对应多个任务 '.implode(',', array_keys($targets))];
        }
        if ($target['enrolledTime'] > $target['endTime']) {
            return ['review' => '当前课程成员记录创建于直播结束之后'];
        }
        if (!empty($evidence['nickname']) && $evidence['nickname'] !== $target['nickname']) {
            return ['review' => '观看明细中的昵称与此用户 ID 不一致'];
        }
        $oldTime = (int) ($before['time'] ?? 0);
        $time = $evidence['seconds'];
        // 批量读取后，普通上报或另一个补记进程可能已经补齐，以当前记录重新判定。
        if (!$this->hasShortfall($oldTime, $time)) {
            return null;
        }
        if ($before && ($before['activityId'] != $target['activityId'] || $before['courseId'] != $target['courseId'] || !in_array($before['status'], ['start', 'doing'], true))) {
            return ['review' => '现有任务结果与活动、课程或任务状态不匹配'];
        }
        $finish = $this->progress->isComplete($target, $time);
        if (null === $finish) {
            return ['review' => '非标准直播完成条件，请核对任务配置'];
        }
        $oldStatus = $before ? $before['status'] : '无记录';
        $status = $finish ? 'finish' : ($before ? $oldStatus : 'start');
        $change = compact('oldTime', 'time', 'oldStatus', 'status');
        if ($apply) {
            // 课程管理页也可能在批量补记期间同步直播间数据。
            $db = $this->getBiz()['db'];
            $reportVersion = $db->fetchAssoc("SELECT id, updatedTime FROM live_statistics
                WHERE liveId = ? AND type = 'visitor' ORDER BY id LIMIT 1 LOCK IN SHARE MODE", [$task['liveId']]);
            $memberStat = $db->fetchAssoc('SELECT firstEnterTime, watchDuration FROM live_statistics_member_data
                WHERE userId = ? AND liveId = ? LOCK IN SHARE MODE', [$userId, $task['liveId']]);
            if ($reportVersion != $evidence['reportVersion'] || $memberStat != $evidence['memberStat']) {
                return ['review' => '扫描后直播统计发生变化，请重新预览'];
            }
            $snapshot = $this->saveBefore($output, $task, $userId, $before ?: null, $target, $change, $evidence);
            $this->progress->applyChange($target, $userId, $before, $change, $snapshot);
        }
        $change['nickname'] = preg_replace('/[[:cntrl:]]/u', ' ', $target['nickname']);

        return $change;
    }

    private function saveBefore(OutputInterface $output, array $task, $userId, $before, array $target, array $change, array $evidence)
    {
        if (!is_resource($this->backup)) {
            $dir = $this->getContainer()->getParameter('kernel.logs_dir');
            if (!is_dir($dir) || !is_writable($dir)) {
                throw new \RuntimeException('日志目录不可写，无法保存补记快照');
            }
            $path = tempnam($dir, 'live-task-duration-');
            if (!$path || realpath(dirname($path)) !== realpath($dir) || !($this->backup = fopen($path, 'wb'))) {
                throw new \RuntimeException('无法创建补记快照');
            }
            $output->writeln('变更前快照 '.$path, OutputInterface::OUTPUT_RAW);
        }
        $entry = $this->progress->progressSnapshot($target, $userId) + [
            'taskId' => $task['id'],
            'courseId' => $task['courseId'],
            'liveId' => $task['liveId'],
            'userId' => $userId,
            'resultBefore' => $before,
            'evidence' => $evidence['source'],
            'seconds' => $evidence['seconds'],
            'planned' => $change,
        ];
        $line = json_encode($entry, JSON_UNESCAPED_UNICODE)."\n";
        if (fwrite($this->backup, $line) !== strlen($line) || !fflush($this->backup)) {
            throw new \RuntimeException('写入补记快照失败');
        }

        return $entry;
    }
}
