<?php

namespace App\Service;

class VaultDiskMediaDimensionsService
{
    private string $vaultsDir;

    private VaultDiskMediaThumbService $vaultDiskMediaThumbService;

    private VaultDiskGdExifOrientationService $vaultDiskGdExifOrientationService;

    public function __construct(
        string $vaultsDir,
        VaultDiskMediaThumbService $vaultDiskMediaThumbService,
        VaultDiskGdExifOrientationService $vaultDiskGdExifOrientationService
    ) {
        $this->vaultsDir = rtrim($vaultsDir, '/');
        $this->vaultDiskMediaThumbService = $vaultDiskMediaThumbService;
        $this->vaultDiskGdExifOrientationService = $vaultDiskGdExifOrientationService;
    }

    /**
     * @return array{width: int, height: int}|null
     */
    public function ensureDimensions(string $vaultSlug, string $nodePath, string $sourceAbsolutePath): ?array
    {
        if ($vaultSlug === '' || $nodePath === '' || !is_file($sourceAbsolutePath)) {
            return null;
        }

        $extension = pathinfo($sourceAbsolutePath, PATHINFO_EXTENSION);
        if (!is_string($extension) || !$this->isRasterImageExtension($extension)) {
            return null;
        }

        $cacheKey = $this->vaultDiskMediaThumbService->buildCacheKey($vaultSlug, $nodePath, $sourceAbsolutePath);
        $cachePath = $this->resolveDimensionsCachePath($cacheKey);

        if ($this->isFreshCacheFile($cachePath, $sourceAbsolutePath)) {
            $cached = $this->readDimensionsCache($cachePath);
            if ($cached !== null) {
                return $cached;
            }
        }

        $measured = $this->measureImageDimensions($sourceAbsolutePath);
        if ($measured === null) {
            return null;
        }

        $this->writeDimensionsCache($cachePath, $measured);

        return $measured;
    }

    public function resolveDimensionsCachePath(string $cacheKey): string
    {
        $subdir = substr($cacheKey, 0, 2);
        if ($subdir === '') {
            $subdir = '00';
        }

        $base = $this->vaultsDir . '/0--agent-cms/--temp/dimensions';

        return $base . '/' . $subdir . '/' . $cacheKey . '.json';
    }

    /**
     * @return array{width: int, height: int}|null
     */
    private function readDimensionsCache(string $cachePath): ?array
    {
        if (!is_file($cachePath)) {
            return null;
        }

        $raw = @file_get_contents($cachePath);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        $width = 0;
        $height = 0;
        if (isset($decoded['width'])) {
            $width = (int) $decoded['width'];
        }
        if (isset($decoded['height'])) {
            $height = (int) $decoded['height'];
        }
        if ($width <= 0 || $height <= 0) {
            return null;
        }

        return [
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * @param array{width: int, height: int} $dimensions
     */
    private function writeDimensionsCache(string $cachePath, array $dimensions): void
    {
        $dir = dirname($cachePath);
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0775, true) && !is_dir($dir)) {
                return;
            }
        }

        $payload = json_encode(
            [
                'width' => $dimensions['width'],
                'height' => $dimensions['height'],
            ],
            JSON_UNESCAPED_UNICODE
        );
        if (!is_string($payload) || $payload === '') {
            return;
        }

        $tmpPath = $cachePath . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        $handle = @fopen($tmpPath, 'wb');
        if ($handle === false) {
            return;
        }

        $written = false;
        if (flock($handle, LOCK_EX)) {
            if (fwrite($handle, $payload) !== false) {
                fflush($handle);
                $written = true;
            }
            flock($handle, LOCK_UN);
        }
        fclose($handle);

        if (!$written || !is_file($tmpPath)) {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }

            return;
        }

        if (!rename($tmpPath, $cachePath)) {
            @unlink($tmpPath);
        }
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

    /**
     * @return array{width: int, height: int}|null
     */
    private function measureImageDimensions(string $sourceAbsolutePath): ?array
    {
        $info = @getimagesize($sourceAbsolutePath);
        if (!is_array($info)) {
            return null;
        }

        $width = 0;
        $height = 0;
        if (isset($info[0])) {
            $width = (int) $info[0];
        }
        if (isset($info[1])) {
            $height = (int) $info[1];
        }
        if ($width <= 0 || $height <= 0) {
            return null;
        }

        $orientation = $this->vaultDiskGdExifOrientationService->readOrientation($sourceAbsolutePath);
        if ($this->vaultDiskGdExifOrientationService->swapsWidthAndHeightForOrientation($orientation)) {
            $tmp = $width;
            $width = $height;
            $height = $tmp;
        }

        return [
            'width' => $width,
            'height' => $height,
        ];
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
}