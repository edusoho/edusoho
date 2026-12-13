<?php

namespace Biz\Registration\Export;

use Symfony\Component\Filesystem\Filesystem;

class RegistrationExportStorage
{
    private $rootDirectory;

    private $filesystem;

    public function __construct($privateDirectory)
    {
        if (!is_string($privateDirectory) || '' === trim($privateDirectory)) {
            throw new \InvalidArgumentException('Private upload directory is invalid.');
        }
        $privateDirectory = rtrim($privateDirectory, '/');
        if ('' === $privateDirectory) {
            throw new \InvalidArgumentException('Private upload directory cannot be the filesystem root.');
        }

        $this->rootDirectory = $privateDirectory.'/registration-export';
        $this->filesystem = new Filesystem();
    }

    public function createFreshTempDirectory($tokenId)
    {
        $directory = $this->getTaskDirectory('tmp', $tokenId);
        $this->filesystem->remove($directory);
        $this->filesystem->mkdir($directory, 0777);

        return $directory;
    }

    public function moveResult($partPath, $tokenId, $fileName)
    {
        if (!is_file($partPath) || !is_readable($partPath)) {
            throw new \RuntimeException('Registration export archive is not readable.');
        }

        $directory = $this->getTaskDirectory('result', $tokenId);
        $this->filesystem->remove($directory);
        $this->filesystem->mkdir($directory, 0777);
        $resultPath = $this->getResultPath($tokenId, $fileName);
        if (!@rename($partPath, $resultPath)) {
            $this->filesystem->remove($directory);
            throw new \RuntimeException('Registration export archive cannot be moved.');
        }

        return $resultPath;
    }

    public function getResultPath($tokenId, $fileName)
    {
        if (!is_string($fileName) || !preg_match('/^registration-records-\d{8}\.zip$/', $fileName)) {
            throw new \InvalidArgumentException('Registration export filename is invalid.');
        }

        return $this->getTaskDirectory('result', $tokenId).'/'.$fileName;
    }

    public function removeTempDirectory($tokenId)
    {
        $this->filesystem->remove($this->getTaskDirectory('tmp', $tokenId));
    }

    public function removeResultDirectory($tokenId)
    {
        $this->filesystem->remove($this->getTaskDirectory('result', $tokenId));
    }

    public function cleanupExpired($type, $maxAge)
    {
        if (!in_array($type, ['tmp', 'result'], true) || !is_int($maxAge) || $maxAge <= 0) {
            throw new \InvalidArgumentException('Registration export cleanup arguments are invalid.');
        }

        $root = $this->rootDirectory.'/'.$type;
        if (!is_dir($root)) {
            return ['removed' => 0, 'failed' => []];
        }

        $removed = 0;
        $failed = [];
        $expiredBefore = time() - $maxAge;
        foreach (new \FilesystemIterator($root, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!$entry->isDir() || $entry->isLink() || !ctype_digit($entry->getFilename())) {
                continue;
            }
            if ($entry->getMTime() >= $expiredBefore) {
                continue;
            }

            try {
                $this->filesystem->remove($entry->getPathname());
                ++$removed;
            } catch (\Throwable $e) {
                $failed[$entry->getPathname()] = $e->getMessage();
            }
        }

        return ['removed' => $removed, 'failed' => $failed];
    }

    private function getTaskDirectory($type, $tokenId)
    {
        if (!in_array($type, ['tmp', 'result'], true)
            || ((!is_int($tokenId) && !ctype_digit((string) $tokenId)) || (int) $tokenId <= 0)) {
            throw new \InvalidArgumentException('Registration export task path is invalid.');
        }

        return $this->rootDirectory.'/'.$type.'/'.(int) $tokenId;
    }
}
