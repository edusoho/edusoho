<?php

namespace Biz\SmsDefence\Service;

interface SmsDefenceService
{
    /**
     * 检查短信的发送请求访问
     *
     * @param $visit
     * @return array 请求日志记录
     */
    public function checkVisit($visit, $options = []): array;

    /**
     * 标记短信发送状态
     * @param $visitId int 请求ID
     * @param $status string SENT / FAILED
     * @param $reason string|null 失败原因
     * @return mixed
     */
    public function markSendStatus($visitId, $status, $error = null);

    public function markUsed($visitId);

    public function statsLatest($time);

    public function searchSmsRequestLog($conditions, $sort, $start, $limit);

    public function searchSmsBlackIpList($conditions, $sort, $start, $limit);

    public function unLockBlackIp($ip);

    public function countSmsRequestLog($conditions);

    public function countSmsBlackIpList($conditions);

    public function getSmsRequestLog($id);
}
