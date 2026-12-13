<?php

use Biz\Crontab\SystemCrontabInitializer;

class EduSohoUpgrade extends AbstractUpdater
{
    public function update($index = 0)
    {
        $this->getConnection()->beginTransaction();
        try {
            $result = $this->updateScheme((int) $index);
            $this->getConnection()->commit();
            if (!empty($result)) {
                return $result;
            }
            $this->logger('info', '执行升级脚本结束');
        } catch (\Exception $e) {
            $this->getConnection()->rollback();
            $this->logger('error', $e->getTraceAsString());
            throw $e;
        }

        SystemCrontabInitializer::init();

        $developerSetting = $this->getSettingService()->get('developer', array());
        $developerSetting['debug'] = 0;
        $this->getSettingService()->set('developer', $developerSetting);
        $this->getSettingService()->set('crontab_next_executed_time', time());
    }

    private function updateScheme($index)
    {
        $definedFuncNames = [
            'changeRichTextCharacter',
            'createUserAssociatedStaffTable',
            'addMyStudentPermissions',
            'changeGoodsSummaryCharacter',
            'changeLogDataCharacter',
        ];
        $funcNames = array();
        foreach ($definedFuncNames as $key => $funcName) {
            $funcNames[$key + 1] = $funcName;
        }
        if (0 == $index) {
            $this->logger('info', '开始执行升级脚本');

            return array(
                'index' => $this->generateIndex(1, 1),
                'message' => '升级数据...',
                'progress' => 0,
            );
        }

        list($step, $page) = $this->getStepAndPage($index);
        $method = $funcNames[$step];
        $page = $this->$method($page);
        if (1 == $page) {
            ++$step;
        }
        if ($step <= count($funcNames)) {
            return array(
                'index' => $this->generateIndex($step, $page),
                'message' => '升级数据...',
                'progress' => 0,
            );
        }
    }

    public function changeRichTextCharacter()
    {
        // 26.3.4 已将 content 整表转换为 utf8mb4，本次不再修改该表。
        $columns = [
            'activity' => [
                'content' => "TEXT %charset% DEFAULT NULL COMMENT '活动描述'",
                'remark' => "TEXT %charset% DEFAULT NULL COMMENT '正文'",
            ],
            'announcement' => [
                'content' => "TEXT %charset% NOT NULL COMMENT '公告内容'",
            ],
            'batch_notification' => [
                'content' => "TEXT %charset% NOT NULL COMMENT '通知内容'",
            ],
            'biz_assessment' => [
                'description' => "TEXT %charset% DEFAULT NULL COMMENT '试卷说明'",
            ],
            'certificate' => [
                'description' => "TEXT %charset% DEFAULT NULL COMMENT '证书描述'",
            ],
            'classroom' => [
                'about' => "TEXT %charset% DEFAULT NULL COMMENT '简介'",
            ],
            'course_note' => [
                'content' => "TEXT %charset% NOT NULL COMMENT '笔记内容'",
            ],
            'course_set_v8' => [
                'summary' => 'LONGTEXT %charset% DEFAULT NULL',
            ],
            'course_v8' => [
                'summary' => 'TEXT %charset% DEFAULT NULL',
            ],
            'course_thread' => [
                'content' => "TEXT %charset% DEFAULT NULL COMMENT '话题内容'",
            ],
            'course_thread_post' => [
                'content' => "TEXT %charset% NOT NULL COMMENT '正文'",
            ],
            'groups' => [
                'about' => "TEXT %charset% DEFAULT NULL COMMENT '小组介绍'",
            ],
            'groups_thread' => [
                'content' => "TEXT %charset% DEFAULT NULL COMMENT '话题内容'",
            ],
            'groups_thread_post' => [
                'content' => "TEXT %charset% NOT NULL COMMENT '回复内容'",
            ],
            'open_course' => [
                'about' => "TEXT %charset% DEFAULT NULL COMMENT '简介'",
            ],
            'thread' => [
                'content' => "TEXT %charset% DEFAULT NULL COMMENT '内容'",
            ],
            'thread_post' => [
                'content' => "TEXT %charset% NOT NULL COMMENT '内容'",
            ],
            'user_profile' => [
                'about' => "TEXT %charset% DEFAULT NULL COMMENT '自我介绍'",
            ],
        ];

        foreach ($columns as $table => $fields) {
            $clauses = [];
            foreach ($fields as $column => $definition) {
                $definition = str_replace('%charset%', 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $definition);
                $clauses[] = "MODIFY COLUMN `{$column}` {$definition}";
            }
            $this->getConnection()->exec("ALTER TABLE `{$table}` ".implode(",\n", $clauses));
            $this->logger('info', "表 `{$table}` 富文本字段字符集升级成功");
        }

        return 1;
    }

