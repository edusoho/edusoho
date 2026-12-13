<?php

namespace Biz\Registration\File;

use Biz\Registration\Form\FormSchemaValidator;
use Biz\Registration\RegistrationException;

class RegistrationFileValidator
{
    const TEMP_TARGET_TYPE = 'registration.record.temp';

    public function validateDeclaration(array $field, $filename, $size, $maxVideoSizeMb)
    {
        if (!is_string($filename) || '' === trim($filename) || strlen($filename) > 255
            || false !== strpos($filename, '/') || false !== strpos($filename, '\\') || preg_match('/[\x00-\x1F\x7F]/', $filename)
            || !is_int($size) || $size <= 0) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($extension, $field['config']['accept'], true)) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        $maxSizeMb = in_array($extension, FormSchemaValidator::VIDEO_EXTENSIONS, true)
            ? min($field['config']['maxVideoSizeMb'], $maxVideoSizeMb)
            : $field['config']['maxSizeMb'];
        if ($size > $maxSizeMb * 1024 * 1024) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }
    }

    public function validateUploadedFile(
        array $field,
        array $file,
        $registrationId,
        $userId,
        $schemaHash,
        $maxVideoSizeMb,
        $usedCount,
        array $fullFile = [],
        array $downloadMeta = []
    ) {
        $this->validateDeclaration($field, $file['filename'], (int) $file['fileSize'], $maxVideoSizeMb);

        $registrationMeta = isset($file['metas']) && is_array($file['metas'])
            && isset($file['metas']['registration']) && is_array($file['metas']['registration'])
            ? $file['metas']['registration']
            : [];
        if ('ok' !== $file['status']
            || (int) $file['createdUserId'] !== (int) $userId
            || self::TEMP_TARGET_TYPE !== $file['targetType']
            || (int) $file['targetId'] !== (int) $userId
            || (int) $usedCount > 0
            || !empty($file['usedCount'])
            || (int) (isset($registrationMeta['registrationId']) ? $registrationMeta['registrationId'] : 0) !== (int) $registrationId
            || (isset($registrationMeta['fieldKey']) ? $registrationMeta['fieldKey'] : '') !== $field['key']
            || (isset($registrationMeta['schemaHash']) ? $registrationMeta['schemaHash'] : '') !== $schemaHash) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        $actualSize = $this->getActualSize($file, $fullFile);
        $this->validateDeclaration($field, $file['filename'], $actualSize, $maxVideoSizeMb);

        $extension = strtolower(pathinfo($file['filename'], PATHINFO_EXTENSION));
        if (in_array($extension, FormSchemaValidator::VIDEO_EXTENSIONS, true)) {
            $this->validateVideo($extension, $file, $fullFile, $downloadMeta);
        }
    }

    private function getActualSize(array $file, array $fullFile)
    {
        if ('local' === $file['storage']) {
            if (empty($file['fullpath']) || !is_file($file['fullpath'])) {
                throw RegistrationException::ATTACHMENT_INVALID();
            }
            $size = filesize($file['fullpath']);

            return false === $size ? 0 : (int) $size;
        }

        if (isset($fullFile['size']) && is_numeric($fullFile['size'])) {
            return (int) $fullFile['size'];
        }
        if (isset($file['fileSize']) && is_numeric($file['fileSize'])) {
            return (int) $file['fileSize'];
        }

        throw RegistrationException::ATTACHMENT_INVALID();
    }

    private function validateVideo($extension, array $file, array $fullFile, array $downloadMeta)
    {
        if ('local' === $file['storage']) {
            $header = $this->readLocalHeader($file['fullpath']);
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['fullpath']);
        } else {
            $mime = $this->findMimeType($fullFile);
            list($header, $responseMime) = $this->readRemoteHeader(isset($downloadMeta['url']) ? $downloadMeta['url'] : '');
            if (0 === strpos($this->normalizeMime($responseMime), 'video/') || '' === $mime) {
                $mime = $responseMime;
            }
        }

        $mime = $this->normalizeMime($mime);
        if (!$this->isVideoMime($mime) || !$this->hasVideoSignature($extension, $header)) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }
    }

    private function isVideoMime($mime)
    {
        return 0 === strpos($mime, 'video/') || in_array($mime, [
            'application/octet-stream',
            'application/x-matroska',
            'application/vnd.ms-asf',
        ], true);
    }

    private function hasVideoSignature($extension, $header)
    {
        if (in_array($extension, ['mp4', 'mov', 'm4v', '3gp'], true)) {
            $boxSize = strlen($header) >= 4 ? unpack('Nsize', substr($header, 0, 4)) : ['size' => 0];

            return strlen($header) >= 12 && $boxSize['size'] >= 12 && 'ftyp' === substr($header, 4, 4);
        }
        if ('avi' === $extension) {
            return strlen($header) >= 12 && 'RIFF' === substr($header, 0, 4) && 'AVI ' === substr($header, 8, 4);
        }
        if (in_array($extension, ['mkv', 'webm'], true)) {
            return "\x1A\x45\xDF\xA3" === substr($header, 0, 4);
        }
        if (in_array($extension, ['mpeg', 'mpg'], true)) {
            return in_array(substr($header, 0, 4), ["\x00\x00\x01\xBA", "\x00\x00\x01\xB3"], true);
        }
        if ('wmv' === $extension) {
            return "\x30\x26\xB2\x75\x8E\x66\xCF\x11\xA6\xD9\x00\xAA\x00\x62\xCE\x6C" === substr($header, 0, 16);
        }
        if ('flv' === $extension) {
            return 'FLV' === substr($header, 0, 3);
        }

        return false;
    }

    private function readLocalHeader($path)
    {
        $handle = @fopen($path, 'rb');
        if (!$handle) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        $header = (string) fread($handle, 16);
        fclose($handle);

        return $header;
    }

    protected function readRemoteHeader($url)
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Range: bytes=0-15\r\n",
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);
        $handle = @fopen($url, 'rb', false, $context);
        if (!$handle) {
            throw RegistrationException::ATTACHMENT_INVALID();
        }

        $header = (string) fread($handle, 16);
        $metadata = stream_get_meta_data($handle);
        fclose($handle);

        $mime = '';
        $responseHeaders = isset($metadata['wrapper_data']) && is_array($metadata['wrapper_data']) ? $metadata['wrapper_data'] : [];
        foreach ($responseHeaders as $responseHeader) {
            if (0 === stripos($responseHeader, 'Content-Type:')) {
                $mime = trim(substr($responseHeader, strlen('Content-Type:')));
            }
        }

        return [$header, $mime];
    }

    private function findMimeType(array $file)
    {
        foreach (['mimeType', 'mime', 'contentType'] as $key) {
            if (!empty($file[$key]) && is_string($file[$key])) {
                return $file[$key];
            }
        }

        return '';
    }

    private function normalizeMime($mime)
    {
        $parts = explode(';', (string) $mime);

        return strtolower(trim($parts[0]));
    }
}
