<?php

use Phpmig\Migration\Migration;

class ChangeLogV8DataCharacter extends Migration
{
    public function up()
    {
        // 取消日志大表字符集转换，避免重建表导致锁表和升级超时；保留迁移编号。
    }

    public function down()
    {
        // 保留现有字符集，不回退已转换的字段，避免数据损失及再次重建表。
    }
}
