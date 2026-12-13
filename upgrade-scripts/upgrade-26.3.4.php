<?php

use Biz\Activity\Service\ActivityService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MaterialService;
use Biz\Crontab\SystemCrontabInitializer;
use Biz\File\Service\UploadFileService;
use Biz\Registration\RegistrationSettings;
use AppBundle\Common\ArrayToolkit;

class EduSohoUpgrade extends AbstractUpdater
{
    public function __construct($biz)
    {
        parent::__construct($biz);
    }

    public function update($index = 0)
    {
        $this->getConnection()->beginTransaction();
        try {
            $result = $this->updateScheme((int)$index);
            $this->getConnection()->commit();
            if (!empty($result)) {
                return $result;
            } else {
                $this->logger('info', '执行升级脚本结束');
            }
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
            'createRegistrationTables',
            'changeContentCharacter',
            'initRegistrationSetting',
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

    public function createRegistrationTables()
    {
        $this->getConnection()->exec("
            CREATE TABLE IF NOT EXISTS `registration` (
              `id` int unsigned NOT NULL AUTO_INCREMENT,
              `typeCode` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              `slug` varchar(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              `title` mediumtext NOT NULL,
              `subtitle` mediumtext NOT NULL,
              `summary` mediumtext NOT NULL,
              `content` mediumtext NOT NULL,
              `location` mediumtext NOT NULL,
              `coverFileId` int unsigned NOT NULL DEFAULT '0',
              `deadline` int unsigned NOT NULL DEFAULT '0',
              `quota` int unsigned NOT NULL DEFAULT '0',
              `registeredCount` int unsigned NOT NULL DEFAULT '0',
              `applyEnabled` tinyint unsigned NOT NULL DEFAULT '1',
              `status` varchar(16) NOT NULL DEFAULT 'draft',
              `formSchema` mediumtext NOT NULL,
              `creator` int unsigned NOT NULL DEFAULT '0',
              `orgId` int unsigned NOT NULL DEFAULT '1',
              `orgCode` varchar(255) NOT NULL DEFAULT '1.',
              `publishedTime` int unsigned NOT NULL DEFAULT '0',
              `deletedTime` int unsigned NOT NULL DEFAULT '0',
              `createdTime` int unsigned NOT NULL DEFAULT '0',
              `updatedTime` int unsigned NOT NULL DEFAULT '0',
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_registration_type_slug` (`typeCode`, `slug`),
              KEY `idx_registration_type_status` (`typeCode`, `status`, `deletedTime`, `publishedTime`),
              KEY `idx_registration_org_status` (`orgId`, `status`, `updatedTime`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='报名项目'
        ");

        $this->getConnection()->exec("
            CREATE TABLE IF NOT EXISTS `registration_record` (
              `id` int unsigned NOT NULL AUTO_INCREMENT,
              `recordNo` varchar(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
              `registrationId` int unsigned NOT NULL,
              `userId` int unsigned NOT NULL,
              `applicantName` varchar(100) NOT NULL DEFAULT '',
              `formData` mediumtext NOT NULL,
              `attachmentMap` mediumtext NOT NULL,
              `submittedIp` varchar(45) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
              `orgId` int unsigned NOT NULL DEFAULT '1',
              `orgCode` varchar(255) NOT NULL DEFAULT '1.',
              `createdTime` int unsigned NOT NULL DEFAULT '0',
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_registration_record_user` (`registrationId`, `userId`),
              UNIQUE KEY `uniq_registration_record_no` (`recordNo`),
              KEY `idx_registration_record_user` (`userId`, `createdTime`),
              KEY `idx_registration_record_registration` (`registrationId`, `createdTime`),
              KEY `idx_registration_record_org_time` (`orgId`, `createdTime`),
              KEY `idx_registration_record_org_name` (`orgId`, `applicantName`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='报名记录'
        ");

        $this->logger('info', '创建`registration`表成功');
        $this->logger('info', '创建`registration_record`表成功');

        return 1;
    }

    public function changeContentCharacter()
    {
        if ($this->isTableExist('content')) {
            $this->getConnection()->exec('ALTER TABLE `content` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;');
        }

        return 1;
    }

    public function initRegistrationSetting()
    {
        $setting = $this->getSettingService()->get('registration', []);
        $settingWithDefaults = RegistrationSettings::fillDefaults($setting);
        if ($settingWithDefaults !== $setting) {
            $this->getSettingService()->set('registration', $settingWithDefaults);
        }

        return 1;
    }

    protected function generateIndex($step, $page)
    {
        return $step * 1000000 + $page;
    }

    protected function getStepAndPage($index)
    {
        $step = intval($index / 1000000);
        $page = $index % 1000000;

        return array($step, $page);
    }

    protected function isTableExist($table)
    {
        $sql = "SHOW TABLES LIKE '{$table}'";
        $result = $this->getConnection()->fetchAssoc($sql);
        return !empty($result);
    }

    protected function isFieldExist($table, $filedName)
    {
        $sql = "DESCRIBE `{$table}` `{$filedName}`;";
        $result = $this->getConnection()->fetchAssoc($sql);

        return !empty($result);
    }

    protected function isIndexExist($table, $indexName)
    {
        $sql = "show index from `{$table}` where key_name='{$indexName}';";
        $result = $this->getConnection()->fetchAssoc($sql);
        return !empty($result);
    }

    protected function getAIService()
    {
        return $this->createService('AI:AIService');
    }

    /**
     * @return \Codeages\Biz\Framework\Scheduler\Service\SchedulerService
     */
    protected function getSchedulerService()
    {
        return $this->createService('Scheduler:SchedulerService');
    }

    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    /**
     * @return MaterialService
     */
    protected function getMaterialService()
    {
        return $this->createService('Course:MaterialService');
    }

    /**
     * @return \Biz\User\Service\UserService
     */
    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }

    /**
     * @return \Biz\Role\Service\RoleService
     */
    protected function getRoleService()
    {
        return $this->createService('Role:RoleService');
    }

    /**
     * @return \Biz\Role\Dao\RoleDao
     */
    private function getRoleDao()
    {
        return $this->createDao('Role:RoleDao');
    }

    /**
     * @return UploadFileService
     */
    protected function getUploadFileService()
    {
        return $this->createService('File:UploadFileService');
    }

    /**
     * @return ActivityService
     */
    protected function getActivityService()
    {
        return $this->createService('Activity:ActivityService');
    }

    /**
     * @return MaterialService
     */
    protected function getCourseMaterialService()
    {
        return $this->createService('Course:MaterialService');
    }

    /**
     * @return CourseSetService
     */
    protected function getCourseSetService()
    {
        return $this->createService('Course:CourseSetService');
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

    protected function createDao($name)
    {
        return $this->biz->dao($name);
    }

    abstract public function update();

    protected function logger($level, $message)
    {
        $version = \AppBundle\System::VERSION;
        $data = date('Y-m-d H:i:s') . " [{$level}] {$version} " . $message . PHP_EOL;
        if (!file_exists($this->getLoggerFile())) {
            touch($this->getLoggerFile());
        }
        file_put_contents($this->getLoggerFile(), $data, FILE_APPEND);
    }

    private function getLoggerFile()
    {
        return $this->biz['kernel.root_dir'] . '/../app/logs/upgrade.log';
    }

    protected function getAppLogDao()
    {
        return $this->createDao('CloudPlatform:CloudAppLogDao');
    }
}
