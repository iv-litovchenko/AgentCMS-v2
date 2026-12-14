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

    /**
     * Превью в листинге (дерево/плитки) — только растровые/статичные картинки, без видео/аудио/pdf.
     */
    public static function isStillImageExtension(string $extension): bool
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
        if ($extension === 'bmp') {
            return true;
        }
        if ($extension === 'ico') {
            return true;
        }
        if ($extension === 'svg') {
            return true;
        }
        if ($extension === 'heic') {
            return true;
        }
        if ($extension === 'heif') {
            return true;
        }

        return false;
    }

    public static function isMediaExtension(string $extension): bool
    {
        $extension = strtolower(trim($extension));
        if ($extension === '') {
            return false;
        }

        if (self::isStillImageExtension($extension)) {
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

        return self::isMediaExtension($extension);
    }

    /**
     * Текстовое тело для generic file node (не бинарный просмотр/редактирование raw).
     */
    public static function isGenericTextBodyDiskPath(string $path): bool
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        if (!is_string($extension)) {
            return false;
        }

        $extension = strtolower(trim($extension));
        if ($extension === '') {
            return false;
        }

        if (self::isPlainViewableExtension($extension)) {
            return true;
        }

        if ($extension === 'md') {
            return true;
        }
        if ($extension === 'env') {
            return true;
        }
        if ($extension === 'json') {
            return true;
        }
        if ($extension === 'xml') {
            return true;
        }
        if ($extension === 'ini') {
            return true;
        }
        if ($extension === 'cfg') {
            return true;
        }
        if ($extension === 'conf') {
            return true;
        }
        if ($extension === 'csv') {
            return true;
        }
        if ($extension === 'sql') {
            return true;
        }
        if ($extension === 'sh') {
            return true;
        }
        if ($extension === 'bash') {
            return true;
        }
        if ($extension === 'zsh') {
            return true;
        }
        if ($extension === 'php') {
            return true;
        }
        if ($extension === 'js') {
            return true;
        }
        if ($extension === 'ts') {
            return true;
        }
        if ($extension === 'css') {
            return true;
        }
        if ($extension === 'html') {
            return true;
        }
        if ($extension === 'htm') {
            return true;
        }

        return false;
    }
}