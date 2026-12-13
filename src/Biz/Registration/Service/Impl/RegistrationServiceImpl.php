<?php

namespace Biz\Registration\Service\Impl;

use Biz\BaseService;
use Biz\Registration\Dao\RegistrationDao;
use Biz\Registration\Dao\RegistrationRecordDao;
use Biz\Registration\Form\DefaultSchemaFactory;
use Biz\Registration\Form\FormSchemaValidator;
use Biz\Registration\LangText;
use Biz\Registration\RegistrationException;
use Biz\Registration\RegistrationSettings;
use Biz\Registration\Service\RegistrationService;

class RegistrationServiceImpl extends BaseService implements RegistrationService
{
    const LIST_COLUMNS = [
        'id', 'typeCode', 'slug', 'title', 'subtitle', 'summary', 'location', 'coverFileId',
        'deadline', 'quota', 'registeredCount', 'applyEnabled', 'status', 'creator', 'orgId',
        'orgCode', 'publishedTime', 'deletedTime', 'createdTime', 'updatedTime',
    ];

    const STATUS_DRAFT = 'draft';
    const STATUS_PUBLISHED = 'published';
    const STATUS_OFFLINE = 'offline';

    const APPLY_STATUS_OPEN = 'open';
    const APPLY_STATUS_DISABLED = 'disabled';
    const APPLY_STATUS_DEADLINE_REACHED = 'deadline_reached';
    const APPLY_STATUS_FULL = 'full';
    const APPLY_STATUS_ALREADY_REGISTERED = 'already_registered';

    public function getRegistration($id)
    {
        $registration = $this->getRegistrationDao()->get($id);
        if (!$registration || !empty($registration['deletedTime']) || !$this->isInSelectedOrg($registration)) {
            return null;
        }

        return $this->withSchemaHash($registration);
    }

    public function getPublishedRegistrationBySlug($typeCode, $slug)
    {
        $settings = $this->getFreshSettings();
        if (empty($settings['enabled']) || !$this->isTypeEnabled($settings, $typeCode)) {
            return null;
        }

        $registration = $this->getRegistrationDao()->getByTypeCodeAndSlug($typeCode, $slug);
        if (!$registration || self::STATUS_PUBLISHED !== $registration['status'] || !empty($registration['deletedTime'])) {
            return null;
        }

        return $this->withSchemaHash($registration);
    }

