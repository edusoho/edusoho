<?php

use Phpmig\Migration\Migration;

class CreateUserAssociatedStaff extends Migration
{
    private $permissions = [
        'admin_v2_my_student_show',
        'admin_v2_my_student_manage',
        'admin_v2_my_student_learn_statistics',
    ];

    public function up()
    {
        $db = $this->getContainer()['db'];
        $db->exec("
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

        $role = $db->fetchAssoc("SELECT id, data_v2 FROM role WHERE code = 'ROLE_ADMIN' LIMIT 1");
        if (empty($role)) {
            return;
        }

        $permissions = json_decode($role['data_v2'], true);
        $permissions = is_array($permissions) ? $permissions : [];
        $permissions = array_values(array_unique(array_merge($permissions, $this->permissions)));
        $db->update('role', ['data_v2' => json_encode($permissions)], ['id' => $role['id']]);
    }

    public function down()
    {
        $db = $this->getContainer()['db'];
        $count = (int) $db->fetchColumn('SELECT COUNT(*) FROM `user_associated_staff`');
        if ($count > 0) {
            throw new \RuntimeException('Cannot drop user_associated_staff while business data exists.');
        }

        $role = $db->fetchAssoc("SELECT id, data_v2 FROM role WHERE code = 'ROLE_ADMIN' LIMIT 1");
        if (!empty($role)) {
            $permissions = json_decode($role['data_v2'], true);
            $permissions = is_array($permissions) ? $permissions : [];
            $permissions = array_values(array_diff($permissions, $this->permissions));
            $db->update('role', ['data_v2' => json_encode($permissions)], ['id' => $role['id']]);
        }

        $db->exec('DROP TABLE IF EXISTS `user_associated_staff`');
    }
}
