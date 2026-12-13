<?php

namespace Biz\Registration\Service\Impl;

use Biz\BaseService;
use Biz\Registration\LangText;
use Biz\Registration\RegistrationException;
use Biz\Registration\RegistrationSettings;
use Biz\Registration\Service\RegistrationTypeConfigService;

class RegistrationTypeConfigServiceImpl extends BaseService implements RegistrationTypeConfigService
{
    const SETTING_NAME = 'registration';
    const LOCK_NAME = 'registration_setting';
    const LOCK_TIMEOUT = 5;

    public function isModuleEnabled()
    {
        $settings = $this->readSettings();

        return !empty($settings['enabled']);
    }

    public function setModuleEnabled($enabled)
    {
        if (!is_bool($enabled)) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        return $this->withSettingLock(function () use ($enabled) {
            $settings = $this->readFreshSettings();
            $settings['enabled'] = $enabled;
            $this->getSettingService()->set(self::SETTING_NAME, $settings);

            return $enabled;
        });
    }

    public function getType($typeCode)
    {
        $settings = $this->readSettings();
        if (!isset($settings['types'][$typeCode])) {
            throw RegistrationException::REGISTRATION_TYPE_NOT_FOUND();
        }

        return $this->formatType($typeCode, $settings['types'][$typeCode]);
    }

    public function findTypes($onlyEnabled = false)
    {
        $settings = $this->readSettings();
        $types = [];
        foreach ($settings['types'] as $typeCode => $type) {
            $type = $this->formatType($typeCode, $type);
            if (!$onlyEnabled || $type['enabled']) {
                $types[] = $type;
            }
        }
        usort($types, function ($left, $right) {
            return $left['seq'] === $right['seq'] ? strcmp($left['typeCode'], $right['typeCode']) : $left['seq'] - $right['seq'];
        });

        return $types;
    }

    public function findTypesWithProjectCounts()
    {
        $types = $this->findTypes();
        foreach ($types as &$type) {
            $type['projectCount'] = $this->getRegistrationDao()->count(['typeCode' => $type['typeCode']]);
            $type['publishedProjectCount'] = $this->getRegistrationDao()->count([
                'typeCode' => $type['typeCode'],
                'status' => 'published',
                'deletedTime' => 0,
            ]);
        }

        return $types;
    }

    public function createType(array $fields)
    {
        return $this->withSettingLock(function () use ($fields) {
            $settings = $this->readFreshSettings();
            $type = $this->normalizeType($fields, null);
            $typeCode = $this->generateTypeCode($type['name']['en'], array_keys($settings['types']));
            $type['seq'] = $this->nextSequence($settings['types']);
            $settings['types'][$typeCode] = $type;
            $this->getSettingService()->set(self::SETTING_NAME, $settings);

            return $this->formatType($typeCode, $type);
        });
    }

