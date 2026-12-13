<?php

namespace AppBundle\Command;

use AppBundle\Common\FileToolkit;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class FixCdnUrlInDatabaseCommand extends BaseCommand
{
    const ALL_MODULE = [
        self::QUESTION_MODULE,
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

    const QIQIUYUN_CDN_URL_PATTERN = '(?:https?:)?//[^"/]*-sb-qn\.qiqiuyun\.net';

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
            ->setDescription('修复 CDN 关闭后业务数据中残留的 CDN 地址。支持模块：'.implode(', ', self::ALL_MODULE).'，或使用 all');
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
        if ('all' == $module) {
            foreach (self::ALL_MODULE as $module) {
                $this->fixByModule($module, $real);
            }
            return ;
        }
        $this->fixByModule($module, $real);
    }

    private function fixByModule($module, $real = false)
    {
        if (!in_array($module, self::ALL_MODULE)) {
            return ;
        }
        $this->logger->info(" **********************************【{$module}】【START】********************************************** \n");
        $this->logger->info(' ====开始处理模块：' .$module);

        try {
            switch ($module) {
                case self::QUESTION_MODULE:
                    $this->fixQuestionModule($real);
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
                default:
                    $this->logger->info('无效模块参数' .$module);
                    break;
            }
        } catch (\Exception $e) {
            $this->logger->info(' 模块处理失败：' . $e->getMessage(), ['trace' => $e->getTrace()]);
        }

        $this->logger->info(' ====' . $module . '模块处理结束');
        $this->logger->info(" **********************************【{$module}】【END】**********************************************");
    }

    private function fixQuestionModule($real = false)
    {
        $this->fixTableByTableNameAndColumn('biz_question', 'stem', $real);
        $this->fixTableByTableNameAndColumn('biz_question', 'analysis', $real);
        $this->fixTableByTableNameAndColumn('biz_question', 'response_points', $real, 2);
        $this->fixTableByTableNameAndColumn('biz_answer_question_report', 'response', $real);
        $this->fixTableByTableNameAndColumn('biz_item', 'material', $real);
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
        $this->logger->info($tableName . ' 表总共有【' .$count. '】条数据。');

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
            foreach ($rows as $row) {
                $cursor = $row['id'];
                if (empty($row['id']) || empty($row[$columnName])) {
                    continue;
                }

                if ($replaceMode == 2) {
                    $replaced = $this->replaceCdnUrl2($row[$columnName]);
                } elseif ($replaceMode == 3) {
                    $replaced = $this->replaceCdnUrl3($row[$columnName]);
                } elseif ($replaceMode == 4) {
                    $replaced = $this->replaceCdnUrlInSerializedSetting($row[$columnName]);
                } else {
                    $replaced = $this->replaceCdnUrl($row[$columnName]);
                }

                if (!$replaced) {
                    continue;
                }
                $this->logger->info("    开始处理Id为【{$row['id']}】的图片地址是CDN URL的相关数据" );
                $this->logger->info("    原内容： {$row[$columnName]}" );
                $this->logger->info("    新内容： {$replaced}" );
                if ($real) {
                    $this->logger->info("    更新数据 Start." );
                    $fields = [$columnName => $replaced];
                    $identifier = ['id' => $row['id']];
                    if ('biz_item' === $tableName && 'material' === $columnName) {
                        // 只更新扫描时读取的材料，避免覆盖并发编辑。
                        $identifier['material'] = $row['material'];
                        if (isset($row['material_hash'])) {
                            $fields['material_hash'] = md5($replaced);
                            $identifier['material_hash'] = $row['material_hash'];
                        }
                    }
                    $replaceCount += $db->update($tableName, $fields, $identifier);
                    $this->logger->info("    更新数据 End." );
                    $this->logger->info("    =================================================================" );
                }
            }
            $this->logger->info("  本页数据已处理完毕！共处理替换了 {$replaceCount} 条数据。" );
            if (count($rows) < $limit) {
                break;
            }
        }
    }

    private function replaceCdnUrl($content)
    {
        // 支持 http/https 以及协议省略的 // 前缀
        $pattern = '#<img[^>]*src="('.self::QIQIUYUN_CDN_URL_PATTERN.')#i';
        if (!preg_match_all($pattern, $content, $matches)) {
            return false;
        }
        $this->logger->info('匹配到CDN地址：' , $matches);

        $replaced = $content;
        foreach ($matches[1] as $match) {
            $replaced = str_replace($match, '', $replaced);
        }
        $this->logger->info('替换后的结果：' .var_export($replaced, true));

        return $replaced;
    }

    private function replaceCdnUrl2($content)
    {
        // 匹配任意位置出现的 CDN 域名前缀（支持 http/https 以及协议省略的 // 前缀）
        $pattern = '/(https?:\\\\\/\\\\\/.*?-sb-qn\.qiqiuyun\.net)/i';
        if (!preg_match_all($pattern, $content, $matches)) {
            return false;
        }
        $this->logger->info('匹配到CDN地址：' , $matches);

        $replaced = $content;
        foreach ($matches[1] as $match) {
            $replaced = str_replace($match, '', $replaced);
        }
        $this->logger->info('替换后的结果：' .var_export($replaced, true));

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
