<?php

namespace Biz\System\Service;

interface IpService
{
    /**
     * 判断IP是否为海外IP
     * @param string $ip IP地址
     * @return bool true为海外IP，false为非海外
     */
    public function isForeignIp($ip);
}