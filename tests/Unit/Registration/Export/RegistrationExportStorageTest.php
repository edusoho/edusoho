<?php

namespace Tests\Unit\Registration\Export;

use Biz\Registration\Export\RegistrationExportStorage;
use Symfony\Component\Filesystem\Filesystem;

class RegistrationExportStorageTest extends \PHPUnit_Framework_TestCase
{
    private $directory;

    protected function setUp()
    {
        $this->directory = sys_get_temp_dir().'/registration-storage-test-'.uniqid();
        mkdir($this->directory.'/registration-export/tmp/101', 0777, true);
        mkdir($this->directory.'/registration-export/tmp/not-a-token', 0777, true);
        touch($this->directory.'/registration-export/tmp/101', time() - 7200);
        touch($this->directory.'/registration-export/tmp/not-a-token', time() - 7200);
    }

    protected function tearDown()
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testCleanupOnlyRemovesExpiredNumericTaskDirectories()
    {
        $result = (new RegistrationExportStorage($this->directory))->cleanupExpired('tmp', 3600);

        $this->assertSame(1, $result['removed']);
        $this->assertDirectoryNotExists($this->directory.'/registration-export/tmp/101');
        $this->assertDirectoryExists($this->directory.'/registration-export/tmp/not-a-token');
    }

    /**
     * @expectedException \InvalidArgumentException
     */
    public function testResultPathRejectsNonNumericTokenId()
    {
        (new RegistrationExportStorage($this->directory))->getResultPath('../101', 'registration-records-20260819.zip');
    }
}
