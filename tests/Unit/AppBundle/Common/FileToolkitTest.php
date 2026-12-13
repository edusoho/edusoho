<?php

namespace AppBundle\Common\Tests;

use AppBundle\Common\FileToolkit;
use Symfony\Component\HttpFoundation\File\File;

class FileTookitTest extends \PHPUnit_Framework_TestCase
{
    public function testMungeFilename()
    {
        $this->assertEquals('test.html_.twig', FileToolkit::mungeFilename('test.html.twig', 'twig'));
        $this->assertEquals('test.html.twig', FileToolkit::mungeFilename('test.html.twig', 'html'));
    }

    public function testValidateFileExtension()
    {
        $file = new File(__DIR__.'/File/testblock-cfcd208495d565ef66e7dff9f98764da.html');
        $result = FileToolkit::validateFileExtension($file, 'html jpeg');

        $this->assertEmpty($result);

        $result = FileToolkit::validateFileExtension($file);
        $this->assertEquals(['只允许上传以下扩展名的文件：jpg jpeg gif png txt doc docx xls xlsx pdf ppt pptx pps ods odp mp4 mp3 avi flv wmv wma mov zip rar gz tar 7z swf ico emf'], $result);

        $result = FileToolkit::validateFileExtension($file, 'jpg jpeg');
        $this->assertEquals(['只允许上传以下扩展名的文件：jpg jpeg'], $result);

        $file = new File(__DIR__.'/File/test.jpg');
        $result = FileToolkit::validateFileExtension($file);
        $this->assertEmpty($result);
    }

    public function testIsImageFile()
    {
        $file = new File(__DIR__.'/File/test.jpg');

        $this->assertTrue(FileToolkit::isImageFile($file));

        $file = new File(__DIR__.'/File/testblock-cfcd208495d565ef66e7dff9f98764da.html');

        $this->assertFalse(FileToolkit::isImageFile($file));
    }

    public function testIsIcoFile()
    {
        $file = new File(__DIR__.'/File/test.jpg');

        $this->assertFalse(FileToolkit::isIcoFile($file));

        $file = new File(__DIR__.'/File/test.ico');

        $this->assertTrue(FileToolkit::isIcoFile($file));
    }

    public function testNormalizePublicFilePath()
    {
        $this->assertEquals('/files/system/a.png', FileToolkit::normalizePublicFilePath('https://sce2a3b1c3d27q-sb-qn.qiqiuyun.net/files/system/a.png'));
        $this->assertEquals('/files/system/a.png?x=1', FileToolkit::normalizePublicFilePath('//sce2a3b1c3d27q-sb-qn.qiqiuyun.net/files/system/a.png?x=1'));
        $this->assertEquals('/files/system/a.png', FileToolkit::normalizePublicFilePath('files/system/a.png'));
        $this->assertEquals('/files/system/a.png', FileToolkit::normalizePublicFilePath('/files/system/a.png'));
        $this->assertEquals('public://system/a.png', FileToolkit::normalizePublicFilePath('public://system/a.png'));
        $this->assertEquals('https://external.example.com/a.png', FileToolkit::normalizePublicFilePath('https://external.example.com/a.png'));
        $this->assertEquals('https://external.example.com/files/system/a.png', FileToolkit::normalizePublicFilePath('https://external.example.com/files/system/a.png'));
        $this->assertEquals('', FileToolkit::normalizePublicFilePath(''));
    }

    public function testNormalizePublicFilePaths()
    {
        $data = [
            'logo' => 'https://sce2a3b1c3d27q-sb-qn.qiqiuyun.net/files/system/logo.png',
            'items' => [
                [
                    'picture' => '//sce2a3b1c3d27q-sb-qn.qiqiuyun.net/files/system/picture.png',
                    'url' => 'https://external.example.com/link',
                ],
            ],
        ];

        $normalized = FileToolkit::normalizePublicFilePaths($data, ['logo', 'picture']);

        $this->assertEquals('/files/system/logo.png', $normalized['logo']);
        $this->assertEquals('/files/system/picture.png', $normalized['items'][0]['picture']);
        $this->assertEquals('https://external.example.com/link', $normalized['items'][0]['url']);
    }

