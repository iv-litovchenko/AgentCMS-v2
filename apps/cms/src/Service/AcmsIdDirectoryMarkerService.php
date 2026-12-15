<?php

namespace App\Service;

/**
 * Файл {acms-id}.id в корне папки — быстрый поиск каталога в Finder / диалоге «Обзор».
 */
class AcmsIdDirectoryMarkerService
{
    public static function isMarkerBasename(string $basename): bool
    {
        if ($basename === '') {
            return false;
        }

        return preg_match('/^\d+\.id$/', $basename) === 1;
    }

    public function markerFilename(int $acmsId): string
    {
        if ($acmsId < 1) {
            return '';
        }

        return (string) $acmsId . '.id';
    }

    public function ensureForDirectory(string $directoryAbsolute, int $acmsId): void
    {
        if ($acmsId < 1) {
            return;
        }

        $directoryAbsolute = rtrim(str_replace('\\', '/', $directoryAbsolute), '/');
        if ($directoryAbsolute === '' || !is_dir($directoryAbsolute)) {
            return;
        }

        $filename = $this->markerFilename($acmsId);
        if ($filename === '') {
            return;
        }

        $path = $directoryAbsolute . '/' . $filename;
        if (is_file($path)) {
            return;
        }

        $this->writeFileAtomic($path, "\n");
    }

    private function writeFileAtomic(string $path, string $content): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException('Не удалось создать каталог: ' . $dir);
            }
        }

        $tmpPath = $path . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        $handle = fopen($tmpPath, 'cb');
        if ($handle === false) {
            throw new \RuntimeException('Не удалось открыть временный файл маркера id.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Не удалось заблокировать файл маркера id.');
            }

            ftruncate($handle, 0);
            $written = fwrite($handle, $content);
            if ($written === false) {
                throw new \RuntimeException('Не удалось записать маркер id.');
            }

            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        if (!rename($tmpPath, $path)) {
            @unlink($tmpPath);
            throw new \RuntimeException('Не удалось сохранить маркер id.');
        }
    }
}