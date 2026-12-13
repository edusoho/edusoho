<?php

namespace Tests\Unit\Registration\Export;

use Biz\Registration\Export\RegistrationExportArchiveBuilder;
use Biz\Registration\Export\RegistrationExportStorage;
use Biz\Registration\Form\DefaultSchemaFactory;
use Codeages\Biz\Framework\Context\Biz;
use Symfony\Component\Filesystem\Filesystem;

class RegistrationExportArchiveBuilderTest extends \PHPUnit_Framework_TestCase
{
    private $directory;

    protected function setUp()
    {
        $this->directory = sys_get_temp_dir().'/registration-export-test-'.uniqid();
        mkdir($this->directory, 0777, true);
    }

    protected function tearDown()
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testBuildsExcelAndStoredAttachmentWithRelativeHyperlink()
    {
        $schema = $this->schema([
            $this->field('target_role', 'text', '意向岗位', 'Target role', true, ['maxLength' => 255]),
            $this->field('available_date', 'date', '到岗时间', 'Available date'),
            $this->field('profile', 'textarea', '个人简介', 'Profile', true, ['maxLength' => 5000]),
            $this->field('resume', 'file', '简历', 'Resume', true, [
                'accept' => ['pdf', 'doc', 'docx'],
                'maxFiles' => 1,
                'maxSizeMb' => 10,
            ]),
        ]);
        $attachmentPath = $this->directory.'/resume.pdf';
        file_put_contents($attachmentPath, '%PDF-test');
        $project = $this->project(10, 'jobs', 'Export job', $schema);
        $record = $this->record(1, 10, 'REG-260819-000001', [
            'name' => '=2+2',
            'nationality' => 'China',
            'email' => 'alice@example.com',
            'school' => 'Fudan University',
            'target_role' => 'Product manager',
            'profile' => 'Profile',
        ], ['resume' => 501]);
        $file = [
            'id' => 501,
            'filename' => 'alice-resume.pdf',
            'ext' => 'pdf',
            'fileSize' => filesize($attachmentPath),
            'status' => 'ok',
            'storage' => 'local',
            'fullpath' => $attachmentPath,
        ];

        $progress = [];
        $builder = $this->builder([$record], [$project], [$this->type('jobs', '职业发展')], [$file]);
        $result = $builder->build(
            ['id' => 123, 'data' => ['locale' => 'zh_CN']],
            [1],
            function ($phase, $processed) use (&$progress) {
                $progress[$phase] = $processed;
            }
        );

        $this->assertSame(['records' => 1, 'attachments' => 1], $progress);
        $this->assertFileExists($result['path']);
        $this->assertDirectoryNotExists($this->directory.'/registration-export/tmp/123');

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($result['path']));
        $attachmentEntry = 'attachments/REG-260819-000001/resume_501.pdf';
        $this->assertNotFalse($zip->locateName('registration-records.xlsx'));
        $this->assertNotFalse($zip->locateName($attachmentEntry));
        $this->assertSame(\ZipArchive::CM_STORE, $zip->statName($attachmentEntry)['comp_method']);
        $extractDirectory = $this->directory.'/extracted';
        $zip->extractTo($extractDirectory);
        $zip->close();

