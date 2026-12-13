<?php

use Phpmig\Migration\Migration;

class ChangeGoodsSummaryCharacter extends Migration
{
    public function up()
    {
        $db = $this->getContainer()['db'];
        $db->exec("
            ALTER TABLE `goods`
            MODIFY COLUMN `summary` LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '商品介绍'
        ");
    }

    public function down()
    {
        $db = $this->getContainer()['db'];
        $db->exec("
            ALTER TABLE `goods`
            MODIFY COLUMN `summary` LONGTEXT CHARACTER SET utf8 COLLATE utf8_general_ci DEFAULT NULL COMMENT '商品介绍'
        ");
    }
}
