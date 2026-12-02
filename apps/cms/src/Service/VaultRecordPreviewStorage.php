<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Превью узла vault: {host-dir}/0-storage/{manifest-or-record}/preview/
 * host-dir — каталог, в котором лежит manifest/файл записи (не путь к файлу).
 */
class VaultRecordPreviewStorage
{
    private string $vaultsDir;

    private NodeDiskManifestRegistry $nodeDiskManifestRegistry;

    public function __construct(string $vaultsDir, NodeDiskManifestRegistry $nodeDiskManifestRegistry)
    {
        $this->vaultsDir = rtrim($vaultsDir, '/');
        $this->nodeDiskManifestRegistry = $nodeDiskManifestRegistry;
    }

    public function storeUploaded(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        UploadedFile $file
    ): string {
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $vaultSlug)) {
            throw new \InvalidArgumentException('Некорректный ключ хранилища.');
        }

        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $manifestFile = trim(str_replace('\\', '/', $manifestFile));
        if ($manifestFile === '' || str_contains($manifestFile, '..')) {
            throw new \InvalidArgumentException('Некорректный manifest узла.');
        }

        $previewDir = $this->resolvePreviewDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($previewDir === null) {
            throw new \RuntimeException('Каталог превью узла не найден.');
        }
        $this->ensurePreviewDirExists($previewDir);

        $extension = $file->getClientOriginalExtension();
        if ($extension === null || $extension === '') {
            $extension = 'jpg';
        }

        $extension = strtolower($extension);
        $extension = preg_replace('/[^a-z0-9]/', '', $extension);
        if ($extension === null || $extension === '') {
            $extension = 'jpg';
        }

        $filename = 'preview-' . bin2hex(random_bytes(6)) . '.' . $extension;
        $targetPath = $previewDir . '/' . $filename;
        if (is_file($targetPath)) {
            throw new \RuntimeException('Конфликт имени файла превью.');
        }

        $file->move($previewDir, $filename);

        return $filename;
    }

    public function resolveAbsolutePath(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        string $basename
    ): ?string {
        if (!$this->isValidBasename($basename)) {
            return null;
        }

        $previewDir = $this->resolvePreviewDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($previewDir === null || !is_dir($previewDir)) {
            return null;
        }

        $path = $previewDir . '/' . $basename;
        if (!is_file($path)) {
            return null;
        }

        return $path;
    }

    public function remove(string $vaultSlug, string $nodeDiskPath, string $manifestFile, string $basename): void
    {
        if (!$this->isValidBasename($basename)) {
            return;
        }

        $path = $this->resolveAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile, $basename);
        if ($path === null) {
            return;
        }

        unlink($path);
    }

    public function isValidBasename(string $basename): bool
    {
        if ($basename === '') {
            return false;
        }

        if (str_contains($basename, '/') || str_contains($basename, '\\') || str_contains($basename, '..')) {
            return false;
        }

        return preg_match('/^[a-zA-Z0-9._-]+$/', $basename) === 1;
    }

    public function resolveDisplayBasename(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        string $manifestBasename
    ): string {
        $manifestBasename = trim($manifestBasename);
        if ($manifestBasename !== '') {
            if ($this->resolveAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile, $manifestBasename) !== null) {
                return $manifestBasename;
            }
        }

        return $this->findLatestPreviewBasename($vaultSlug, $nodeDiskPath, $manifestFile);
    }

    public function findLatestPreviewBasename(string $vaultSlug, string $nodeDiskPath, string $manifestFile): string
    {
        $previewDir = $this->resolvePreviewDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($previewDir === null || !is_dir($previewDir)) {
            return '';
        }

        $bestName = '';
        $bestMtime = 0;
        $handle = opendir($previewDir);
        if ($handle === false) {
            return '';
        }

        while (true) {
            $name = readdir($handle);
            if ($name === false) {
                break;
            }
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (!$this->isValidBasename($name)) {
                continue;
            }
            if (!str_starts_with($name, 'preview-')) {
                continue;
            }

            $path = $previewDir . '/' . $name;
            if (!is_file($path)) {
                continue;
            }

            $mtime = filemtime($path);
            if ($mtime === false) {
                continue;
            }
            if ($mtime > $bestMtime) {
                $bestMtime = $mtime;
                $bestName = $name;
            }
        }

        closedir($handle);

        return $bestName;
    }

    private function resolvePreviewDirAbsolutePath(string $vaultSlug, string $nodeDiskPath, string $manifestFile): ?string
    {
        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $manifestFile = trim(str_replace('\\', '/', $manifestFile));
        $ownerDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($nodeDiskPath, $manifestFile);

        $nodeDirAbsolute = $vaultDir;
        if ($ownerDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerDiskPath;
        }

        $relative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $nodeDiskPath,
            $nodeDirAbsolute,
            $manifestFile,
            VaultRecordEnvelope::SUBDIR_PREVIEW
        );
        if ($relative === '') {
            return null;
        }

        return $vaultDir . '/' . $relative;
    }

    private function ensurePreviewDirExists(string $absolute): void
    {
        if (is_dir($absolute)) {
            return;
        }
        if (!@mkdir($absolute, 0775, true) && !is_dir($absolute)) {
            throw new \RuntimeException('Не удалось создать каталог превью: ' . $absolute);
        }
    }

    private function resolveDiskNodeManifestAbsolutePath(string $vaultDir, string $diskPath): ?string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        foreach ($this->resolveReadCandidates($vaultDir, $diskPath) as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function resolveReadCandidates(string $base, string $diskPath): array
    {
        $candidates = [];

        if ($diskPath === '') {
            $candidates[] = $base . '/' . VaultService::ROOT_MANIFEST_FILENAME;
            $candidates[] = $base . '/' . NodeDiskManifestRegistry::HUB_SECTION_MANIFEST;
            $candidates[] = $base . '/' . NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST_SECT;
            $candidates[] = $base . '/' . NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST;
            $candidates[] = $base . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST;
            foreach ($this->nodeDiskManifestRegistry->fixed() as $fixed) {
                $candidates[] = $base . '/' . $fixed;
            }

            return $candidates;
        }

        $directFile = $base . '/' . $diskPath;
        if (is_file($directFile)) {
            $candidates[] = $directFile;
        }

        foreach ($this->nodeDiskManifestRegistry->hubSectionManifestFilenames() as $hubManifest) {
            $candidates[] = $base . '/' . $diskPath . '/' . $hubManifest;
        }
        $candidates[] = $base . '/' . $diskPath . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST;
        $candidates[] = $base . '/' . $diskPath . '.section.md';

        $basename = basename($diskPath);
        if ($this->nodeDiskManifestRegistry->isNodeManifestFilename($basename)) {
            $candidates[] = $base . '/' . $diskPath;
        }

        return $candidates;
    }

    private function vaultDir(string $slug): ?string
    {
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            return null;
        }

        $path = $this->vaultsDir . '/' . $slug;
        if (!is_dir($path)) {
            return null;
        }

        return $path;
    }
}