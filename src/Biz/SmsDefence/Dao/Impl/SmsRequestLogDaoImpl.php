<?php

namespace Biz\SmsDefence\Dao\Impl;

use Biz\SmsDefence\Dao\SmsRequestLogDao;
use Codeages\Biz\Framework\Dao\GeneralDaoImpl;

class SmsRequestLogDaoImpl extends GeneralDaoImpl implements SmsRequestLogDao
{
    protected $table = 'sms_request_log_v2';

    public function getLatestByDeviceId($deviceId)
    {
        $sql = "SELECT * FROM {$this->table} where deviceId=? order by 	createdTime desc limit 1";
        return $this->db()->fetchAssoc($sql, [$deviceId]);
    }

    public function countLatest($time)
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} where createdTime > ?";
        return $this->db()->fetchColumn($sql, [time() - $time]);
    }

    public function countLatestDenied($time)
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} where createdTime > ? AND isDenied = 1";
        return $this->db()->fetchColumn($sql, [time() - $time]);
    }

    public function countLatestSent($time)
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} where createdTime > ? AND sendStatus = 'SENT'";
        return $this->db()->fetchColumn($sql, [time() - $time]);
    }

    public function countLatestUsed($time)
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} where createdTime > ? AND usedTime > 0";
        return $this->db()->fetchColumn($sql, [time() - $time]);
    }

    public function declares()
    {
        return [
            'timestamps' => ['createdTime', 'updatedTime'],
            'orderbys' => ['id', 'createdTime', 'updatedTime'],
            'conditions' => [
                'mobile = :mobile',
                'ip = :ip',
                'deviceId = :deviceId',
                'isDenied = :isDenied',
                'deniedType = :deniedType',
                'createdTime >= :createdTime_GTE',
                'createdTime > :createdTime_GT',
                'createdTime < :createdTime_LT',
            ],
        ];
    }
}
