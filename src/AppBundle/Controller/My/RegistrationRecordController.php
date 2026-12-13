<?php

namespace AppBundle\Controller\My;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\Paginator;
use AppBundle\Controller\BaseController;
use Biz\File\Service\UploadFileService;
use Biz\Registration\LangText;
use Biz\Registration\Service\RegistrationRecordService;
use Biz\Registration\Service\RegistrationService;
use Biz\Registration\Service\RegistrationTypeConfigService;
use Symfony\Component\HttpFoundation\Request;

class RegistrationRecordController extends BaseController
{
    public function indexAction(Request $request)
    {
        $this->assertModuleEnabled();
        $userId = $this->getCurrentUser()->getId();
        $conditions = ['userId' => $userId];
        $paginator = new Paginator($request, $this->getRecordService()->countRecords($conditions), 20);
        $records = $this->getRecordService()->searchRecords(
            $conditions,
            ['createdTime' => 'DESC', 'id' => 'DESC'],
            $paginator->getOffsetCount(),
            $paginator->getPerPageCount()
        );
        $records = $this->decorateRecords($records, $request->getLocale());

        return $this->render('my/registration-record/index.html.twig', [
            'records' => $records,
            'paginator' => $paginator,
            'side_nav' => 'my-registration-records',
        ]);
    }

    public function showAction(Request $request, $recordNo)
    {
        $this->assertModuleEnabled();
        $record = $this->getRecordService()->getRecordByNo($recordNo);
        if (!$record || (int) $record['userId'] !== (int) $this->getCurrentUser()->getId()) {
            throw $this->createNotFoundException();
        }

        $projects = $this->getRegistrationService()->findRegistrationsByIdsForRecords([$record['registrationId']]);
        if (!$projects) {
            throw $this->createNotFoundException();
        }
        $project = $projects[0];
        $type = $this->findType($project['typeCode']);
        $rows = $this->buildDisplayRows($project['formSchema']['fields'], $record, $request->getLocale());

        return $this->render('my/registration-record/show.html.twig', [
            'record' => $record,
            'projectTitle' => LangText::get($project['title'], $request->getLocale()),
            'typeName' => $type ? LangText::get($type['name'], $request->getLocale()) : $project['typeCode'],
            'baseRows' => $rows['base'],
            'customRows' => $rows['custom'],
            'attachments' => $rows['attachments'],
            'side_nav' => 'my-registration-records',
        ]);
    }

    private function decorateRecords(array $records, $locale)
    {
        $projects = $this->getRegistrationService()->findRegistrationsByIdsForRecords(
            ArrayToolkit::column($records, 'registrationId')
        );
        $projects = ArrayToolkit::index($projects, 'id');
        $types = ArrayToolkit::index($this->getTypeConfigService()->findTypes(), 'typeCode');

        foreach ($records as &$record) {
            $project = isset($projects[$record['registrationId']]) ? $projects[$record['registrationId']] : null;
            $record['projectTitle'] = $project ? LangText::get($project['title'], $locale) : '';
            $record['typeName'] = $project && isset($types[$project['typeCode']])
                ? LangText::get($types[$project['typeCode']]['name'], $locale)
                : '';
        }

        return $records;
    }

    private function buildDisplayRows(array $fields, array $record, $locale)
    {
        $rows = ['base' => [], 'custom' => [], 'attachments' => []];
        foreach ($fields as $field) {
            if (empty($field['enabled'])) {
                continue;
            }
            $label = LangText::get($field['label'], $locale);
            if ('file' === $field['type']) {
                if (!isset($record['attachmentMap'][$field['key']])) {
                    continue;
                }
                $file = $this->getUploadFileService()->getFile($record['attachmentMap'][$field['key']]);
                $rows['attachments'][] = [
                    'label' => $label,
                    'file' => $file,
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
            $rows['base' === $field['scope'] ? 'base' : 'custom'][] = [
                'label' => $label,
                'value' => $this->formatValue($field, $record['formData'][$field['key']], $locale),
            ];
        }

        return $rows;
    }

    private function formatValue(array $field, $value, $locale)
    {
        if ('datetime' === $field['type'] && is_numeric($value)) {
            return date('Y-m-d H:i', $value);
        }
        if (in_array($field['type'], ['select', 'radio', 'checkbox'], true)) {
            $labels = [];
            $selected = is_array($value) ? $value : [$value];
            foreach ($field['config']['options'] as $option) {
                if (in_array($option['value'], $selected, true)) {
                    $labels[] = LangText::get($option['label'], $locale);
                }
            }

            return implode(0 === strpos(strtolower($locale), 'en') ? ', ' : '、', $labels);
        }

        return is_scalar($value) ? (string) $value : '';
    }

    private function findType($typeCode)
    {
        foreach ($this->getTypeConfigService()->findTypes() as $type) {
            if ($typeCode === $type['typeCode']) {
                return $type;
            }
        }

        return null;
    }

    private function assertModuleEnabled()
    {
        if (!$this->getTypeConfigService()->isModuleEnabled()) {
            throw $this->createNotFoundException();
        }
    }

    /**
     * @return RegistrationRecordService
     */
    private function getRecordService()
    {
        return $this->getBiz()->service('Registration:RegistrationRecordService');
    }

    /**
     * @return RegistrationService
     */
    private function getRegistrationService()
    {
        return $this->getBiz()->service('Registration:RegistrationService');
    }

    /**
     * @return RegistrationTypeConfigService
     */
    private function getTypeConfigService()
    {
        return $this->getBiz()->service('Registration:RegistrationTypeConfigService');
    }

    /**
     * @return UploadFileService
     */
    private function getUploadFileService()
    {
        return $this->getBiz()->service('File:UploadFileService');
    }
}
