<?php

namespace Biz\Registration\Export;

use Biz\File\Service\UploadFileService;
use Biz\Registration\Form\FormSchemaValidator;
use Biz\Registration\LangText;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationRecordService;
use Biz\Registration\Service\RegistrationService;
use Biz\Registration\Service\RegistrationTypeConfigService;
use Codeages\Biz\Framework\Context\Biz;

class RegistrationExportArchiveBuilder
{
    const BATCH_SIZE = 500;

    const STORED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'docx'];

    const FIXED_VALUE_KEYS = ['name', 'email', 'school'];

    private $biz;

    private $storage;

    public function __construct(Biz $biz, $storage = null)
    {
        $this->biz = $biz;
        $this->storage = $storage ?: new RegistrationExportStorage($biz['topxia.upload.private_directory']);
    }

    public function build(array $token, array $recordIds, $progressCallback = null)
    {
        $tokenId = isset($token['id']) ? $token['id'] : 0;
        $locale = isset($token['data']['locale']) ? $token['data']['locale'] : 'zh_CN';
        $tempDirectory = $this->storage->createFreshTempDirectory($tokenId);
        $excel = null;

        try {
            $context = $this->inspectRecords($recordIds);
            $excelPath = $tempDirectory.'/registration-records.xlsx';
            $manifest = $this->writeWorkbook($excelPath, $recordIds, $context, $locale, $progressCallback, $excel);
            $this->closeWorkbook($excel);

            $fileName = 'registration-records-'.date('Ymd').'.zip';
            $partPath = $tempDirectory.'/'.$fileName.'.part';
            $zip = $this->openArchive($partPath);
            try {
                $this->addArchiveFile($zip, $excelPath, 'registration-records.xlsx', false);
                $this->archiveAttachments($zip, $tempDirectory, $manifest, $progressCallback);
            } finally {
                $this->closeArchive($zip);
            }

            $resultPath = $this->storage->moveResult($partPath, $tokenId, $fileName);

            return [
                'fileName' => $fileName,
                'fileSize' => (int) filesize($resultPath),
                'path' => $resultPath,
            ];
        } finally {
            $this->closeWorkbook($excel);
            $this->storage->removeTempDirectory($tokenId);
        }
    }

    private function inspectRecords(array $recordIds)
    {
        $recordIds = $this->normalizeRecordIds($recordIds);
        $registrationIds = [];
        $maxAttachmentCount = 0;
        foreach (array_chunk($recordIds, self::BATCH_SIZE) as $batchIds) {
            foreach ($this->loadRecordsInOrder($batchIds) as $record) {
                $registrationIds[(int) $record['registrationId']] = true;
                $maxAttachmentCount = max($maxAttachmentCount, count($record['attachmentMap']));
            }
        }

        $projects = [];
        foreach (array_chunk(array_keys($registrationIds), self::BATCH_SIZE) as $batchIds) {
            foreach ($this->getRegistrationService()->findRegistrationsByIdsForRecords($batchIds) as $project) {
                $projects[(int) $project['id']] = $project;
            }
        }
        if (count($projects) !== count($registrationIds)) {
            throw RegistrationException::EXPORT_SELECTION_INVALID();
        }

        $types = [];
        foreach ($this->getTypeConfigService()->findTypes() as $type) {
            $types[$type['typeCode']] = $type;
        }
        foreach ($projects as $project) {
            if (!isset($types[$project['typeCode']])) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }
        }

        return [
            'projects' => $projects,
            'types' => $types,
            'singleProject' => 1 === count($projects),
            'maxAttachmentCount' => $maxAttachmentCount,
        ];
    }

    private function writeWorkbook($excelPath, array $recordIds, array $context, $locale, $progressCallback, &$excel)
    {
        \PHPExcel_CachedObjectStorageFactory::finalize();
        if (!\PHPExcel_Settings::setCacheStorageMethod(
            \PHPExcel_CachedObjectStorageFactory::cache_to_discISAM,
            ['dir' => dirname($excelPath)]
        )) {
            throw new \RuntimeException('PHPExcel disk cache is unavailable.');
        }

        $excel = new \PHPExcel();
        $sheet = $excel->getActiveSheet();
        $sheet->setTitle($this->isEnglish($locale) ? 'Registration records' : '报名记录');
        $columns = $this->buildColumns($context, $locale);
        $this->writeHeader($sheet, $columns);

        $manifest = [];
        $processed = 0;
        $rowNumber = 2;
        foreach (array_chunk($this->normalizeRecordIds($recordIds), self::BATCH_SIZE) as $batchIds) {
            $records = $this->loadRecordsInOrder($batchIds);
            $files = $this->loadFiles($records);
            foreach ($records as $record) {
                $project = $context['projects'][(int) $record['registrationId']];
                $type = $context['types'][$project['typeCode']];
                $cells = $this->buildRow($record, $project, $type, $columns, $files, $locale, $manifest);
                $this->writeRow($sheet, $rowNumber++, $cells);
            }
            $processed += count($records);
            $this->notifyProgress($progressCallback, 'records', $processed);
        }

        $lastColumn = \PHPExcel_Cell::stringFromColumnIndex(count($columns) - 1);
        $sheet->freezePane('A2');
        $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true);
        if ($rowNumber > 2) {
            $sheet->getStyle('A2:'.$lastColumn.($rowNumber - 1))->getAlignment()->setVertical(\PHPExcel_Style_Alignment::VERTICAL_TOP);
        }
        foreach ($columns as $index => $column) {
            $letter = \PHPExcel_Cell::stringFromColumnIndex($index);
            $width = 'registrationInfo' === $column['kind'] ? 50 : ('file' === $column['kind'] ? 36 : 22);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        $writer = \PHPExcel_IOFactory::createWriter($excel, 'Excel2007');
        $writer->save($excelPath);

        return $manifest;
    }

    private function buildColumns(array $context, $locale)
    {
        $texts = $this->texts($locale);
        $columns = [
            ['kind' => 'fixed', 'key' => 'recordNo', 'label' => $texts['recordNo']],
            ['kind' => 'fixed', 'key' => 'type', 'label' => $texts['type']],
            ['kind' => 'fixed', 'key' => 'project', 'label' => $texts['project']],
            ['kind' => 'fixed', 'key' => 'name', 'label' => $texts['name']],
            ['kind' => 'fixed', 'key' => 'email', 'label' => $texts['email']],
            ['kind' => 'fixed', 'key' => 'school', 'label' => $texts['school']],
            ['kind' => 'fixed', 'key' => 'submittedTime', 'label' => $texts['submittedTime']],
        ];

        if (!$context['singleProject']) {
            $columns[] = ['kind' => 'registrationInfo', 'key' => 'registrationInfo', 'label' => $texts['registrationInfo']];
            for ($index = 1; $index <= $context['maxAttachmentCount']; ++$index) {
                $columns[] = ['kind' => 'file', 'key' => 'attachment_'.$index, 'label' => $texts['attachment'].' '.$index];
            }

            return $columns;
        }

        $project = reset($context['projects']);
        foreach ($project['formSchema']['fields'] as $field) {
            if (empty($field['enabled']) || in_array($field['key'], self::FIXED_VALUE_KEYS, true)) {
                continue;
            }
            $columns[] = [
                'kind' => 'file' === $field['type'] ? 'file' : 'field',
                'key' => $field['key'],
                'label' => LangText::get($field['label'], $locale),
                'field' => $field,
            ];
        }

        return $columns;
    }

    private function buildRow(array $record, array $project, array $type, array $columns, array $files, $locale, array &$manifest)
    {
        $fixed = [
            'recordNo' => $record['recordNo'],
            'type' => LangText::get($type['name'], $locale),
            'project' => LangText::get($project['title'], $locale),
            'name' => isset($record['formData']['name']) ? $record['formData']['name'] : $record['applicantName'],
            'email' => isset($record['formData']['email']) ? $record['formData']['email'] : '',
            'school' => isset($record['formData']['school']) ? $record['formData']['school'] : '',
            'submittedTime' => date('Y-m-d H:i:s', $record['createdTime']),
        ];
        $attachmentCells = $this->buildAttachmentCells($record, $project, $files, $locale, $manifest);
        $cells = [];
        $attachmentIndex = 0;
        foreach ($columns as $column) {
            if ('fixed' === $column['kind']) {
                $cells[] = ['value' => $fixed[$column['key']]];
            } elseif ('registrationInfo' === $column['kind']) {
                $cells[] = ['value' => $this->formatRegistrationInfo($record, $project, $locale)];
            } elseif ('field' === $column['kind']) {
                $value = array_key_exists($column['key'], $record['formData']) ? $record['formData'][$column['key']] : '';
                $cells[] = ['value' => $this->formatValue($column['field'], $value, $locale)];
            } elseif (isset($column['field'])) {
                $cells[] = isset($attachmentCells[$column['key']]) ? $attachmentCells[$column['key']] : ['value' => ''];
            } else {
                $cells[] = isset($attachmentCells[$attachmentIndex]) ? $attachmentCells[$attachmentIndex] : ['value' => ''];
                ++$attachmentIndex;
            }
        }

        return $cells;
    }

    private function buildAttachmentCells(array $record, array $project, array $files, $locale, array &$manifest)
    {
        if (!preg_match('/^REG-\d{6}-\d{6,}$/', $record['recordNo'])) {
            throw RegistrationException::EXPORT_SELECTION_INVALID();
        }

        $cellsByKey = [];
        $orderedCells = [];
        $knownKeys = [];
        foreach ($project['formSchema']['fields'] as $field) {
            if (empty($field['enabled']) || 'file' !== $field['type'] || !isset($record['attachmentMap'][$field['key']])) {
                continue;
            }
            $knownKeys[$field['key']] = true;
            $fileId = (int) $record['attachmentMap'][$field['key']];
            if (!isset($files[$fileId]) || 'ok' !== $files[$fileId]['status']) {
                throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
            }
            $file = $files[$fileId];
            $extension = strtolower(isset($file['ext']) ? $file['ext'] : pathinfo($file['filename'], PATHINFO_EXTENSION));
            if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $field['key'])
                || !in_array($extension, FormSchemaValidator::FILE_EXTENSIONS, true)) {
                throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
            }

            $entry = sprintf('attachments/%s/%s_%d.%s', $record['recordNo'], $field['key'], $fileId, $extension);
            $cell = [
                'value' => LangText::get($field['label'], $locale).$this->labelSeparator($locale).$file['filename'],
                'link' => $entry,
            ];
            $cellsByKey[$field['key']] = $cell;
            $orderedCells[] = $cell;
            $manifest[] = ['fileId' => $fileId, 'entry' => $entry, 'extension' => $extension];
        }
        if (array_diff(array_keys($record['attachmentMap']), array_keys($knownKeys))) {
            throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
        }

        return $cellsByKey + $orderedCells;
    }

    private function formatRegistrationInfo(array $record, array $project, $locale)
    {
        $lines = [];
        foreach ($project['formSchema']['fields'] as $field) {
            if (empty($field['enabled']) || 'file' === $field['type']
                || in_array($field['key'], self::FIXED_VALUE_KEYS, true)
                || !array_key_exists($field['key'], $record['formData'])) {
                continue;
            }
            $lines[] = LangText::get($field['label'], $locale).$this->labelSeparator($locale).$this->formatValue($field, $record['formData'][$field['key']], $locale);
        }

        return implode("\n", $lines);
    }

    private function formatValue(array $field, $value, $locale)
    {
        if ('datetime' === $field['type'] && is_numeric($value)) {
            return date('Y-m-d H:i:s', $value);
        }
        if (in_array($field['type'], ['select', 'radio', 'checkbox'], true)) {
            $selected = is_array($value) ? $value : [$value];
            $labels = [];
            foreach ($field['config']['options'] as $option) {
                if (in_array($option['value'], $selected, true)) {
                    $labels[] = LangText::get($option['label'], $locale);
                }
            }

            return implode($this->isEnglish($locale) ? ', ' : '、', $labels);
        }

        return is_scalar($value) ? (string) $value : '';
    }

    private function writeHeader(\PHPExcel_Worksheet $sheet, array $columns)
    {
        foreach ($columns as $columnIndex => $column) {
            $sheet->setCellValueExplicitByColumnAndRow(
                $columnIndex,
                1,
                (string) $column['label'],
                \PHPExcel_Cell_DataType::TYPE_STRING
            );
        }
    }

    private function writeRow(\PHPExcel_Worksheet $sheet, $rowNumber, array $cells)
    {
        foreach ($cells as $columnIndex => $cellData) {
            $cell = $sheet->getCellByColumnAndRow($columnIndex, $rowNumber);
            $cell->setValueExplicit((string) $cellData['value'], \PHPExcel_Cell_DataType::TYPE_STRING);
            if (!empty($cellData['link'])) {
                $cell->getHyperlink()->setUrl($cellData['link']);
                $cell->getStyle()->getFont()->getColor()->setARGB(\PHPExcel_Style_Color::COLOR_BLUE);
                $cell->getStyle()->getFont()->setUnderline(\PHPExcel_Style_Font::UNDERLINE_SINGLE);
            }
            if (false !== strpos((string) $cellData['value'], "\n")) {
                $cell->getStyle()->getAlignment()->setWrapText(true);
            }
        }
    }

    private function archiveAttachments(\ZipArchive $zip, $tempDirectory, array $manifest, $progressCallback)
    {
        $processed = 0;
        foreach ($manifest as $index => $item) {
            $file = $this->getUploadFileService()->getFile($item['fileId']);
            if (!$file || 'ok' !== $file['status']) {
                throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
            }

            if ('local' === $file['storage']) {
                $source = isset($file['fullpath']) ? $file['fullpath'] : '';
                if (!is_file($source) || !is_readable($source)
                    || (int) filesize($source) !== (int) $file['fileSize']) {
                    throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
                }
            } else {
                $source = $tempDirectory.'/attachment-'.$index.'.tmp';
                $this->downloadRemoteFile($file, $source);
            }
            $this->addArchiveFile(
                $zip,
                $source,
                $item['entry'],
                in_array($item['extension'], self::STORED_EXTENSIONS, true)
                    || in_array($item['extension'], FormSchemaValidator::VIDEO_EXTENSIONS, true)
            );

            ++$processed;
            if (0 === $processed % 20 || $processed === count($manifest)) {
                $this->notifyProgress($progressCallback, 'attachments', $processed);
            }
        }
        if (!$manifest) {
            $this->notifyProgress($progressCallback, 'attachments', 0);
        }
    }

    private function downloadRemoteFile(array $file, $targetPath)
    {
        $download = $this->getUploadFileService()->getDownloadMetas($file['id'], true);
        $url = isset($download['url']) ? $download['url'] : '';
        if (!is_string($url) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new \RuntimeException('Registration attachment download URL is unavailable.');
        }

        $target = @fopen($targetPath, 'wb');
        if (!$target) {
            throw new \RuntimeException('Registration attachment temp file cannot be created.');
        }
        try {
            if (function_exists('curl_init')) {
                $curl = curl_init($url);
                curl_setopt($curl, CURLOPT_FILE, $target);
                curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($curl, CURLOPT_FAILONERROR, true);
                curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 30);
                curl_setopt($curl, CURLOPT_TIMEOUT, 0);
                $success = curl_exec($curl);
                $error = curl_error($curl);
                curl_close($curl);
                if (!$success) {
                    throw new \RuntimeException('Registration attachment download failed: '.$error);
                }
            } else {
                $source = @fopen($url, 'rb', false, stream_context_create(['http' => ['timeout' => 300, 'follow_location' => 1]]));
                if (!$source) {
                    throw new \RuntimeException('Registration attachment download failed.');
                }
                try {
                    if (false === stream_copy_to_stream($source, $target)) {
                        throw new \RuntimeException('Registration attachment stream copy failed.');
                    }
                } finally {
                    fclose($source);
                }
            }
        } finally {
            fclose($target);
        }

        if (!is_file($targetPath) || !is_readable($targetPath)
            || (int) filesize($targetPath) !== (int) $file['fileSize']) {
            throw new \RuntimeException('Registration attachment download is incomplete.');
        }
    }

    private function openArchive($partPath)
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($partPath, \ZipArchive::CREATE)) {
            throw new \RuntimeException('Registration export ZIP cannot be opened.');
        }

        return $zip;
    }

    private function addArchiveFile(\ZipArchive $zip, $sourcePath, $entryName, $store)
    {
        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new \RuntimeException('Registration export source file is unreadable.');
        }

        if (!$zip->addFile($sourcePath, $entryName)) {
            throw new \RuntimeException('Registration export file cannot be added to ZIP.');
        }
        if ($store && !$zip->setCompressionName($entryName, \ZipArchive::CM_STORE)) {
            throw new \RuntimeException('Registration export ZIP compression cannot be set.');
        }
    }

    private function closeArchive(\ZipArchive $zip)
    {
        if (!$zip->close()) {
            throw new \RuntimeException('Registration export ZIP cannot be closed.');
        }
    }

    private function loadRecordsInOrder(array $ids)
    {
        $records = $this->getRecordService()->findRecordsByIds($ids);
        $indexed = [];
        foreach ($records as $record) {
            $indexed[(int) $record['id']] = $record;
        }
        if (count($indexed) !== count($ids)) {
            throw RegistrationException::EXPORT_SELECTION_INVALID();
        }

        return array_map(function ($id) use ($indexed) {
            return $indexed[$id];
        }, $ids);
    }

    private function loadFiles(array $records)
    {
        $fileIds = [];
        foreach ($records as $record) {
            foreach ($record['attachmentMap'] as $fileId) {
                $fileIds[(int) $fileId] = true;
            }
        }

        $files = [];
        foreach (array_chunk(array_keys($fileIds), self::BATCH_SIZE) as $batchIds) {
            foreach ($this->getUploadFileService()->findFilesByIds($batchIds) as $file) {
                $files[(int) $file['id']] = $file;
            }
        }
        if (count($files) !== count($fileIds)) {
            throw RegistrationException::EXPORT_ATTACHMENT_UNAVAILABLE();
        }

        return $files;
    }

    private function normalizeRecordIds(array $recordIds)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $recordIds), function ($id) {
            return $id > 0;
        })));
        if (!$ids || count($ids) !== count($recordIds)) {
            throw RegistrationException::EXPORT_SELECTION_INVALID();
        }

        return $ids;
    }

    private function closeWorkbook(&$excel)
    {
        if ($excel instanceof \PHPExcel) {
            $excel->disconnectWorksheets();
            $excel = null;
        }
        \PHPExcel_CachedObjectStorageFactory::finalize();
    }

    private function notifyProgress($callback, $phase, $processed)
    {
        if (is_callable($callback)) {
            call_user_func($callback, $phase, $processed);
        }
    }

    private function texts($locale)
    {
        if ($this->isEnglish($locale)) {
            return [
                'recordNo' => 'Record number',
                'type' => 'Registration type',
                'project' => 'Project',
                'name' => 'Name',
                'email' => 'Email',
                'school' => 'School',
                'submittedTime' => 'Submitted time',
                'registrationInfo' => 'Registration information',
                'attachment' => 'Attachment',
            ];
        }

        return [
            'recordNo' => '报名编号',
            'type' => '报名类型',
            'project' => '项目标题',
            'name' => '姓名',
            'email' => '邮箱',
            'school' => '学校',
            'submittedTime' => '提交时间',
            'registrationInfo' => '报名信息',
            'attachment' => '附件',
        ];
    }

    private function isEnglish($locale)
    {
        return 0 === strpos(strtolower((string) $locale), 'en');
    }

    private function labelSeparator($locale)
    {
        return $this->isEnglish($locale) ? ': ' : '：';
    }

    /**
     * @return RegistrationRecordService
     */
    protected function getRecordService()
    {
        return $this->biz->service('Registration:RegistrationRecordService');
    }

    /**
     * @return RegistrationService
     */
    protected function getRegistrationService()
    {
        return $this->biz->service('Registration:RegistrationService');
    }

    /**
     * @return RegistrationTypeConfigService
     */
    protected function getTypeConfigService()
    {
        return $this->biz->service('Registration:RegistrationTypeConfigService');
    }

    /**
     * @return UploadFileService
     */
    protected function getUploadFileService()
    {
        return $this->biz->service('File:UploadFileService');
    }
}
