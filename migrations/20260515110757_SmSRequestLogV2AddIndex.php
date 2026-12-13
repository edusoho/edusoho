<?php

use Phpmig\Migration\Migration;

class SmSRequestLogV2AddIndex extends Migration
{
    /**
     * Do the migration
     */
    public function up()
    {
        $biz = $this->getContainer();
        if (!$this->isIndexExist('sms_request_log_v2', 'idx_device_time')) {
            $biz['db']->exec('ALTER TABLE `sms_request_log_v2` ADD INDEX `idx_device_time` (`deviceId`, `createdTime`);');
        }
    }

    /**
     * Undo the migration
     */
    public function down()
    {
        $biz = $this->getContainer();
        if ($this->isIndexExist('sms_request_log_v2', 'idx_device_time')) {
            $biz['db']->exec('ALTER TABLE `sms_request_log_v2` DROP INDEX `idx_device_time`;');
        }

    }

    private function isIndexExist($table, $indexName)
    {
        $sql = "show index from `{$table}` where Key_name='{$indexName}';";
        $result = $this->getContainer()['db']->fetchAssoc($sql);

        return !empty($result);
    }
}
