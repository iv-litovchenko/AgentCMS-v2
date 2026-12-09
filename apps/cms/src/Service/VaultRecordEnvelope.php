<?php

namespace App\Service;

/**
 * Конверт у файла записи / manifest узла: {host}/0-storage/{manifest-or-record}/comments|preview|…
 * host — каталог, в котором лежит manifest или md-запись (не имя файла как «папка»).
 */
class VaultRecordEnvelope
{
    public const SUBDIR_COMMENTS = 'comments';

    public const SUBDIR_HISTORY = 'history';

    public const SUBDIR_PREVIEW = 'preview';

    public const SUBDIR_ATTACHMENTS = 'attachments';

    public const SUBDIR_FILES = 'files';

    public const SUBDIR_MATERIALS = 'materials';

    /**
     * @return list<string>
     */
    public static function subdirNames(): array
    {
        return [
            self::SUBDIR_COMMENTS,
            self::SUBDIR_HISTORY,
            self::SUBDIR_PREVIEW,
            self::SUBDIR_ATTACHMENTS,
            self::SUBDIR_MATERIALS,
            self::SUBDIR_FILES,
        ];
    }

    /**
     * Имя каталога конверта — manifest или файл записи (например manifest.sect.md, foo.md), не slug папки.
     */
    public static function resolveEnvelopeKey(string $nodeDiskPath, string $manifestFile): string
    {
        $manifestFile = trim(str_replace('\\', '/', $manifestFile));
        if ($manifestFile !== '' && !str_contains($manifestFile, '..')) {
            $base = basename($manifestFile);
            if (self::isValidEnvelopeKey($base)) {
                return $base;
            }
        }

        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        if ($nodeDiskPath !== '' && preg_match('/\.[^\/]+$/', $nodeDiskPath) === 1) {
            $base = basename($nodeDiskPath);
            if (self::isValidEnvelopeKey($base)) {
                return $base;
            }
        }

        if ($manifestFile === '' && self::isDirectoryEnvelopeAnchorDiskPath($nodeDiskPath)) {
            $base = basename($nodeDiskPath);
            if (self::isValidEnvelopeKey($base)) {
                return $base;
            }
        }

        return 'record';
    }

    public static function isDirectoryEnvelopeAnchorDiskPath(string $diskPath): bool
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '') {
            return false;
        }

        return preg_match('/\.[^\/]+$/', $diskPath) !== 1;
    }

    public static function isValidEnvelopeKey(string $key): bool
    {
        $key = trim($key);
        if ($key === '' || $key === '.' || $key === '..') {
            return false;
        }
        if (str_contains($key, '/') || str_contains($key, '..')) {
            return false;
        }

        return preg_match('/^[\w.\-()+ @]+$/u', $key) === 1;
    }

    public static function storageSegmentAfterNodeDir(string $nodeDirAbsolute): string
    {
        if (is_dir($nodeDirAbsolute . '/' . VaultNodeStorage::LEGACY_DIR_NAME)
            && !is_dir($nodeDirAbsolute . '/' . VaultNodeStorage::DIR_NAME)) {
            return VaultNodeStorage::LEGACY_DIR_NAME;
        }

        return VaultNodeStorage::DIR_NAME;
    }

    /**
     * Папка-владелец конверта: для записи foo.md — родительский каталог, не путь к файлу.
     */
    public static function resolveOwnerNodeDiskPath(string $nodeDiskPath, string $manifestFile): string
    {
        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $manifestFile = trim(str_replace('\\', '/', $manifestFile));
        if ($manifestFile !== '' && !str_contains($manifestFile, '..')) {
            $manifestFile = basename($manifestFile);
        } else {
            $manifestFile = '';
        }

        if ($nodeDiskPath === '') {
            return '';
        }
        if ($manifestFile === '') {
            if (self::isDirectoryEnvelopeAnchorDiskPath($nodeDiskPath)) {
                $parent = dirname($nodeDiskPath);
                if ($parent === '.' || $parent === '') {
                    return '';
                }

                return trim(str_replace('\\', '/', $parent), '/');
            }

            return $nodeDiskPath;
        }

        $envelopeSuffix = '/' . VaultNodeStorage::DIR_NAME . '/' . $manifestFile;
        if ($nodeDiskPath === VaultNodeStorage::DIR_NAME . '/' . $manifestFile) {
            $nodeDiskPath = '';
        } elseif (str_ends_with($nodeDiskPath, $envelopeSuffix)) {
            $nodeDiskPath = substr($nodeDiskPath, 0, -strlen($envelopeSuffix));
            $nodeDiskPath = trim($nodeDiskPath, '/');
        } else {
            $legacySuffix = '/' . VaultNodeStorage::LEGACY_DIR_NAME . '/' . $manifestFile;
            if ($nodeDiskPath === VaultNodeStorage::LEGACY_DIR_NAME . '/' . $manifestFile) {
                $nodeDiskPath = '';
            } elseif (str_ends_with($nodeDiskPath, $legacySuffix)) {
                $nodeDiskPath = substr($nodeDiskPath, 0, -strlen($legacySuffix));
                $nodeDiskPath = trim($nodeDiskPath, '/');
            }
        }

        if ($nodeDiskPath === '') {
            return '';
        }

        $pathBase = basename($nodeDiskPath);
        if ($pathBase === $manifestFile) {
            $parent = dirname($nodeDiskPath);
            if ($parent === '.' || $parent === '') {
                return '';
            }

            return trim(str_replace('\\', '/', $parent), '/');
        }

        return $nodeDiskPath;
    }

    /**
     * @param array<string, mixed> $properties
     */
    public static function resolveEnvelopeBaseDiskRelative(
        string $nodeDiskPath,
        string $nodeDirAbsolute,
        string $manifestFile
    ): string {
        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $ownerDiskPath = self::resolveOwnerNodeDiskPath($nodeDiskPath, $manifestFile);
        $slug = self::resolveEnvelopeKey($nodeDiskPath, $manifestFile);
        $segment = self::storageSegmentAfterNodeDir($nodeDirAbsolute);
        if ($segment !== '') {
            if ($ownerDiskPath === '') {
                return $segment . '/' . $slug;
            }

            return $ownerDiskPath . '/' . $segment . '/' . $slug;
        }
        if ($ownerDiskPath === '') {
            return $slug;
        }

        return $ownerDiskPath . '/' . $slug;
    }

    /**
     * @param array<string, mixed> $properties
     */
    public static function resolveEnvelopeSubdirDiskRelative(
        string $nodeDiskPath,
        string $nodeDirAbsolute,
        string $manifestFile,
        string $subdir
    ): string {
        $subdir = trim($subdir, '/');
        if ($subdir === '' || str_contains($subdir, '..')) {
            return '';
        }
        if (!in_array($subdir, self::subdirNames(), true)) {
            return '';
        }

        $base = self::resolveEnvelopeBaseDiskRelative($nodeDiskPath, $nodeDirAbsolute, $manifestFile);
        if ($base === '') {
            return '';
        }

        return $base . '/' . $subdir;
    }
}