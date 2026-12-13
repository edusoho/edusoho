<?php

namespace Biz\Registration\Form;

use Biz\Registration\RegistrationException;

final class SubmissionValidator
{
    public function validateAndNormalize(array $schema, $expectedSchemaHash, array $submission)
    {
        $requiredKeys = ['schemaHash', 'values', 'files', 'consent'];
        if (array_diff(array_keys($submission), $requiredKeys)
            || array_diff($requiredKeys, array_keys($submission))
            || true !== $submission['consent']) {
            if (array_key_exists('consent', $submission) && true !== $submission['consent']) {
                throw RegistrationException::CONSENT_REQUIRED();
            }
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }
        if (!is_string($submission['schemaHash']) || !hash_equals($expectedSchemaHash, $submission['schemaHash'])) {
            throw RegistrationException::FORM_SCHEMA_CHANGED();
        }
        if (!is_array($submission['values']) || !is_array($submission['files'])) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        $fields = $this->indexEnabledFields($schema);
        $values = [];
        foreach ($submission['values'] as $key => $value) {
            if (!isset($fields[$key]) || 'file' === $fields[$key]['type']) {
                throw RegistrationException::FORM_VALIDATION_FAILED();
            }
            if (!$fields[$key]['required'] && (null === $value || '' === $value || [] === $value)) {
                continue;
            }
            $values[$key] = $this->normalizeValue($fields[$key], $value);
        }

        $files = [];
        foreach ($submission['files'] as $key => $fileId) {
            if (!isset($fields[$key]) || 'file' !== $fields[$key]['type'] || !is_int($fileId) || $fileId <= 0) {
                throw RegistrationException::FORM_VALIDATION_FAILED();
            }
            $files[$key] = $fileId;
        }
        if (count($files) !== count(array_unique(array_values($files)))) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        foreach ($fields as $key => $field) {
            if (!$field['required']) {
                continue;
            }
            if ('file' === $field['type']) {
                if (!isset($files[$key])) {
                    throw RegistrationException::FORM_VALIDATION_FAILED();
                }
            } elseif (!array_key_exists($key, $values) || $this->isEmpty($values[$key])) {
                throw RegistrationException::FORM_VALIDATION_FAILED();
            }
        }

        return ['values' => $values, 'files' => $files];
    }

    private function indexEnabledFields(array $schema)
    {
        if (!isset($schema['fields']) || !is_array($schema['fields'])) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        $fields = [];
        foreach ($schema['fields'] as $field) {
            if (!empty($field['enabled'])) {
                $fields[$field['key']] = $field;
            }
        }

        return $fields;
    }

    private function normalizeValue(array $field, $value)
    {
        switch ($field['type']) {
            case 'text':
            case 'email':
            case 'textarea':
                return $this->normalizeText($field, $value);
            case 'select':
            case 'radio':
                return $this->normalizeOption($field, $value);
            case 'checkbox':
                return $this->normalizeCheckbox($field, $value);
            case 'date':
                return $this->normalizeDate($value);
            case 'datetime':
                return $this->normalizeDateTime($value);
            case 'number':
                return $this->normalizeNumber($field, $value);
            default:
                throw RegistrationException::FORM_VALIDATION_FAILED();
        }
    }

    private function normalizeText(array $field, $value)
    {
        if (!is_string($value)) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        $value = trim(strip_tags($value));
        if (mb_strlen($value, 'UTF-8') > $field['config']['maxLength']) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }
        if ('email' === $field['type'] && '' !== $value && false === filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        return $value;
    }

    private function normalizeOption(array $field, $value)
    {
        if (!is_string($value) || !in_array($value, $this->optionValues($field), true)) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        return $value;
    }

    private function normalizeCheckbox(array $field, $value)
    {
        if (!is_array($value)) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        $normalized = [];
        $allowed = $this->optionValues($field);
        foreach ($value as $option) {
            if (!is_string($option) || !in_array($option, $allowed, true)) {
                throw RegistrationException::FORM_VALIDATION_FAILED();
            }
            if (!in_array($option, $normalized, true)) {
                $normalized[] = $option;
            }
        }

        return $normalized;
    }

    private function optionValues(array $field)
    {
        return array_column($field['config']['options'], 'value');
    }

    private function normalizeDate($value)
    {
        if (!is_string($value)) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$date || (false !== $errors && ($errors['warning_count'] || $errors['error_count'])) || $date->format('Y-m-d') !== $value) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        return $value;
    }

    private function normalizeDateTime($value)
    {
        if (!is_string($value)
            || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/', $value)) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }
        $errors = \DateTimeImmutable::getLastErrors();
        if (false !== $errors && ($errors['warning_count'] || $errors['error_count'])) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        return $date->setTimezone(new \DateTimeZone('Asia/Shanghai'))->getTimestamp();
    }

    private function normalizeNumber(array $field, $value)
    {
        if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        $number = (float) $value;
        if (!empty($field['config']['integerOnly']) && floor($number) !== $number) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }
        if ((isset($field['config']['min']) && $number < $field['config']['min'])
            || (isset($field['config']['max']) && $number > $field['config']['max'])) {
            throw RegistrationException::FORM_VALIDATION_FAILED();
        }

        return $value;
    }

    private function isEmpty($value)
    {
        return '' === $value || (is_array($value) && !$value);
    }
}
