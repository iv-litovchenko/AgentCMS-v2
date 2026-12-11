<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Превью корневого manifest хранилища: vaults/{slug}/0--storage/manifest.root.md/preview/
 */
class VaultVaultRootPreviewStorage
{
    private VaultRecordPreviewStorage $vaultRecordPreviewStorage;

    public function __construct(VaultRecordPreviewStorage $vaultRecordPreviewStorage)
    {
        $this->vaultRecordPreviewStorage = $vaultRecordPreviewStorage;
    }

    public function previewSubdirRelative(): string
    {
        return VaultNodeStorage::DIR_NAME . '/' . VaultService::ROOT_MANIFEST_FILENAME . '/'
            . VaultRecordEnvelope::SUBDIR_PREVIEW;
    }

    public function storeUploaded(string $vaultSlug, UploadedFile $file): string
    {
        return $this->vaultRecordPreviewStorage->storeUploaded(
            $vaultSlug,
            '',
            VaultService::ROOT_MANIFEST_FILENAME,
            $file
        );
    }

    public function resolveAbsolutePath(string $vaultSlug, string $basename): ?string
    {
        return $this->vaultRecordPreviewStorage->resolveAbsolutePath(
            $vaultSlug,
            '',
            VaultService::ROOT_MANIFEST_FILENAME,
            $basename
        );
    }

    public function remove(string $vaultSlug, string $basename): void
    {
        $this->vaultRecordPreviewStorage->remove(
            $vaultSlug,
            '',
            VaultService::ROOT_MANIFEST_FILENAME,
            $basename
        );
    }

    public function isValidBasename(string $basename): bool
    {
        return $this->vaultRecordPreviewStorage->isValidBasename($basename);
    }
}