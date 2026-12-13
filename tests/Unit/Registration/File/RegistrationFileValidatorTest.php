<?php

namespace Tests\Unit\Registration\File;

use Biz\Registration\File\RegistrationFileValidator;
use Biz\Registration\RegistrationException;

class RegistrationFileValidatorTest extends \PHPUnit_Framework_TestCase
{
    private $path;

    protected function tearDown()
    {
        if ($this->path && is_file($this->path)) {
            unlink($this->path);
        }
    }

    /**
     * @dataProvider validVideoFileProvider
     */
    public function testAcceptsPrivateOwnedVideoWithValidMimeAndSignature($extension, $content)
    {
        $this->path = tempnam(sys_get_temp_dir(), 'registration-video-');
        file_put_contents($this->path, $content);

        $field = $this->videoField();
        $file = $this->file($this->path, 'video.'.$extension);
        (new RegistrationFileValidator())->validateUploadedFile(
            $field,
            $file,
            10,
            20,
            str_repeat('a', 64),
            200,
            0,
            $file
        );

        $this->assertTrue(true);
    }

    public function validVideoFileProvider()
    {
        return [
            ['mp4', pack('N', 24).'ftypisom'.str_repeat("\0", 64)],
            ['mov', pack('N', 20).'ftypqt  '.str_repeat("\0", 64)],
            ['m4v', pack('N', 20).'ftypM4V '.str_repeat("\0", 64)],
            ['avi', 'RIFF'.pack('V', 72).'AVI '.str_repeat("\0", 64)],
            ['mkv', "\x1A\x45\xDF\xA3".str_repeat("\0", 72)],
            ['webm', "\x1A\x45\xDF\xA3".str_repeat("\0", 72)],
            ['mpeg', "\x00\x00\x01\xBA".str_repeat("\0", 72)],
            ['mpg', "\x00\x00\x01\xB3".str_repeat("\0", 72)],
            ['wmv', "\x30\x26\xB2\x75\x8E\x66\xCF\x11\xA6\xD9\x00\xAA\x00\x62\xCE\x6C".str_repeat("\0", 64)],
            ['flv', "FLV\x01\x01\x00\x00\x00\x09".str_repeat("\0", 64)],
            ['3gp', pack('N', 20).'ftyp3gp5'.str_repeat("\0", 64)],
        ];
    }

    public function testRejectsFakeMp4Signature()
    {
        $this->path = tempnam(sys_get_temp_dir(), 'registration-mp4-');
        file_put_contents($this->path, str_repeat('x', 24));

        $this->setExpectedException(RegistrationException::class, 'exception.registration.attachment_invalid');
        $file = $this->file($this->path);
        (new RegistrationFileValidator())->validateUploadedFile(
            $this->videoField(),
            $file,
            10,
            20,
            str_repeat('a', 64),
            200,
            0,
            $file
        );
    }

    /**
     * @dataProvider invalidOwnershipProvider
     */
    public function testRejectsWrongOwnershipFieldOrUsage(array $changes, $usedCount)
    {
        $this->path = tempnam(sys_get_temp_dir(), 'registration-mp4-');
        file_put_contents($this->path, pack('N', 24).'ftypisom'.str_repeat("\0", 12));
        $file = array_replace_recursive($this->file($this->path), $changes);

        $this->setExpectedException(RegistrationException::class, 'exception.registration.attachment_invalid');
        (new RegistrationFileValidator())->validateUploadedFile(
            $this->videoField(),
            $file,
            10,
            20,
            str_repeat('a', 64),
            200,
            $usedCount,
            $file
        );
    }

    public function invalidOwnershipProvider()
    {
        return [
            [['createdUserId' => 99], 0],
            [['metas' => ['registration' => ['fieldKey' => 'other_file']]], 0],
            [[], 1],
        ];
    }

    public function testRejectsOversizedDeclaration()
    {
        $this->setExpectedException(RegistrationException::class, 'exception.registration.attachment_invalid');
        (new RegistrationFileValidator())->validateDeclaration($this->videoField(), 'intro.mp4', 201 * 1024 * 1024, 200);
    }

