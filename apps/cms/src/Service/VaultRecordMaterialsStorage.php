<?php

namespace App\Service;

/**
 * Канон: {owner}/0--storage/{record.md}/materials/manifest.md.
 * Legacy чтение: {parent}/0m--{stem}/, 0m-{stem}/, --{stem}/; manifest.materials.md в конверте или соседе.
 */
class VaultRecordMaterialsStorage
{
    /** @deprecated legacy sibling; новые материалы — конверт SUBDIR_MATERIALS */
    public const SIBLING_DIR_PREFIX = '0m--';

    private const LEGACY_SIBLING_DIR_PREFIX_SINGLE_DASH = '0m-';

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

    public static function isMaterialsSiblingDirectoryName(string $dirName): bool
    {
        $dirName = trim($dirName);
        if ($dirName === '') {
            return false;
        }
        if (str_starts_with($dirName, self::SIBLING_DIR_PREFIX)) {
            return true;
        }
        if (self::isLegacySingleDashMaterialsSiblingDirectoryName($dirName)) {
            return true;
        }
        if (str_starts_with($dirName, '--') && strlen($dirName) > 2) {
            return true;
        }

        return false;
    }

    public static function resolveRecordStemFromMaterialsSiblingDirectoryName(string $dirName): string
    {
        $dirName = trim($dirName);
        if ($dirName === '') {
            return '';
        }
        if (str_starts_with($dirName, self::SIBLING_DIR_PREFIX)) {
            return substr($dirName, strlen(self::SIBLING_DIR_PREFIX));
        }
        if (self::isLegacySingleDashMaterialsSiblingDirectoryName($dirName)) {
            return substr($dirName, strlen(self::LEGACY_SIBLING_DIR_PREFIX_SINGLE_DASH));
        }
        if (str_starts_with($dirName, '--') && strlen($dirName) > 2) {
            return substr($dirName, 2);
        }

        return '';
    }

    private static function isLegacySingleDashMaterialsSiblingDirectoryName(string $dirName): bool
    {
        if (!str_starts_with($dirName, self::LEGACY_SIBLING_DIR_PREFIX_SINGLE_DASH)) {
            return false;
        }
        if (str_starts_with($dirName, self::SIBLING_DIR_PREFIX)) {
            return false;
        }

        return strlen($dirName) > strlen(self::LEGACY_SIBLING_DIR_PREFIX_SINGLE_DASH);
    }

