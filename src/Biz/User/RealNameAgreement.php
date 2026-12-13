<?php

namespace Biz\User;

class RealNameAgreement
{
    public static function defaults()
    {
        return ['enabled' => 0, 'title' => '实名认证协议', 'content' => ''];
    }

    public static function normalize(array $agreement)
    {
        $agreement = array_merge(self::defaults(), $agreement);
        $title = trim($agreement['title']);
        $agreement['title'] = '' === $title ? self::defaults()['title'] : $title;

        return $agreement;
    }
}
