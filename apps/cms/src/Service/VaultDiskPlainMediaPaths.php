<?php

namespace App\Service;

/**
 * Файлы в слоте без собственного YAML-manifest — просмотр по расширению, не parseFile.
 */
class VaultDiskPlainMediaPaths
{
    public static function isPlainViewableExtension(string $extension): bool
    {
        if (self::isMediaExtension($extension)) {
            return true;
        }

        $extension = strtolower(trim($extension));
        if ($extension === 'txt') {
            return true;
        }
        if ($extension === 'text') {
            return true;
        }
        if ($extension === 'log') {
            return true;
        }
        if ($extension === 'yml') {
            return true;
        }
        if ($extension === 'yaml') {
            return true;
        }

        return false;
    }

    public static function isPlainViewableDiskPath(string $path): bool
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        if (!is_string($extension)) {
            return false;
        }

        return self::isPlainViewableExtension($extension);
    }

    public static function isMediaExtension(string $extension): bool
    {
        $extension = strtolower(trim($extension));
        if ($extension === '') {
            return false;
        }

        if ($extension === 'jpg') {
            return true;
        }
        if ($extension === 'jpeg') {
            return true;
        }
        if ($extension === 'png') {
            return true;
        }
        if ($extension === 'gif') {
            return true;
        }
        if ($extension === 'webp') {
            return true;
        }
        if ($extension === 'avif') {
            return true;
        }
        if ($extension === 'svg') {
            return true;
        }
        if ($extension === 'mov') {
            return true;
        }
        if ($extension === 'mp4') {
            return true;
        }
        if ($extension === 'webm') {
            return true;
        }
        if ($extension === 'm4v') {
            return true;
        }
        if ($extension === 'mkv') {
            return true;
        }
        if ($extension === 'mp3') {
            return true;
        }
        if ($extension === 'wav') {
            return true;
        }
        if ($extension === 'ogg') {
            return true;
        }
        if ($extension === 'pdf') {
            return true;
        }

        return false;
    }

    public static function isMediaDiskPath(string $path): bool
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        if (!is_string($extension)) {
            return false;
        }

        return self::isPlainViewableExtension($extension);
    }
}