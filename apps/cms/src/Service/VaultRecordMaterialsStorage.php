<?php

namespace App\Service;

/**
 * Папка материалов записи: {parent}/0m-{stem}/manifest.md (stem = имя md без расширения); legacy manifest.materials.md.
 * Legacy: {parent}/--{stem}/; {owner}/0--storage/{file.md}/materials/ — только чтение.
 */
class VaultRecordMaterialsStorage
{
    public const SIBLING_DIR_PREFIX = '0m-';

    private VaultService $vaultService;

    private VaultNodeScanner $vaultNodeScanner;

    private NodeDiskManifestRegistry $nodeDiskManifestRegistry;

    public function __construct(
        VaultService $vaultService,
        VaultNodeScanner $vaultNodeScanner,
        NodeDiskManifestRegistry $nodeDiskManifestRegistry
    ) {
        $this->vaultService = $vaultService;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->nodeDiskManifestRegistry = $nodeDiskManifestRegistry;
    }

    /**
     * Относительный путь каталога материалов от корня vault (где лежит manifest).
     */
    public function resolveMaterialsFolderDiskPath(string $vaultSlug, string $sourceDiskPath): string
    {
        $absolute = $this->resolveExistingMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($absolute === null) {
            $absolute = $this->resolveSiblingMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
        }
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
        $folder = $this->resolveExistingMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($folder === null) {
            return null;
        }

        return $this->nodeDiskManifestRegistry->resolveExistingMaterialsManifestPath($folder);
    }

    /**
     * Каталог для создания новых материалов ({parent}/0m-{stem}).
     */
    public function resolveMaterialsFolderAbsolutePath(string $vaultSlug, string $sourceDiskPath): ?string
    {
        return $this->resolveSiblingMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
    }

    public function recordMaterialsSiblingDirName(string $sourceDiskPath): string
    {
        $stem = $this->recordFileStem($sourceDiskPath);
        if ($stem === '') {
            return '';
        }

        return self::SIBLING_DIR_PREFIX . $stem;
    }

