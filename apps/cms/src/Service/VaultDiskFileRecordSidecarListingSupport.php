<?php

namespace App\Service;

/**
 * Флаги «Создать сайдкар» для строк листинга (слот, плоские вложения).
 */
class VaultDiskFileRecordSidecarListingSupport
{
    private TypeSchemaRegistry $typeSchemaRegistry;

    private ContentFileViewResolver $contentFileViewResolver;

    public function __construct(
        TypeSchemaRegistry $typeSchemaRegistry,
        ContentFileViewResolver $contentFileViewResolver
    ) {
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->contentFileViewResolver = $contentFileViewResolver;
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, mixed>|null $diskNode
     */
    public function applyListingEntryFlags(
        string $vaultSlug,
        array &$entry,
        bool $treatAsEnvelopeAttachment,
        string $absolutePath,
        ?array $diskNode
    ): void {
        $entry['record_sidecar_create_enabled'] = false;
        $entry['record_sidecar_create_csrf_id'] = '';
        $entry['record_sidecar_default_name'] = '';

        $isDir = false;
        if (isset($entry['is_dir']) && $entry['is_dir'] === true) {
            $isDir = true;
        }
        if ($isDir) {
            return;
        }

        $diskPath = '';
        if (isset($entry['disk_path']) && is_string($entry['disk_path'])) {
            $diskPath = trim($entry['disk_path']);
        }
        if ($diskPath === '' || !is_file($absolutePath)) {
            return;
        }

        $sidecarDiskPath = '';
        if (isset($entry['sidecar_disk_path']) && is_string($entry['sidecar_disk_path'])) {
            $sidecarDiskPath = trim($entry['sidecar_disk_path']);
        }
        if ($sidecarDiskPath !== '') {
            return;
        }

        if (VaultRecordSidecarPaths::sidecarDiskPathForSource($diskPath) === '') {
            return;
        }

        $contentTypeId = '';
        if (isset($entry['type_id']) && is_string($entry['type_id'])) {
            $contentTypeId = trim($entry['type_id']);
        }

        if ($contentTypeId === '') {
            $node = $diskNode;
            if ($node === null) {
                $node = [
                    'disk_path' => $diskPath,
                    'manifest_file' => '',
                    'properties' => [],
                ];
            }
            $fileView = $this->contentFileViewResolver->resolve($vaultSlug, $node, $absolutePath);
            if (isset($fileView['content_type_id']) && is_string($fileView['content_type_id'])) {
                $contentTypeId = trim($fileView['content_type_id']);
            }
        }

        $sidecarTypeSupported = $this->typeSchemaRegistry->typeSupportsRecordSidecar($contentTypeId, $vaultSlug);
        if (!$sidecarTypeSupported && $treatAsEnvelopeAttachment) {
            $sidecarTypeSupported = true;
        }
        if (!$sidecarTypeSupported
            && VaultRecordAttachmentStorage::isEnvelopeAttachmentFileDiskPath($diskPath)) {
            $sidecarTypeSupported = true;
        }
        if (!$sidecarTypeSupported) {
            return;
        }

        $basename = '';
        if (isset($entry['name']) && is_string($entry['name'])) {
            $basename = trim($entry['name']);
        }
        if ($basename === '') {
            $basename = basename($diskPath);
        }

        $defaultName = '';
        $hasManifestLabel = false;
        if (isset($entry['has_manifest_label']) && $entry['has_manifest_label'] === true) {
            $hasManifestLabel = true;
        }
        if ($hasManifestLabel && isset($entry['label']) && is_string($entry['label'])) {
            $defaultName = trim($entry['label']);
        }
        if ($defaultName === '') {
            $parts = VaultRecordSidecarPaths::splitSourceBasename($basename);
            if (isset($parts['stem']) && is_string($parts['stem'])) {
                $defaultName = trim($parts['stem']);
            }
        }
        if ($defaultName === '') {
            $defaultName = $basename;
        }

        $entry['record_sidecar_create_enabled'] = true;
        $entry['record_sidecar_create_csrf_id'] = VaultRecordSidecarPaths::recordSidecarCreateCsrfTokenId($diskPath);
        $entry['record_sidecar_default_name'] = $defaultName;
    }
}