    public function findRegistrationsByIdsForRecords(array $ids)
    {
        // Records keep stable keys rather than project snapshots, so history must resolve soft-deleted rows.
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        })));
        if (!$ids) {
            return [];
        }

        $conditions = ['ids' => $ids];
        if ($this->shouldApplyOrgScope()) {
            $conditions['likeOrgCode'] = $this->getCurrentUser()->getSelectOrgCode();
        }

        $registrations = $this->getRegistrationDao()->search(
            $conditions,
            ['id' => 'ASC'],
            0,
            count($ids)
        );

        return array_map([$this, 'withSchemaHash'], $registrations);
    }

    public function createRegistration(array $fields)
    {
        return $this->withSettingLock(function () use ($fields) {
            $fields = $this->normalizeCreateFields($fields);
            $settings = $this->getFreshSettings();
            $this->assertTypeCanCreate($settings, $fields['typeCode']);

            if ($this->getRegistrationDao()->getByTypeCodeAndSlug($fields['typeCode'], $fields['slug'])) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }

            $orgFields = $this->fillOrgId(['orgCode' => $this->getCurrentUser()->getSelectOrgCode()]);
            $registration = $this->getRegistrationDao()->create(array_merge($fields, $orgFields));

            return $this->withSchemaHash($registration);
        });
    }

    public function updateRegistration($id, array $fields)
    {
        $this->beginTransaction();
        try {
            $registration = $this->getRegistrationForUpdate($id);
            $fields = $this->normalizeUpdateFields($fields);
            if (array_diff(array_keys($fields), ['applyEnabled'])) {
                $this->assertProjectCanBeSaved(array_merge($registration, $fields));
            }
            if (isset($fields['coverFileId']) && (int) $fields['coverFileId'] !== (int) $registration['coverFileId']) {
                $this->assertCoverFile($fields['coverFileId']);
            }
            if (isset($fields['quota']) && $fields['quota'] > 0 && $fields['quota'] < $registration['registeredCount']) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }
            $registration = $this->getRegistrationDao()->update($id, $fields);
            $this->commit();
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }

        return $this->withSchemaHash($registration);
    }

    public function saveFormSchema($id, array $schema, $schemaHash)
    {
        $this->beginTransaction();
        try {
            $registration = $this->getRegistrationForUpdate($id);
            if ((int) $registration['registeredCount'] > 0
                || $this->getRegistrationRecordDao()->count(['registrationId' => $id]) > 0) {
                throw RegistrationException::FORM_SCHEMA_LOCKED();
            }
            if (!is_string($schemaHash) || $this->getSchemaValidator()->hash($registration['formSchema']) !== $schemaHash) {
                throw RegistrationException::FORM_SCHEMA_CHANGED();
            }

            $formSchema = $this->getSchemaValidator()->normalize($schema, true);
            $registration = $this->getRegistrationDao()->update($id, ['formSchema' => $formSchema]);
            $this->commit();
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }

        return $this->withSchemaHash($registration);
    }

    public function publishRegistration($id)
    {
        $this->beginTransaction();
        try {
            $registration = $this->getRegistrationForUpdate($id);
            if (self::STATUS_PUBLISHED !== $registration['status']) {
                if (!in_array($registration['status'], [self::STATUS_DRAFT, self::STATUS_OFFLINE], true)) {
                    throw RegistrationException::REGISTRATION_CONFIG_INVALID();
                }
                $this->assertCanPublish($registration);
                $registration = $this->getRegistrationDao()->update($id, [
                    'status' => self::STATUS_PUBLISHED,
                    'publishedTime' => time(),
                ]);
            }
            $this->commit();
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }

        return $this->withSchemaHash($registration);
    }

    public function offlineRegistration($id)
    {
        $registration = $this->getManageRegistration($id);
        if (self::STATUS_OFFLINE === $registration['status']) {
            return $this->withSchemaHash($registration);
        }
        if (self::STATUS_PUBLISHED !== $registration['status']) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        return $this->withSchemaHash($this->getRegistrationDao()->update($id, ['status' => self::STATUS_OFFLINE]));
    }

    public function deleteRegistration($id)
    {
        $this->beginTransaction();
        try {
            $registration = $this->getRegistrationForUpdate($id);
            if (self::STATUS_PUBLISHED === $registration['status']) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }

            $registration = $this->getRegistrationDao()->update($id, ['deletedTime' => time()]);
            $this->commit();
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }

        return $this->withSchemaHash($registration);
    }

    public function getApplyStatus($id, $userId = 0)
    {
        $registration = $this->getRegistrationDao()->get($id);
        if (!$registration || !empty($registration['deletedTime'])) {
            return self::APPLY_STATUS_DISABLED;
        }

        $settings = $this->getFreshSettings();
        if (empty($settings['enabled']) || !$this->isTypeEnabled($settings, $registration['typeCode'])
            || self::STATUS_PUBLISHED !== $registration['status'] || empty($registration['applyEnabled'])) {
            return self::APPLY_STATUS_DISABLED;
        }
        if ($userId && $this->getRegistrationRecordDao()->getByRegistrationIdAndUserId($id, $userId)) {
            return self::APPLY_STATUS_ALREADY_REGISTERED;
        }
        if ((int) $registration['deadline'] <= time()) {
            return self::APPLY_STATUS_DEADLINE_REACHED;
        }
        if ((int) $registration['quota'] > 0 && (int) $registration['registeredCount'] >= (int) $registration['quota']) {
            return self::APPLY_STATUS_FULL;
        }

        return self::APPLY_STATUS_OPEN;
    }

    public function searchRegistrations(array $conditions, array $orderBys, $start, $limit, $applyOrgScope = true)
    {
        $conditions = $this->prepareSearchConditions($conditions, $applyOrgScope);

        return $this->getRegistrationDao()->search($conditions, $orderBys, $start, $limit, self::LIST_COLUMNS);
    }

    public function countRegistrations(array $conditions, $applyOrgScope = true)
    {
        return $this->getRegistrationDao()->count($this->prepareSearchConditions($conditions, $applyOrgScope));
    }

    public function recountRegisteredCounts()
    {
        $start = 0;
        $limit = 200;
        $recounted = 0;
        do {
            $registrations = $this->getRegistrationDao()->search([], ['id' => 'ASC'], $start, $limit, ['id', 'registeredCount']);
            foreach ($registrations as $registration) {
                $this->recountRegisteredCount($registration['id']);
                ++$recounted;
            }
            $start += count($registrations);
        } while (count($registrations) === $limit);

        return $recounted;
    }

    private function recountRegisteredCount($id)
    {
        $this->beginTransaction();
        try {
            $registration = $this->getRegistrationDao()->getForUpdate($id);
            if ($registration) {
                $count = $this->getRegistrationRecordDao()->count(['registrationId' => $id]);
                if ((int) $registration['registeredCount'] !== $count) {
                    $this->getRegistrationDao()->update($id, ['registeredCount' => $count]);
                }
            }
            $this->commit();
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    private function normalizeCreateFields(array $fields)
    {
        $allowed = ['typeCode', 'slug', 'title', 'subtitle', 'summary', 'content', 'location', 'coverFileId', 'deadline', 'quota', 'applyEnabled'];
        if (array_diff(array_keys($fields), $allowed) || empty($fields['typeCode']) || empty($fields['slug'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }
        if (!is_string($fields['typeCode']) || !preg_match('/^[a-z][a-z0-9-]{1,63}$/', $fields['typeCode']) || !$this->isValidSlug($fields['slug'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        $fields += [
            'title' => [],
            'subtitle' => [],
            'summary' => [],
            'content' => [],
            'location' => [],
            'coverFileId' => 0,
            'deadline' => 0,
            'quota' => 0,
            'applyEnabled' => true,
        ];
        $fields = $this->normalizeContentFields($fields);
        $this->assertIntegerFields($fields, ['coverFileId', 'deadline', 'quota']);
        $this->assertProjectCanBeSaved($fields);
        $this->assertCoverFile($fields['coverFileId']);
        if (!is_bool($fields['applyEnabled'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }
        $fields['applyEnabled'] = (int) $fields['applyEnabled'];

        $fields['formSchema'] = $this->getSchemaValidator()->normalize($this->getSchemaFactory()->create());
        $fields['registeredCount'] = 0;
        $fields['status'] = self::STATUS_DRAFT;
        $fields['creator'] = $this->getCurrentUser()->getId();
        $fields['publishedTime'] = 0;
        $fields['deletedTime'] = 0;

        return $fields;
    }

    private function normalizeUpdateFields(array $fields)
    {
        $allowed = ['title', 'subtitle', 'summary', 'content', 'location', 'coverFileId', 'deadline', 'quota', 'applyEnabled'];
        if (!$fields || array_diff(array_keys($fields), $allowed)) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        $fields = $this->normalizeContentFields($fields);
        $this->assertIntegerFields($fields, ['coverFileId', 'deadline', 'quota']);
        if (array_key_exists('applyEnabled', $fields) && !is_bool($fields['applyEnabled'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }
        if (array_key_exists('applyEnabled', $fields)) {
            $fields['applyEnabled'] = (int) $fields['applyEnabled'];
        }

        return $fields;
    }

    private function normalizeContentFields(array $fields)
    {
        foreach (['title', 'subtitle', 'summary', 'content', 'location'] as $field) {
            if (!array_key_exists($field, $fields)) {
                continue;
            }
            try {
                $value = LangText::normalize($fields[$field]);
            } catch (\InvalidArgumentException $e) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }
            foreach (['zh', 'en'] as $language) {
                $value[$language] = 'content' === $field
                    ? $this->purifyHtml($value[$language], true)
                    : trim(strip_tags($value[$language]));
            }
            $fields[$field] = $value;
        }

        return $fields;
    }

    private function assertIntegerFields(array $fields, array $names)
    {
        foreach ($names as $name) {
            if (array_key_exists($name, $fields) && (!is_int($fields[$name]) || $fields[$name] < 0)) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }
        }
    }

    private function assertCoverFile($fileId)
    {
        if (0 === $fileId) {
            return;
        }

        $file = $this->createService('Content:FileService')->getFile($fileId);
        $extension = $file ? strtolower(pathinfo($file['uri'], PATHINFO_EXTENSION)) : '';
        if (!$file || (int) $file['userId'] !== (int) $this->getCurrentUser()->getId()
            || (int) $file['size'] > 5 * 1024 * 1024 || !in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }
    }

    private function assertCanPublish(array $registration)
    {
        $settings = $this->getFreshSettings();
        $this->assertTypeCanCreate($settings, $registration['typeCode']);
        $this->assertProjectCanBeSaved($registration);
        if ((int) $registration['quota'] > 0 && (int) $registration['quota'] < (int) $registration['registeredCount']) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        $this->getSchemaValidator()->normalize($registration['formSchema'], true);
    }

    private function assertProjectCanBeSaved(array $registration)
    {
        foreach (['title', 'summary', 'content'] as $field) {
            if (!LangText::isComplete($registration[$field])) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }
        }
        if ((int) $registration['deadline'] <= time()) {
            throw RegistrationException::REGISTRATION_DEADLINE_REACHED();
        }
    }

    private function assertTypeCanCreate(array $settings, $typeCode)
    {
        if (!isset($settings['types'][$typeCode])) {
            throw RegistrationException::REGISTRATION_TYPE_NOT_FOUND();
        }
        if (!$this->isTypeEnabled($settings, $typeCode)) {
            throw RegistrationException::REGISTRATION_TYPE_DISABLED();
        }
    }

    private function isTypeEnabled(array $settings, $typeCode)
    {
        return isset($settings['types'][$typeCode]['enabled']) && true === $settings['types'][$typeCode]['enabled'];
    }

    private function isValidSlug($slug)
    {
        return is_string($slug) && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,126}[a-z0-9])?$/', $slug);
    }

    private function getManageRegistration($id)
    {
        $registration = $this->getRegistrationDao()->get($id);
        if (!$registration || !empty($registration['deletedTime']) || !$this->isInSelectedOrg($registration)) {
            throw RegistrationException::REGISTRATION_NOT_FOUND();
        }

        return $registration;
    }

    private function getRegistrationForUpdate($id)
    {
        $registration = $this->getRegistrationDao()->getForUpdate($id);
        if (!$registration || !empty($registration['deletedTime']) || !$this->isInSelectedOrg($registration)) {
            throw RegistrationException::REGISTRATION_NOT_FOUND();
        }

        return $registration;
    }

    private function isInSelectedOrg(array $registration)
    {
        if (!$this->shouldApplyOrgScope()) {
            return true;
        }

        return 0 === strpos($registration['orgCode'], $this->getCurrentUser()->getSelectOrgCode());
    }

    private function prepareSearchConditions(array $conditions, $applyOrgScope)
    {
        $allowed = ['ids', 'typeCode', 'typeCodes', 'status', 'statuses', 'applyEnabled'];
        $prepared = array_intersect_key($conditions, array_flip($allowed));
        if (isset($conditions['keyword']) && is_string($conditions['keyword']) && '' !== trim($conditions['keyword'])) {
            $prepared['titleLike'] = '%'.trim($conditions['keyword']).'%';
        }
        $prepared['deletedTime'] = 0;

        if ($applyOrgScope && $this->shouldApplyOrgScope()) {
            $prepared['likeOrgCode'] = $this->getCurrentUser()->getSelectOrgCode();
        }

        return $prepared;
    }

    private function shouldApplyOrgScope()
    {
        $magic = $this->createService('System:SettingService')->get('magic', []);

        return $this->getCurrentUser()->isAdmin() && !empty($magic['enable_org']);
    }

    private function withSchemaHash(array $registration)
    {
        $registration['formSchema'] = $this->getSchemaValidator()->normalize($registration['formSchema']);
        $registration['schemaHash'] = $this->getSchemaValidator()->hash($registration['formSchema']);

        return $registration;
    }

    private function getFreshSettings()
    {
        $row = $this->createDao('System:SettingDao')->getByName('registration');
        $settings = $row ? unserialize($row['value']) : [];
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
        if (!$this->getLock()->get(RegistrationTypeConfigServiceImpl::LOCK_NAME, RegistrationTypeConfigServiceImpl::LOCK_TIMEOUT)) {
            throw RegistrationException::REGISTRATION_SETTING_BUSY();
        }

        try {
            return call_user_func($callback);
        } finally {
            $this->getLock()->release(RegistrationTypeConfigServiceImpl::LOCK_NAME);
        }
    }

    /**
     * @return RegistrationDao
     */
    private function getRegistrationDao()
    {
        return $this->createDao('Registration:RegistrationDao');
    }

    /**
     * @return RegistrationRecordDao
     */
    private function getRegistrationRecordDao()
    {
        return $this->createDao('Registration:RegistrationRecordDao');
    }

    private function getSchemaFactory()
    {
        return new DefaultSchemaFactory();
    }

    private function getSchemaValidator()
    {
        return new FormSchemaValidator();
    }
}
