<?php

namespace Biz\Registration\Form;

use Biz\Registration\LangText;
use Biz\Registration\RegistrationException;

final class FormSchemaValidator
{
    const MAX_ENABLED_FIELDS = 30;
    const MAX_OPTIONS = 50;

    const CUSTOM_FIELD_TYPES = ['text', 'textarea', 'select', 'radio', 'checkbox', 'date', 'datetime', 'number', 'file'];
    const DOCUMENT_EXTENSIONS = ['pdf', 'doc', 'docx'];
    const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png'];
    const VIDEO_EXTENSIONS = ['mp4', 'mov', 'm4v', 'avi', 'mkv', 'webm', 'mpeg', 'mpg', 'wmv', 'flv', '3gp'];
    const FILE_EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'mp4', 'mov', 'm4v', 'avi', 'mkv', 'webm', 'mpeg', 'mpg', 'wmv', 'flv', '3gp'];

    public function normalize(array $schema, $forPublish = false)
    {
        try {
            return $this->normalizeSchema($schema, $forPublish);
        } catch (\InvalidArgumentException $e) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }
    }

    public function hash(array $schema)
    {
        return hash('sha256', $this->encode($schema));
    }

    public function encode(array $schema)
    {
        $json = json_encode($this->normalize($schema), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (false === $json) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        return $json;
    }

    private function normalizeSchema(array $schema, $forPublish)
    {
        if (['fields'] !== array_keys($schema) || !is_array($schema['fields'])) {
            throw new \InvalidArgumentException('Schema must contain a fields array.');
        }

        $fields = [];
        $keys = [];
        $profileSources = [];
        $labels = ['zh' => [], 'en' => []];
        $enabledCount = 0;
        foreach ($schema['fields'] as $field) {
            $field = $this->normalizeField($field, $forPublish);
            if (isset($keys[$field['key']])) {
                throw new \InvalidArgumentException('Field keys must be unique.');
            }
            $keys[$field['key']] = true;
            if (isset($field['profileSource'])) {
                if (isset($profileSources[$field['profileSource']])) {
                    throw new \InvalidArgumentException('Profile sources must be unique.');
                }
                $profileSources[$field['profileSource']] = true;
            }
            $enabledCount += $field['enabled'] ? 1 : 0;
            $this->assertUniqueLabels($field['label'], $labels);
            $fields[] = $field;
        }

        foreach (DefaultSchemaFactory::baseFields() as $baseField) {
            if (empty($keys[$baseField['key']])) {
                throw new \InvalidArgumentException('All base fields are required.');
            }
        }
        if ($enabledCount > self::MAX_ENABLED_FIELDS) {
            throw new \InvalidArgumentException('Too many enabled fields.');
        }

        return ['fields' => $fields];
    }

    private function normalizeField($field, $forPublish)
    {
        $allowedKeys = ['key', 'scope', 'section', 'profileSource', 'type', 'label', 'required', 'enabled', 'config'];
        if (!is_array($field) || array_diff(array_keys($field), $allowedKeys)) {
            throw new \InvalidArgumentException('Field structure is invalid.');
        }
        foreach (['key', 'scope', 'type', 'label', 'required', 'enabled'] as $requiredKey) {
            if (!array_key_exists($requiredKey, $field)) {
                throw new \InvalidArgumentException('Field value is missing.');
            }
        }
        if (!is_string($field['key']) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $field['key'])) {
            throw new \InvalidArgumentException('Field key is invalid.');
        }
        if (!is_bool($field['required']) || !is_bool($field['enabled'])) {
            throw new \InvalidArgumentException('Field flags must be boolean.');
        }

        $label = LangText::normalize($field['label']);
        if ('' === $label['zh'] && '' === $label['en']) {
            throw new \InvalidArgumentException('Field label is required.');
        }
        if ($forPublish && $field['enabled'] && !LangText::isComplete($label)) {
            throw new \InvalidArgumentException('Published field labels must be complete.');
        }

        $config = isset($field['config']) ? $field['config'] : [];
        if (!is_array($config)) {
            throw new \InvalidArgumentException('Field config must be an array.');
        }

        $section = isset($field['section']) ? $field['section'] : $this->deriveSection($field);
        if (!in_array($section, ['base', 'registration', 'files'], true)) {
            throw new \InvalidArgumentException('Field section is invalid.');
        }

        if ('base' === $field['scope']) {
            $field['section'] = $section;

            return $this->normalizeBaseField($field, $label, $config);
        }
        if ('custom' !== $field['scope'] || $this->isBaseFieldKey($field['key']) || !in_array($field['type'], self::CUSTOM_FIELD_TYPES, true)) {
            throw new \InvalidArgumentException('Custom field is invalid.');
        }

        $profileSource = isset($field['profileSource']) ? $field['profileSource'] : null;
        if (null !== $profileSource) {
            if (!is_string($profileSource) || UserFieldTemplateFactory::getProfileSourceType($profileSource) !== $field['type'] || !in_array($section, ['base', 'registration'], true)) {
                throw new \InvalidArgumentException('Profile field is invalid.');
            }
        } elseif (('file' === $field['type'] && 'files' !== $section) || ('file' !== $field['type'] && 'registration' !== $section)) {
            throw new \InvalidArgumentException('Custom field section is invalid.');
        }

        $normalized = [
            'key' => $field['key'],
            'scope' => 'custom',
            'section' => $section,
            'type' => $field['type'],
            'label' => $label,
            'required' => $field['required'],
            'enabled' => $field['enabled'],
            'config' => $this->normalizeConfig($field['type'], $config, $forPublish && $field['enabled'], $profileSource),
        ];
        if (null !== $profileSource) {
            $normalized['profileSource'] = $profileSource;
        }

        return $normalized;
    }

    private function normalizeBaseField(array $field, array $label, array $config)
    {
        foreach (DefaultSchemaFactory::baseFields() as $baseField) {
            if ($baseField['key'] !== $field['key']) {
                continue;
            }
            if (!isset($field['profileSource']) || $field['profileSource'] !== $baseField['profileSource'] || $field['type'] !== $baseField['type'] || 'base' !== $field['section']) {
                throw new \InvalidArgumentException('Base field definition cannot be changed.');
            }
            if ($label !== $baseField['label'] || $config !== $baseField['config']) {
                throw new \InvalidArgumentException('Base field label and config cannot be changed.');
            }

            return [
                'key' => $field['key'],
                'scope' => 'base',
                'section' => 'base',
                'profileSource' => $field['profileSource'],
                'type' => $field['type'],
                'label' => $label,
                'required' => $field['required'],
                'enabled' => $field['enabled'],
                'config' => $config,
            ];
        }

        throw new \InvalidArgumentException('Unknown base field.');
    }

    private function isBaseFieldKey($key)
    {
        foreach (DefaultSchemaFactory::baseFields() as $baseField) {
            if ($baseField['key'] === $key) {
                return true;
            }
        }

        return false;
    }

    private function deriveSection(array $field)
    {
        if ('base' === $field['scope']) {
            return 'base';
        }

        return 'file' === $field['type'] ? 'files' : 'registration';
    }

    private function normalizeConfig($type, array $config, $forPublish, $profileSource = null)
    {
        if (in_array($type, ['text', 'email'], true)) {
            $this->assertConfigKeys($config, ['maxLength']);

            $maximum = is_string($profileSource) && preg_match('/^varcharField/', $profileSource) ? 1024 : 255;

            return ['maxLength' => $this->integerInRange($config, 'maxLength', 255, 1, $maximum)];
        }
        if ('textarea' === $type) {
            $this->assertConfigKeys($config, ['maxLength']);

            return ['maxLength' => $this->integerInRange($config, 'maxLength', 5000, 1, 5000)];
        }
        if (in_array($type, ['select', 'radio', 'checkbox'], true)) {
            return ['options' => $this->normalizeOptions($config, $forPublish)];
        }
        if (in_array($type, ['date', 'datetime'], true)) {
            if ($config) {
                throw new \InvalidArgumentException('Date field config must be empty.');
            }

            return [];
        }
        if ('number' === $type) {
            return $this->normalizeNumberConfig($config, $profileSource);
        }
        if ('file' === $type) {
            return $this->normalizeFileConfig($config, $forPublish);
        }

        throw new \InvalidArgumentException('Unsupported field type.');
    }

    private function normalizeOptions(array $config, $forPublish)
    {
        if (array_diff(array_keys($config), ['options']) || !isset($config['options']) || !is_array($config['options'])) {
            throw new \InvalidArgumentException('Options config is invalid.');
        }
        if (($forPublish && !$config['options']) || count($config['options']) > self::MAX_OPTIONS) {
            throw new \InvalidArgumentException('Option count is invalid.');
        }

        $options = [];
        $values = [];
        $labels = ['zh' => [], 'en' => []];
        foreach ($config['options'] as $option) {
            if (!is_array($option) || array_diff(array_keys($option), ['value', 'label']) || !isset($option['value'], $option['label'])) {
                throw new \InvalidArgumentException('Option is invalid.');
            }
            if (!is_string($option['value']) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $option['value']) || isset($values[$option['value']])) {
                throw new \InvalidArgumentException('Option value is invalid.');
            }
            $label = LangText::normalize($option['label']);
            if ('' === $label['zh'] && '' === $label['en']) {
                throw new \InvalidArgumentException('Option label is required.');
            }
            if ($forPublish && !LangText::isComplete($label)) {
                throw new \InvalidArgumentException('Published option labels must be complete.');
            }
            $this->assertUniqueLabels($label, $labels);
            $values[$option['value']] = true;
            $options[] = ['value' => $option['value'], 'label' => $label];
        }

        return $options;
    }

    private function normalizeNumberConfig(array $config, $profileSource = null)
    {
        if (array_diff(array_keys($config), ['min', 'max', 'integerOnly'])) {
            throw new \InvalidArgumentException('Number config is invalid.');
        }
        $normalized = [];
        foreach (['min', 'max'] as $key) {
            if (!array_key_exists($key, $config)) {
                continue;
            }
            if (!is_numeric($config[$key]) || !is_finite((float) $config[$key])) {
                throw new \InvalidArgumentException('Number limit is invalid.');
            }
            $normalized[$key] = (float) $config[$key];
        }
        if (isset($normalized['min'], $normalized['max']) && $normalized['min'] > $normalized['max']) {
            throw new \InvalidArgumentException('Number range is invalid.');
        }
        if (array_key_exists('integerOnly', $config)) {
            if (!is_bool($config['integerOnly'])) {
                throw new \InvalidArgumentException('Number step is invalid.');
            }
            $normalized['integerOnly'] = $config['integerOnly'];
        }
        if (UserFieldTemplateFactory::isIntegerProfileSource($profileSource) && empty($normalized['integerOnly'])) {
            throw new \InvalidArgumentException('Integer profile field must only accept integers.');
        }

        return $normalized;
    }

    private function normalizeFileConfig(array $config, $forPublish)
    {
        $allowedKeys = ['accept', 'maxFiles', 'maxSizeMb', 'maxVideoSizeMb'];
        if (array_diff(array_keys($config), $allowedKeys) || !isset($config['accept']) || !is_array($config['accept'])) {
            throw new \InvalidArgumentException('File config is invalid.');
        }

        foreach ($config['accept'] as $extension) {
            if (!is_string($extension)) {
                throw new \InvalidArgumentException('File extension must be a string.');
            }
        }
        $configuredExtensions = array_values(array_unique(array_map('strtolower', $config['accept'])));
        if (($forPublish && !$configuredExtensions) || array_diff($configuredExtensions, self::FILE_EXTENSIONS)) {
            throw new \InvalidArgumentException('File extensions are invalid.');
        }
        $accept = [];
        foreach ([self::DOCUMENT_EXTENSIONS, self::IMAGE_EXTENSIONS, self::VIDEO_EXTENSIONS] as $extensions) {
            if (array_intersect($configuredExtensions, $extensions)) {
                $accept = array_merge($accept, $extensions);
            }
        }
        sort($accept);
        $normalized = ['accept' => $accept, 'maxFiles' => $this->integerInRange($config, 'maxFiles', 1, 1, 1)];
        if (array_diff($accept, self::VIDEO_EXTENSIONS)) {
            $normalized['maxSizeMb'] = $this->integerInRange($config, 'maxSizeMb', 10, 1, 50);
        }
        if (array_intersect($accept, self::VIDEO_EXTENSIONS)) {
            $normalized['maxVideoSizeMb'] = $this->integerInRange($config, 'maxVideoSizeMb', 200, 1, 2048);
        }

        return $normalized;
    }

    private function integerInRange(array $config, $key, $default, $min, $max)
    {
        $value = array_key_exists($key, $config) ? $config[$key] : $default;
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new \InvalidArgumentException('Integer config is invalid.');
        }

        return $value;
    }

    private function assertConfigKeys(array $config, array $allowedKeys)
    {
        if (array_diff(array_keys($config), $allowedKeys)) {
            throw new \InvalidArgumentException('Field config contains unknown values.');
        }
    }

    private function assertUniqueLabels(array $label, array & $labels)
    {
        foreach (['zh', 'en'] as $language) {
            if ('' === $label[$language]) {
                continue;
            }
            $normalized = mb_strtolower($label[$language], 'UTF-8');
            if (isset($labels[$language][$normalized])) {
                throw new \InvalidArgumentException('Labels must be unique.');
            }
            $labels[$language][$normalized] = true;
        }
    }
}