    /**
     * @dataProvider videoExtensionProvider
     */
    public function testAcceptsConfiguredVideoExtension($extension)
    {
        (new RegistrationFileValidator())->validateDeclaration(
            $this->videoField(),
            'intro.'.$extension,
            1024,
            200
        );

        $this->assertTrue(true);
    }

    public function videoExtensionProvider()
    {
        return array_map(function ($extension) {
            return [$extension];
        }, \Biz\Registration\Form\FormSchemaValidator::VIDEO_EXTENSIONS);
    }

    public function testAcceptsUtf8DocumentFilename()
    {
        (new RegistrationFileValidator())->validateDeclaration(
            $this->documentField(),
            '﹝EduSoho企培版﹞PDF.pdf',
            9165834,
            200
        );

        $this->assertTrue(true);
    }

    /**
     * @dataProvider pathFilenameProvider
     */
    public function testRejectsPathFilename($filename)
    {
        $this->setExpectedException(RegistrationException::class, 'exception.registration.attachment_invalid');
        (new RegistrationFileValidator())->validateDeclaration($this->documentField(), $filename, 1024, 200);
    }

    public function pathFilenameProvider()
    {
        return [
            ['directory/resume.pdf'],
            ['directory\\resume.pdf'],
        ];
    }

    public function testAcceptsNearLimitCloudPdfWithoutRemoteMetadata()
    {
        (new RegistrationFileValidator())->validateUploadedFile(
            $this->documentField(),
            $this->cloudPdfFile(9 * 1024 * 1024),
            10,
            20,
            str_repeat('a', 64),
            200,
            0
        );

        $this->assertTrue(true);
    }

    public function testRejectsOversizedCloudPdf()
    {
        $this->setExpectedException(RegistrationException::class, 'exception.registration.attachment_invalid');
        (new RegistrationFileValidator())->validateUploadedFile(
            $this->documentField(),
            $this->cloudPdfFile(11 * 1024 * 1024),
            10,
            20,
            str_repeat('a', 64),
            200,
            0
        );
    }

    private function videoField()
    {
        return [
            'key' => 'intro_video',
            'type' => 'file',
            'config' => [
                'accept' => \Biz\Registration\Form\FormSchemaValidator::VIDEO_EXTENSIONS,
                'maxFiles' => 1,
                'maxVideoSizeMb' => 500,
            ],
        ];
    }

    private function documentField()
    {
        return [
            'key' => 'resume',
            'type' => 'file',
            'config' => [
                'accept' => ['pdf'],
                'maxFiles' => 1,
                'maxSizeMb' => 10,
            ],
        ];
    }

    private function cloudPdfFile($size)
    {
        return [
            'id' => 31,
            'filename' => 'resume.pdf',
            'fileSize' => $size,
            'status' => 'ok',
            'createdUserId' => 20,
            'targetType' => RegistrationFileValidator::TEMP_TARGET_TYPE,
            'targetId' => 20,
            'usedCount' => 0,
            'storage' => 'cloud',
            'metas' => [
                'registration' => [
                    'registrationId' => 10,
                    'fieldKey' => 'resume',
                    'schemaHash' => str_repeat('a', 64),
                ],
            ],
        ];
    }

    private function file($path, $filename = 'intro.mp4')
    {
        return [
            'id' => 30,
            'filename' => $filename,
            'fileSize' => filesize($path),
            'status' => 'ok',
            'createdUserId' => 20,
            'targetType' => RegistrationFileValidator::TEMP_TARGET_TYPE,
            'targetId' => 20,
            'usedCount' => 0,
            'storage' => 'local',
            'fullpath' => $path,
            'metas' => [
                'registration' => [
                    'registrationId' => 10,
                    'fieldKey' => 'intro_video',
                    'schemaHash' => str_repeat('a', 64),
                ],
            ],
        ];
    }
}
