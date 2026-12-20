<?php

namespace App\Service;

class VaultDiskGdExifOrientationService
{
    public const THUMB_CACHE_VERSION = 'orient-v2';

    public function readOrientation(string $absolutePath): int
    {
        if ($absolutePath === '' || !is_file($absolutePath)) {
            return 1;
        }

        $extension = pathinfo($absolutePath, PATHINFO_EXTENSION);
        if (!is_string($extension)) {
            return 1;
        }
        $extension = strtolower(trim($extension));

        if (function_exists('exif_read_data')) {
            if ($this->isExifReadableExtension($extension)) {
                $fromExif = $this->readOrientationViaExifExtension($absolutePath);
                if ($fromExif !== 1) {
                    return $fromExif;
                }
            }
        }

        if ($extension === 'jpg' || $extension === 'jpeg') {
            $fromBinary = $this->readJpegOrientationFromBinary($absolutePath);
            if ($fromBinary !== 1) {
                return $fromBinary;
            }
        }

        return 1;
    }

    /**
     * @param \GdImage|resource $gdImage
     *
     * @return \GdImage|resource|false
     */
    public function applyOrientation($gdImage, int $orientation)
    {
        if ($orientation === 1) {
            return $gdImage;
        }

        $normalized = $gdImage;
        if ($orientation === 2) {
            if (function_exists('imageflip')) {
                imageflip($normalized, IMG_FLIP_HORIZONTAL);
            }

            return $normalized;
        }
        if ($orientation === 3) {
            return $this->rotateImage($gdImage, 180);
        }
        if ($orientation === 4) {
            if (function_exists('imageflip')) {
                imageflip($normalized, IMG_FLIP_VERTICAL);
            }

            return $normalized;
        }
        if ($orientation === 5) {
            if (function_exists('imageflip')) {
                imageflip($normalized, IMG_FLIP_HORIZONTAL);
                $gdImage = $normalized;
            }

            return $this->rotateImage($gdImage, -90);
        }
        if ($orientation === 6) {
            return $this->rotateImage($gdImage, -90);
        }
        if ($orientation === 7) {
            if (function_exists('imageflip')) {
                imageflip($normalized, IMG_FLIP_HORIZONTAL);
                $gdImage = $normalized;
            }

            return $this->rotateImage($gdImage, 90);
        }
        if ($orientation === 8) {
            return $this->rotateImage($gdImage, 90);
        }

        return $gdImage;
    }

    public function swapsWidthAndHeightForOrientation(int $orientation): bool
    {
        if ($orientation === 5) {
            return true;
        }
        if ($orientation === 6) {
            return true;
        }
        if ($orientation === 7) {
            return true;
        }
        if ($orientation === 8) {
            return true;
        }

        return false;
    }

    /**
     * @return \GdImage|false
     */
    public function loadGdImageFromPath(string $path, string $extension)
    {
        $image = $this->loadGdImageRaw($path, $extension);
        if ($image === false) {
            return false;
        }

        $orientation = $this->readOrientation($path);
        $oriented = $this->applyOrientation($image, $orientation);
        if ($oriented === false) {
            return $image;
        }

        return $oriented;
    }

    private function isExifReadableExtension(string $extension): bool
    {
        if ($extension === 'jpg') {
            return true;
        }
        if ($extension === 'jpeg') {
            return true;
        }
        if ($extension === 'tif') {
            return true;
        }
        if ($extension === 'tiff') {
            return true;
        }
        if ($extension === 'webp') {
            return true;
        }

        return false;
    }

    private function readOrientationViaExifExtension(string $absolutePath): int
    {
        $exif = @exif_read_data($absolutePath, 'EXIF', true);
        if (is_array($exif)) {
            $nested = $this->extractOrientationFromExifArray($exif);
            if ($nested !== 1) {
                return $nested;
            }
        }

        $exif = @exif_read_data($absolutePath);
        if (!is_array($exif)) {
            return 1;
        }

        return $this->extractOrientationFromExifArray($exif);
    }

    /**
     * @param array<string, mixed> $exif
     */
    private function extractOrientationFromExifArray(array $exif): int
    {
        if (isset($exif['Orientation'])) {
            $orientation = (int) $exif['Orientation'];
            if ($orientation >= 1 && $orientation <= 8) {
                return $orientation;
            }
        }

        if (isset($exif['IFD0']) && is_array($exif['IFD0'])) {
            if (isset($exif['IFD0']['Orientation'])) {
                $orientation = (int) $exif['IFD0']['Orientation'];
                if ($orientation >= 1 && $orientation <= 8) {
                    return $orientation;
                }
            }
        }

        if (isset($exif['EXIF']) && is_array($exif['EXIF'])) {
            if (isset($exif['EXIF']['Orientation'])) {
                $orientation = (int) $exif['EXIF']['Orientation'];
                if ($orientation >= 1 && $orientation <= 8) {
                    return $orientation;
                }
            }
        }

        return 1;
    }

