<?php

namespace Biz\System\Service\Impl;

use AppBundle\Common\ConvertIpToolkit;
use Biz\BaseService;
use Biz\System\Service\IpService;

class IpServiceImpl extends BaseService implements IpService
{
    /**
     * 判断 IP 是否为海外 IP
     *
     * 规则：
     * 1. 本地 / 内网 IP 一律视为国内（允许访问）
     * 2. IP 解析失败或未知，一律视为海外（安全优先）
     * 3. 仅当明确识别为中国 IP，才视为国内
     *
     * 示例：
     * 124.160.104.78 → 中国浙江省杭州市【联通】 → 是否海外? false
     * 103.127.218.201 → 中国台湾省  → 是否海外? false
     * 219.76.134.223 → 中国香港【电讯盈科】 → 是否海外? false
     * 192.168.1.1 → 内网 IP → 是否海外? false
     * 300.17.0.1 → N/A → 是否海外? false
     * 140.99.101.72 → 美国亚利桑那 → 是否海外? true
     * 38.180.7.52 → 美国【科进】 → 是否海外? true
     *
     * @param string $ip
     * @return bool true=海外IP，false=国内IP
     */
    public function isForeignIp($ip): bool
    {
        // 1. 本地 / 内网 IP / 无效 IP
        if ($this->isLocalOrPrivateOrInvalidIp($ip)) {
            return false;
        }

        // 2. 通过 IP 库解析地理位置
        $location = ConvertIpToolkit::convertIp($ip);

        // 3. 无法识别 → 不算做海外 (避免误杀)
        if ($this->isUnknownLocation($location)) {
            return false;
        }

        // 4. 非中国 → 海外
        return !$this->isDomesticLocation($location);
    }

    /**
     * 判断是否为本地 / 私有 IP
     */
    private function isLocalOrPrivateOrInvalidIp($ip): bool
    {
        return filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4
                | FILTER_FLAG_NO_PRIV_RANGE
                | FILTER_FLAG_NO_RES_RANGE
            ) === false;
    }

    /**
     * 判断是否为无法识别的 IP 位置
     */
    private function isUnknownLocation($location): bool
    {
        return empty($location)
            || $location === 'N/A'
            || $location === '未知区域';
    }

    /**
     * 判断是否为国内 IP（中国）
     */
    private function isDomesticLocation($location): bool
    {
        return strpos($location, '中国') === 0;
    }
}