    /**
     * Путь md-записи, если current лежит в {parent}/0m-{stem}/ или legacy --{stem}/.
     */
    public function isDiskPathUnderRecordMaterialsFolder(string $diskPath): bool
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return false;
        }

        $padded = '/' . $diskPath . '/';
        if (preg_match('#/(?:0--storage|0-storage|awn-storage)/[^/]+/materials/#', $padded) === 1) {
            return true;
        }

        $segments = explode('/', $diskPath);
        $i = 0;
        for ($i = 0; $i < count($segments); $i = $i + 1) {
            $segment = $segments[$i];
            if (str_starts_with($segment, self::SIBLING_DIR_PREFIX)) {
                return true;
            }
            if (str_starts_with($segment, '--') && strlen($segment) > 2) {
                return true;
            }
        }

        return false;
    }

    public function resolveParentRecordDiskPathFromMaterialsLocation(string $vaultSlug, string $currentDiskPath): string
    {
        $currentDiskPath = trim(str_replace('\\', '/', $currentDiskPath), '/');
        if ($currentDiskPath === '' || str_contains($currentDiskPath, '..')) {
            return '';
        }

        $segments = explode('/', $currentDiskPath);
        $count = count($segments);
        $i = 0;
        for ($i = 0; $i < $count; $i = $i + 1) {
            $segment = $segments[$i];
            $stem = '';
            if (str_starts_with($segment, self::SIBLING_DIR_PREFIX)) {
                $stem = substr($segment, strlen(self::SIBLING_DIR_PREFIX));
            } elseif (str_starts_with($segment, '--') && strlen($segment) > 2) {
                $stem = substr($segment, 2);
            }
            if ($stem === '') {
                continue;
            }

            $parentParts = [];
            $j = 0;
            for ($j = 0; $j < $i; $j = $j + 1) {
                $parentParts[] = $segments[$j];
            }

            $recordDiskPath = $stem . '.md';
            if (count($parentParts) > 0) {
                $recordDiskPath = implode('/', $parentParts) . '/' . $recordDiskPath;
            }

            if ($this->isValidSourceRecordDiskPath($vaultSlug, $recordDiskPath)) {
                return $recordDiskPath;
            }
        }

        return '';
    }

    private function resolveExistingMaterialsFolderAbsolutePath(string $vaultSlug, string $sourceDiskPath): ?string
    {
        $fromSibling = $this->resolveExistingSiblingMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($fromSibling !== null) {
            return $fromSibling;
        }

        $legacyRelative = $this->resolveLegacyEnvelopeMaterialsFolderDiskRelative($vaultSlug, $sourceDiskPath);
        if ($legacyRelative === '') {
            return null;
        }

        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        $legacyAbsolute = $vaultDir . '/' . $legacyRelative;
        if ($this->nodeDiskManifestRegistry->resolveExistingMaterialsManifestPath($legacyAbsolute) === null) {
            return null;
        }

        return $legacyAbsolute;
    }

    private function resolveExistingSiblingMaterialsFolderAbsolutePath(string $vaultSlug, string $sourceDiskPath): ?string
    {
        $candidates = $this->resolveSiblingMaterialsFolderDiskRelativeCandidates($sourceDiskPath);
        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        if (!$this->isValidSourceRecordDiskPath($vaultSlug, $sourceDiskPath)) {
            return null;
        }

        $i = 0;
        for ($i = 0; $i < count($candidates); $i = $i + 1) {
            $relative = $candidates[$i];
            if ($relative === '') {
                continue;
            }
            $absolute = $vaultDir . '/' . $relative;
            if ($this->nodeDiskManifestRegistry->resolveExistingMaterialsManifestPath($absolute) !== null) {
                return $absolute;
            }
        }

        return null;
    }

    private function resolveSiblingMaterialsFolderAbsolutePath(string $vaultSlug, string $sourceDiskPath): ?string
    {
        $relative = $this->resolveSiblingMaterialsFolderDiskRelative($sourceDiskPath);
        if ($relative === '') {
            return null;
        }

        if (!$this->isValidSourceRecordDiskPath($vaultSlug, $sourceDiskPath)) {
            return null;
        }

        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        return $vaultDir . '/' . $relative;
    }

    private function resolveSiblingMaterialsFolderDiskRelative(string $sourceDiskPath): string
    {
        $sourceDiskPath = trim(str_replace('\\', '/', $sourceDiskPath), '/');
        if ($sourceDiskPath === '' || str_contains($sourceDiskPath, '..')) {
            return '';
        }

        $stem = $this->recordFileStem($sourceDiskPath);
        if ($stem === '') {
            return '';
        }

        $parent = dirname($sourceDiskPath);
        $dirName = self::SIBLING_DIR_PREFIX . $stem;
        if ($parent === '.' || $parent === '') {
            return $dirName;
        }

        return trim($parent, '/') . '/' . $dirName;
    }

    /**
     * @return list<string>
     */
    private function resolveSiblingMaterialsFolderDiskRelativeCandidates(string $sourceDiskPath): array
    {
        $primary = $this->resolveSiblingMaterialsFolderDiskRelative($sourceDiskPath);
        $deprecated = $this->resolveDeprecatedDoubleDashSiblingDiskRelative($sourceDiskPath);

        $out = [];
        if ($primary !== '') {
            $out[] = $primary;
        }
        if ($deprecated !== '' && $deprecated !== $primary) {
            $out[] = $deprecated;
        }

        return $out;
    }

    private function resolveDeprecatedDoubleDashSiblingDiskRelative(string $sourceDiskPath): string
    {
        $sourceDiskPath = trim(str_replace('\\', '/', $sourceDiskPath), '/');
        if ($sourceDiskPath === '' || str_contains($sourceDiskPath, '..')) {
            return '';
        }

        $stem = $this->recordFileStem($sourceDiskPath);
        if ($stem === '') {
            return '';
        }

        $parent = dirname($sourceDiskPath);
        $dirName = '--' . $stem;
        if ($parent === '.' || $parent === '') {
            return $dirName;
        }

        return trim($parent, '/') . '/' . $dirName;
    }

    private function resolveLegacyEnvelopeMaterialsFolderDiskRelative(string $vaultSlug, string $sourceDiskPath): string
    {
        $sourceDiskPath = trim(str_replace('\\', '/', $sourceDiskPath), '/');
        if ($sourceDiskPath === '' || str_contains($sourceDiskPath, '..')) {
            return '';
        }

        $basename = basename($sourceDiskPath);
        if (strtolower(pathinfo($basename, PATHINFO_EXTENSION)) !== 'md') {
            return '';
        }

        if (!$this->isValidSourceRecordDiskPath($vaultSlug, $sourceDiskPath)) {
            return '';
        }

        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return '';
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
            return '';
        }

        return $relative;
    }

    private function isValidSourceRecordDiskPath(string $vaultSlug, string $sourceDiskPath): bool
    {
        $basename = basename($sourceDiskPath);
        if (strtolower(pathinfo($basename, PATHINFO_EXTENSION)) !== 'md') {
            return false;
        }

        $sourceAbsolute = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $sourceDiskPath);

        return $sourceAbsolute !== null && is_file($sourceAbsolute);
    }

    private function recordFileStem(string $sourceDiskPath): string
    {
        $basename = basename(trim(str_replace('\\', '/', $sourceDiskPath), '/'));
        if ($basename === '') {
            return '';
        }

        $stem = pathinfo($basename, PATHINFO_FILENAME);
        if (!is_string($stem)) {
            return '';
        }

        return trim($stem);
    }

    private function vaultDir(string $vaultSlug): ?string
    {
        return $this->vaultService->getVaultDirectory($vaultSlug);
    }
}