    private function readJpegOrientationFromBinary(string $absolutePath): int
    {
        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            return 1;
        }

        $chunk = fread($handle, 131072);
        fclose($handle);
        if (!is_string($chunk) || strlen($chunk) < 4) {
            return 1;
        }

        if (substr($chunk, 0, 2) !== "\xFF\xD8") {
            return 1;
        }

        $offset = 2;
        $length = strlen($chunk);
        while ($offset + 4 < $length) {
            if ($chunk[$offset] !== "\xFF") {
                break;
            }

            $marker = ord($chunk[$offset + 1]);
            if ($marker === 0xD8 || $marker === 0xD9) {
                break;
            }
            if ($marker === 0xDA) {
                break;
            }

            $segmentSize = (ord($chunk[$offset + 2]) << 8) + ord($chunk[$offset + 3]);
            if ($segmentSize < 2) {
                break;
            }

            if ($marker === 0xE1) {
                $segmentStart = $offset + 4;
                $segmentEnd = $offset + 2 + $segmentSize;
                if ($segmentEnd > $length) {
                    break;
                }
                $segment = substr($chunk, $segmentStart, $segmentEnd - $segmentStart);
                if (strlen($segment) > 8 && substr($segment, 0, 6) === "Exif\x00\x00") {
                    $orientation = $this->readOrientationFromExifSegment(substr($segment, 6));
                    if ($orientation !== 1) {
                        return $orientation;
                    }
                }
            }

            $offset = $offset + 2 + $segmentSize;
        }

        return 1;
    }

    private function readOrientationFromExifSegment(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }

        $littleEndian = false;
        if (substr($tiff, 0, 2) === "II") {
            $littleEndian = true;
        } elseif (substr($tiff, 0, 2) !== "MM") {
            return 1;
        }

        $ifd0Offset = $this->readTiffUInt32(substr($tiff, 4, 4), $littleEndian);
        if ($ifd0Offset + 2 > strlen($tiff)) {
            return 1;
        }

        return $this->readOrientationFromIfd($tiff, $ifd0Offset, $littleEndian);
    }

    private function readOrientationFromIfd(string $tiff, int $ifdOffset, bool $littleEndian): int
    {
        if ($ifdOffset + 2 > strlen($tiff)) {
            return 1;
        }

        $entryCount = $this->readTiffUInt16(substr($tiff, $ifdOffset, 2), $littleEndian);
        $cursor = $ifdOffset + 2;
        for ($index = 0; $index < $entryCount; $index = $index + 1) {
            if ($cursor + 12 > strlen($tiff)) {
                break;
            }

            $entry = substr($tiff, $cursor, 12);
            $tag = $this->readTiffUInt16(substr($entry, 0, 2), $littleEndian);
            if ($tag === 0x0112) {
                $value = $this->readTiffUInt16(substr($entry, 8, 2), $littleEndian);
                if ($value >= 1 && $value <= 8) {
                    return $value;
                }

                return 1;
            }

            $cursor = $cursor + 12;
        }

        return 1;
    }

    private function readTiffUInt16(string $bytes, bool $littleEndian): int
    {
        if (strlen($bytes) < 2) {
            return 0;
        }
        $unpacked = unpack($littleEndian ? 'v' : 'n', $bytes);
        if (!is_array($unpacked)) {
            return 0;
        }

        return (int) $unpacked[1];
    }

    private function readTiffUInt32(string $bytes, bool $littleEndian): int
    {
        if (strlen($bytes) < 4) {
            return 0;
        }
        $unpacked = unpack($littleEndian ? 'V' : 'N', $bytes);
        if (!is_array($unpacked)) {
            return 0;
        }

        return (int) $unpacked[1];
    }

    /**
     * @return \GdImage|false
     */
    private function loadGdImageRaw(string $path, string $extension)
    {
        $extension = strtolower(trim($extension));
        if ($extension === 'jpg' || $extension === 'jpeg') {
            return imagecreatefromjpeg($path);
        }
        if ($extension === 'png') {
            return imagecreatefrompng($path);
        }
        if ($extension === 'gif') {
            return imagecreatefromgif($path);
        }
        if ($extension === 'webp') {
            return imagecreatefromwebp($path);
        }
        if ($extension === 'avif') {
            if (function_exists('imagecreatefromavif')) {
                return imagecreatefromavif($path);
            }

            return false;
        }

        return false;
    }

    /**
     * @param \GdImage|resource $gdImage
     *
     * @return \GdImage|false
     */
    private function rotateImage($gdImage, int $degrees)
    {
        if (!function_exists('imagerotate')) {
            return $gdImage;
        }

        $rotated = imagerotate($gdImage, $degrees, 0);
        if ($rotated === false) {
            return $gdImage;
        }

        imagedestroy($gdImage);

        return $rotated;
    }
}