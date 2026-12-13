<?php

namespace Biz\SmsDefence\Support;

class DeviceIdManager {
    private $_VERSION = '1';
    private $_CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    /**
     * 生成 20 位 ID
     * 结构：1位版本(E) + 6位日期(YYMMDD) + 10位随机数 + 3位校验位
     */
    public function generate() {
        // 1. 获取原样日期 YYMMDD
        $datePart = date('ymd');

        // 2. 生成 10 位随机字符串
        $randomPart = '';
        $charLen = strlen($this->_CHARS);
        for ($i = 0; $i < 10; $i++) {
            $randomPart .= $this->_CHARS[rand(0, $charLen - 1)];
        }

        // 3. 拼接前缀 (1 + 6 + 10 = 17位)
        $idPrefix = $this->_VERSION . $datePart . $randomPart;

        // 4. 计算并拼接 3 位校验位
        return $idPrefix . $this->_calculateChecksum($idPrefix);
    }

    /**
     * 校验 ID 合法性
     */
    public function validate($id) {
        if (!$id || strlen($id) !== 20) {
            return false;
        }

        // 检查版本号
        if (substr($id, 0, 1) !== $this->_VERSION) {
            return false;
        }

        $idPrefix = substr($id, 0, 17);
        $originalChecksum = substr($id, 17, 3);

        return $this->_calculateChecksum($idPrefix) === $originalChecksum;
    }

    /**
     * 核心校验算法 (与 JS 版本严格一致)
     */
    private function _calculateChecksum($payload) {
        $s1 = 0;
        $s2 = 0;
        $s3 = 0;
        $n = strlen($this->_CHARS);
        $payloadLen = strlen($payload);

        for ($i = 0; $i < $payloadLen; $i++) {
            $char = $payload[$i];
            $charIndex = strpos($this->_CHARS, $char);

            // 逻辑对齐 JS：如果在 CHARS 中找不到，取 ASCII 码
            $val = ($charIndex === false) ? ord($char) : $charIndex;
            $weight = $i + 1;

            $s1 = ($s1 + $val * $weight) % $n;
            $s2 = ($s2 ^ ($val + $weight)) % $n;
            $s3 = ($s3 + $s1 + $s2) % $n;
        }

        return $this->_CHARS[$s1] . $this->_CHARS[$s2] . $this->_CHARS[$s3];
    }
}