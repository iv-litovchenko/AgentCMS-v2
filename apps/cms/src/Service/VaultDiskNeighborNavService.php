<?php

namespace App\Service;

/**
 * Соседи по каталогу: предыдущий / вверх / следующий для disk-node и файлов.
 */
class VaultDiskNeighborNavService
{
    private VaultNodeScanner $vaultNodeScanner;

    public function __construct(VaultNodeScanner $vaultNodeScanner)
    {
        $this->vaultNodeScanner = $vaultNodeScanner;
    }

    /**
     * @return array{
     *     disk_neighbor_nav_enabled: bool,
     *     disk_neighbor_nav_up_path: string,
     *     disk_neighbor_nav_up_enabled: bool,
     *     disk_neighbor_nav_prev_path: string,
     *     disk_neighbor_nav_prev_label: string,
     *     disk_neighbor_nav_prev_enabled: bool,
     *     disk_neighbor_nav_next_path: string,
     *     disk_neighbor_nav_next_label: string,
     *     disk_neighbor_nav_next_enabled: bool
     * }
     */
    public function buildViewContext(string $vaultSlug, string $currentDiskPath): array
    {
        $currentDiskPath = trim(str_replace('\\', '/', $currentDiskPath), '/');
        $parentPath = $this->parentDiskPath($currentDiskPath);

        $upEnabled = true;
        if ($currentDiskPath === '') {
            $upEnabled = false;
        }

        $prevPath = '';
        $prevLabel = '';
        $nextPath = '';
        $nextLabel = '';

        $listing = $this->vaultNodeScanner->readDiskDirectoryListing($vaultSlug, $parentPath);
        if (is_array($listing) && isset($listing['entries']) && is_array($listing['entries'])) {
            $index = -1;
            $count = count($listing['entries']);
            for ($i = 0; $i < $count; $i = $i + 1) {
                $entry = $listing['entries'][$i];
                if (!is_array($entry)) {
                    continue;
                }
                $entryPath = '';
                if (isset($entry['disk_path']) && is_string($entry['disk_path'])) {
                    $entryPath = trim(str_replace('\\', '/', $entry['disk_path']), '/');
                }
                if ($entryPath === $currentDiskPath) {
                    $index = $i;
                    break;
                }
            }

            if ($index > 0) {
                $prev = $listing['entries'][$index - 1];
                if (is_array($prev)) {
                    $prevPath = $this->entryDiskPath($prev);
                    $prevLabel = $this->entryLabel($prev);
                }
            }
            if ($index >= 0 && $index < $count - 1) {
                $next = $listing['entries'][$index + 1];
                if (is_array($next)) {
                    $nextPath = $this->entryDiskPath($next);
                    $nextLabel = $this->entryLabel($next);
                }
            }
        }

        $prevEnabled = $prevPath !== '';
        $nextEnabled = $nextPath !== '';
        $enabled = $upEnabled || $prevEnabled || $nextEnabled;

        return [
            'disk_neighbor_nav_enabled' => $enabled,
            'disk_neighbor_nav_up_path' => $parentPath,
            'disk_neighbor_nav_up_enabled' => $upEnabled,
            'disk_neighbor_nav_prev_path' => $prevPath,
            'disk_neighbor_nav_prev_label' => $prevLabel,
            'disk_neighbor_nav_prev_enabled' => $prevEnabled,
            'disk_neighbor_nav_next_path' => $nextPath,
            'disk_neighbor_nav_next_label' => $nextLabel,
            'disk_neighbor_nav_next_enabled' => $nextEnabled,
        ];
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function entryDiskPath(array $entry): string
    {
        if (!isset($entry['disk_path']) || !is_string($entry['disk_path'])) {
            return '';
        }

        return trim(str_replace('\\', '/', $entry['disk_path']), '/');
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function entryLabel(array $entry): string
    {
        if (isset($entry['label']) && is_string($entry['label'])) {
            $label = trim($entry['label']);
            if ($label !== '') {
                return $label;
            }
        }
        if (isset($entry['name']) && is_string($entry['name'])) {
            return trim($entry['name']);
        }

        return '';
    }

    private function parentDiskPath(string $diskPath): string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '') {
            return '';
        }
        $pos = strrpos($diskPath, '/');
        if ($pos === false) {
            return '';
        }

        return substr($diskPath, 0, $pos);
    }
}