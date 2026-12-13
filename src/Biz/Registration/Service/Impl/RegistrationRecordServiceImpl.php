<?php

namespace Biz\Registration\Service\Impl;

use Biz\BaseService;
use Biz\File\Dao\UploadFileDao;
use Biz\File\Service\UploadFileService;
use Biz\Registration\Dao\RegistrationDao;
use Biz\Registration\Dao\RegistrationRecordDao;
use Biz\Registration\File\RegistrationFileValidator;
use Biz\Registration\Form\FormSchemaValidator;
use Biz\Registration\Form\SubmissionValidator;
use Biz\Registration\Form\UserFieldTemplateFactory;
use Biz\Registration\RegistrationException;
use Biz\Registration\RegistrationSettings;
use Biz\Registration\Service\RegistrationRecordService;
use Biz\User\Service\UserService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

class RegistrationRecordServiceImpl extends BaseService implements RegistrationRecordService
{
    const RECORD_NO_PATTERN = '/^REG-\d{6}-\d{6,}$/D';

    public function getPrefillData($registrationId, $userId)
    {
        $registration = $this->getRegistrationDao()->get($registrationId);
        $user = $this->getUserService()->getUser($userId);
        if (!$registration || !empty($registration['deletedTime'])) {
            throw RegistrationException::REGISTRATION_NOT_FOUND();
        }
        if (!$user) {
            throw RegistrationException::RECORD_ACCESS_DENIED();
        }

        $profile = $this->getUserService()->getUserProfile($userId) ?: [];
        $settings = $this->getSettings();
        $profileSourceAliases = $this->getProfileSourceAliases($settings['profile_field_map']);
        $values = [];
        foreach ($registration['formSchema']['fields'] as $field) {
            if (empty($field['enabled']) || empty($field['profileSource'])) {
                continue;
            }

            $source = $field['profileSource'];
            if ('email' === $source) {
                $value = $user['email'];
            } else {
                $configuredSource = isset($settings['profile_field_map'][$source]) && is_string($settings['profile_field_map'][$source])
                    ? $settings['profile_field_map'][$source]
                    : '';
                $aliasSource = isset($profileSourceAliases[$source]) ? $profileSourceAliases[$source] : '';
                $value = $this->getFirstProfileValue($profile, [$configuredSource, $aliasSource, $source]);
            }

            $value = $this->normalizePrefillValue($field, $value);
            if (null !== $value) {
                $values[$field['key']] = $value;
            }
        }

        return $values;
    }

    private function getProfileSourceAliases(array $profileFieldMap)
    {
        $customFields = $this->createService('User:UserFieldService')->getEnabledFieldsOrderBySeq();
        $templates = (new UserFieldTemplateFactory())->create($customFields, $profileFieldMap);
        $aliases = [];
        foreach ($templates['custom'] as $template) {
            foreach (isset($template['profileSourceAliases']) ? $template['profileSourceAliases'] : [] as $alias) {
                if (!isset($aliases[$alias])) {
                    $aliases[$alias] = $template['profileSource'];
                }
            }
        }

        return $aliases;
    }

    private function getFirstProfileValue(array $profile, array $sources)
    {
        foreach (array_unique(array_filter($sources, 'is_string')) as $source) {
            if (isset($profile[$source]) && is_scalar($profile[$source]) && '' !== trim((string) $profile[$source])) {
                return $profile[$source];
            }
        }

        return '';
    }

    private function normalizePrefillValue(array $field, $value)
    {
        if (!is_scalar($value) || '' === trim((string) $value)) {
            return null;
        }
        $value = trim((string) $value);

        if ('number' === $field['type']) {
            if (!is_numeric($value)) {
                return null;
            }

            return !empty($field['config']['integerOnly']) ? (int) $value : (float) $value;
        }
        if (in_array($field['type'], ['select', 'radio'], true)) {
            foreach ($field['config']['options'] as $option) {
                if ($value === $option['value'] || in_array($value, $option['label'], true)) {
                    return $option['value'];
                }
            }

            return null;
        }

        return $value;
    }

