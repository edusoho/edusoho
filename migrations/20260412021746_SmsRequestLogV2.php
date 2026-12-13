<?php

use Phpmig\Migration\Migration;

class SmsRequestLogV2 extends Migration
{
    /**
     * Do the migration
     */
    public function up()
    {
        $this->getContainer()['db']->exec("
            CREATE TABLE `sms_request_log_v2` (
              `id` int unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
              `scene` varchar(32) DEFAULT NULL COMMENT '短信发送场景',
              `mobile` varchar(11) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT '手机号',
              `ip` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT 'ip',
              `deviceId` char(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT '设备ID',
              `deniedType` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT 'NONE' COMMENT '拦截类型',
              `isDenied` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '是否拦截',
              `fingerprint` varchar(1024) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT '请求指纹',
              `behavior` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT '行为特征',
              `userAgent` varchar(1024) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT '用户代理',
              `sendStatus` varchar(6) NOT NULL DEFAULT 'NONE' COMMENT '发送状态(NONE:未发送,SENT:已发送,ERROR:发送失败)',
              `sendError` varchar(1024) DEFAULT NULL COMMENT '发送失败原因',
              `usedTime` int unsigned NOT NULL DEFAULT '0' COMMENT '短信验证码使用时间(0 表示未使用)',
              `createdTime` int unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
              `updatedTime` int unsigned NOT NULL DEFAULT '0' COMMENT '最后更新时间',
              PRIMARY KEY (`id`),
              KEY `mobile` (`mobile`),
              KEY `ip` (`ip`),
              KEY `createdTime` (`createdTime`),
              KEY `idx_time_device` (`createdTime`,`deviceId`(16)),
              KEY `idx_time_ip` (`createdTime`,`ip`(16))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='短信请求日志表'
        ");
    }

    /**
     * Undo the migration
     */
    public function down()
    {
        $this->getContainer()['db']->exec('
            DROP TABLE `sms_request_log_v2`;
        ');
    }
}
