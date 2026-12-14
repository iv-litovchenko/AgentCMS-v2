<?php

namespace App\Service;

/**
 * Co-located sidecar: .{basename}.sidecar.md рядом с исходником (legacy: {basename}.sidecar.md).
 */
class VaultRecordSidecarPaths
{
    public const SUFFIX = '.sidecar.md';

    public static function isSidecarFilename(string $filename): bool
    {
        $filename = trim($filename);
        if ($filename === '') {
            return false;
        }

        $lower = strtolower($filename);
        $suffix = strtolower(self::SUFFIX);
        $suffixLength = strlen($suffix);
        if (strlen($lower) <= $suffixLength) {
            return false;
        }

        return substr($lower, -$suffixLength) === $suffix;
    }

    /**
     * Путь для нового сайдкара (с точкой в начале имени).
     */
    public static function sidecarDiskPathForSource(string $sourceDiskPath): string
    {
        $sourceDiskPath = trim(str_replace('\\', '/', $sourceDiskPath), '/');
        if ($sourceDiskPath === '' || str_contains($sourceDiskPath, '..')) {
            return '';
        }

        $sidecarName = self::sidecarFilenameForSourceBasename(basename($sourceDiskPath));
        if ($sidecarName === '') {
            return '';
        }

        $parent = dirname($sourceDiskPath);
        if ($parent === '.' || $parent === '') {
            return $sidecarName;
        }

        return $parent . '/' . $sidecarName;
    }

    public static function sidecarFilenameForSourceBasename(string $sourceBasename): string
    {
        $sourceBasename = trim($sourceBasename);
        if ($sourceBasename === '' || str_contains($sourceBasename, '/') || str_contains($sourceBasename, '..')) {
            return '';
        }

        return '.' . $sourceBasename . self::SUFFIX;
    }

    public static function legacySidecarFilenameForSourceBasename(string $sourceBasename): string
    {
        $sourceBasename = trim($sourceBasename);
        if ($sourceBasename === '' || str_contains($sourceBasename, '/') || str_contains($sourceBasename, '..')) {
            return '';
        }

        return $sourceBasename . self::SUFFIX;
    }

    /**
     * @return list<string>
     */
    public static function sidecarAbsoluteCandidatesForSource(string $sourceAbsolute): array
    {
        $sourceAbsolute = trim(str_replace('\\', '/', $sourceAbsolute));
        if ($sourceAbsolute === '') {
            return [];
        }

        $dir = dirname($sourceAbsolute);
        $base = basename($sourceAbsolute);
        $candidates = [];

        $dotted = self::sidecarFilenameForSourceBasename($base);
        if ($dotted !== '') {
            $candidates[] = $dir . '/' . $dotted;
        }

        $legacy = self::legacySidecarFilenameForSourceBasename($base);
        if ($legacy !== '') {
            $candidates[] = $dir . '/' . $legacy;
        }

        return $candidates;
    }

    public static function findSidecarAbsoluteForSource(string $sourceAbsolute): ?string
    {
        $candidates = self::sidecarAbsoluteCandidatesForSource($sourceAbsolute);
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    public static function sidecarDiskPathFromSourceAndSidecarBasename(
        string $sourceDiskPath,
        string $sidecarBasename
    ): string {
        $sourceDiskPath = trim(str_replace('\\', '/', $sourceDiskPath), '/');
        $sidecarBasename = trim(str_replace('\\', '/', $sidecarBasename), '/');
        if ($sourceDiskPath === '' || $sidecarBasename === '' || str_contains($sidecarBasename, '/')) {
            return '';
        }

        $parent = dirname($sourceDiskPath);
        if ($parent === '.' || $parent === '') {
            return $sidecarBasename;
        }

        return $parent . '/' . $sidecarBasename;
    }

    public static function sourceBasenameFromSidecarFilename(string $sidecarFilename): string
    {
        $sidecarFilename = trim($sidecarFilename);
        if ($sidecarFilename === '' || !self::isSidecarFilename($sidecarFilename)) {
            return '';
        }

        $suffixLength = strlen(self::SUFFIX);
        $withoutSuffix = substr($sidecarFilename, 0, -$suffixLength);
        if ($withoutSuffix === '') {
            return '';
        }

        if ($withoutSuffix[0] === '.') {
            return substr($withoutSuffix, 1);
        }

        return $withoutSuffix;
    }

    /**
     * @return array{stem: string, extension_suffix: string}
     */
    public static function splitSourceBasename(string $basename): array
    {
        $basename = trim($basename);
        if ($basename === '') {
            return [
                'stem' => '',
                'extension_suffix' => '',
            ];
        }

        $extensionSuffix = '';
        $extension = pathinfo($basename, PATHINFO_EXTENSION);
        if (is_string($extension) && $extension !== '') {
            $extensionSuffix = '.' . $extension;
        }

        $stem = $basename;
        if ($extensionSuffix !== '' && strlen($basename) > strlen($extensionSuffix)) {
            $tail = substr($basename, -strlen($extensionSuffix));
            if ($tail === $extensionSuffix) {
                $stem = substr($basename, 0, -strlen($extensionSuffix));
            }
        }

        return [
            'stem' => $stem,
            'extension_suffix' => $extensionSuffix,
        ];
    }

    public static function recordSidecarCreateCsrfTokenId(string $fileDiskPath): string
    {
        $fileDiskPath = trim(str_replace('\\', '/', $fileDiskPath), '/');

        return 'disk_file_record_sidecar_' . md5($fileDiskPath);
    }

    public static function sourceDiskPathForSidecar(string $sidecarDiskPath): string
    {
        $sidecarDiskPath = trim(str_replace('\\', '/', $sidecarDiskPath), '/');
        if ($sidecarDiskPath === '' || str_contains($sidecarDiskPath, '..')) {
            return '';
        }

        $sourceBasename = self::sourceBasenameFromSidecarFilename(basename($sidecarDiskPath));
        if ($sourceBasename === '') {
            return '';
        }

        $parent = dirname($sidecarDiskPath);
        if ($parent === '.' || $parent === '') {
            return $sourceBasename;
        }

        return $parent . '/' . $sourceBasename;
    }
}