<?php

namespace AppBundle\Command;

use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class FixCdnUrlInDatabaseCommand extends BaseCommand
{
    const ALL_MODULE = [
        self::QUESTION_MODULE,
        self::ANSWER_MODULE,
        self::ARTICLE_MODULE,
        self::ACTIVITY_MODULE,
        self::CLASSROOM_MODULE,
        self::COURSE_MODULE,
        self::THREAD_MODULE,
        self::THEME_MODULE,
        self::BLOCK_MODULE,
        self::APP_DISCOVERY_MODULE,
    ];
    const QUESTION_MODULE = 'question';
    const ANSWER_MODULE = 'answer';
    const COURSE_MODULE = 'course';
    const ACTIVITY_MODULE = 'activity';
    const ARTICLE_MODULE = 'article';
    const CLASSROOM_MODULE = 'classroom';
    const THREAD_MODULE = 'thread';
    const THEME_MODULE = 'theme';
    const BLOCK_MODULE = 'block';
    const APP_DISCOVERY_MODULE = 'app_discovery';
    const APP_DISCOVERY_SETTING_NAMES = [
        'h5_draft_discovery',
        'h5_published_discovery',
        'apps_draft_discovery',
        'apps_published_discovery',
        'miniprogram_draft_discovery',
        'miniprogram_published_discovery',
    ];

    // 同时支持富文本和 response_points JSON 中转义的斜杠，保留单个根路径分隔符。
    const QIQIUYUN_CDN_URL_PATTERN = '(?:https?:)?(?:\\\\?/){2}[a-z0-9.-]+-sb-qn\.qiqiuyun\.net(?=\\\\?/(?!\\\\?/))';

    /**
     * @var Logger
     */
    private $logger;

    protected function configure()
    {
        $this->setName('fix:cdn-url-in-database')
            ->addArgument('module', InputArgument::REQUIRED, '模块')
            ->addOption(
                'real',
                InputArgument::OPTIONAL
            )
            ->setDescription('修复 CDN 关闭后业务数据中残留的 CDN 地址。支持模块：'.implode(', ', self::ALL_MODULE).'，或使用 all')
            ->setHelp(<<<'HELP'
预览全站题库和答题报告中的普通图片和公式 data-img，包含主观题的富文本参考答案。
  app/console fix:cdn-url-in-database question

仅预览学员作答、逐题评语和整卷评语。
  app/console fix:cdn-url-in-database answer

确认站内原图可访问，备份 biz_answer_question_report、biz_answer_report，使用 question 时另备份 biz_question、biz_item。
在预览命令后加 --real 写入，例如
  app/console fix:cdn-url-in-database question --real

执行后再次预览，检查有无处理失败或剩余匹配，再打开任务报告核对公式图片。
HELP
            );
    }

    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        $biz = $this->getBiz();
        $logger = new Logger('>');
        $logger->pushHandler(new StreamHandler('php://stdout', Logger::DEBUG));
        $logger->pushHandler(new StreamHandler("{$biz['log_directory']}/fix-cdn-url-in-database.log", Logger::DEBUG));
        $this->logger = $logger;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $module = $input->getArgument('module');
        $real = $input->getOption('real');
        $modules = 'all' === $module ? self::ALL_MODULE : [$module];
        if (self::QUESTION_MODULE === $module) {
            // 保留 question 原有的答题报告清理范围，all 中独立执行一次。
            $modules[] = self::ANSWER_MODULE;
        }
        $status = 0;
        foreach ($modules as $name) {
            if (!$this->fixByModule($name, $real)) {
                $status = 1;
            }
        }

        return $status;
    }

    private function fixByModule($module, $real = false)
    {
        if (!in_array($module, self::ALL_MODULE)) {
            $this->logger->error('无效模块参数 '.$module);

            return false;
        }
        $this->logger->info(" **********************************【{$module}】【START】********************************************** \n");
        $this->logger->info(' ====开始处理模块：' .$module);

        try {
            switch ($module) {
                case self::QUESTION_MODULE:
                    $this->fixQuestionModule($real);
                    break;
                case self::ANSWER_MODULE:
                    $this->fixReportImages('biz_answer_question_report', ['response', 'comment'], $real);
                    $this->fixReportImages('biz_answer_report', ['comment'], $real);
                    break;
                case self::COURSE_MODULE:
                    $this->fixCourseModule($real);
                    break;
                case self::ARTICLE_MODULE:
                    $this->fixArticleModule($real);
                    break;
                case self::ACTIVITY_MODULE:
                    $this->fixActivityModule($real);
                    break;
                case self::CLASSROOM_MODULE:
                    $this->fixClassroomModule($real);
                    break;
                case self::THREAD_MODULE:
                    $this->fixThreadModule($real);
                    $this->fixThreadPostModule($real);
                    $this->fixCourseThreadModule($real);
                    $this->fixCourseThreadPostModule($real);
                    break;
                case self::THEME_MODULE:
                    $this->fixThemeConfigModule($real);
                    $this->fixThemeConfirmConfigModule($real);
                    break;
                case self::BLOCK_MODULE:
                    $this->fixBlockModule($real);
                    $this->fixBlockDataModule($real);
                    break;
                case self::APP_DISCOVERY_MODULE:
                    $this->fixAppDiscoverySettingModule($real);
                    break;
            }
        } catch (\Exception $e) {
            // 数据库异常和调用栈可能含完整作答内容。
            $message = self::ANSWER_MODULE === $module ? get_class($e).' ('.$e->getCode().')' : $e->getMessage();
            $this->logger->error("{$module} 模块处理失败：".$message);

            return false;
        }

        $this->logger->info(' ====' . $module . '模块处理结束');
        $this->logger->info(" **********************************【{$module}】【END】**********************************************");

        return true;
    }

    private function fixQuestionModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('biz_question', 'stem', $real);
        $this->fixTableByTableNameAndColumn('biz_question', 'analysis', $real);
        $this->fixTableByTableNameAndColumn('biz_question', 'response_points', $real);
        $this->fixTableByTableNameAndColumn('biz_question', 'answer', $real, 1, "answer_mode = 'rich_text'");
        $this->fixTableByTableNameAndColumn('biz_item', 'material', $real);
        $this->fixTableByTableNameAndColumn('biz_item', 'analysis', $real);
    }

    private function fixReportImages($table, array $columns, $real)
    {
        $db = $this->getBiz()['db'];
        if (!$db->fetchColumn("SHOW TABLES LIKE '{$table}'")) {
            $this->logger->info($table.' 表不存在');

            return;
        }

        // 作答明细量大，按主键分页，同一条记录的作答和评语一起读取、一起更新。
        $conditions = [];
        foreach ($columns as $column) {
            $conditions[] = "{$column} LIKE '%-sb-qn.qiqiuyun.net%'";
        }
        $sql = 'SELECT id, '.implode(', ', $columns)." FROM {$table} WHERE (".implode(' OR ', $conditions).')';
        $cursor = 0;
        $matched = $updated = 0;
        $limit = 500;
        $this->logger->info("开始检查 {$table}");
        do {
            $pageSql = $sql.($cursor ? " AND id < {$cursor}" : '')." ORDER BY id DESC LIMIT {$limit}";
            $rows = $db->fetchAll($pageSql);
            foreach ($rows as $row) {
                $cursor = (int) $row['id'];
                $fields = [];
                $original = ['id' => $cursor];
                foreach ($columns as $column) {
                    $value = $this->replaceCdnUrl($row[$column] ?? '');
                    if (false !== $value) {
                        $fields[$column] = $value;
                        $original[$column] = $row[$column];
                    }
                }
                if (!$fields) {
                    continue;
                }
                ++$matched;
                $this->logger->info("{$table} id={$cursor} 匹配字段 ".implode(', ', array_keys($fields)));
                if (!$real) {
                    continue;
                }

                $db->transactional(function ($db) use ($table, $fields, $original) {
                    if (1 !== $db->update($table, $fields, $original)) {
                        $this->logger->error("{$table} id={$original['id']} 原值已变化或记录不存在，请重新预览");
                        throw new \RuntimeException('答题报告更新冲突');
                    }
                    $sql = 'SELECT '.implode(', ', array_keys($fields))." FROM {$table} WHERE id = ?";
                    if ($fields !== $db->fetchAssoc($sql, [$original['id']])) {
                        $this->logger->error("{$table} id={$original['id']} 回读校验失败");
                        throw new \RuntimeException('答题报告校验失败');
                    }
                });
                ++$updated;
            }
        } while (count($rows) === $limit);
        $this->logger->info("{$table} 匹配 {$matched} 条，实际更新 {$updated} 条。");
    }

    private function fixCourseModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('course_set_v8', 'summary', $real, 1);
    }

    private function fixArticleModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('article', 'body', $real, 1);
    }

    private function fixActivityModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('activity', 'content', $real, 1, "mediaType = 'text'");
    }

    private function fixClassroomModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('classroom', 'about', $real, 1);
    }

    private function fixThreadModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('thread', 'content', $real, 1);
    }

    private function fixThreadPostModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('thread_post', 'content', $real, 1);
    }

    private function fixCourseThreadModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('course_thread', 'content', $real, 1);
    }

    private function fixCourseThreadPostModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('course_thread_post', 'content', $real, 1);
    }

    private function fixThemeConfigModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('theme_config', 'config', $real, 1);
    }

    private function fixThemeConfirmConfigModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('theme_config', 'confirmConfig', $real, 1);
    }

    private function fixBlockModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('block', 'content', $real, 3);
    }

    private function fixBlockDataModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('block', 'data', $real, 3);
    }

    private function fixAppDiscoverySettingModule($real = false)
    {
        $this->fixTableByTableNameAndColumn(
            'setting',
            'value',
            $real,
            4,
            "name IN ('".implode("', '", self::APP_DISCOVERY_SETTING_NAMES)."')"
        );

        if ($real) {
            $this->createService('System:CacheService')->clear('settings');
        }
    }

    private function fixTableByTableNameAndColumn(string $tableName, string $columnName, $real = false, $replaceMode = 1, $where = '1=1')
    {
        $db = $this->getBiz()['db'];
        $tableIsExist = $db->fetchColumn("SHOW TABLES LIKE '{$tableName}'");
        if (empty($tableIsExist)) {
            $this->logger->info($tableName . ' 表不存在');
            return ;
        }

        $sql = "SELECT COUNT(id) FROM {$tableName}";
        $count = $db->fetchColumn($sql, [], 0);
        $this->logger->info("{$tableName}.{$columnName} 共【{$count}】条数据。");

        $cursor = 0;
        $limit = 2000;
        while (true) {
            if ($cursor > 0) {
                $sql = "SELECT * FROM {$tableName} WHERE {$where} AND id < {$cursor} ORDER BY id DESC LIMIT ${limit}";
            } else {
                $sql = "SELECT * FROM {$tableName} WHERE {$where} ORDER BY id DESC LIMIT ${limit}";
            }
            $rows = $db->fetchAll($sql);
            $count = count($rows);
            $this->logger->info('  当前执行sql:  ' .$sql);
            $this->logger->info("  查询到【{$count}】条数据，游标：【{$cursor}】" );
            $replaceCount = 0;
            $matchCount = 0;
            foreach ($rows as $row) {
                $cursor = $row['id'];
                if (empty($row['id']) || empty($row[$columnName])) {
                    continue;
                }

                if ($replaceMode == 3) {
                    $replaced = $this->replaceCdnUrl3($row[$columnName]);
                } elseif ($replaceMode == 4) {
                    $replaced = $this->replaceCdnUrlInSerializedSetting($row[$columnName]);
                } else {
                    $replaced = $this->replaceCdnUrl($row[$columnName]);
                }

                if (!$replaced) {
                    continue;
                }
                ++$matchCount;
                $this->logger->info("    开始处理Id为【{$row['id']}】的图片地址是CDN URL的相关数据" );
                if ('biz_question' !== $tableName || 'answer' !== $columnName) {
                    $this->logger->info("    原内容： {$row[$columnName]}" );
                    $this->logger->info("    新内容： {$replaced}" );
                }
                if ($real) {
                    $this->logger->info("    更新数据 Start." );
                    $fields = [$columnName => $replaced];
                    $identifier = ['id' => $row['id']];
                    if (in_array($tableName, ['biz_question', 'biz_item'], true)) {
                        // 避免覆盖扫描期间老师对题目的编辑。
                        $identifier[$columnName] = $row[$columnName];
                    }
                    if ('biz_item' === $tableName && 'material' === $columnName && isset($row['material_hash'])) {
                        $fields['material_hash'] = md5($replaced);
                        $identifier['material_hash'] = $row['material_hash'];
                    }
                    $replaceCount += $db->update($tableName, $fields, $identifier);
                    $this->logger->info("    更新数据 End." );
                    $this->logger->info("    =================================================================" );
                }
            }
            $this->logger->info("  {$tableName}.{$columnName} 本页匹配 {$matchCount} 条，实际更新 {$replaceCount} 条。");
            if (count($rows) < $limit) {
                break;
            }
        }
    }

    private function replaceCdnUrl($content)
    {
        if (false === stripos($content, '-sb-qn.qiqiuyun.net')) {
            return false;
        }

        // 公式展示时才从 span[data-img] 转成 img。完整跳过前面的属性值，避免把公式中的 > 当成标签结尾。
        $beforeAttribute = '(?:[^<>"\']*+(?:"[^"]*"|\'[^\']*\'))*?[^<>"\']*?\s';
        // 兼容 JSON 中的 \"，用 \K 保留属性名和引号，只移除当前图片的 CDN 前缀。
        $cdnPrefix = '\s*=\s*\\\\?["\']\K'.self::QIQIUYUN_CDN_URL_PATTERN;
        $patterns = [
            '#<span\b'.$beforeAttribute.'data-img'.$cdnPrefix.'#i',
            '#<img\b'.$beforeAttribute.'src'.$cdnPrefix.'#i',
            '#<img\b'.$beforeAttribute.'data-src'.$cdnPrefix.'#i',
        ];
        $replaced = preg_replace($patterns, '', $content, -1, $count);
        if (null === $replaced) {
            throw new \RuntimeException('匹配图片 CDN 地址失败，PCRE 错误码：'.preg_last_error());
        }
        if (!$count) {
            return false;
        }

        return $replaced;
    }

    private function replaceCdnUrl3($content)
    {
        // 匹配任意 qiqiuyun.net 子域（如 -sb-qn、-eo 等）的域名前缀，剥掉后保留 /files/...
        $pattern = '#(?:https?:)?//[^"/]*\.qiqiuyun\.net#i';
        if (!preg_match_all($pattern, $content, $matches)) {
            return false;
        }
        $this->logger->info('匹配到CDN地址：' , $matches);

        $replaced = $content;
        foreach ($matches[0] as $match) {
            $replaced = str_replace($match, '', $replaced);
        }
        $this->logger->info('替换后的结果：' .var_export($replaced, true));

        return $replaced;
    }

    private function replaceCdnUrlInSerializedSetting($content)
    {
        $setting = unserialize($content);
        if (false === $setting && 'b:0;' !== $content) {
            return false;
        }

        $replaceCount = 0;
        $replaced = $this->removeCdnUrlRecursively($setting, $replaceCount);

        return empty($replaceCount) ? false : serialize($replaced);
    }

    private function removeCdnUrlRecursively($value, &$replaceCount = 0)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->removeCdnUrlRecursively($item, $replaceCount);
            }

            return $value;
        }

        if (!is_string($value)) {
            return $value;
        }

        $replaced = preg_replace('#(?:https?:)?//[^"/]*\.qiqiuyun\.net#i', '', $value, -1, $count);
        $replaceCount += $count;

        return $replaced;
    }
}
