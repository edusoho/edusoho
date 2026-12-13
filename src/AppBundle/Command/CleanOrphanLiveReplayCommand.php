<?php

namespace AppBundle\Command;

use Codeages\Biz\Framework\Event\Event;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CleanOrphanLiveReplayCommand extends BaseCommand
{
    /**
     * @var \Monolog\Logger
     */
    private $logger;

    protected function configure()
    {
        $this
            ->setName('course:clean-orphan-live-replay')
            ->setDescription('清理已被物理删除的课程下残留的直播活动、activity_live 和 course_lesson_replay')
            ->addOption(
                'real',
                null,
                InputOption::VALUE_NONE,
                '真正执行清理（不加此参数只做查询预览）'
            )
            ->addOption(
                'course-id',
                null,
                InputOption::VALUE_REQUIRED,
                '限定单个课程 ID'
            )
            ->addOption(
                'course-set-id',
                null,
                InputOption::VALUE_REQUIRED,
                '限定单个课程集 ID'
            )
            ->addOption(
                'include-hidden',
                null,
                InputOption::VALUE_NONE,
                '同时清理 hidden=1 的回放，默认只清理可见回放对应的数据'
            )
            ->addOption(
                'keep-public',
                null,
                InputOption::VALUE_NONE,
                '保留 replayPublic=1 的回放（只清理非共享回放）'
            )
            ->addOption(
                'skip-cloud-delete',
                null,
                InputOption::VALUE_NONE,
                '跳过云端直播室 API 删除（仅清本地数据，避免误删共享直播室）'
            );
    }

    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        $biz = $this->getBiz();
        $logger = new \Monolog\Logger('clean-orphan');
        $logger->pushHandler(new \Monolog\Handler\StreamHandler('php://stdout', \Monolog\Logger::INFO));
        $logger->pushHandler(new \Monolog\Handler\StreamHandler(
            "{$biz['log_directory']}/clean-orphan-live-replay.log",
            \Monolog\Logger::INFO
        ));
        $this->logger = $logger;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $real = (bool) $input->getOption('real');
        $courseId = $input->getOption('course-id');
        $courseSetId = $input->getOption('course-set-id');
        $includeHidden = (bool) $input->getOption('include-hidden');
        $keepPublic = (bool) $input->getOption('keep-public');
        $skipCloudDelete = (bool) $input->getOption('skip-cloud-delete');

        $output->writeln('<info>==== 孤儿直播回放清理 ====</info>');
        $output->writeln(sprintf('模式: %s', $real ? '<comment>REAL</comment>' : 'DRY-RUN'));
        $output->writeln(sprintf('course-id         : %s', $courseId ?: 'ALL'));
        $output->writeln(sprintf('course-set-id     : %s', $courseSetId ?: 'ALL'));
        $output->writeln(sprintf('include-hidden    : %s', $includeHidden ? 'YES' : 'NO'));
        $output->writeln(sprintf('keep-public       : %s', $keepPublic ? 'YES' : 'NO'));
        $output->writeln(sprintf('skip-cloud-delete : %s', $skipCloudDelete ? 'YES' : 'NO'));
        $output->writeln('');

        $summary = $this->collectOrphanData($courseId, $courseSetId, $includeHidden, $keepPublic);

        if (empty($summary)) {
            $output->writeln('<info>未发现需要处理的孤儿数据。</info>');

            return 0;
        }

        $this->printPreview($output, $summary);

        if (!$real) {
            $output->writeln('');
            $output->writeln('<comment>当前为预览模式，没有写入任何数据。加上 --real 真正执行。</comment>');

            return 0;
        }

        $output->writeln('');
        $output->writeln('<comment>开始执行清理...</comment>');

        $affected = $this->clean($summary, $includeHidden, $skipCloudDelete);
        $output->writeln(sprintf(
            '<info>清理完成：course_lesson_replay=%d, activity_live=%d, activity=%d, cloud_room_deleted=%d, cloud_room_skipped=%d, skipped=%d, errors=%d</info>',
            $affected['course_lesson_replay'],
            $affected['activity_live'],
            $affected['activity'],
            $affected['cloud_room_deleted'],
            $affected['cloud_room_skipped'],
            $affected['skipped'],
            $affected['errors']
        ));

        return $affected['errors'] > 0 ? 1 : 0;
    }

    /**
     * 收集所有需要处理的孤儿数据，按 courseId 分组.
     */
    protected function collectOrphanData($courseId, $courseSetId, $includeHidden, $keepPublic)
    {
        $db = $this->getBiz()['db'];

        $sql = 'SELECT
                a.fromCourseId              AS course_id,
                a.fromCourseSetId           AS course_set_id,
                a.id                        AS activity_id,
                a.title                     AS activity_title,
                a.fromUserId                AS from_user_id,
                a.mediaId                   AS live_activity_id,
                al.liveId                   AS live_id,
                al.liveProvider             AS live_provider,
                al.replayStatus             AS replay_status,
                al.replayPublic             AS replay_public,
                al.fileIds                  AS live_file_ids,
                al.cloudStatisticData       AS cloud_statistic_data
            FROM activity a
            LEFT JOIN activity_live al ON al.id = a.mediaId
            LEFT JOIN course_v8 c ON c.id = a.fromCourseId
            WHERE a.mediaType = \'live\'
              AND c.id IS NULL
              AND a.fromCourseId > 0';

        $params = [];

        if ($courseId) {
            $sql .= ' AND a.fromCourseId = ?';
            $params[] = (int) $courseId;
        }

        if ($courseSetId) {
            $sql .= ' AND a.fromCourseSetId = ?';
            $params[] = (int) $courseSetId;
        }

        $sql .= ' ORDER BY a.fromCourseId, a.startTime';

        $rows = $db->fetchAll($sql, $params);

        $summary = [];
        foreach ($rows as $row) {
            $cid = (int) $row['course_id'];
            if (!isset($summary[$cid])) {
                $summary[$cid] = [
                    'course_id' => $cid,
                    'course_set_id' => (int) $row['course_set_id'],
                    'activities' => [],
                    'titles' => [],
                ];
            }
            $summary[$cid]['activities'][] = [
                'activity_id' => (int) $row['activity_id'],
                'activity_title' => $row['activity_title'],
                'live_activity_id' => (int) $row['live_activity_id'],
                'live_id' => $row['live_id'] ? (int) $row['live_id'] : 0,
                'live_provider' => $row['live_provider'],
                'replay_status' => $row['replay_status'],
                'replay_public' => $row['replay_public'],
                'from_user_id' => (int) $row['from_user_id'],
                'file_ids' => $row['live_file_ids'] ? json_decode($row['live_file_ids'], true) : [],
            ];
            $summary[$cid]['titles'][] = $row['activity_title'];
        }

        // 计算每课程下“目标回放”数量，并按 keep-public 过滤
        foreach ($summary as $cid => $item) {
            $activityIds = array_column($item['activities'], 'activity_id');

            // keep-public: 排除 replayPublic=1 的活动
            if ($keepPublic) {
                $filtered = [];
                foreach ($item['activities'] as $act) {
                    if (1 != (int) $act['replay_public']) {
                        $filtered[] = $act;
                    }
                }
                $summary[$cid]['activities'] = $filtered;
                $activityIds = array_column($filtered, 'activity_id');
                $summary[$cid]['titles'] = array_column($filtered, 'activity_title');
            }

            if (empty($activityIds)) {
                unset($summary[$cid]);
                continue;
            }

            $replayConditions = [
                'lessonId' => $activityIds,
                'type' => 'live',
            ];
            if (!$includeHidden) {
                $replayConditions['hidden'] = 0;
            }

            // Connection 继承 Doctrine\DBAL\Connection，没有 count() 方法
            // 用 SELECT COUNT(*) + fetchColumn 替代
            list($replaySql, $replayParams) = $this->buildReplayCountSql($replayConditions);
            $replayCount = (int) $db->fetchColumn($replaySql, $replayParams);

            list($allReplaySql, $allReplayParams) = $this->buildReplayCountSql([
                'lessonId' => $activityIds,
                'type' => 'live',
            ]);
            $allReplayCount = (int) $db->fetchColumn($allReplaySql, $allReplayParams);

            $summary[$cid]['replay_count'] = $replayCount;
            $summary[$cid]['retained_replay_count'] = $allReplayCount - $replayCount;
            $summary[$cid]['activity_ids'] = $activityIds;
        }

        return $summary;
    }

    protected function printPreview(OutputInterface $output, array $summary)
    {
        $output->writeln(sprintf('<info>共发现 %d 个孤儿课程存在残留直播数据：</info>', count($summary)));
        $output->writeln('');

        $rows = [];
        $rows[] = ['课程ID', '课程集ID', 'Activity候选', '删除回放', '保留回放', '代表性标题'];

        $totalActivity = 0;
        $totalReplay = 0;
        $totalRetainedReplay = 0;
        foreach ($summary as $item) {
            $totalActivity += count($item['activities']);
            $totalReplay += $item['replay_count'];
            $totalRetainedReplay += $item['retained_replay_count'];
            $rows[] = [
                $item['course_id'],
                $item['course_set_id'],
                count($item['activities']),
                $item['replay_count'],
                $item['retained_replay_count'],
                mb_substr(implode('、', array_slice(array_unique($item['titles']), 0, 3)), 0, 60),
            ];
        }

        $rows[] = ['TOTAL', '-', $totalActivity, $totalReplay, $totalRetainedReplay, '-'];

        $this->printTable($output, $rows);

        if ($totalRetainedReplay > 0) {
            $output->writeln('');
            $output->writeln('<comment>存在保留回放的 Activity 不会被删除；只删除本次选项命中的回放。</comment>');
        }

        $output->writeln('');
        $output->writeln('<comment>代表标题示例（前 3 个 course_id）：</comment>');
        $i = 0;
        foreach ($summary as $item) {
            if ($i++ >= 3) {
                break;
            }
            $activityIds = array_column($item['activities'], 'activity_id');
            $output->writeln(sprintf(
                '  course_id=%d  activity_ids=%s',
                $item['course_id'],
                implode(',', array_slice($activityIds, 0, 5))
                .(count($activityIds) > 5 ? '...' : '')
            ));
        }
    }

    /**
     * 按活动执行本地事务；云端删除在本地提交后单独执行.
     */
    protected function clean(array $summary, $includeHidden = false, $skipCloudDelete = false)
    {
        $affected = [
            'course_lesson_replay' => 0,
            'activity_live' => 0,
            'activity' => 0,
            'cloud_room_deleted' => 0,
            'cloud_room_skipped' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];

        $activityService = $this->getBiz()->service('Activity:ActivityService');
        $materialService = $this->getBiz()->service('Course:MaterialService');
        $learnLogService = $this->getBiz()->service('Activity:ActivityLearnLogService');
        $uploadFileService = $this->getBiz()->service('File:UploadFileService');
        $liveService = $this->getBiz()->service('Live:LiveService');
        $logService = $this->getBiz()->service('System:LogService');
        $activityDao = $this->getBiz()->dao('Activity:ActivityDao');
        $liveActivityDao = $this->getBiz()->dao('Activity:LiveActivityDao');
        $db = $this->getBiz()['db'];

        foreach ($summary as $item) {
            $this->logger->info(sprintf('开始清理孤儿课程 course_id=%d, %d 个活动', $item['course_id'], count($item['activities'])));

            foreach ($item['activities'] as $previewActivity) {
                $activityId = $previewActivity['activity_id'];
                $localResult = null;

                $db->beginTransaction();
                try {
                    // 防止 DRY-RUN 与 REAL 执行之间课程被恢复或数据发生变化。
                    $activity = $activityService->getActivity($activityId);
                    if (empty($activity) || $this->courseExists($activity['fromCourseId'])) {
                        $db->rollback();
                        ++$affected['skipped'];
                        $this->logger->warning(sprintf('  activity=%d 已不存在或课程已恢复，跳过', $activityId));
                        continue;
                    }

                    $liveActivity = empty($activity['mediaId']) ? null : $liveActivityDao->get($activity['mediaId']);
                    $liveReferenceCount = empty($activity['mediaId']) ? 0 : $activityService->count([
                        'mediaType' => 'live',
                        'mediaId' => $activity['mediaId'],
                    ]);
                    $deleteLiveActivity = !empty($liveActivity) && $liveReferenceCount <= 1;

                    $replayConditions = [
                        'lessonId' => $activityId,
                        'type' => 'live',
                    ];
                    if (!$includeHidden) {
                        $replayConditions['hidden'] = 0;
                    }

                    $replayDeleted = $db->delete('course_lesson_replay', $replayConditions);

                    // 未要求清理隐藏回放时，保留其依赖的 activity 和 activity_live。
                    $remainingReplayCount = (int) $db->fetchColumn(
                        'SELECT COUNT(*) FROM course_lesson_replay WHERE lessonId = ? AND type = ?',
                        [$activityId, 'live']
                    );
                    if ($remainingReplayCount > 0) {
                        $db->commit();
                        $affected['course_lesson_replay'] += (int) $replayDeleted;
                        ++$affected['skipped'];
                        $this->logger->info(sprintf(
                            '  activity=%d 仍有 %d 条未纳入清理的回放，已保留 activity 和 activity_live',
                            $activityId,
                            $remainingReplayCount
                        ));
                        continue;
                    }

                    $materialService->deleteMaterialsByLessonId($activityId);
                    $learnLogService->deleteLearnLogsByActivityId($activityId);
                    $activityDeleted = $activityDao->delete($activityId);
                    if (1 !== (int) $activityDeleted) {
                        throw new \RuntimeException(sprintf('activity=%d 删除结果异常', $activityId));
                    }

                    if ($deleteLiveActivity) {
                        $liveActivityDao->delete($liveActivity['id']);
                    }

                    foreach (empty($liveActivity['fileIds']) ? [] : $liveActivity['fileIds'] as $fileId) {
                        $uploadFileService->updateUsedCount($fileId);
                    }

                    $logService->info(
                        'course',
                        'delete_activity',
                        '清理孤儿直播活动',
                        ['id' => $activityId, 'courseId' => $activity['fromCourseId']]
                    );

                    $db->commit();

                    $localResult = [
                        'activity' => $activity,
                        'activity_deleted' => (int) $activityDeleted,
                        'replay_deleted' => (int) $replayDeleted,
                        'live_activity' => $liveActivity,
                        'live_activity_deleted' => $deleteLiveActivity ? 1 : 0,
                        'live_shared' => !empty($liveActivity) && $liveReferenceCount > 1,
                    ];
                } catch (\Exception $e) {
                    if ($db->isTransactionActive()) {
                        $db->rollback();
                    }
                    ++$affected['errors'];
                    $this->logger->error(sprintf('  activity=%d 本地清理失败，已回滚: %s', $activityId, $e->getMessage()));
                    continue;
                }

                $affected['course_lesson_replay'] += $localResult['replay_deleted'];
                $affected['activity'] += $localResult['activity_deleted'];
                $affected['activity_live'] += $localResult['live_activity_deleted'];
                $this->logger->info(sprintf(
                    '  activity=%d 本地清理成功（回放=%d, activity_live=%d）',
                    $activityId,
                    $localResult['replay_deleted'],
                    $localResult['live_activity_deleted']
                ));

                // 本地提交后再执行事件和云端 API，确保外部失败不会造成半套本地数据。
                try {
                    $this->dispatchEvent('activity.delete', $localResult['activity']);
                } catch (\Exception $e) {
                    ++$affected['errors'];
                    $this->logger->error(sprintf('  activity=%d 删除事件处理失败: %s', $activityId, $e->getMessage()));
                }

                $liveActivity = $localResult['live_activity'];
                if (empty($liveActivity) || empty($liveActivity['liveId'])) {
                    continue;
                }

                if ($localResult['live_shared']) {
                    ++$affected['cloud_room_skipped'];
                    $this->logger->info(sprintf(
                        '  云端直播室 liveId=%d 仍被其他 activity 引用，保留',
                        $liveActivity['liveId']
                    ));
                    continue;
                }

                if ($skipCloudDelete) {
                    ++$affected['cloud_room_skipped'];
                    $this->logger->info(sprintf('  云端直播室 liveId=%d 按选项跳过删除', $liveActivity['liveId']));
                } else {
                    try {
                        $liveService->deleteLiveRoom($liveActivity['liveId']);
                        ++$affected['cloud_room_deleted'];
                        $this->logger->info(sprintf('  云端直播室 liveId=%d 已删除', $liveActivity['liveId']));
                    } catch (\Exception $e) {
                        ++$affected['cloud_room_skipped'];
                        ++$affected['errors'];
                        $this->logger->error(sprintf('  云端直播室 liveId=%d 删除失败: %s', $liveActivity['liveId'], $e->getMessage()));
                    }
                }

                try {
                    $this->dispatchEvent('live.activity.delete', $liveActivity['liveId']);
                } catch (\Exception $e) {
                    ++$affected['errors'];
                    $this->logger->error(sprintf('  liveId=%d 删除事件处理失败: %s', $liveActivity['liveId'], $e->getMessage()));
                }
            }
        }

        return $affected;
    }

    protected function courseExists($courseId)
    {
        return (bool) $this->getBiz()['db']->fetchColumn(
            'SELECT COUNT(*) FROM course_v8 WHERE id = ?',
            [(int) $courseId]
        );
    }

    protected function dispatchEvent($eventName, $subject)
    {
        return $this->getBiz()['dispatcher']->dispatch($eventName, new Event($subject));
    }

    /**
     * 构造 course_lesson_replay 计数 SQL，避免依赖不存在的 $db->count().
     *
     * @return array{0: string, 1: array}
     */
    protected function buildReplayCountSql(array $conditions)
    {
        $clauses = [];
        $params = [];

        foreach ($conditions as $field => $value) {
            if (is_array($value)) {
                $marks = implode(',', array_fill(0, count($value), '?'));
                $clauses[] = "`{$field}` IN ({$marks})";
                foreach ($value as $v) {
                    $params[] = $v;
                }
            } else {
                $clauses[] = "`{$field}` = ?";
                $params[] = $value;
            }
        }

        $where = empty($clauses) ? '' : ' WHERE '.implode(' AND ', $clauses);

        return ['SELECT COUNT(*) FROM `course_lesson_replay`'.$where, $params];
    }

    protected function printTable(OutputInterface $output, array $rows)
    {
        if (empty($rows)) {
            return;
        }
        $widths = [];
        foreach ($rows as $row) {
            foreach ($row as $i => $cell) {
                $widths[$i] = max($widths[$i] ?? 0, mb_strwidth((string) $cell));
            }
        }
        foreach ($rows as $row) {
            $line = '';
            foreach ($row as $i => $cell) {
                $line .= str_pad((string) $cell, $widths[$i] + 2);
            }
            $output->writeln($line);
        }
    }
}
