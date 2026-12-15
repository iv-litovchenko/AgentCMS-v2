<?php

namespace App\Service;

class VaultDiskImageDerivativeService
{
    public const FORMAT_WEBP = 'webp';

    public const FORMAT_JPEG = 'jpeg';

    public const FORMAT_PNG = 'png';

    private string $vaultsDir;

    public function __construct(string $vaultsDir)
    {
        $this->vaultsDir = rtrim($vaultsDir, '/');
    }

    public function normalizeExportFormat(string $format): string
    {
        $format = strtolower(trim($format));
        if ($format === 'jpg') {
            return self::FORMAT_JPEG;
        }
        if ($format === self::FORMAT_JPEG) {
            return self::FORMAT_JPEG;
        }
        if ($format === self::FORMAT_PNG) {
            return self::FORMAT_PNG;
        }

        return self::FORMAT_WEBP;
    }

    public function contentTypeForFormat(string $format): string
    {
        $format = $this->normalizeExportFormat($format);
        if ($format === self::FORMAT_JPEG) {
            return 'image/jpeg';
        }
        if ($format === self::FORMAT_PNG) {
            return 'image/png';
        }

        return 'image/webp';
    }

    public function fileExtensionForFormat(string $format): string
    {
        $format = $this->normalizeExportFormat($format);
        if ($format === self::FORMAT_JPEG) {
            return 'jpg';
        }

        return $format;
    }

    /**
     * @param list<int> $presetEdges
     *
     * @return list<int>
     */
    public function filterPresetEdgesForSource(int $srcW, int $srcH, array $presetEdges): array
    {
        if ($srcW <= 0 || $srcH <= 0) {
            return [0];
        }

        $longest = $srcW;
        if ($srcH > $longest) {
            $longest = $srcH;
        }

        $filtered = [];
        foreach ($presetEdges as $edge) {
            $edge = (int) $edge;
            if ($edge === 0) {
                continue;
            }
            if ($edge < $longest) {
                $filtered[] = $edge;
            }
        }

        rsort($filtered, SORT_NUMERIC);
        array_unshift($filtered, 0);

        return $filtered;
    }

    /**
     * @return array{width: int, height: int}
     */
    public function resolveTargetDimensions(int $srcW, int $srcH, int $maxEdge): array
    {
        if ($srcW <= 0 || $srcH <= 0) {
            return [
                'width' => 0,
                'height' => 0,
            ];
        }
        if ($maxEdge <= 0) {
            return [
                'width' => $srcW,
                'height' => $srcH,
            ];
        }

        $targetW = $srcW;
        $targetH = $srcH;
        $longest = $srcW;
        if ($srcH > $longest) {
            $longest = $srcH;
        }
        if ($longest > $maxEdge) {
            $scale = (float) $maxEdge / (float) $longest;
            $targetW = (int) round((float) $srcW * $scale);
            $targetH = (int) round((float) $srcH * $scale);
            if ($targetW < 1) {
                $targetW = 1;
            }
            if ($targetH < 1) {
                $targetH = 1;
            }
        }

        return [
            'width' => $targetW,
            'height' => $targetH,
        ];
    }

    /**
     * Абсолютный путь к кэшу производной или null.
     */
    public function ensureDerivative(
        string $vaultSlug,
        string $nodePath,
        string $sourceAbsolutePath,
        int $maxEdge,
        string $format
    ): ?string {
        if ($vaultSlug === '' || $nodePath === '' || !is_file($sourceAbsolutePath)) {
            return null;
        }

        $extension = pathinfo($sourceAbsolutePath, PATHINFO_EXTENSION);
        if (!is_string($extension) || !$this->isRasterImageExtension($extension)) {
            return null;
        }

        $format = $this->normalizeExportFormat($format);
        if ($maxEdge < 0) {
            $maxEdge = 0;
        }
        if ($maxEdge > 8192) {
            $maxEdge = 8192;
        }

        $cacheKey = $this->buildCacheKey($vaultSlug, $nodePath, $sourceAbsolutePath, $maxEdge, $format);
        $cachePath = $this->resolveDerivativeCachePath($cacheKey, $maxEdge, $format);

        if ($this->isFreshCacheFile($cachePath, $sourceAbsolutePath)) {
            return $cachePath;
        }

        $generated = $this->generateDerivativeToPath(
            $sourceAbsolutePath,
            $extension,
            $maxEdge,
            $format,
            $cachePath
        );
        if (!$generated) {
            if (is_file($cachePath)) {
                return $cachePath;
            }

            return null;
        }

        return $cachePath;
    }

