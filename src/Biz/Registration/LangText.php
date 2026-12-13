<?php

namespace Biz\Registration;

final class LangText
{
    public static function normalize($value)
    {
        if (!is_array($value) || array_diff(array_keys($value), ['zh', 'en'])) {
            throw new \InvalidArgumentException('LangText must contain only zh and en values.');
        }

        $normalized = ['zh' => '', 'en' => ''];
        foreach ($normalized as $language => $text) {
            if (!array_key_exists($language, $value)) {
                continue;
            }
            if (!is_string($value[$language])) {
                throw new \InvalidArgumentException('LangText values must be strings.');
            }
            $normalized[$language] = trim($value[$language]);
        }

        return $normalized;
    }

    public static function isComplete($value)
    {
        $value = self::normalize($value);

        return '' !== $value['zh'] && '' !== $value['en'];
    }

    public static function get($value, $locale)
    {
        $value = self::normalize($value);
        $language = 0 === strpos(strtolower((string) $locale), 'en') ? 'en' : 'zh';

        return '' !== $value[$language] ? $value[$language] : $value['zh'];
    }
}
