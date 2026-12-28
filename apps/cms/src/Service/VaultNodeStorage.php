<?php

namespace App\Service;

class VaultNodeStorage
{
    public const DIR_NAME = '0--storage';

    /** @deprecated renamed to 0--storage */
    public const PREVIOUS_DIR_NAME = '0-storage';

    /** @deprecated legacy container; new content uses flat slot dirs under the node */
    public const LEGACY_DIR_NAME = 'awn-storage';

    public const SLOT_PATH_PREFIX = 'slot--';

    public const FLEX_DIR_NAME = 'slot--flex';

    public const CODE_DIR_NAME = 'slot--code';

    /** @deprecated renamed to code/ */
    public const LEGACY_SOURCE_DIR_NAME = '0-source';

    public const SESSIONS_DIR_NAME = '0-sessions';

    public const LEGACY_FLEX_DIR_NAME = 'flex';

    public const LEGACY_CODE_DIR_NAME = 'code';

    public const LEGACY_SESSIONS_DIR_NAME = '0-sessions';

    public static function canonicalPrefix(): string
    {
        return self::FLEX_DIR_NAME . '/';
    }

    /**
     * @return list<string>
     */
    public static function flatSlotStorageBasenames(): array
    {
        return [
            'flex',
            'main',
            'inbox',
            'agents-research',
            'outbox',
            'notes',
            'references',
            'task-queue',
            'media',
            'files',
            'base',
            'artefacts',
            'templates',
            'notebooklm',
            'archive',
            'data',
            'data-md',
            'data-csv',
            'data-json',
            'data-xml',
            'data-yaml',
            'data-yml',
            'data-jsonl',
            'data-log',
            'posts',
        ];
    }

    /**
     * @return list<string>
     */
    public static function flatSlotSingleFileNames(): array
    {
        return [
            'main.md',
            'main.csv',
            'main.env',
            'todo.md',
            'state.md',
        ];
    }

    /**
     * @return list<string>
     */
    public static function flatSlotStorageDirNames(): array
    {
        $names = [];
        foreach (self::flatSlotStorageBasenames() as $base) {
            $names[] = self::SLOT_PATH_PREFIX . $base;
        }

        return $names;
    }

    public static function slotPrefixedDirName(string $basename): string
    {
        $basename = trim(str_replace('\\', '/', $basename), '/');
        if ($basename === '') {
            return '';
        }
        if (str_starts_with($basename, self::SLOT_PATH_PREFIX)) {
            return $basename;
        }

        return self::SLOT_PATH_PREFIX . $basename;
    }

    public static function slotPrefixedFileName(string $filename): string
    {
        $filename = trim(str_replace('\\', '/', $filename));
        if ($filename === '' || str_contains($filename, '/')) {
            return $filename;
        }
        if (str_starts_with($filename, self::SLOT_PATH_PREFIX)) {
            return $filename;
        }

        return self::SLOT_PATH_PREFIX . $filename;
    }

    public static function legacyFlatSlotDirName(string $canonicalDirName): string
    {
        $canonicalDirName = trim($canonicalDirName);
        if ($canonicalDirName === self::FLEX_DIR_NAME) {
            return self::LEGACY_FLEX_DIR_NAME;
        }
        if ($canonicalDirName === self::CODE_DIR_NAME) {
            return self::LEGACY_CODE_DIR_NAME;
        }
        if ($canonicalDirName === self::SESSIONS_DIR_NAME) {
            return self::LEGACY_SESSIONS_DIR_NAME;
        }
        if ($canonicalDirName === 'slot--sessions') {
            return self::SESSIONS_DIR_NAME;
        }
        if (str_starts_with($canonicalDirName, self::SLOT_PATH_PREFIX)) {
            return substr($canonicalDirName, strlen(self::SLOT_PATH_PREFIX));
        }

        return $canonicalDirName;
    }

    public static function legacyFlatSlotFileName(string $canonicalFileName): string
    {
        $canonicalFileName = trim($canonicalFileName);
        if (str_starts_with($canonicalFileName, self::SLOT_PATH_PREFIX)) {
            return substr($canonicalFileName, strlen(self::SLOT_PATH_PREFIX));
        }

        return $canonicalFileName;
    }

    public static function isFlatSlotStorageDirName(string $dirName): bool
    {
        $dirName = trim($dirName);
        if ($dirName === '') {
            return false;
        }
        if (in_array($dirName, self::flatSlotStorageDirNames(), true)) {
            return true;
        }

        return in_array($dirName, self::flatSlotStorageBasenames(), true);
    }

