<?php

namespace Biz\Registration\Form;

final class UserFieldTemplateFactory
{
    const DEFAULT_FIELDS = [
        'email' => ['邮箱地址', 'Email', 'email', ['maxLength' => 255]],
        'truename' => ['真实姓名', 'Real name', 'text', ['maxLength' => 255]],
        'mobile' => ['手机号码', 'Mobile', 'text', ['maxLength' => 32]],
        'qq' => ['QQ', 'QQ', 'text', ['maxLength' => 32]],
        'company' => ['公司', 'Company', 'text', ['maxLength' => 255]],
        'idcard' => ['身份证号码', 'ID', 'text', ['maxLength' => 51]],
        'gender' => ['性别', 'Gender', 'select', ['options' => [
            ['value' => 'male', 'label' => ['zh' => '男', 'en' => 'Male']],
            ['value' => 'female', 'label' => ['zh' => '女', 'en' => 'Female']],
            ['value' => 'secret', 'label' => ['zh' => '保密', 'en' => 'Secret']],
        ]]],
        'job' => ['职业', 'Job', 'text', ['maxLength' => 255]],
        'weibo' => ['微博', 'Weibo', 'text', ['maxLength' => 255]],
        'weixin' => ['微信', 'Weixin', 'text', ['maxLength' => 255]],
    ];

    public function create(array $customFields, array $profileFieldMap = [])
    {
        $result = ['default' => [], 'custom' => []];
        foreach (self::DEFAULT_FIELDS as $source => $definition) {
            $result['default'][] = $this->createItem($source, $definition[0], $definition[1], $definition[2], $definition[3]);
        }

        foreach ($customFields as $customField) {
            $source = isset($customField['fieldName']) ? $customField['fieldName'] : '';
            $type = self::getProfileSourceType($source);
            if (!$type) {
                continue;
            }
            $title = trim(isset($customField['title']) ? (string) $customField['title'] : '');
            if ('' === $title) {
                continue;
            }
            $config = $this->createCustomConfig($source, isset($customField['detail']) ? $customField['detail'] : []);
            if ('select' === $type && !$config['options']) {
                continue;
            }
            $item = $this->createItem($source, $title, $title, $type, $config);
            $aliases = $this->findProfileSourceAliases($source, $title, $type, $profileFieldMap);
            if ($aliases) {
                $item['profileSourceAliases'] = $aliases;
            }
            $result['custom'][] = $item;
        }

        return $result;
    }

    public static function getProfileSourceType($source)
    {
        if (isset(self::DEFAULT_FIELDS[$source])) {
            return self::DEFAULT_FIELDS[$source][2];
        }
        if (preg_match('/^varcharField(?:10|[1-9])$/', $source)) {
            return 'text';
        }
        if (preg_match('/^textField(?:10|[1-9])$/', $source)) {
            return 'textarea';
        }
        if (preg_match('/^(?:intField|floatField)[1-5]$/', $source)) {
            return 'number';
        }
        if (preg_match('/^dateField[1-5]$/', $source)) {
            return 'date';
        }
        if (preg_match('/^selectField[1-5]$/', $source)) {
            return 'select';
        }

        return null;
    }

    public static function isIntegerProfileSource($source)
    {
        return is_string($source) && (bool) preg_match('/^intField[1-5]$/', $source);
    }

    private function createItem($source, $zh, $en, $type, array $config)
    {
        return [
            'profileSource' => $source,
            'field' => [
                'key' => 'profile_'.strtolower($source),
                'scope' => 'custom',
                'section' => 'registration',
                'profileSource' => $source,
                'type' => $type,
                'label' => ['zh' => $zh, 'en' => $en],
                'required' => false,
                'enabled' => true,
                'config' => $config,
            ],
        ];
    }

    private function createCustomConfig($source, $detail)
    {
        if (preg_match('/^varcharField/', $source)) {
            return ['maxLength' => 1024];
        }
        if (preg_match('/^textField/', $source)) {
            return ['maxLength' => 5000];
        }
        if (preg_match('/^intField/', $source)) {
            return ['min' => -999999999, 'max' => 999999999, 'integerOnly' => true];
        }
        if (preg_match('/^floatField/', $source)) {
            return ['min' => -99999999.99, 'max' => 99999999.99];
        }
        if (preg_match('/^selectField/', $source)) {
            return ['options' => $this->createOptions($detail)];
        }

        return [];
    }

    private function findProfileSourceAliases($source, $title, $type, array $profileFieldMap)
    {
        $aliases = [];
        foreach ($profileFieldMap as $alias => $mappedSource) {
            if (is_string($alias) && is_string($mappedSource) && $source === $mappedSource) {
                $aliases[] = $alias;
            }
        }
        foreach (DefaultSchemaFactory::baseFields() as $field) {
            if ($field['type'] !== $type || null !== self::getProfileSourceType($field['profileSource'])) {
                continue;
            }
            $mappedSource = isset($profileFieldMap[$field['profileSource']]) && is_string($profileFieldMap[$field['profileSource']])
                ? $profileFieldMap[$field['profileSource']]
                : '';
            if ('' !== $mappedSource) {
                continue;
            }
            if (in_array($title, array_values($field['label']), true)) {
                $aliases[] = $field['profileSource'];
            }
        }

        return array_values(array_unique($aliases));
    }

    private function createOptions($detail)
    {
        if (is_string($detail)) {
            $decoded = json_decode($detail, true);
            $detail = is_array($decoded) ? $decoded : preg_split('/\r\n|\r|\n/', $detail);
        }
        if (!is_array($detail)) {
            return [];
        }

        $options = [];
        $labels = [];
        foreach ($detail as $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $label = trim((string) $value);
            if ('' === $label || isset($labels[$label])) {
                continue;
            }
            $labels[$label] = true;
            $options[] = [
                'value' => 'option_'.(count($options) + 1),
                'label' => ['zh' => $label, 'en' => $label],
            ];
        }

        return $options;
    }
}