    public function testGetMimeTypeByExtension()
    {
        $extension = FileToolkit::getMimeTypeByExtension('pdf');
        $this->assertEquals('application/pdf', $extension);

        $extension = FileToolkit::getMimeTypeByExtension('zip');
        $this->assertEquals('application/zip', $extension);

        $extension = FileToolkit::getMimeTypeByExtension('mpg');
        $this->assertEquals('video/mpeg', $extension);
    }

    public function testGetFileTypeByVideoExtension()
    {
        $extension = FileToolkit::getFileTypeByExtension('mp4');
        $this->assertEquals('video', $extension);

        $extension = FileToolkit::getFileTypeByExtension('avi');
        $this->assertEquals('video', $extension);

        $extension = FileToolkit::getFileTypeByExtension('mpg');
        $this->assertEquals('video', $extension);

        $extension = FileToolkit::getFileTypeByExtension('flv');
        $this->assertEquals('video', $extension);

        $extension = FileToolkit::getFileTypeByExtension('f4v');
        $this->assertEquals('video', $extension);

        $extension = FileToolkit::getFileTypeByExtension('wmv');
        $this->assertEquals('video', $extension);

        $extension = FileToolkit::getFileTypeByExtension('mov');
        $this->assertEquals('video', $extension);

        $extension = FileToolkit::getFileTypeByExtension('rmvb');
        $this->assertEquals('video', $extension);

        $extension = FileToolkit::getFileTypeByExtension('mkv');
        $this->assertEquals('video', $extension);

        $extension = FileToolkit::getFileTypeByExtension('m4v');
        $this->assertEquals('video', $extension);
    }

    public function testGetFileTypeByAudioExtension()
    {
        $extension = FileToolkit::getFileTypeByExtension('mp3');
        $this->assertEquals('audio', $extension);

        $extension = FileToolkit::getFileTypeByExtension('wma');
        $this->assertEquals('audio', $extension);
    }

    public function testGetFileTypeByImageExtension()
    {
        $extension = FileToolkit::getFileTypeByExtension('jpg');
        $this->assertEquals('image', $extension);

        $extension = FileToolkit::getFileTypeByExtension('jpeg');
        $this->assertEquals('image', $extension);

        $extension = FileToolkit::getFileTypeByExtension('png');
        $this->assertEquals('image', $extension);

        $extension = FileToolkit::getFileTypeByExtension('gif');
        $this->assertEquals('image', $extension);

        $extension = FileToolkit::getFileTypeByExtension('bmp');
        $this->assertEquals('image', $extension);
    }

    public function testGetFileTypeByDocumentExtension()
    {
        $extension = FileToolkit::getFileTypeByExtension('doc');
        $this->assertEquals('document', $extension);

        $extension = FileToolkit::getFileTypeByExtension('docx');
        $this->assertEquals('document', $extension);

        $extension = FileToolkit::getFileTypeByExtension('pdf');
        $this->assertEquals('document', $extension);

        $extension = FileToolkit::getFileTypeByExtension('xls');
        $this->assertEquals('document', $extension);

        $extension = FileToolkit::getFileTypeByExtension('xlsx');
        $this->assertEquals('document', $extension);

        $extension = FileToolkit::getFileTypeByExtension('txt');
        $this->assertEquals('document', $extension);
    }

    public function testGetFileTypeByPptExtension()
    {
        $extension = FileToolkit::getFileTypeByExtension('ppt');
        $this->assertEquals('ppt', $extension);

        $extension = FileToolkit::getFileTypeByExtension('pptx');
        $this->assertEquals('ppt', $extension);
    }

    public function testGetFileTypeByFlashExtension()
    {
        $extension = FileToolkit::getFileTypeByExtension('swf');
        $this->assertEquals('flash', $extension);
    }

    public function testGetFileTypeByOtherExtension()
    {
        $extension = FileToolkit::getFileTypeByExtension('md');
        $this->assertEquals('other', $extension);

        $extension = FileToolkit::getFileTypeByExtension('exe');
        $this->assertEquals('other', $extension);
    }
}
