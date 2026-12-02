<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Превью корневого manifest хранилища: vaults/{slug}/0-storage/manifest.root.md/preview/
 */
class VaultVaultRootPreviewStorage
{
    private string $vaultsDir;

    public function __construct(string $vaultsDir)
    {
        $this->vaultsDir = rtrim($vaultsDir, '/');
    }

    public function previewSubdirRelative(): string
    {
        return VaultNodeStorage::DIR_NAME . '/' . VaultService::ROOT_MANIFEST_FILENAME . '/'
            . VaultRecordEnvelope::SUBDIR_PREVIEW;
    }

    public function storeUploaded(string $vaultSlug, UploadedFile $file): string
    {
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $vaultSlug)) {
            throw new \InvalidArgumentException('Некорректный ключ хранилища.');
        }

        $previewDir = $this->resolvePreviewDirAbsolute($vaultSlug);
        if ($previewDir === null) {
            throw new \RuntimeException('Каталог хранилища не найден.');
        }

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

    public function resolveAbsolutePath(string $vaultSlug, string $basename): ?string
    {
        if (!$this->isValidBasename($basename)) {
            return null;
        }

        $previewDir = $this->resolvePreviewDirAbsolute($vaultSlug);
        if ($previewDir === null) {
            return null;
        }

        $path = $previewDir . '/' . $basename;
        if (!is_file($path)) {
            return null;
        }

        return $path;
    }

    public function remove(string $vaultSlug, string $basename): void
    {
        if (!$this->isValidBasename($basename)) {
            return;
        }

        $path = $this->resolveAbsolutePath($vaultSlug, $basename);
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

    private function resolvePreviewDirAbsolute(string $vaultSlug): ?string
    {
        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        $relative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            '',
            $vaultDir,
            VaultService::ROOT_MANIFEST_FILENAME,
            VaultRecordEnvelope::SUBDIR_PREVIEW
        );
        if ($relative === '') {
            return null;
        }

        $absolute = $vaultDir . '/' . $relative;
        if (!is_dir($absolute)) {
            if (!@mkdir($absolute, 0775, true) && !is_dir($absolute)) {
                throw new \RuntimeException('Не удалось создать каталог превью: ' . $relative);
            }
        }

        return $absolute;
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