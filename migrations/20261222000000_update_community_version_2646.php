<?php

use Phpmig\Migration\Migration;

class UpdateCommunityVersion2646 extends Migration
{
    public function up()
    {
        $this->getContainer()['db']->exec("UPDATE cloud_app SET version = '26.4.6' WHERE code = 'MAIN' AND version = '26.4.5'");
    }

    public function down()
    {
        $this->getContainer()['db']->exec("UPDATE cloud_app SET version = '26.4.5' WHERE code = 'MAIN' AND version = '26.4.6'");
    }
}
