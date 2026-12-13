<?php

use Phpmig\Migration\Migration;

class ChangeRichTextTablesCharacter extends Migration
{
    private $columns = [
        'activity' => [
            'content' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '活动描述'",
            'remark' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '正文'",
        ],
        'announcement' => [
            'content' => "TEXT %charset% %collation% NOT NULL COMMENT '公告内容'",
        ],
        'batch_notification' => [
            'content' => "TEXT %charset% %collation% NOT NULL COMMENT '通知内容'",
        ],
        'biz_assessment' => [
            'description' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '试卷说明'",
        ],
        'certificate' => [
            'description' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '证书描述'",
        ],
        'classroom' => [
            'about' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '简介'",
        ],
        'content' => [],
        'course_note' => [
            'content' => "TEXT %charset% %collation% NOT NULL COMMENT '笔记内容'",
        ],
        'course_set_v8' => [
            'summary' => 'LONGTEXT %charset% %collation% DEFAULT NULL',
        ],
        'course_v8' => [
            'summary' => 'TEXT %charset% %collation% DEFAULT NULL',
        ],
        'course_thread' => [
            'content' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '话题内容'",
        ],
        'course_thread_post' => [
            'content' => "TEXT %charset% %collation% NOT NULL COMMENT '正文'",
        ],
        'groups' => [
            'about' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '小组介绍'",
        ],
        'groups_thread' => [
            'content' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '话题内容'",
        ],
        'groups_thread_post' => [
            'content' => "TEXT %charset% %collation% NOT NULL COMMENT '回复内容'",
        ],
        'open_course' => [
            'about' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '简介'",
        ],
        'thread' => [
            'content' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '内容'",
        ],
        'thread_post' => [
            'content' => "TEXT %charset% %collation% NOT NULL COMMENT '内容'",
        ],
        'user_profile' => [
            'about' => "TEXT %charset% %collation% DEFAULT NULL COMMENT '自我介绍'",
        ],
    ];

    public function up()
    {
        $this->changeCharacterSet('utf8mb4', 'utf8mb4_unicode_ci');
    }

    public function down()
    {
        $this->changeCharacterSet('utf8', 'utf8_general_ci');
    }

    private function changeCharacterSet($characterSet, $collation)
    {
        $db = $this->getContainer()['db'];

        foreach ($this->columns as $table => $columns) {
            if ('content' === $table) {
                $db->exec("ALTER TABLE `{$table}` CONVERT TO CHARACTER SET {$characterSet} COLLATE {$collation}");
                continue;
            }

            $clauses = [];
            foreach ($columns as $column => $definition) {
                $definition = strtr($definition, [
                    '%charset%' => "CHARACTER SET {$characterSet}",
                    '%collation%' => "COLLATE {$collation}",
                ]);
                $clauses[] = "MODIFY COLUMN `{$column}` {$definition}";
            }

            $db->exec("ALTER TABLE `{$table}` ".implode(",\n", $clauses));
        }
    }
}
