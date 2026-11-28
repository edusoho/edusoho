<?php

use Phpmig\Migration\Migration;

class RestoreReleaseVersion extends Migration
{
    public function up()
    {
        $this->getContainer()['db']->exec("UPDATE cloud_app SET version = '25.4.2' WHERE code = 'MAIN' AND version IN ('25.4.2.1', '25.4.2.2')");
    }

    public function down()
    {
        $this->getContainer()['db']->exec("UPDATE cloud_app SET version = '25.4.2.2' WHERE code = 'MAIN' AND version = '25.4.2'");
    }
}
