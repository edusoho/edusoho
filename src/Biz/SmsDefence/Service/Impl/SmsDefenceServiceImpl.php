<?php

namespace Biz\SmsDefence\Service\Impl;

use Biz\BaseService;
use Biz\Common\CommonException;
use Biz\SmsDefence\Dao\SmsBlackListDao;
use Biz\SmsDefence\Dao\SmsRequestLogDao;
use Biz\SmsDefence\Service\SmsDefenceService;
use Biz\SmsDefence\Support\FingerprintParser;
use Biz\System\Service\SettingService;
use Biz\System\SettingNames;

class SmsDefenceServiceImpl extends BaseService implements SmsDefenceService
{
    public function checkVisit($visit, $options = []): array
    {
        $defaultOptions = ['checkFingerprint' => true];
        $options = array_merge($defaultOptions, $options);

        $settings = $this->getSettingService()->get(SettingNames::SMS_DEFENCE, []);
        $enabled = isset($settings['enabled']) && $settings['enabled'] == '1';
        $ipBlacklistEnabled = isset($settings['enabled_ip_blacklist']) && $settings['enabled_ip_blacklist'] == '1';
        $behaviorEnabled = isset($settings['enabled_behavior']) && $settings['enabled_behavior'] == '1';
        $device60minLimitCount = isset($settings['device_60min_limit']) ? (int)$settings['device_60min_limit'] : 10;
        $ip5minLimitCount = isset($settings['ip_5min_limit']) ? (int)$settings['ip_5min_limit'] : 20;
        $ip60minLimitCount = isset($settings['ip_60min_limit']) ? (int)$settings['ip_60min_limit']: 100;

        $log = [];
        $log['scene'] = $visit['scene'] ?? null;
        $log['fingerprint'] = $visit['fingerprint'] ?? null;
        $log['ip'] = $visit['ip'] ?? null;
        $log['mobile'] = $visit['mobile'] ?? null;
        $log['userAgent'] = $visit['userAgent'] ?? null;
        $log['isDenied'] = $enabled ? 1 : 0;
        $log['sendStatus'] = 'NONE';

        $fp = FingerprintParser::parse($log['fingerprint']);
        $log['deviceId'] = $fp['deviceId'] ?? null;
        $log['behavior'] = $fp['behavior'] ?? null;

        if ($options['checkFingerprint'] && $fp['status'] !== 'OK') {
            $log['deniedType'] = $fp['status'];
            $log = $this->getSmsRequestLogDao()->create($log);
            if ($ipBlacklistEnabled) {
                $this->addBlackIpList($visit['ip']);
            }
            return $log;
        }

        if ($ipBlacklistEnabled) {
            $blackIp = $this->getSmsBlackListDao()->getLatestIp($log['ip']);
            if ($blackIp && $blackIp['expire_time'] > time()) {
                $log['deniedType'] = 'IP_IN_BLACKLIST';
                return $this->getSmsRequestLogDao()->create($log);
            }
        }

        $deviceCount = $this->getSmsRequestLogDao()->count(['deviceId' => $log['deviceId'], 'createdTime_GTE' => time() - 3600]);
        if ($deviceCount > $device60minLimitCount) {
            $log['deniedType'] = 'DEVICE_60MIN_LIMITED';
            return $this->getSmsRequestLogDao()->create($log);
        }

        if ($options['checkFingerprint'] && $behaviorEnabled) {
            $lastLog = $this->getSmsRequestLogDao()->getLatestByDeviceId($log['deviceId']);
            if ($lastLog && $lastLog['behavior'] == $log['behavior']) {
                $log['deniedType'] = 'BEHAVIOR_SUSPICIOUS';
                return $this->getSmsRequestLogDao()->create($log);
            }
        }

        $ipCount = $this->getSmsRequestLogDao()->count(['ip' => $log['ip'], 'createdTime_GTE' => time() - 300]);
        if ($ipCount > $ip5minLimitCount) {
            $log['deniedType'] = 'IP_5MIN_LIMITED';
            return $this->getSmsRequestLogDao()->create($log);
        }

        $ipCount = $this->getSmsRequestLogDao()->count(['ip' => $log['ip'], 'createdTime_GTE' => time() - 3600]);
        if ($ipCount > $ip60minLimitCount) {
            $log['deniedType'] = 'IP_60MIN_LIMITED';
            return $this->getSmsRequestLogDao()->create($log);
        }

        $log['isDenied'] = 0;
        $log['deniedType'] = 'NONE';
        return $this->getSmsRequestLogDao()->create($log);
    }

