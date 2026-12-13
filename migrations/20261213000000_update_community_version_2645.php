<?php

use Phpmig\Migration\Migration;

class UpdateCommunityVersion2645 extends Migration
{
    public function up()
    {
        $this->getContainer()['db']->exec("UPDATE cloud_app SET version = '26.4.5' WHERE code = 'MAIN' AND version = '25.4.2'");
    }

    public function down()
    {
        $this->getContainer()['db']->exec("UPDATE cloud_app SET version = '25.4.2' WHERE code = 'MAIN' AND version = '26.4.5'");
    }
}
