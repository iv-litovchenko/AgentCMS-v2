<?php

namespace App\Service;

class VaultNodeStorage
{
    /** @deprecated legacy container; new content uses flat slot dirs under the node */
    public const DIR_NAME = '0-storage';

    public const LEGACY_DIR_NAME = 'awn-storage';

    public const FLEX_DIR_NAME = 'flex';

    public const CODE_DIR_NAME = 'code';

    /** @deprecated renamed to code/ */
    public const LEGACY_SOURCE_DIR_NAME = '0-source';

    public const SESSIONS_DIR_NAME = '0-sessions';

    public static function canonicalPrefix(): string
    {
        return self::FLEX_DIR_NAME . '/';
    }

    /**
     * @return list<string>
     */
    public static function flatSlotStorageDirNames(): array
    {
        return [
            self::FLEX_DIR_NAME,
            'main',
            'inbox',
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
            'data-jsonl',
            'data-log',
        ];
    }

    public static function isFlatSlotStorageDirName(string $dirName): bool
    {
        $dirName = trim($dirName);
        if ($dirName === '') {
            return false;
        }

        return in_array($dirName, self::flatSlotStorageDirNames(), true);
    }

    public static function isLegacyStorageContainerDirName(string $dirName): bool
    {
        $dirName = trim($dirName);
        if ($dirName === '') {
            return false;
        }
        if ($dirName === self::DIR_NAME) {
            return true;
        }
        if ($dirName === self::LEGACY_DIR_NAME) {
            return true;
        }

        return false;
    }

    public static function diskPathInsideLegacyStorageContainer(string $diskPath): bool
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '') {
            return false;
        }
        $parts = explode('/', $diskPath);
        foreach ($parts as $part) {
            if ($part === self::DIR_NAME) {
                return true;
            }
            if ($part === self::LEGACY_DIR_NAME) {
                return true;
            }
        }

        return false;
    }

    /**
     * Скрыть в листинге каталог 0-storage/awn-storage на уровне узла; внутри контейнера — показывать содержимое слотов.
     */
    public static function omitLegacyStorageContainerFromDiskListing(string $dirName, string $parentDiskPath): bool
    {
        $scanRootInsideLegacy = self::diskPathInsideLegacyStorageContainer($parentDiskPath);

        return self::shouldOmitLegacyStorageContainerDirInSubtreeScan($dirName, $parentDiskPath, $scanRootInsideLegacy);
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
        $canonical = $nodeDir . '/' . self::DIR_NAME;
        if (is_dir($canonical)) {
            return $canonical;
        }

        $legacy = $nodeDir . '/' . self::LEGACY_DIR_NAME;
        if (is_dir($legacy)) {
            return $legacy;
        }

        return $nodeDir;
    }

    /**
     * Каталог для обхода файлов слотов (legacy — только 0-storage; иначе корень узла).
     */
    public static function resolveSlotFileScanRootDir(string $nodeDir): string
    {
        $canonical = $nodeDir . '/' . self::DIR_NAME;
        if (is_dir($canonical)) {
            return $canonical;
        }

        $legacy = $nodeDir . '/' . self::LEGACY_DIR_NAME;
        if (is_dir($legacy)) {
            return $legacy;
        }

        return $nodeDir;
    }

    public static function activeStorageDirName(string $nodeDir): string
    {
        if (is_dir($nodeDir . '/' . self::DIR_NAME)) {
            return self::DIR_NAME;
        }
        if (is_dir($nodeDir . '/' . self::LEGACY_DIR_NAME)) {
            return self::LEGACY_DIR_NAME;
        }

        return self::FLEX_DIR_NAME;
    }

    /**
     * @return list<string>
     */
    public static function nodeMountDirNames(): array
    {
        return [
            self::CODE_DIR_NAME,
            self::SESSIONS_DIR_NAME,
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

        return $absolute;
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

        if ($firstSegment === self::DIR_NAME || $firstSegment === self::LEGACY_DIR_NAME) {
            $suffix = $displayRelativeDir;
            if (str_starts_with($suffix, self::DIR_NAME . '/')) {
                $suffix = substr($suffix, strlen(self::DIR_NAME) + 1);
            } elseif (str_starts_with($suffix, self::LEGACY_DIR_NAME . '/')) {
                $suffix = substr($suffix, strlen(self::LEGACY_DIR_NAME) + 1);
            } elseif ($suffix === self::DIR_NAME || $suffix === self::LEGACY_DIR_NAME) {
                $suffix = '';
            }

            $suffix = trim($suffix, '/');
            if ($suffix === '') {
                return self::resolveStorageRootDir($nodeDir);
            }

            return self::resolveStorageRootDir($nodeDir) . '/' . $suffix;
        }

        return $nodeDir . '/' . $displayRelativeDir;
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
            if (!$inStorage && ($part === self::DIR_NAME || $part === self::LEGACY_DIR_NAME || self::isNodeMountDirName($part) || self::isFlatSlotStorageDirName($part))) {
                $inStorage = true;
                if ($part === self::LEGACY_DIR_NAME) {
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