    /**
     * Относительный путь каталога материалов от корня vault (где лежит manifest).
     */
    public function resolveMaterialsFolderDiskPath(string $vaultSlug, string $sourceDiskPath): string
    {
        $absolute = $this->resolveExistingMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($absolute === null) {
            $absolute = $this->resolveMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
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
     * Каталог для создания новых материалов (0--storage/{record}/materials/).
     */
    public function resolveMaterialsFolderAbsolutePath(string $vaultSlug, string $sourceDiskPath): ?string
    {
        $relative = $this->resolveEnvelopeMaterialsFolderDiskRelative($vaultSlug, $sourceDiskPath);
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

    public function recordMaterialsSiblingDirName(string $sourceDiskPath): string
    {
        $stem = $this->recordFileStem($sourceDiskPath);
        if ($stem === '') {
            return '';
        }

        return self::SIBLING_DIR_PREFIX . $stem;
    }

    public static function resolveOwnerRecordDiskPathFromMaterialsLocationDiskPath(string $materialsDiskPath): string
    {
        $materialsDiskPath = trim(str_replace('\\', '/', $materialsDiskPath), '/');
        if ($materialsDiskPath === '' || !preg_match('#/materials(?:/|$)#', $materialsDiskPath)) {
            return '';
        }

        $envelopePath = preg_replace('#/materials(?:/.*)?$#', '', $materialsDiskPath);
        $envelopePath = trim($envelopePath, '/');
        if ($envelopePath === '') {
            return '';
        }

        $manifestFile = basename($envelopePath);

        return VaultRecordEnvelope::resolveOwnerNodeDiskPath($envelopePath, $manifestFile);
    }

    /**
     * Хвост folder_suffix внутри слота — каталог материалов (0m-- или конверт …/materials).
     */
    public static function diskPathSuffixIsRecordMaterialsLocation(string $tail): bool
    {
        $tail = trim(str_replace('\\', '/', $tail), '/');
        if ($tail === '') {
            return false;
        }

        $segments = explode('/', $tail);
        if (count($segments) > 0 && self::isMaterialsSiblingDirectoryName($segments[0])) {
            return true;
        }

        $padded = '/' . $tail . '/';
        if (preg_match('#/(?:0--storage|0-storage|awn-storage)/[^/]+/materials(?:/|$)#', $padded) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Вложенный 0--storage внутри конверта materials/ (хвост старых 0m--) — не показывать в disk-folder-listing.
     */
    public static function shouldOmitNestedStorageContainerFromEnvelopeMaterialsListing(
        string $dirName,
        string $parentDiskPath
    ): bool {
        if (!VaultNodeStorage::isStorageContainerDirName($dirName)) {
            return false;
        }

        $parentDiskPath = trim(str_replace('\\', '/', $parentDiskPath), '/');
        if ($parentDiskPath === '') {
            return false;
        }

        $padded = '/' . $parentDiskPath . '/';
        if (preg_match('#/(?:0--storage|0-storage|awn-storage)/[^/]+/materials(?:/|$)#', $padded) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Путь md-записи, если current лежит в каталоге материалов (конверт materials/, 0m--, legacy).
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
            if (self::isMaterialsSiblingDirectoryName($segments[$i])) {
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

        $fromEnvelope = self::resolveOwnerRecordDiskPathFromMaterialsLocationDiskPath($currentDiskPath);
        if ($fromEnvelope !== '' && $this->isValidSourceRecordDiskPath($vaultSlug, $fromEnvelope)) {
            return $fromEnvelope;
        }

        $segments = explode('/', $currentDiskPath);
        $count = count($segments);
        $i = 0;
        for ($i = 0; $i < $count; $i = $i + 1) {
            $segment = $segments[$i];
            $stem = self::resolveRecordStemFromMaterialsSiblingDirectoryName($segment);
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
        $fromEnvelope = $this->resolveExistingEnvelopeMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($fromEnvelope !== null) {
            return $fromEnvelope;
        }

        return $this->resolveExistingSiblingMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
    }

    private function resolveExistingEnvelopeMaterialsFolderAbsolutePath(string $vaultSlug, string $sourceDiskPath): ?string
    {
        $relative = $this->resolveEnvelopeMaterialsFolderDiskRelative($vaultSlug, $sourceDiskPath);
        if ($relative === '') {
            return null;
        }

        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        if (!$this->isValidSourceRecordDiskPath($vaultSlug, $sourceDiskPath)) {
            return null;
        }

        $absolute = $vaultDir . '/' . $relative;
        if ($this->nodeDiskManifestRegistry->resolveExistingMaterialsManifestPath($absolute) === null) {
            return null;
        }

        return $absolute;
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
        $legacySingleDash0m = $this->resolveLegacySingleDash0mSiblingDiskRelative($sourceDiskPath);
        $deprecated = $this->resolveDeprecatedDoubleDashSiblingDiskRelative($sourceDiskPath);

        $out = [];
        if ($primary !== '') {
            $out[] = $primary;
        }
        if ($legacySingleDash0m !== '' && !in_array($legacySingleDash0m, $out, true)) {
            $out[] = $legacySingleDash0m;
        }
        if ($deprecated !== '' && !in_array($deprecated, $out, true)) {
            $out[] = $deprecated;
        }

        return $out;
    }

    private function resolveLegacySingleDash0mSiblingDiskRelative(string $sourceDiskPath): string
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
        $dirName = self::LEGACY_SIBLING_DIR_PREFIX_SINGLE_DASH . $stem;
        if ($parent === '.' || $parent === '') {
            return $dirName;
        }

        return trim($parent, '/') . '/' . $dirName;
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

    private function resolveEnvelopeMaterialsFolderDiskRelative(string $vaultSlug, string $sourceDiskPath): string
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