    public function createUserAssociatedStaffTable()
    {
        $this->getConnection()->exec("
            CREATE TABLE IF NOT EXISTS `user_associated_staff` (
              `id` int unsigned NOT NULL AUTO_INCREMENT,
              `studentId` int unsigned NOT NULL,
              `staffId` int unsigned NOT NULL,
              `createdUserId` int unsigned NOT NULL DEFAULT '0',
              `createdTime` int unsigned NOT NULL DEFAULT '0',
              `updatedTime` int unsigned NOT NULL DEFAULT '0',
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_student_staff` (`studentId`, `staffId`),
              KEY `idx_staff_student` (`staffId`, `studentId`),
              KEY `idx_student` (`studentId`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='学员关联人员'
        ");
        $this->logger('info', '创建 `user_associated_staff` 表成功');

        return 1;
    }

    public function addMyStudentPermissions()
    {
        $newPermissions = [
            'admin_v2_my_student_show',
            'admin_v2_my_student_manage',
            'admin_v2_my_student_learn_statistics',
        ];
        $db = $this->getConnection();
        foreach (['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'] as $code) {
            $role = $db->fetchAssoc('SELECT id, data_v2 FROM role WHERE code = ? LIMIT 1', [$code]);
            if (empty($role)) {
                continue;
            }

            $permissions = json_decode($role['data_v2'], true);
            $permissions = is_array($permissions) ? $permissions : [];
            $permissions = array_values(array_unique(array_merge($permissions, $newPermissions)));
            $db->update('role', ['data_v2' => json_encode($permissions)], ['id' => $role['id']]);
            $this->logger('info', "角色 {$code} 我的学员权限升级成功");
        }

        return 1;
    }

    public function changeGoodsSummaryCharacter()
    {
        $this->getConnection()->exec("
            ALTER TABLE `goods`
            MODIFY COLUMN `summary` LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '商品介绍'
        ");
        $this->logger('info', '表 `goods` 商品介绍字段字符集升级成功');

        return 1;
    }

    public function changeLogDataCharacter()
    {
        // 保留第五步以兼容中断续跑，避免日志大表转换导致锁表和升级超时。
        $this->logger('info', '跳过日志表字符集转换');

        return 1;
    }

    protected function generateIndex($step, $page)
    {
        return $step * 1000000 + $page;
    }

    protected function getStepAndPage($index)
    {
        return array(intval($index / 1000000), $index % 1000000);
    }

    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }
}

abstract class AbstractUpdater
{
    protected $biz;

    public function __construct($biz)
    {
        $this->biz = $biz;
    }

    public function getConnection()
    {
        return $this->biz['db'];
    }

    protected function createService($name)
    {
        return $this->biz->service($name);
    }

    abstract public function update();

    protected function logger($level, $message)
    {
        $version = \AppBundle\System::VERSION;
        $data = date('Y-m-d H:i:s')." [{$level}] {$version} ".$message.PHP_EOL;
        if (!file_exists($this->getLoggerFile())) {
            touch($this->getLoggerFile());
        }
        file_put_contents($this->getLoggerFile(), $data, FILE_APPEND);
    }

    private function getLoggerFile()
    {
        return $this->biz['kernel.root_dir'].'/../app/logs/upgrade.log';
    }
}