    public function updateType($typeCode, array $fields)
    {
        return $this->withSettingLock(function () use ($typeCode, $fields) {
            $settings = $this->readFreshSettings();
            if (!isset($settings['types'][$typeCode])) {
                throw RegistrationException::REGISTRATION_TYPE_NOT_FOUND();
            }
            if (isset($fields['typeCode']) && $fields['typeCode'] !== $typeCode) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }

            unset($fields['typeCode']);
            $type = $this->normalizeType($fields, $settings['types'][$typeCode]);
            $settings['types'][$typeCode] = $type;
            $this->getSettingService()->set(self::SETTING_NAME, $settings);

            return $this->formatType($typeCode, $type);
        });
    }

    public function sortTypes(array $typeCodes)
    {
        return $this->withSettingLock(function () use ($typeCodes) {
            $settings = $this->readFreshSettings();
            $currentCodes = array_keys($settings['types']);
            $sortedCurrentCodes = $currentCodes;
            $sortedTypeCodes = $typeCodes;
            sort($sortedCurrentCodes);
            sort($sortedTypeCodes);
            if ($sortedCurrentCodes !== $sortedTypeCodes || count($typeCodes) !== count(array_unique($typeCodes))) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }

            foreach ($typeCodes as $index => $typeCode) {
                $settings['types'][$typeCode]['seq'] = ($index + 1) * 10;
            }
            $this->getSettingService()->set(self::SETTING_NAME, $settings);

            return $this->findTypes();
        });
    }

    public function deleteType($typeCode)
    {
        return $this->withSettingLock(function () use ($typeCode) {
            $settings = $this->readFreshSettings();
            if (!isset($settings['types'][$typeCode])) {
                throw RegistrationException::REGISTRATION_TYPE_NOT_FOUND();
            }
            if ($this->getRegistrationDao()->count(['typeCode' => $typeCode]) > 0) {
                throw RegistrationException::REGISTRATION_TYPE_IN_USE();
            }

            unset($settings['types'][$typeCode]);
            $this->getSettingService()->set(self::SETTING_NAME, $settings);

            return true;
        });
    }

    private function normalizeType(array $fields, $current)
    {
        if (array_diff(array_keys($fields), ['name', 'description', 'enabled'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }
        $type = null === $current ? ['description' => ['zh' => '', 'en' => ''], 'enabled' => true] : $current;
        $type = array_replace($type, $fields);
        if (!isset($type['name'], $type['description']) || !is_bool($type['enabled'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        try {
            $type['name'] = LangText::normalize($type['name']);
            $type['description'] = LangText::normalize($type['description']);
        } catch (\InvalidArgumentException $e) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }
        if (!LangText::isComplete($type['name'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        return [
            'name' => $type['name'],
            'description' => $type['description'],
            'enabled' => $type['enabled'],
            'seq' => null === $current ? 0 : (isset($current['seq']) ? (int) $current['seq'] : 0),
        ];
    }

    private function formatType($typeCode, array $type)
    {
        if (!is_string($typeCode) || !preg_match('/^[a-z][a-z0-9-]{1,63}$/', $typeCode)
            || !isset($type['name'], $type['description'], $type['enabled'], $type['seq'])
            || !is_bool($type['enabled']) || !is_int($type['seq'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        try {
            return [
                'typeCode' => $typeCode,
                'name' => LangText::normalize($type['name']),
                'description' => LangText::normalize($type['description']),
                'enabled' => (bool) $type['enabled'],
                'seq' => (int) $type['seq'],
            ];
        } catch (\Exception $e) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }
    }

    private function generateTypeCode($englishName, array $existingCodes)
    {
        $source = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $englishName) : $englishName;
        $base = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', (string) $source), '-'));
        if (!preg_match('/^[a-z]/', $base)) {
            $base = '';
        } elseif (strlen($base) < 2) {
            $base .= '-type';
        }
        $base = substr($base, 0, 64);
        if (!preg_match('/^[a-z][a-z0-9-]{1,63}$/', $base)) {
            $base = 'type-'.substr(sha1(uniqid('', true)), 0, 8);
        }

        $code = $base;
        $suffix = 2;
        while (in_array($code, $existingCodes, true)) {
            $suffixText = '-'.$suffix++;
            $code = rtrim(substr($base, 0, 64 - strlen($suffixText)), '-').$suffixText;
        }

        return $code;
    }

    private function nextSequence(array $types)
    {
        $max = 0;
        foreach ($types as $type) {
            $max = max($max, isset($type['seq']) ? (int) $type['seq'] : 0);
        }

        return $max + 10;
    }

    private function readSettings()
    {
        return $this->normalizeSettings($this->getSettingService()->get(self::SETTING_NAME, []));
    }

    private function readFreshSettings()
    {
        // SettingService keeps an in-process cache, so locked writes read the latest row directly.
        $row = $this->getSettingDao()->getByName(self::SETTING_NAME);
        $settings = $row ? unserialize($row['value']) : [];

        return $this->normalizeSettings($settings);
    }

    private function normalizeSettings($settings)
    {
        if (!is_array($settings)) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }
        $settings = RegistrationSettings::fillDefaults($settings);
        if (!is_array($settings['types'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        return $settings;
    }

    private function withSettingLock(callable $callback)
    {
        if (!$this->getLock()->get(self::LOCK_NAME, self::LOCK_TIMEOUT)) {
            throw RegistrationException::REGISTRATION_SETTING_BUSY();
        }

        try {
            return call_user_func($callback);
        } finally {
            $this->getLock()->release(self::LOCK_NAME);
        }
    }

    private function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    private function getSettingDao()
    {
        return $this->createDao('System:SettingDao');
    }

    private function getRegistrationDao()
    {
        return $this->createDao('Registration:RegistrationDao');
    }
}
