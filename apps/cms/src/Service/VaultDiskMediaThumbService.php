<?php

namespace App\Service;

class VaultDiskMediaThumbService
{
    public const SIZE_LISTING = 128;

    public const SIZE_MEDIUM = 1024;

    private string $vaultsDir;

    public function __construct(string $vaultsDir)
    {
        $this->vaultsDir = rtrim($vaultsDir, '/');
    }

    public function normalizeThumbSize(int $thumbSize): int
    {
        if ($thumbSize === self::SIZE_MEDIUM) {
            return self::SIZE_MEDIUM;
        }

        return self::SIZE_LISTING;
    }

    /**
     * Абсолютный путь к WebP в 0--agent-cms/--temp/thumbs/{size}/… или null, если превью нельзя построить.
     */
    public function ensureThumb(string $vaultSlug, string $nodePath, string $sourceAbsolutePath, int $thumbSize): ?string
    {
        if ($vaultSlug === '' || $nodePath === '' || !is_file($sourceAbsolutePath)) {
            return null;
        }

        $extension = pathinfo($sourceAbsolutePath, PATHINFO_EXTENSION);
        if (!is_string($extension) || !$this->isRasterImageExtension($extension)) {
            return null;
        }

        $normalizedSize = $this->normalizeThumbSize($thumbSize);
        $cacheKey = $this->buildCacheKey($vaultSlug, $nodePath, $sourceAbsolutePath);
        $cachePath = $this->resolveThumbCachePath($cacheKey, $normalizedSize);

        if ($this->isFreshCacheFile($cachePath, $sourceAbsolutePath)) {
            return $cachePath;
        }

        $generated = $this->generateThumbToPath($sourceAbsolutePath, $extension, $normalizedSize, $cachePath);
        if (!$generated) {
            if (is_file($cachePath)) {
                return $cachePath;
            }

            return null;
        }

        return $cachePath;
    }

    public function buildCacheKey(string $vaultSlug, string $nodePath, string $sourceAbsolutePath): string
    {
        $mtime = 0;
        $size = 0;
        if (is_file($sourceAbsolutePath)) {
            $mtime = (int) filemtime($sourceAbsolutePath);
            $size = (int) filesize($sourceAbsolutePath);
        }

        $payload = $vaultSlug . "\0" . $nodePath . "\0" . (string) $mtime . "\0" . (string) $size;

        return hash('sha256', $payload);
    }

    public function resolveThumbCachePath(string $cacheKey, int $thumbSize): string
    {
        $normalizedSize = $this->normalizeThumbSize($thumbSize);
        $subdir = substr($cacheKey, 0, 2);
        if ($subdir === '') {
            $subdir = '00';
        }

        $base = $this->vaultsDir . '/0--agent-cms/--temp/thumbs/' . (string) $normalizedSize;

        return $base . '/' . $subdir . '/' . $cacheKey . '.webp';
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

    private function generateThumbToPath(
        string $sourceAbsolutePath,
        string $extension,
        int $maxEdge,
        string $cachePath
    ): bool {
        if (!function_exists('imagecreatetruecolor')) {
            return false;
        }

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

        $canvas = imagecreatetruecolor($targetW, $targetH);
        if ($canvas === false) {
            imagedestroy($sourceImage);

            return false;
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        if ($transparent !== false) {
            imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $transparent);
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
        $written = false;
        if (function_exists('imagewebp')) {
            $written = imagewebp($canvas, $tmpPath, 82);
        }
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