    public function buildCacheKey(
        string $vaultSlug,
        string $nodePath,
        string $sourceAbsolutePath,
        int $maxEdge,
        string $format
    ): string {
        $mtime = 0;
        $size = 0;
        if (is_file($sourceAbsolutePath)) {
            $mtime = (int) filemtime($sourceAbsolutePath);
            $size = (int) filesize($sourceAbsolutePath);
        }

        $format = $this->normalizeExportFormat($format);
        $payload = $vaultSlug . "\0" . $nodePath . "\0" . (string) $mtime . "\0" . (string) $size
            . "\0" . (string) $maxEdge . "\0" . $format;

        return hash('sha256', $payload);
    }

    public function resolveDerivativeCachePath(string $cacheKey, int $maxEdge, string $format): string
    {
        $format = $this->normalizeExportFormat($format);
        $edgeLabel = 'original';
        if ($maxEdge > 0) {
            $edgeLabel = (string) $maxEdge;
        }

        $subdir = substr($cacheKey, 0, 2);
        if ($subdir === '') {
            $subdir = '00';
        }

        $ext = $this->fileExtensionForFormat($format);
        $base = $this->vaultsDir . '/0--agent-cms/--temp/derivatives/' . $edgeLabel . '/' . $format;

        return $base . '/' . $subdir . '/' . $cacheKey . '.' . $ext;
    }

    private function isFreshCacheFile(string $cachePath, string $sourceAbsolutePath): bool
    {
        if (!is_file($cachePath)) {
            return false;
        }
        if (!is_file($sourceAbsolutePath)) {
            return false;
        }

        $cacheMtime = (int) filemtime($cachePath);
        $sourceMtime = (int) filemtime($sourceAbsolutePath);
        if ($cacheMtime < $sourceMtime) {
            return false;
        }

        return filesize($cachePath) > 0;
    }

    private function isRasterImageExtension(string $extension): bool
    {
        if (!VaultDiskPlainMediaPaths::isMediaExtension($extension)) {
            return false;
        }

        $extension = strtolower(trim($extension));
        if ($extension === 'svg') {
            return false;
        }
        if ($extension === 'mov') {
            return false;
        }
        if ($extension === 'mp4') {
            return false;
        }
        if ($extension === 'webm') {
            return false;
        }

        return true;
    }

    private function generateDerivativeToPath(
        string $sourceAbsolutePath,
        string $extension,
        int $maxEdge,
        string $format,
        string $cachePath
    ): bool {
        if (!function_exists('imagecreatetruecolor')) {
            return false;
        }

        $format = $this->normalizeExportFormat($format);
        $sourceImage = $this->loadGdImage($sourceAbsolutePath, $extension);
        if ($sourceImage === false) {
            return false;
        }

        $srcW = imagesx($sourceImage);
        $srcH = imagesy($sourceImage);
        if ($srcW <= 0 || $srcH <= 0) {
            imagedestroy($sourceImage);

            return false;
        }

        $target = $this->resolveTargetDimensions($srcW, $srcH, $maxEdge);
        $targetW = $target['width'];
        $targetH = $target['height'];

        $canvas = imagecreatetruecolor($targetW, $targetH);
        if ($canvas === false) {
            imagedestroy($sourceImage);

            return false;
        }

        if ($format === self::FORMAT_JPEG) {
            $bg = imagecolorallocate($canvas, 255, 255, 255);
            if ($bg !== false) {
                imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $bg);
            }
        } else {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $transparent);
            }
        }

        imagecopyresampled($canvas, $sourceImage, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);
        imagedestroy($sourceImage);

        $dir = dirname($cachePath);
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0775, true) && !is_dir($dir)) {
                imagedestroy($canvas);

                return false;
            }
        }

        $tmpPath = $cachePath . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        $written = $this->writeImageFormat($canvas, $format, $tmpPath);
        imagedestroy($canvas);

        if (!$written || !is_file($tmpPath)) {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }

            return false;
        }

        if (!rename($tmpPath, $cachePath)) {
            @unlink($tmpPath);

            return false;
        }

        return true;
    }

    private function writeImageFormat($canvas, string $format, string $path): bool
    {
        $format = $this->normalizeExportFormat($format);
        if ($format === self::FORMAT_JPEG) {
            if (!function_exists('imagejpeg')) {
                return false;
            }

            return imagejpeg($canvas, $path, 86);
        }
        if ($format === self::FORMAT_PNG) {
            if (!function_exists('imagepng')) {
                return false;
            }

            return imagepng($canvas, $path, 6);
        }
        if (!function_exists('imagewebp')) {
            return false;
        }

        return imagewebp($canvas, $path, 82);
    }

    /**
     * @return \GdImage|false
     */
    private function loadGdImage(string $path, string $extension)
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
}