        $excel = \PHPExcel_IOFactory::load($extractDirectory.'/registration-records.xlsx');
        $sheet = $excel->getActiveSheet();
        $this->assertSame('报名编号', $sheet->getCell('A1')->getValue());
        $this->assertSame('=2+2', $sheet->getCell('D2')->getValue());
        $this->assertSame(\PHPExcel_Cell_DataType::TYPE_STRING, $sheet->getCell('D2')->getDataType());
        $this->assertSame($attachmentEntry, $sheet->getCell('L2')->getHyperlink()->getUrl());
        $this->assertSame('', $sheet->getAutoFilter()->getRange());
    }

    public function testCrossProjectExportUsesOneRegistrationInformationColumn()
    {
        $schema = $this->schema([
            $this->field('wechat', 'text', '微信号', 'WeChat', true, ['maxLength' => 100]),
        ]);
        $projects = [
            $this->project(10, 'events', 'Event A', $schema),
            $this->project(11, 'events', 'Event B', $schema),
        ];
        $records = [
            $this->record(1, 10, 'REG-260819-000001', [
                'name' => 'Alice', 'nationality' => 'China', 'email' => 'a@example.com',
                'school' => 'School A', 'wechat' => 'alice',
            ]),
            $this->record(2, 11, 'REG-260819-000002', [
                'name' => 'Bob', 'nationality' => 'Brazil', 'email' => 'b@example.com',
                'school' => 'School B', 'wechat' => 'bob',
            ]),
        ];

        $builder = $this->builder($records, $projects, [$this->type('events', '活动中心')], []);
        $result = $builder->build(['id' => 124, 'data' => ['locale' => 'zh_CN']], [1, 2]);
        $zip = new \ZipArchive();
        $zip->open($result['path']);
        $extractDirectory = $this->directory.'/cross';
        $zip->extractTo($extractDirectory);
        $zip->close();

        $sheet = \PHPExcel_IOFactory::load($extractDirectory.'/registration-records.xlsx')->getActiveSheet();
        $this->assertSame('报名信息', $sheet->getCell('H1')->getValue());
        $this->assertNotFalse(strpos($sheet->getCell('H2')->getValue(), "国籍：中国\n微信号：alice"));
        $this->assertSame('H', $sheet->getHighestColumn());
    }

    private function builder(array $records, array $projects, array $types, array $files)
    {
        $biz = new Biz();
        $biz['topxia.upload.private_directory'] = $this->directory;

        return new TestableRegistrationExportArchiveBuilder(
            $biz,
            new RegistrationExportStorage($this->directory),
            new FakeRecordService($records),
            new FakeRegistrationService($projects),
            new FakeTypeService($types),
            new FakeUploadFileService($files)
        );
    }

    private function schema(array $fields)
    {
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'] = array_merge($schema['fields'], $fields);

        return $schema;
    }

    private function field($key, $type, $zh, $en, $required = false, array $config = [])
    {
        return [
            'key' => $key,
            'scope' => 'custom',
            'section' => 'file' === $type ? 'files' : 'registration',
            'type' => $type,
            'label' => ['zh' => $zh, 'en' => $en],
            'required' => $required,
            'enabled' => true,
            'config' => $config,
        ];
    }

    private function project($id, $typeCode, $title, array $schema)
    {
        return [
            'id' => $id,
            'typeCode' => $typeCode,
            'title' => ['zh' => $title, 'en' => $title],
            'formSchema' => $schema,
        ];
    }

    private function record($id, $registrationId, $recordNo, array $formData, array $attachmentMap = [])
    {
        return [
            'id' => $id,
            'registrationId' => $registrationId,
            'recordNo' => $recordNo,
            'applicantName' => $formData['name'],
            'formData' => $formData,
            'attachmentMap' => $attachmentMap,
            'createdTime' => 1787101200,
        ];
    }

    private function type($typeCode, $name)
    {
        return ['typeCode' => $typeCode, 'name' => ['zh' => $name, 'en' => $name]];
    }
}

class TestableRegistrationExportArchiveBuilder extends RegistrationExportArchiveBuilder
{
    private $recordService;
    private $registrationService;
    private $typeService;
    private $fileService;

    public function __construct($biz, $storage, $recordService, $registrationService, $typeService, $fileService)
    {
        parent::__construct($biz, $storage);
        $this->recordService = $recordService;
        $this->registrationService = $registrationService;
        $this->typeService = $typeService;
        $this->fileService = $fileService;
    }

    protected function getRecordService()
    {
        return $this->recordService;
    }

    protected function getRegistrationService()
    {
        return $this->registrationService;
    }

    protected function getTypeConfigService()
    {
        return $this->typeService;
    }

    protected function getUploadFileService()
    {
        return $this->fileService;
    }
}

class FakeRecordService
{
    private $records;

    public function __construct(array $records)
    {
        $this->records = $records;
    }

    public function findRecordsByIds(array $ids)
    {
        return array_values(array_filter($this->records, function ($record) use ($ids) {
            return in_array($record['id'], $ids, true);
        }));
    }
}

class FakeRegistrationService
{
    private $projects;

    public function __construct(array $projects)
    {
        $this->projects = $projects;
    }

    public function findRegistrationsByIdsForRecords(array $ids)
    {
        return array_values(array_filter($this->projects, function ($project) use ($ids) {
            return in_array($project['id'], $ids, true);
        }));
    }
}

class FakeTypeService
{
    private $types;

    public function __construct(array $types)
    {
        $this->types = $types;
    }

    public function findTypes()
    {
        return $this->types;
    }
}

class FakeUploadFileService
{
    private $files = [];

    public function __construct(array $files)
    {
        foreach ($files as $file) {
            $this->files[$file['id']] = $file;
        }
    }

    public function findFilesByIds(array $ids)
    {
        return array_values(array_intersect_key($this->files ?: [], array_flip($ids)));
    }

    public function getFile($id)
    {
        return isset($this->files[$id]) ? $this->files[$id] : null;
    }
}
