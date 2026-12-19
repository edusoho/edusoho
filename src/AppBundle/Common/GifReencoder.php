<?php

namespace AppBundle\Common;

/**
 * GD only reads the first GIF image. Decode each frame in isolation, then
 * assemble a new animation from GD pixels and bounded playback controls.
 */
final class GifReencoder
{
    const MAX_FRAMES = 256;
    const MAX_TOTAL_PIXELS = 64000000;

    private $bytes;
    private $offset = 0;

    public function __construct($bytes)
    {
        $this->bytes = $bytes;
    }

    public function encode()
    {
        if (!in_array($this->take(6), ['GIF87a', 'GIF89a'], true)) {
            throw new GifReencodeException();
        }
        $screen = unpack('vwidth/vheight/Cflags/Cbackground/Caspect', $this->take(7));
        $width = $screen['width'];
        $height = $screen['height'];
        if (!$width || !$height || $width * $height > RemoteImage::MAX_PIXELS) {
            throw new GifReencodeException();
        }
        $palette = $this->palette($screen['flags']);
        $background = substr($palette, 3 * $screen['background'], 3);
        $result = 'GIF89a'.pack('vvCCC', $width, $height, 0x80, 0, 0)
            .(3 === strlen($background) ? $background : "\0\0\0")."\0\0\0";
        $frames = 0;
        $control = null;
        $loop = false;
        while (true) {
            $block = $this->take(1);
            if (';' === $block && $frames) {
                return $result.';';
            }
            if ('!' === $block) {
                $type = $this->take(1);
                $data = $this->subBlocks();
                if ("\xf9" === $type) {
                    if (6 !== strlen($data) || "\x04" !== $data[0]) {
                        throw new GifReencodeException();
                    }
                    $control = unpack('Cflags/vdelay/Cindex', substr($data, 1, 4));
                } elseif (!$loop && !$frames && "\xff" === $type
                    && preg_match('/^\x0b(?:NETSCAPE2\.0|ANIMEXTS1\.0)\x03\x01(..)\x00$/sD', $data, $match)) {
                    $result .= "!\xff\x0bNETSCAPE2.0\x03\x01".$match[1]."\0";
                    $loop = true;
                }
                continue;
            }
            if (',' !== $block || ++$frames > self::MAX_FRAMES || $frames * $width * $height > self::MAX_TOTAL_PIXELS) {
                throw new GifReencodeException();
            }
            $frame = unpack('vx/vy/vwidth/vheight/Cflags', $this->take(9));
            if (!$this->frameFitsCanvas($frame, $width, $height)) {
                throw new GifReencodeException();
            }
            $colors = $this->palette($frame['flags']);
            $result .= $this->encodeFrame($frame, '' !== $colors ? $colors : $palette, $control);
            if (strlen($result) >= SafeHttpClient::MAX_BYTES) {
                throw new GifReencodeException();
            }
            $control = null;
        }
    }

    private function frameFitsCanvas(array $frame, $width, $height)
    {
        if (!$frame['width'] || !$frame['height']) {
            return false;
        }

        return $frame['width'] + $frame['x'] <= $width && $frame['height'] + $frame['y'] <= $height;
    }

    private function encodeFrame(array $frame, $palette, $control)
    {
        if ('' === $palette) {
            throw new GifReencodeException();
        }
        $size = pack('vv', $frame['width'], $frame['height']);
        $paletteBits = (int) log(strlen($palette) / 6, 2);
        $standalone = 'GIF89a'.$size.chr(0x80 | $paletteBits)."\0\0".$palette;
        if (!empty($control['flags']) && ($control['flags'] & 1)) {
            $standalone .= "!\xf9\x04\x01\0\0".chr($control['index'])."\0";
        }
        $codeSize = $this->take(1);
        $standalone .= ",\0\0\0\0".$size.chr($frame['flags'] & 0x40).$codeSize.$this->subBlocks().';';
        $image = @imagecreatefromstring($standalone);
        if (!$image) {
            throw new GifReencodeException();
        }
        ob_start();
        try {
            if (!@imagegif($image)) {
                throw new GifReencodeException();
            }
            $encoded = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }

        // A GD single-image GIF has a global palette and an optional transparency block.
        if (strlen($encoded) < 30 || !(ord($encoded[10]) & 0x80) || ';' !== substr($encoded, -1)) {
            throw new GifReencodeException();
        }
        $bits = ord($encoded[10]) & 7;
        $colors = substr($encoded, 13, 6 << $bits);
        $offset = 13 + strlen($colors);
        $transparent = "!\xf9\x04" === substr($encoded, $offset, 3);
        $offset += $transparent ? 8 : 0;
        if (strlen($encoded) <= $offset + 10 || ',' !== $encoded[$offset]) {
            throw new GifReencodeException();
        }
        $index = $transparent ? ord($encoded[$offset - 2]) : 0;
        $flags = (($control['flags'] ?? 0) & 0x0c) | (int) $transparent;
        $local = 0x80 | $bits | (ord($encoded[$offset + 9]) & 0x40);

        return "!\xf9\x04".pack('CvC', $flags, $control['delay'] ?? 0, $index)."\0"
            .','.pack('vv', $frame['x'], $frame['y']).$size.chr($local).$colors.substr($encoded, $offset + 10, -1);
    }

    private function palette($flags)
    {
        return ($flags & 0x80) ? $this->take(6 << ($flags & 7)) : '';
    }

    private function subBlocks()
    {
        $start = $this->offset;
        while ($length = ord($this->take(1))) {
            $this->offset += $length;
        }

        return substr($this->bytes, $start, $this->offset - $start);
    }

    private function take($length)
    {
        if ($this->offset + $length > strlen($this->bytes)) {
            throw new GifReencodeException();
        }
        $this->offset += $length;

        return substr($this->bytes, $this->offset - $length, $length);
    }
}
