<?php

namespace AppBundle\Common;

class UserToolkit
{
    public static function isEmailGeneratedBySystem($email)
    {
        return (bool) preg_match('/^user_[a-z0-9]{9}@edusoho\.net$/', $email);
    }

    public static function getEmailLoginUrl($email)
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $loginUrls = [
            'qq.com' => 'https://mail.qq.com',
            'vip.qq.com' => 'https://mail.qq.com',
            'foxmail.com' => 'https://mail.qq.com',
            '163.com' => 'https://mail.163.com',
            'vip.163.com' => 'https://vip.163.com',
            '126.com' => 'https://mail.126.com',
            '188.com' => 'https://www.188.com',
            'yeah.net' => 'https://mail.yeah.net',
            '139.com' => 'https://mail.10086.cn',
            'sina.com' => 'https://mail.sina.com.cn',
            'sina.cn' => 'https://mail.sina.com.cn',
            'vip.sina.com' => 'https://vip.sina.com.cn',
            'gmail.com' => 'https://mail.google.com',
            'hotmail.com' => 'https://outlook.live.com',
            'outlook.com' => 'https://outlook.live.com',
            'live.com' => 'https://outlook.live.com',
            'msn.com' => 'https://outlook.live.com',
        ];
        $domain = strtolower(substr(strrchr($email, '@'), 1));

        return $loginUrls[$domain] ?? null;
    }

    public static function isGenderDefault($gender)
    {
        return 'secret' == $gender;
    }
}