    public static function isFlatSlotStorageFileName(string $fileName): bool
    {
        $fileName = trim($fileName);
        if ($fileName === '') {
            return false;
        }
        if (in_array($fileName, self::flatSlotSingleFileNamesPrefixed(), true)) {
            return true;
        }

        return in_array($fileName, self::flatSlotSingleFileNames(), true);
    }

    /**
     * @return list<string>
     */
    public static function flatSlotSingleFileNamesPrefixed(): array
    {
        $names = [];
        foreach (self::flatSlotSingleFileNames() as $fileName) {
            $names[] = self::slotPrefixedFileName($fileName);
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    public static function storageContainerDirNamesNewestFirst(): array
    {
        return [
            self::DIR_NAME,
            self::PREVIOUS_DIR_NAME,
            self::LEGACY_DIR_NAME,
        ];
    }

    public static function isStorageContainerDirName(string $dirName): bool
    {
        $dirName = trim($dirName);
        if ($dirName === '') {
            return false;
        }

        return in_array($dirName, self::storageContainerDirNamesNewestFirst(), true);
    }

    public static function isLegacyStorageContainerDirName(string $dirName): bool
    {
        return self::isStorageContainerDirName($dirName);
    }

    public static function diskPathInsideLegacyStorageContainer(string $diskPath): bool
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '') {
            return false;
        }
        $parts = explode('/', $diskPath);
        foreach ($parts as $part) {
            if (self::isStorageContainerDirName($part)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Скрыть в листинге каталог 0--storage (legacy 0-storage/awn-storage) на уровне узла; внутри контейнера — показывать содержимое слотов.
     */
    public static function omitLegacyStorageContainerFromDiskListing(string $dirName, string $parentDiskPath): bool
    {
        $scanRootInsideLegacy = self::diskPathInsideLegacyStorageContainer($parentDiskPath);

        return self::shouldOmitLegacyStorageContainerDirInSubtreeScan($dirName, $parentDiskPath, $scanRootInsideLegacy);
    }

    /**
     * Слоты (slot--*, legacy flex/main.md и т.д.) — в UI слотов, не в disk-folder-listing.
     */
    public static function omitSlotStorageEntryFromDiskListing(string $name, string $parentDiskPath, bool $isDir): bool
    {
        return self::isSlotStorageEntryName($name, $isDir);
    }

    public static function isSlotStorageEntryName(string $name, bool $isDir): bool
    {
        $name = trim($name);
        if ($name === '') {
            return false;
        }
        if ($isDir) {
            if (self::isFlatSlotStorageDirName($name)) {
                return true;
            }
            if (str_starts_with($name, self::SLOT_PATH_PREFIX)) {
                return true;
            }

            return false;
        }
        if (self::isFlatSlotStorageFileName($name)) {
            return true;
        }
        if (str_starts_with($name, self::SLOT_PATH_PREFIX)) {
            return true;
        }

        return false;
    }

    public static function shouldOmitLegacyStorageContainerDirInSubtreeScan(
        string $dirName,
        string $parentRelativePath,
        bool $scanRootInsideLegacyContainer
    ): bool {
        if (!self::isLegacyStorageContainerDirName($dirName)) {
            return false;
        }
        if ($scanRootInsideLegacyContainer) {
            return false;
        }
        if (self::diskPathInsideLegacyStorageContainer($parentRelativePath)) {
            return false;
        }

        return true;
    }

    public static function relativePathCrossesOmittedLegacyStorageContainer(
        string $relativePathFromScanRoot,
        bool $scanRootInsideLegacyContainer
    ): bool {
        $relativePathFromScanRoot = trim(str_replace('\\', '/', $relativePathFromScanRoot), '/');
        if ($relativePathFromScanRoot === '') {
            return false;
        }

        $parts = explode('/', $relativePathFromScanRoot);
        if (count($parts) === 0) {
            return false;
        }

        $parentPath = '';
        $i = 0;
        for ($i = 0; $i < count($parts); $i = $i + 1) {
            $segment = $parts[$i];
            if (self::shouldOmitLegacyStorageContainerDirInSubtreeScan(
                $segment,
                $parentPath,
                $scanRootInsideLegacyContainer
            )) {
                return true;
            }
            if ($parentPath === '') {
                $parentPath = $segment;
            } else {
                $parentPath = $parentPath . '/' . $segment;
            }
        }

        return false;
    }

    public static function resolveStorageRootDir(string $nodeDir): string
    {
        foreach (self::storageContainerDirNamesNewestFirst() as $dirName) {
            $absolute = $nodeDir . '/' . $dirName;
            if (is_dir($absolute)) {
                return $absolute;
            }
        }

        return $nodeDir;
    }

    /**
     * Каталог для обхода файлов слотов (legacy — только 0--storage/0-storage; иначе корень узла).
     */
    public static function resolveSlotFileScanRootDir(string $nodeDir): string
    {
        return self::resolveStorageRootDir($nodeDir);
    }

    public static function activeStorageDirName(string $nodeDir): string
    {
        foreach (self::storageContainerDirNamesNewestFirst() as $dirName) {
            if (is_dir($nodeDir . '/' . $dirName)) {
                return $dirName;
            }
        }

        return self::FLEX_DIR_NAME;
    }

    public static function storageSegmentAfterNodeDir(string $nodeDirAbsolute): string
    {
        foreach (self::storageContainerDirNamesNewestFirst() as $dirName) {
            if (is_dir($nodeDirAbsolute . '/' . $dirName)) {
                return $dirName;
            }
        }

        return self::DIR_NAME;
    }

    /**
     * Путь от каталога записи: legacy 0-storage/, awn-storage/ → канонический 0--storage/.
     */
    public static function canonicalizeRecordRelativeStoragePrefix(string $relativePath): string
    {
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '') {
            return '';
        }
        if ($relativePath === self::PREVIOUS_DIR_NAME || $relativePath === self::LEGACY_DIR_NAME) {
            return self::DIR_NAME;
        }
        if (str_starts_with($relativePath, self::PREVIOUS_DIR_NAME . '/')) {
            return self::DIR_NAME . '/' . substr($relativePath, strlen(self::PREVIOUS_DIR_NAME) + 1);
        }
        if (str_starts_with($relativePath, self::LEGACY_DIR_NAME . '/')) {
            return self::DIR_NAME . '/' . substr($relativePath, strlen(self::LEGACY_DIR_NAME) + 1);
        }

        return $relativePath;
    }

    public static function diskPathContainsStorageEnvelopeSegment(string $normalizedPath): bool
    {
        $normalizedPath = str_replace('\\', '/', $normalizedPath);
        foreach (self::storageContainerDirNamesNewestFirst() as $dirName) {
            if (str_contains($normalizedPath, '/' . $dirName . '/')) {
                return true;
            }
        }

        return false;
    }

    public static function relativePathStartsWithStorageContainer(string $relativePath): bool
    {
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '') {
            return false;
        }
        foreach (self::storageContainerDirNamesNewestFirst() as $storageDirName) {
            if ($relativePath === $storageDirName) {
                return true;
            }
            if (str_starts_with($relativePath, $storageDirName . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function nodeMountDirNames(): array
    {
        return [
            self::CODE_DIR_NAME,
            self::SESSIONS_DIR_NAME,
            self::LEGACY_CODE_DIR_NAME,
            self::LEGACY_SESSIONS_DIR_NAME,
            'slot--sessions',
        ];
    }

    public static function isNodeMountDirName(string $dirName): bool
    {
        $dirName = trim($dirName);
        if ($dirName === '') {
            return false;
        }

        if ($dirName === self::LEGACY_SOURCE_DIR_NAME) {
            return true;
        }

        return in_array($dirName, self::nodeMountDirNames(), true);
    }

    public static function canonicalMountDiskRelativePath(string $displayRelativeDir): string
    {
        $displayRelativeDir = trim(str_replace('\\', '/', $displayRelativeDir), '/');
        if ($displayRelativeDir === self::LEGACY_SOURCE_DIR_NAME) {
            return self::CODE_DIR_NAME;
        }
        if (str_starts_with($displayRelativeDir, self::LEGACY_SOURCE_DIR_NAME . '/')) {
            $rest = substr($displayRelativeDir, strlen(self::LEGACY_SOURCE_DIR_NAME) + 1);

            return self::CODE_DIR_NAME . '/' . $rest;
        }
        if ($displayRelativeDir === self::LEGACY_CODE_DIR_NAME) {
            return self::CODE_DIR_NAME;
        }
        if (str_starts_with($displayRelativeDir, self::LEGACY_CODE_DIR_NAME . '/')) {
            $rest = substr($displayRelativeDir, strlen(self::LEGACY_CODE_DIR_NAME) + 1);

            return self::CODE_DIR_NAME . '/' . $rest;
        }
        if ($displayRelativeDir === self::LEGACY_SESSIONS_DIR_NAME) {
            return self::SESSIONS_DIR_NAME;
        }
        if (str_starts_with($displayRelativeDir, self::LEGACY_SESSIONS_DIR_NAME . '/')) {
            $rest = substr($displayRelativeDir, strlen(self::LEGACY_SESSIONS_DIR_NAME) + 1);

            return self::SESSIONS_DIR_NAME . '/' . $rest;
        }
        if ($displayRelativeDir === 'slot--sessions') {
            return self::SESSIONS_DIR_NAME;
        }
        if (str_starts_with($displayRelativeDir, 'slot--sessions/')) {
            $rest = substr($displayRelativeDir, strlen('slot--sessions') + 1);

            return self::SESSIONS_DIR_NAME . '/' . $rest;
        }

        return $displayRelativeDir;
    }

    public static function resolveMountSubtreeAbsolutePath(string $nodeDir, string $displayRelativeDir): string
    {
        $canonical = self::canonicalMountDiskRelativePath($displayRelativeDir);
        $absolute = $nodeDir . '/' . $canonical;
        if (file_exists($absolute)) {
            return $absolute;
        }

        $legacyPath = $nodeDir . '/' . $displayRelativeDir;
        if (file_exists($legacyPath)) {
            return $legacyPath;
        }

        $legacyFromCanonical = $nodeDir . '/' . self::legacyMountRelativePath($canonical);
        if ($legacyFromCanonical !== $absolute && file_exists($legacyFromCanonical)) {
            return $legacyFromCanonical;
        }

        return $absolute;
    }

    public static function legacyMountRelativePath(string $canonicalRelativeDir): string
    {
        $canonicalRelativeDir = trim(str_replace('\\', '/', $canonicalRelativeDir), '/');
        if ($canonicalRelativeDir === self::CODE_DIR_NAME) {
            return self::LEGACY_CODE_DIR_NAME;
        }
        if (str_starts_with($canonicalRelativeDir, self::CODE_DIR_NAME . '/')) {
            $rest = substr($canonicalRelativeDir, strlen(self::CODE_DIR_NAME) + 1);

            return self::LEGACY_CODE_DIR_NAME . '/' . $rest;
        }
        if ($canonicalRelativeDir === self::SESSIONS_DIR_NAME) {
            return self::LEGACY_SESSIONS_DIR_NAME;
        }
        if (str_starts_with($canonicalRelativeDir, self::SESSIONS_DIR_NAME . '/')) {
            $rest = substr($canonicalRelativeDir, strlen(self::SESSIONS_DIR_NAME) + 1);

            return self::LEGACY_SESSIONS_DIR_NAME . '/' . $rest;
        }

        return $canonicalRelativeDir;
    }

    public static function resolveSubtreeAbsolutePath(string $nodeDir, string $displayRelativeDir): ?string
    {
        $displayRelativeDir = trim(str_replace('\\', '/', $displayRelativeDir), '/');
        if ($displayRelativeDir === '' || str_contains($displayRelativeDir, '..')) {
            return null;
        }

        $firstSegment = $displayRelativeDir;
        if (str_contains($displayRelativeDir, '/')) {
            $parts = explode('/', $displayRelativeDir);
            $firstSegment = $parts[0];
        }

        if (self::isNodeMountDirName($firstSegment)) {
            return self::resolveMountSubtreeAbsolutePath($nodeDir, $displayRelativeDir);
        }

        if (self::isStorageContainerDirName($firstSegment)) {
            $suffix = $displayRelativeDir;
            $stripped = true;
            while ($stripped) {
                $stripped = false;
                foreach (self::storageContainerDirNamesNewestFirst() as $storageDirName) {
                    if (str_starts_with($suffix, $storageDirName . '/')) {
                        $suffix = substr($suffix, strlen($storageDirName) + 1);
                        $stripped = true;
                        break;
                    }
                    if ($suffix === $storageDirName) {
                        $suffix = '';
                        $stripped = true;
                        break;
                    }
                }
            }

            $suffix = trim($suffix, '/');
            if ($suffix === '') {
                return self::resolveStorageRootDir($nodeDir);
            }

            return self::resolveStorageRootDir($nodeDir) . '/' . $suffix;
        }

        return self::resolveFlatSlotSubtreeAbsolutePath($nodeDir, $displayRelativeDir);
    }

    public static function resolveFlatSlotSubtreeAbsolutePath(string $nodeDir, string $displayRelativeDir): string
    {
        $canonical = self::canonicalFlatSlotRelativePath($displayRelativeDir);
        $absolute = $nodeDir . '/' . $canonical;
        if (file_exists($absolute)) {
            return $absolute;
        }

        $legacy = self::legacyFlatSlotRelativePath($canonical);
        if ($legacy !== $canonical) {
            $legacyAbsolute = $nodeDir . '/' . $legacy;
            if (file_exists($legacyAbsolute)) {
                return $legacyAbsolute;
            }
        }

        if ($canonical !== $displayRelativeDir) {
            $rawAbsolute = $nodeDir . '/' . $displayRelativeDir;
            if (file_exists($rawAbsolute)) {
                return $rawAbsolute;
            }
        }

        return $absolute;
    }

    public static function canonicalFlatSlotRelativePath(string $displayRelativeDir): string
    {
        $displayRelativeDir = trim(str_replace('\\', '/', $displayRelativeDir), '/');
        if ($displayRelativeDir === '') {
            return '';
        }

        $parts = explode('/', $displayRelativeDir);
        $first = $parts[0];
        if (self::isFlatSlotStorageDirName($first)) {
            if (in_array($first, self::flatSlotStorageBasenames(), true)) {
                $parts[0] = self::slotPrefixedDirName($first);
            } elseif ($first === self::LEGACY_FLEX_DIR_NAME) {
                $parts[0] = self::FLEX_DIR_NAME;
            }
        } elseif (self::isFlatSlotStorageFileName($first)) {
            if (in_array($first, self::flatSlotSingleFileNames(), true)) {
                $parts[0] = self::slotPrefixedFileName($first);
            }
        }

        return implode('/', $parts);
    }

    public static function legacyFlatSlotRelativePath(string $canonicalRelativeDir): string
    {
        $canonicalRelativeDir = trim(str_replace('\\', '/', $canonicalRelativeDir), '/');
        if ($canonicalRelativeDir === '') {
            return '';
        }

        $parts = explode('/', $canonicalRelativeDir);
        $first = $parts[0];
        if ($first === self::FLEX_DIR_NAME) {
            $parts[0] = self::LEGACY_FLEX_DIR_NAME;
        } elseif (str_starts_with($first, self::SLOT_PATH_PREFIX)) {
            $base = substr($first, strlen(self::SLOT_PATH_PREFIX));
            if (in_array($base, self::flatSlotStorageBasenames(), true)) {
                $parts[0] = $base;
            }
        } elseif (str_starts_with($first, self::SLOT_PATH_PREFIX)) {
            $rest = substr($first, strlen(self::SLOT_PATH_PREFIX));
            if (in_array($rest, self::flatSlotSingleFileNames(), true)) {
                $parts[0] = $rest;
            } elseif (in_array($rest, self::flatSlotStorageBasenames(), true)) {
                $parts[0] = $rest;
            }
        }

        return implode('/', $parts);
    }

    /**
     * @return array{node_disk_path: string, folder_suffix: string}
     */
    public static function splitFolderDiskPath(string $diskPath): array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '') {
            return [
                'node_disk_path' => '',
                'folder_suffix' => '',
            ];
        }

        $parts = explode('/', $diskPath);
        $nodeParts = [];
        $tailParts = [];
        $inStorage = false;
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (!$inStorage && (self::isStorageContainerDirName($part) || self::isNodeMountDirName($part) || self::isFlatSlotStorageDirName($part) || self::isFlatSlotStorageFileName($part))) {
                $inStorage = true;
                if ($part === self::LEGACY_DIR_NAME || $part === self::PREVIOUS_DIR_NAME) {
                    $tailParts[] = self::DIR_NAME;
                } else {
                    $tailParts[] = $part;
                }
                continue;
            }
            if ($inStorage) {
                $tailParts[] = $part;
            } else {
                $nodeParts[] = $part;
            }
        }

        return [
            'node_disk_path' => implode('/', $nodeParts),
            'folder_suffix' => implode('/', $tailParts),
        ];
    }
}