    public function markSendStatus($visitId, $status, $error = null)
    {
        $this->getSmsRequestLogDao()->update($visitId, ['sendStatus' => $status, 'sendError' => $error]);
    }

    public function markUsed($visitId)
    {
        $this->getSmsRequestLogDao()->update($visitId, ['usedTime' => time()]);
    }

    public function statsLatest($time)
    {
        $stats = [
            'totalCount' => $this->getSmsRequestLogDao()->countLatest($time),
            'deniedCount' => $this->getSmsRequestLogDao()->countLatestDenied($time),
            'sentCount' => $this->getSmsRequestLogDao()->countLatestSent($time),
            'usedCount' => $this->getSmsRequestLogDao()->countLatestUsed($time),
        ];
        return $stats;
    }

    protected function addBlackIpList($ip)
    {
        if (empty($ip)) {
            return ;
        }
        $blackIp = $this->getSmsBlackListDao()->getLatestIp($ip);
        if (empty($blackIp)) {
            $this->getSmsBlackListDao()->create(['ip' => $ip, 'expire_time' => time() + 24 * 3600]);
            return;
        }
        $this->getSmsBlackListDao()->update($blackIp['id'], ['expire_time' => time() + 24 * 3600]);
    }

    public function searchSmsRequestLog($conditions, $sort, $start, $limit)
    {

        if (!empty($conditions['startDateTime'])) {
            $conditions['createdTime_GT'] = strtotime($conditions['startDateTime']);
        }
        if (!empty($conditions['endDateTime'])) {
            $conditions['createdTime_LT'] = strtotime($conditions['endDateTime']);
        }

        if (isset($conditions['isDenied']) && $conditions['isDenied'] === 'yes') {
            $conditions['isDenied'] = 1;
        } else if (isset($conditions['isDenied']) && $conditions['isDenied'] === 'no') {
            $conditions['isDenied'] = 0;
        }

        if (!is_array($sort)) {
            switch ($sort) {
                case 'created':
                    $sort = array('id' => 'DESC');
                    break;
                case 'createdByAsc':
                    $sort = array('id' => 'ASC');
                    break;
                default:
                    $this->createNewException(CommonException::ERROR_PARAMETER);
                    break;
            }
        }
        return $this->getSmsRequestLogDao()->search($conditions, $sort, $start, $limit);
    }

    public function searchSmsBlackIpList($conditions, $sort, $start, $limit)
    {
        if (!is_array($sort)) {
            switch ($sort) {
                case 'created':
                    $sort = array('id' => 'DESC');
                    break;
                case 'createdByAsc':
                    $sort = array('id' => 'ASC');
                    break;
                default:
                    $this->createNewException(CommonException::ERROR_PARAMETER);
                    break;
            }
        }
        return $this->getSmsBlackListDao()->search($conditions, $sort, $start, $limit);
    }

    public function unLockBlackIp($id)
    {
        if (empty($id)) {
            return array();
        }
        $this->getSmsBlackListDao()->delete($id);

        return true;
    }

    public function countSmsRequestLog($conditions)
    {
        return $this->getSmsRequestLogDao()->count($conditions);
    }

    public function countSmsBlackIpList($conditions)
    {
        return $this->getSmsBlackListDao()->count($conditions);
    }

    public function getSmsRequestLog($id)
    {
        if (empty($id)) {
            return array();
        }
        return $this->getSmsRequestLogDao()->get($id);
    }

    /**
     * @return SmsRequestLogDao
     */
    protected function getSmsRequestLogDao()
    {
        return $this->createDao('SmsDefence:SmsRequestLogDao');
    }

    /**
     * @return SmsBlackListDao
     */
    protected function getSmsBlackListDao()
    {
        return $this->createDao('SmsDefence:SmsBlackListDao');
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }
}
