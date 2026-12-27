<?php

namespace AppBundle\Common;

use Ramsey\Uuid\Uuid;

/**
 * Decode downloaded bytes and write a new raster to private temporary storage.
 */
class RemoteImage
{
    const MAX_PIXELS = 16000000;
    const FORMATS = [
        IMAGETYPE_JPEG => ['jpg', 'imagejpeg'],
        IMAGETYPE_PNG => ['png', 'imagepng'],
        IMAGETYPE_GIF => ['gif', 'imagegif'],
        IMAGETYPE_WEBP => ['webp', 'imagewebp'],
    ];

    private $client;

    public function __construct(SafeHttpClient $client)
    {
        $this->client = $client;
    }

    private function canDecodeImage($info)
    {
        if (empty($info[0]) || empty($info[1])) {
            return false;
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            return false;
        }

        return isset(self::FORMATS[$info[2]]) && function_exists('imagecreatefromstring');
    }

    public function download($url, $timeout = 10, $followRedirects = true)
    {
        $content = $this->client->get($url, $followRedirects, '', $timeout);
        $info = @getimagesizefromstring($content);
        if (!$this->canDecodeImage($info)) {
            throw new \RuntimeException('Invalid image');
        }

        list($extension, $encode) = self::FORMATS[$info[2]];
        if (!function_exists($encode)) {
            throw new \RuntimeException('Image format is not supported');
        }
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.Uuid::uuid4().'.'.$extension;
        $file = @fopen($path, 'xb');
        if (!$file) {
            throw new \RuntimeException('Image cannot be saved');
        }
        try {
            chmod($path, 0600);
            if (IMAGETYPE_GIF === $info[2]) {
                $gif = (new GifReencoder($content))->encode();
                $ok = fwrite($file, $gif) === strlen($gif);
            } else {
                $resource = @imagecreatefromstring($content);
                if (!$resource) {
                    throw new \RuntimeException('Image cannot be decoded');
                }
                try {
                    imagesavealpha($resource, true);
                    $ok = @$encode($resource, $file);
                } finally {
                    imagedestroy($resource);
                }
            }
            if (is_resource($file)) {
                fflush($file);
            }
            clearstatcache(true, $path);
            if (!$ok || !filesize($path) || filesize($path) > SafeHttpClient::MAX_BYTES) {
                throw new \RuntimeException('Image cannot be saved');
            }

            return $path;
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
        }
    }
}
