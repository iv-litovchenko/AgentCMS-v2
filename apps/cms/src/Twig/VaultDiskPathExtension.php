<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class VaultDiskPathExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('acms_file_size_badge_class', [$this, 'fileSizeBadgeClass']),
        ];
    }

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

    public function fileSizeBadgeClass(mixed $bytes): string
    {
        if (!is_int($bytes) && !is_float($bytes) && !is_string($bytes)) {
            return 'bg-zinc-100 text-zinc-600';
        }
        $bytes = (int) $bytes;
        if ($bytes < 0) {
            $bytes = 0;
        }
        if ($bytes < 1024) {
            return 'bg-zinc-100 text-zinc-600';
        }
        if ($bytes < 102400) {
            return 'bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-200/90';
        }
        if ($bytes < 1048576) {
            return 'bg-sky-50 text-sky-800 ring-1 ring-inset ring-sky-200/90';
        }
        if ($bytes < 10485760) {
            return 'bg-amber-50 text-amber-900 ring-1 ring-inset ring-amber-200/90';
        }

        return 'bg-rose-50 text-rose-800 ring-1 ring-inset ring-rose-200/90';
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