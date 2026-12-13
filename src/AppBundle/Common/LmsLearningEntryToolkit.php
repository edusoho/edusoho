<?php

namespace AppBundle\Common;

class LmsLearningEntryToolkit
{
    public static function resolveName(array $lms, array $magic, $locale = 'zh_CN')
    {
        $key = 0 === strpos($locale, 'en') ? 'learning_entry_name_en' : 'learning_entry_name';
        if (array_key_exists($key, $lms)) {
            return self::normalizeName($lms[$key]);
        }

        return 'learning_entry_name' === $key && isset($magic['lms_learning_entry_name'])
            ? self::normalizeName($magic['lms_learning_entry_name']) : '';
    }

    public static function resolveConsoleName(array $lms, $locale = 'zh_CN')
    {
        $key = 0 === strpos($locale, 'en') ? 'console_entry_name_en' : 'console_entry_name';
        if (array_key_exists($key, $lms)) {
            return self::normalizeName($lms[$key]);
        }

        return '';
    }

    public static function normalizeName($value)
    {
        if (!is_string($value)) {
            return '';
        }

        $value = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value);

        return mb_substr($value ?: '', 0, 20, 'UTF-8');
    }
}
