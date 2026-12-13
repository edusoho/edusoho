<?php

namespace ApiBundle\Api\Resource\RegistrationRecord;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\File\Service\UploadFileService;
use Biz\Registration\LangText;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationRecordService;
use Biz\Registration\Service\RegistrationService;
use Biz\Registration\Service\RegistrationTypeConfigService;
use Biz\System\Service\LogService;

class RegistrationRecord extends AbstractResource
{
    /**
     * @Access(permissions="admin_v2_registration_record")
     */
    public function search(ApiRequest $request)
    {
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $query = $request->query->all();
        $conditions = array_intersect_key($query, array_flip([
            'typeCode', 'registrationId', 'keyword',
        ]));
        if (isset($query['startTime'])) {
            $conditions['createdTime_GE'] = $query['startTime'];
        }
        if (isset($query['endTime'])) {
            $conditions['createdTime_LE'] = $query['endTime'];
        }

        $records = $this->getRecordService()->searchRecords(
            $conditions,
            ['createdTime' => 'DESC', 'id' => 'DESC'],
            $offset,
            $limit
        );

        return $this->makePagingObject(
            $this->wrapRecords($records),
            $this->getRecordService()->countRecords($conditions),
            $offset,
            $limit
        );
    }

    /**
     * @Access(permissions="admin_v2_registration_record_detail")
     */
    public function get(ApiRequest $request, $recordNo)
    {
        $record = $this->getRecordService()->getRecordByNo($recordNo);
        if (!$record) {
            throw RegistrationException::RECORD_ACCESS_DENIED();
        }
        $projects = $this->getRegistrationService()->findRegistrationsByIdsForRecords([$record['registrationId']]);
        if (!$projects) {
            throw RegistrationException::REGISTRATION_NOT_FOUND();
        }

        $project = reset($projects);
        $detail = $this->buildDetail($record, $project, $this->getCurrentUser()->getLocale());
        $this->getLogService()->info('registration', 'record_detail', sprintf('查看报名记录：%s', $record['recordNo']));

        return $detail;
    }

    private function wrapRecords(array $records)
    {
        $projects = $this->getRegistrationService()->findRegistrationsByIdsForRecords(array_column($records, 'registrationId'));
        $projects = $this->indexBy($projects, 'id');
        $types = $this->indexBy($this->getTypeConfigService()->findTypes(), 'typeCode');

        $fileIds = [];
        foreach ($records as $record) {
            $fileIds = array_merge($fileIds, array_values($record['attachmentMap']));
        }
        $files = $fileIds ? $this->getUploadFileService()->findFilesByIds(array_values(array_unique($fileIds))) : [];
        $files = $this->indexBy($files, 'id');

        $wrapped = [];
        foreach ($records as $record) {
            $project = isset($projects[$record['registrationId']]) ? $projects[$record['registrationId']] : null;
            $type = $project && isset($types[$project['typeCode']]) ? $types[$project['typeCode']] : null;
            $attachmentBytes = 0;
            foreach ($record['attachmentMap'] as $fileId) {
                $attachmentBytes += isset($files[$fileId]) ? (int) $files[$fileId]['fileSize'] : 0;
            }
            $wrapped[] = [
                'recordNo' => $record['recordNo'],
                'applicantName' => $record['applicantName'],
                'registrationId' => (int) $record['registrationId'],
                'projectTitle' => $project ? $project['title'] : ['zh' => '', 'en' => ''],
                'typeCode' => $project ? $project['typeCode'] : '',
                'typeName' => $type ? $type['name'] : ['zh' => '', 'en' => ''],
                'attachmentCount' => count($record['attachmentMap']),
                'attachmentBytes' => $attachmentBytes,
                'createdTime' => (int) $record['createdTime'],
            ];
        }

        return $wrapped;
    }

    private function buildDetail(array $record, array $project, $locale)
    {
        $types = $this->indexBy($this->getTypeConfigService()->findTypes(), 'typeCode');
        $type = isset($types[$project['typeCode']]) ? $types[$project['typeCode']] : null;
        $sections = ['base' => [], 'custom' => [], 'attachments' => []];

        foreach ($project['formSchema']['fields'] as $field) {
            if (empty($field['enabled'])) {
                continue;
            }
            $label = LangText::get($field['label'], $locale);
            if ('file' === $field['type']) {
                if (!isset($record['attachmentMap'][$field['key']])) {
                    continue;
                }
                $file = $this->getUploadFileService()->getFile($record['attachmentMap'][$field['key']]);
                if (!$file) {
                    continue;
                }
                $sections['attachments'][] = [
                    'fieldKey' => $field['key'],
                    'label' => $label,
                    'name' => $file['filename'],
                    'extension' => $file['ext'],
                    'size' => (int) $file['fileSize'],
                    'downloadUrl' => $this->generateUrl('registration_record_attachment_download', [
                        'recordNo' => $record['recordNo'],
                        'fieldKey' => $field['key'],
                    ]),
                ];
                continue;
            }
            if (!array_key_exists($field['key'], $record['formData'])) {
                continue;
            }
            $section = isset($field['section']) ? $field['section'] : ('base' === $field['scope'] ? 'base' : 'registration');
            $sections['base' === $section ? 'base' : 'custom'][] = [
                'key' => $field['key'],
                'label' => $label,
                'value' => $this->formatValue($field, $record['formData'][$field['key']], $locale),
            ];
        }

        return [
            'recordNo' => $record['recordNo'],
            'applicantName' => $record['applicantName'],
            'registrationId' => (int) $record['registrationId'],
            'projectTitle' => $project['title'],
            'typeCode' => $project['typeCode'],
            'typeName' => $type ? $type['name'] : ['zh' => '', 'en' => ''],
            'createdTime' => (int) $record['createdTime'],
            'baseFields' => $sections['base'],
            'customFields' => $sections['custom'],
            'attachments' => $sections['attachments'],
        ];
    }

    private function formatValue(array $field, $value, $locale)
    {
        if ('datetime' === $field['type'] && is_numeric($value)) {
            return date('Y-m-d H:i', $value);
        }
        if (in_array($field['type'], ['select', 'radio', 'checkbox'], true)) {
            $selected = is_array($value) ? $value : [$value];
            $labels = [];
            foreach ($field['config']['options'] as $option) {
                if (in_array($option['value'], $selected, true)) {
                    $labels[] = LangText::get($option['label'], $locale);
                }
            }

            return implode(0 === strpos(strtolower((string) $locale), 'en') ? ', ' : '、', $labels);
        }

        return is_scalar($value) ? (string) $value : '';
    }

    private function indexBy(array $items, $key)
    {
        $indexed = [];
        foreach ($items as $item) {
            $indexed[$item[$key]] = $item;
        }

        return $indexed;
    }

    /**
     * @return RegistrationRecordService
     */
    private function getRecordService()
    {
        return $this->service('Registration:RegistrationRecordService');
    }

    /**
     * @return RegistrationService
     */
    private function getRegistrationService()
    {
        return $this->service('Registration:RegistrationService');
    }

    /**
     * @return RegistrationTypeConfigService
     */
    private function getTypeConfigService()
    {
        return $this->service('Registration:RegistrationTypeConfigService');
    }

    /**
     * @return UploadFileService
     */
    private function getUploadFileService()
    {
        return $this->service('File:UploadFileService');
    }

    /**
     * @return LogService
     */
    private function getLogService()
    {
        return $this->service('System:LogService');
    }
}
