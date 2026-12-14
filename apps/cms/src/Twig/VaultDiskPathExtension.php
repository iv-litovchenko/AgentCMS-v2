<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class VaultDiskPathExtension extends AbstractExtension
{
    /**
     * @return list<TwigFilter>
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter('vault_disk_path', [$this, 'formatVaultDiskPath']),
            new TwigFilter('acms_file_size', [$this, 'formatFileSize']),
        ];
    }

    public function formatFileSize(mixed $bytes): string
    {
        if (!is_int($bytes) && !is_float($bytes) && !is_string($bytes)) {
            return '';
        }
        $bytes = (int) $bytes;
        if ($bytes < 0) {
            $bytes = 0;
        }
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            $kb = round($bytes / 1024, 1);

            return $kb . ' KB';
        }
        $mb = round($bytes / 1048576, 2);

        return $mb . ' MB';
    }

    public function formatVaultDiskPath(mixed $diskPath, string $vaultSlug = ''): string
    {
        if (!is_string($diskPath)) {
            $diskPath = '';
        }
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $vaultSlug = trim($vaultSlug);
        if ($vaultSlug === '') {
            return $diskPath;
        }
        if ($diskPath === '') {
            return $vaultSlug;
        }
        if ($diskPath === $vaultSlug) {
            return $vaultSlug;
        }
        if (str_starts_with($diskPath, $vaultSlug . '/')) {
            return $diskPath;
        }

        return $vaultSlug . '/' . $diskPath;
    }
}