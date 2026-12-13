<?php

namespace Biz\SmsDefence\Support;

use AppBundle\Common\EncryptionToolkit;

class FingerprintParser
{
    /**
     * 解析指纹
     *
     * 指纹由三部分组成`{算法位}.{设备ID}.{行为指纹}`
     *
     * 解析成功，返回: ["status" => "OK", "deviceId" => "...", "behavior" => "..."]
     *
     * 解析失败，返回：["status" => "ERROR_CODE"]
     *
     * ERROR_CODE 错误码有：
     *   * ERROR_FINGERPRINT: 非法的指纹，即不能分割成三部分
     *   * ERROR_ALGORITHM：非法的算法位
     *   * ERROR_DEVICE_ID：非法的设备 ID
     *   * ERROR_BEHAVIOR：非法的行为指纹
     *
     * @param $fingerprint
     * @return array 返回值
     */
    public static function parse($fingerprint) {

        $parts = explode('.', $fingerprint);
        if (empty($parts) || count($parts) != 3) {
            return ['status' => 'ERROR_FINGERPRINT'];
        }

        $algorithm = $parts[0] ?? null;
        $deviceId  = $parts[1] ?? null;
        $behavior  = $parts[2] ?? null;

        if ($algorithm !== '1') {
            return ['status' => 'ERROR_ALGORITHM', 'deviceId' => $deviceId, 'behavior' => $behavior];
        }

        $deviceManager = new DeviceIdManager();
        if (!$deviceManager->validate($deviceId)) {
            return ['status' => 'ERROR_DEVICE_ID', 'deviceId' => $deviceId, 'behavior' => $behavior];
        }

        $v1Secret = "x7t0B51WzIuP";
        $behavior = EncryptionToolkit::XXTEADecrypt(base64_decode($behavior), $v1Secret);
        if (!self::validateBehaviour($behavior)) {
            return ['status' => 'ERROR_BEHAVIOR', 'deviceId' => $deviceId, 'behavior' => $behavior];
        }

        return ['status' => 'OK', 'deviceId' => $deviceId, 'behavior' => $behavior];
    }

    /**
     * 校验行为指纹字符串，即"x,y"坐标点
     *
     * @param $behaviour
     * @return bool
     */
    private static function validateBehaviour($behaviour): bool {
        if (empty($behaviour)) {
            return false;
        }
        // 支持负数坐标
        if (!preg_match('/^-?\d+,-?\d+$/', $behaviour)) {
            return false;
        }
        return true;
    }
}