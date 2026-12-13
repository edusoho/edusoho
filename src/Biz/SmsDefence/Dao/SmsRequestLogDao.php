<?php

namespace Biz\SmsDefence\Dao;

use Codeages\Biz\Framework\Dao\GeneralDaoInterface;

interface SmsRequestLogDao extends GeneralDaoInterface
{
    public function getLatestByDeviceId($deviceId);

    public function countLatest($time);

    public function countLatestDenied($time);

    public function countLatestSent($time);

    public function countLatestUsed($time);
}