    public function finishFileUpload($registrationId, $userId, array $params)
    {
        $registration = $this->getRegistrationForUpload($registrationId, $userId);
        $this->assertUploadParams($params, ['schemaHash', 'fieldKey', 'fileId']);
        $schemaHash = $this->assertSchemaHash($registration, $params['schemaHash']);
        $field = $this->getFileField($registration['formSchema'], $params['fieldKey']);
        if (!is_int($params['fileId']) || $params['fileId'] <= 0) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        $file = $this->getUploadFileService()->getFile($params['fileId']);
        if (!$file) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }
        $metas = isset($file['metas']) && is_array($file['metas']) ? $file['metas'] : [];
        $metas['registration'] = [
            'registrationId' => (int) $registrationId,
            'fieldKey' => $field['key'],
            'schemaHash' => $schemaHash,
        ];
        $file['metas'] = $metas;
        $this->validateAttachedFile($registration, $userId, $field, $file, $schemaHash);
        $this->getUploadFileDao()->update($file['id'], ['metas' => $metas]);

        return [
            'fileId' => (int) $file['id'],
            'fieldKey' => $field['key'],
            'name' => $file['filename'],
            'size' => (int) $file['fileSize'],
            'status' => $file['status'],
        ];
    }

    public function createRecord($registrationId, $userId, array $submission)
    {
        $this->beginTransaction();
        try {
            $registration = $this->getRegistrationDao()->getForUpdate($registrationId);
            $this->assertCanApply($registration, $userId);

            $schemaHash = $this->getSchemaValidator()->hash($registration['formSchema']);
            $data = $this->getSubmissionValidator()->validateAndNormalize($registration['formSchema'], $schemaHash, $submission);
            $fileIds = array_values($data['files']);
            sort($fileIds, SORT_NUMERIC);
            // Keep a stable lock order and prevent one temporary file from being bound twice.
            foreach ($fileIds as $fileId) {
                if (!$this->getUploadFileDao()->get($fileId, ['lock' => true])) {
                    throw RegistrationException::ATTACHMENT_INVALID();
                }
            }
            foreach ($data['files'] as $fieldKey => $fileId) {
                $field = $this->getFileField($registration['formSchema'], $fieldKey);
                $file = $this->getUploadFileService()->getFile($fileId);
                $this->validateAttachedFile($registration, $userId, $field, $file, $schemaHash);
            }

            $record = $this->getRegistrationRecordDao()->create([
                'registrationId' => (int) $registrationId,
                'userId' => (int) $userId,
                'applicantName' => isset($data['values']['name']) ? $data['values']['name'] : '',
                'formData' => $data['values'],
                'attachmentMap' => $data['files'],
                'submittedIp' => $this->getSubmittedIp(),
                'orgId' => $registration['orgId'],
                'orgCode' => $registration['orgCode'],
            ]);
            $record = $this->getRegistrationRecordDao()->update($record['id'], [
                'recordNo' => $this->generateRecordNo($record),
            ]);

            $this->getUploadFileService()->createUseFiles(
                array_values($record['attachmentMap']),
                $record['id'],
                'registration.record',
                'attachment'
            );
            $this->getRegistrationDao()->waveRegisteredCount($registrationId, 1);
            $this->commit();

            return $record;
        } catch (UniqueConstraintViolationException $e) {
            $this->rollback();
            throw RegistrationException::ALREADY_REGISTERED();
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function getRecordByNo($recordNo)
    {
        if (!$this->isValidRecordNo($recordNo)) {
            return null;
        }

        $record = $this->getRegistrationRecordDao()->getByRecordNo($recordNo);

        return $record && $this->isInSelectedOrg($record) ? $record : null;
    }

    public function getRecordByRegistrationIdAndUserId($registrationId, $userId)
    {
        return $this->getRegistrationRecordDao()->getByRegistrationIdAndUserId($registrationId, $userId);
    }

    public function searchRecords(array $conditions, array $orderBys, $start, $limit)
    {
        return $this->getRegistrationRecordDao()->search($this->prepareSearchConditions($conditions), $orderBys, $start, $limit);
    }

    public function countRecords(array $conditions)
    {
        return $this->getRegistrationRecordDao()->count($this->prepareSearchConditions($conditions));
    }

    public function findRecordsByIds(array $ids)
    {
        return array_values(array_filter($this->getRegistrationRecordDao()->findByIds($ids), function ($record) {
            return $this->isInSelectedOrg($record);
        }));
    }

    public function findRecordsByNos(array $recordNos)
    {
        $recordNos = array_values(array_unique(array_filter(array_map(function ($recordNo) {
            return is_string($recordNo) ? trim($recordNo) : '';
        }, $recordNos))));
        $recordNos = array_values(array_filter($recordNos, function ($recordNo) {
            return $this->isValidRecordNo($recordNo);
        }));
        if (!$recordNos) {
            return [];
        }

        return array_values(array_filter($this->getRegistrationRecordDao()->findByRecordNos($recordNos), function ($record) {
            return $this->isInSelectedOrg($record);
        }));
    }

    public function getRecordAttachment($recordNo, $fieldKey)
    {
        $record = $this->getRecordByNo($recordNo);
        $currentUser = $this->getCurrentUser();
        if (!$record || ((int) $record['userId'] !== (int) $currentUser->getId()
                && !$currentUser->hasPermission('admin_v2_registration_record_download'))) {
            throw RegistrationException::RECORD_ACCESS_DENIED();
        }
        if (!is_string($fieldKey) || !isset($record['attachmentMap'][$fieldKey])) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        $file = $this->getUploadFileService()->getFile($record['attachmentMap'][$fieldKey]);
        if (!$file || 'ok' !== $file['status']) {
            throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
        }

        return $file;
    }

    private function getRegistrationForUpload($registrationId, $userId)
    {
        $registration = $this->getRegistrationDao()->get($registrationId);
        $this->assertCanApply($registration, $userId);

        return $registration;
    }

    private function assertCanApply($registration, $userId)
    {
        if (!$registration || !empty($registration['deletedTime'])) {
            throw RegistrationException::REGISTRATION_NOT_FOUND();
        }
        if ((!is_int($userId) && !ctype_digit((string) $userId))
            || (int) $userId <= 0
            || !$this->getUserService()->getUser($userId)) {
            throw RegistrationException::RECORD_ACCESS_DENIED();
        }

        $settings = $this->getSettings();
        if (empty($settings['enabled']) || empty($settings['types'][$registration['typeCode']]['enabled'])) {
            throw RegistrationException::REGISTRATION_DISABLED();
        }
        if ('published' !== $registration['status']) {
            throw RegistrationException::REGISTRATION_NOT_PUBLISHED();
        }
        if (empty($registration['applyEnabled'])) {
            throw RegistrationException::REGISTRATION_DISABLED();
        }
        if ($this->getRegistrationRecordDao()->getByRegistrationIdAndUserId($registration['id'], $userId)) {
            throw RegistrationException::ALREADY_REGISTERED();
        }
        if ((int) $registration['deadline'] <= time()) {
            throw RegistrationException::REGISTRATION_DEADLINE_REACHED();
        }
        if ((int) $registration['quota'] > 0 && (int) $registration['registeredCount'] >= (int) $registration['quota']) {
            throw RegistrationException::REGISTRATION_FULL();
        }
    }

    private function assertSchemaHash(array $registration, $schemaHash)
    {
        $currentHash = $this->getSchemaValidator()->hash($registration['formSchema']);
        if (!is_string($schemaHash) || !hash_equals($currentHash, $schemaHash)) {
            throw RegistrationException::FORM_SCHEMA_CHANGED();
        }

        return $currentHash;
    }

    private function getFileField(array $schema, $fieldKey)
    {
        if (!is_string($fieldKey)) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }
        foreach ($schema['fields'] as $field) {
            if ($field['key'] === $fieldKey && !empty($field['enabled']) && 'file' === $field['type']) {
                return $field;
            }
        }

        throw RegistrationException::ATTACHMENT_INVALID();
    }

    private function validateAttachedFile(array $registration, $userId, array $field, $file, $schemaHash)
    {
        if (!$file) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        try {
            $extension = strtolower(pathinfo($file['filename'], PATHINFO_EXTENSION));
            $isVideo = in_array($extension, FormSchemaValidator::VIDEO_EXTENSIONS, true);
            $fullFile = 'local' === $file['storage'] ? $file : ($isVideo ? $this->getUploadFileService()->getFullFile($file['id']) : []);
            $downloadMeta = 'local' === $file['storage'] || !$isVideo ? [] : $this->getUploadFileService()->getDownloadMetas($file['id'], true);
            $usedCount = $this->getUploadFileService()->countUseFile(['fileId' => $file['id']]);
            $this->getFileValidator()->validateUploadedFile(
                $field,
                $file,
                $registration['id'],
                $userId,
                $schemaHash,
                $this->getMaxVideoSizeMb(),
                $usedCount,
                $fullFile ?: [],
                $downloadMeta ?: []
            );
        } catch (RegistrationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }
    }

    private function assertUploadParams(array $params, array $required, array $optional = [])
    {
        if (array_diff(array_keys($params), array_merge($required, $optional)) || array_diff($required, array_keys($params))) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }
    }

    private function generateRecordNo(array $record)
    {
        return sprintf('REG-%s-%06d', date('ymd', $record['createdTime']), $record['id']);
    }

    private function getSubmittedIp()
    {
        $user = $this->getCurrentUser();
        $ip = isset($user['currentIp']) ? $user['currentIp'] : '';

        return false === filter_var($ip, FILTER_VALIDATE_IP) ? '' : $ip;
    }

    private function getMaxVideoSizeMb()
    {
        $settings = $this->getSettings();
        $value = isset($settings['max_video_size_mb']) ? $settings['max_video_size_mb'] : 0;

        return is_int($value) && $value > 0 ? $value : RegistrationSettings::defaults()['max_video_size_mb'];
    }

    private function getSettings()
    {
        $settings = $this->createService('System:SettingService')->get('registration', []);
        if (!is_array($settings)) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        $settings = RegistrationSettings::fillDefaults($settings);
        if (!is_array($settings['types']) || !is_array($settings['profile_field_map'])) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        return $settings;
    }

    private function prepareSearchConditions(array $conditions)
    {
        $allowed = ['ids', 'recordNo', 'registrationId', 'registrationIds', 'userId', 'createdTime_GE', 'createdTime_LE'];
        $prepared = array_intersect_key($conditions, array_flip($allowed));
        if (isset($conditions['keyword']) && is_string($conditions['keyword']) && '' !== trim($conditions['keyword'])) {
            $keyword = trim($conditions['keyword']);
            if (preg_match('/^[\x20-\x7E]+$/D', $keyword)) {
                $prepared['recordNoKeyword'] = $keyword;
                $prepared['applicantNameKeyword'] = '%'.$keyword.'%';
            } else {
                $prepared['applicantNameOnlyKeyword'] = $keyword;
            }
        }
        if (isset($conditions['typeCode']) && is_string($conditions['typeCode']) && '' !== trim($conditions['typeCode'])) {
            $registrations = $this->getRegistrationDao()->search(
                ['typeCode' => trim($conditions['typeCode'])],
                ['id' => 'ASC'],
                0,
                PHP_INT_MAX,
                ['id']
            );
            // An impossible ID keeps count/search consistent when the type has no projects.
            $prepared['registrationIds'] = $registrations ? array_column($registrations, 'id') : [-1];
        }
        if ($this->shouldApplyOrgScope()) {
            $prepared['likeOrgCode'] = $this->getCurrentUser()->getSelectOrgCode();
        }

        return $prepared;
    }

    private function isValidRecordNo($recordNo)
    {
        return is_string($recordNo) && 1 === preg_match(self::RECORD_NO_PATTERN, $recordNo);
    }

    private function isInSelectedOrg(array $record)
    {
        return !$this->shouldApplyOrgScope()
            || 0 === strpos($record['orgCode'], $this->getCurrentUser()->getSelectOrgCode());
    }

    private function shouldApplyOrgScope()
    {
        $magic = $this->createService('System:SettingService')->get('magic', []);

        return $this->getCurrentUser()->isAdmin() && !empty($magic['enable_org']);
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

    /**
     * @return UploadFileDao
     */
    private function getUploadFileDao()
    {
        return $this->createDao('File:UploadFileDao');
    }

    /**
     * @return UploadFileService
     */
    private function getUploadFileService()
    {
        return $this->createService('File:UploadFileService');
    }

    /**
     * @return UserService
     */
    private function getUserService()
    {
        return $this->createService('User:UserService');
    }

    private function getSchemaValidator()
    {
        return new FormSchemaValidator();
    }

    private function getSubmissionValidator()
    {
        return new SubmissionValidator();
    }

    private function getFileValidator()
    {
        return new RegistrationFileValidator();
    }
}
