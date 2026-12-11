<?php

namespace App\Service;

/**
 * Версии записи: копия файла в 0--storage/…/history/{UTC Y-m-d-H-i-s}.vhist и инкремент acms-version.
 * Включается, если у типа content в YAML задано record-history: true (каталог history/ — VaultRecordEnvelope::SUBDIR_HISTORY).
 * Отдельного content-типа для снимков нет — только упорядоченный список файлов.
 */
class VaultRecordHistoryService
{
    private VaultService $vaultService;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private ContentFileViewResolver $contentFileViewResolver;

    public function __construct(
        VaultService $vaultService,
        TypeSchemaRegistry $typeSchemaRegistry,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        ContentFileViewResolver $contentFileViewResolver
    ) {
        $this->vaultService = $vaultService;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->contentFileViewResolver = $contentFileViewResolver;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return int следующий acms-version для нового тела (0 — историю не писали)
     */
    public function archiveBeforeWriteIfNeeded(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        string $previousAbsolutePath,
        string $previousFileContent,
        string $newFileContent
    ): int {
        if ($previousFileContent === $newFileContent) {
            return 0;
        }
        if (!$this->historyEnabledForDiskNode($vaultSlug, $diskPath, $diskNode, $previousAbsolutePath)) {
            return 0;
        }

        $envelope = $this->resolveEnvelopeContext($vaultSlug, $diskPath, $diskNode);
        if ($envelope === null) {
            return 0;
        }

        $historyRelative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $envelope['envelope_node_disk_path'],
            $envelope['node_dir_absolute'],
            $envelope['manifest_file'],
            VaultRecordEnvelope::SUBDIR_HISTORY
        );
        if ($historyRelative === '') {
            return 0;
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $currentVersion = $this->acmsManifestPropertyBridge->intProperty($properties, 'acms-version');
        if ($currentVersion <= 0) {
            $currentVersion = 1;
        }
        $snapshotVersion = $currentVersion;
        $nextVersion = $currentVersion + 1;

        $historyDir = $envelope['vault_dir'] . '/' . $historyRelative;
        if (!is_dir($historyDir)) {
            if (!mkdir($historyDir, 0775, true) && !is_dir($historyDir)) {
                return 0;
            }
        }

        $stamp = gmdate('Y-m-d-H-i-s');
        $filename = $stamp . '.vhist';
        $target = $historyDir . '/' . $filename;
        if (is_file($target)) {
            $filename = $stamp . '-' . (string) $snapshotVersion . '.vhist';
            $target = $historyDir . '/' . $filename;
        }

        $this->vaultService->writeFileAtomicPublic(
            $target,
            $previousFileContent
        );

        return $nextVersion;
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    public function historyEnabledForDiskNode(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        string $absolutePath = ''
    ): bool {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return false;
        }
        if (preg_match('#/history/[^/]+$#', $diskPath) === 1) {
            return false;
        }

        $canonicalType = $this->resolveCanonicalContentTypeId($vaultSlug, $diskPath, $diskNode, $absolutePath);
        if ($canonicalType === '') {
            return false;
        }

        return $this->typeSchemaRegistry->typeSupportsRecordHistory($canonicalType, $vaultSlug);
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function resolveCanonicalContentTypeId(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        string $absolutePath
    ): string {
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }
        $raw = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');
        if ($raw !== '') {
            $canonical = $this->typeSchemaRegistry->normalizeTypeId($raw);
            if ($canonical === '') {
                $canonical = $this->typeSchemaRegistry->normalizeTypeId(
                    $this->typeSchemaRegistry->publicTypeId($raw)
                );
            }
            if ($canonical !== '') {
                return $canonical;
            }
        }

        $path = $absolutePath;
        if ($path === '' || !is_file($path)) {
            $vaultDir = $this->vaultService->getVaultDirectory($vaultSlug);
            if ($vaultDir !== null && $diskPath !== '') {
                $candidate = $vaultDir . '/' . $diskPath;
                if (is_file($candidate)) {
                    $path = $candidate;
                }
            }
        }
        if ($path === '' || !is_file($path)) {
            return '';
        }

        $view = $this->contentFileViewResolver->resolve($vaultSlug, $diskNode, $path);
        $publicTypeId = '';
        if (isset($view['content_type_id']) && is_string($view['content_type_id'])) {
            $publicTypeId = trim($view['content_type_id']);
        }
        if ($publicTypeId === '') {
            return '';
        }

        $canonical = $this->typeSchemaRegistry->normalizeTypeId($publicTypeId);
        if ($canonical === '') {
            $canonical = $this->typeSchemaRegistry->normalizeTypeId(
                $this->typeSchemaRegistry->publicTypeId($publicTypeId)
            );
        }

        return $canonical;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array{
     *     vault_dir: string,
     *     owner_node_disk_path: string,
     *     envelope_node_disk_path: string,
     *     node_dir_absolute: string,
     *     manifest_file: string,
     *     record_disk_path: string
     * }|null
     */
    private function resolveEnvelopeContext(string $vaultSlug, string $diskPath, array $diskNode): ?array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $vaultDir = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = trim($diskNode['manifest_file']);
        }

        $envelopeNodeDiskPath = $diskPath;
        if (isset($diskNode['disk_path']) && is_string($diskNode['disk_path'])) {
            $fromNode = trim(str_replace('\\', '/', $diskNode['disk_path']), '/');
            if ($fromNode !== '') {
                $envelopeNodeDiskPath = $fromNode;
            }
        }

        $recordFileDiskPath = '';
        $absolute = $vaultDir . '/' . $diskPath;
        if (is_file($absolute)) {
            $recordFileDiskPath = $diskPath;
            if ($manifestFile === '') {
                $manifestFile = basename($diskPath);
            }
            $envelopeNodeDiskPath = $recordFileDiskPath;
        }

        $ownerNodeDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($envelopeNodeDiskPath, $manifestFile);
        $nodeDirAbsolute = $vaultDir;
        if ($ownerNodeDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerNodeDiskPath;
        }

        return [
            'vault_dir' => $vaultDir,
            'owner_node_disk_path' => $ownerNodeDiskPath,
            'envelope_node_disk_path' => $envelopeNodeDiskPath,
            'node_dir_absolute' => $nodeDirAbsolute,
            'manifest_file' => $manifestFile,
            'record_disk_path' => $recordFileDiskPath,
        ];
    }
}