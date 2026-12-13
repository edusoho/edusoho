<?php

use Phpmig\Migration\Migration;

class CreateRegistrationModuleTables extends Migration
{
    public function up()
    {
        $db = $this->getContainer()['db'];

        $db->exec("
            CREATE TABLE `registration` (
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

        $db->exec("
            CREATE TABLE `registration_record` (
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
    }

    public function down()
    {
        $db = $this->getContainer()['db'];
        $registrationCount = (int) $db->fetchColumn('SELECT COUNT(*) FROM `registration`');
        $recordCount = (int) $db->fetchColumn('SELECT COUNT(*) FROM `registration_record`');

        if ($registrationCount > 0 || $recordCount > 0) {
            throw new \RuntimeException('Cannot drop registration tables while business data exists.');
        }

        $db->exec('DROP TABLE `registration_record`');
        $db->exec('DROP TABLE `registration`');
    }
}
