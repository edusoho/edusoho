<?php

use Phpmig\Migration\Migration;

class AddMyStudentPermissionsToSuperAdmin extends Migration
{
    private $permissions = [
        'admin_v2_my_student_show',
        'admin_v2_my_student_manage',
        'admin_v2_my_student_learn_statistics',
    ];

    public function up()
    {
        $this->updatePermissions(function ($permissions) {
            return array_values(array_unique(array_merge($permissions, $this->permissions)));
        });
    }

    public function down()
    {
        $this->updatePermissions(function ($permissions) {
            return array_values(array_diff($permissions, $this->permissions));
        });
    }

    private function updatePermissions($callback)
    {
        $db = $this->getContainer()['db'];
        $role = $db->fetchAssoc("SELECT id, data_v2 FROM role WHERE code = 'ROLE_SUPER_ADMIN' LIMIT 1");
        if (empty($role)) {
            return;
        }

        $permissions = json_decode($role['data_v2'], true);
        $permissions = is_array($permissions) ? $permissions : [];
        $db->update('role', ['data_v2' => json_encode($callback($permissions))], ['id' => $role['id']]);
    }
}
