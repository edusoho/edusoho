<?php

namespace Biz\Registration\Form;

final class DefaultSchemaFactory
{
    public function create()
    {
        return ['fields' => self::baseFields()];
    }

    public static function baseFields()
    {
        return [
            self::baseField('name', 'truename', 'text', '姓名', 'Name', ['maxLength' => 100]),
            self::baseField('nationality', 'nationality', 'text', '国籍', 'Nationality', ['maxLength' => 100]),
            self::baseField('email', 'email', 'email', '邮箱', 'Email', ['maxLength' => 255]),
            self::baseField('school', 'school', 'text', '学校', 'School', ['maxLength' => 255]),
        ];
    }

    private static function baseField($key, $profileSource, $type, $zh, $en, array $config)
    {
        return [
            'key' => $key,
            'scope' => 'base',
            'section' => 'base',
            'profileSource' => $profileSource,
            'type' => $type,
            'label' => ['zh' => $zh, 'en' => $en],
            'required' => true,
            'enabled' => true,
            'config' => $config,
        ];
    }
}
