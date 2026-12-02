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
        ];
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