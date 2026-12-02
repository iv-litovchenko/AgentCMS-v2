<?php

namespace App\Service;

/**
 * Конверт у файла записи / manifest узла: 0-storage/{manifest-or-record}/comments|preview|attachments|files.
 */
class VaultRecordEnvelope
{
    public const SUBDIR_COMMENTS = 'comments';

    public const SUBDIR_PREVIEW = 'preview';

    public const SUBDIR_ATTACHMENTS = 'attachments';

    public const SUBDIR_FILES = 'files';

    /**
     * @return list<string>
     */
    public static function subdirNames(): array
    {
        return [
            self::SUBDIR_COMMENTS,
            self::SUBDIR_PREVIEW,
            self::SUBDIR_ATTACHMENTS,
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

        return 'record';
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
     * @param array<string, mixed> $properties
     */
    public static function resolveEnvelopeBaseDiskRelative(
        string $nodeDiskPath,
        string $nodeDirAbsolute,
        string $manifestFile
    ): string {
        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $slug = self::resolveEnvelopeKey($nodeDiskPath, $manifestFile);
        $segment = self::storageSegmentAfterNodeDir($nodeDirAbsolute);
        if ($segment !== '') {
            if ($nodeDiskPath === '') {
                return $segment . '/' . $slug;
            }

            return $nodeDiskPath . '/' . $segment . '/' . $slug;
        }
        if ($nodeDiskPath === '') {
            return $slug;
        }

        return $nodeDiskPath . '/' . $slug;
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