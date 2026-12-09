<?php

namespace App\Service;

/**
 * Папка материалов записи: {owner}/0-storage/{file.md}/materials/manifest.materials.md
 */
class VaultRecordMaterialsStorage
{
    private VaultService $vaultService;

    private VaultNodeScanner $vaultNodeScanner;

    public function __construct(VaultService $vaultService, VaultNodeScanner $vaultNodeScanner)
    {
        $this->vaultService = $vaultService;
        $this->vaultNodeScanner = $vaultNodeScanner;
    }

    /**
     * Относительный путь каталога materials/ от корня vault.
     */
    public function resolveMaterialsFolderDiskPath(string $vaultSlug, string $sourceDiskPath): string
    {
        $absolute = $this->resolveMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($absolute === null) {
            return '';
        }

        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return '';
        }

        $relative = substr($absolute, strlen($vaultDir));
        $relative = trim(str_replace('\\', '/', $relative), '/');

        return $relative;
    }

    public function materialsFolderExists(string $vaultSlug, string $sourceDiskPath): bool
    {
        return $this->resolveMaterialsManifestAbsolutePath($vaultSlug, $sourceDiskPath) !== null;
    }

    public function resolveMaterialsManifestAbsolutePath(string $vaultSlug, string $sourceDiskPath): ?string
    {
        $folder = $this->resolveMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($folder === null) {
            return null;
        }

        $manifest = $folder . '/' . NodeDiskManifestRegistry::MATERIALS_MANIFEST;
        if (!is_file($manifest)) {
            return null;
        }

        return $manifest;
    }

    public function resolveMaterialsFolderAbsolutePath(string $vaultSlug, string $sourceDiskPath): ?string
    {
        $sourceDiskPath = trim(str_replace('\\', '/', $sourceDiskPath), '/');
        if ($sourceDiskPath === '' || str_contains($sourceDiskPath, '..')) {
            return null;
        }

        $basename = basename($sourceDiskPath);
        if (strtolower(pathinfo($basename, PATHINFO_EXTENSION)) !== 'md') {
            return null;
        }

        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        $sourceAbsolute = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($sourceAbsolute === null || !is_file($sourceAbsolute)) {
            return null;
        }

        $ownerDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($sourceDiskPath, $basename);
        $nodeDirAbsolute = $vaultDir;
        if ($ownerDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerDiskPath;
        }

        $relative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $sourceDiskPath,
            $nodeDirAbsolute,
            $basename,
            VaultRecordEnvelope::SUBDIR_MATERIALS
        );
        if ($relative === '') {
            return null;
        }

        return $vaultDir . '/' . $relative;
    }

    private function vaultDir(string $vaultSlug): ?string
    {
        return $this->vaultService->getVaultDirectory($vaultSlug);
    }
}