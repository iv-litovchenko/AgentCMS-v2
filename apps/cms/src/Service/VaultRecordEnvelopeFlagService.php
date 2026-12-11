<?php

namespace App\Service;

/**
 * Флаги конверта записи в frontmatter (листинг без scandir конверта).
 */
class VaultRecordEnvelopeFlagService
{
    private VaultNodeScanner $vaultNodeScanner;

    private VaultManifestReader $manifestReader;

    private VaultService $vaultService;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private AcmsIdIncrementService $acmsIdIncrementService;

    public function __construct(
        VaultNodeScanner $vaultNodeScanner,
        VaultManifestReader $manifestReader,
        VaultService $vaultService,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        AcmsIdIncrementService $acmsIdIncrementService
    ) {
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->manifestReader = $manifestReader;
        $this->vaultService = $vaultService;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->acmsIdIncrementService = $acmsIdIncrementService;
    }

    public function setAttachmentsFlag(string $vaultSlug, string $recordDiskPath, bool $value): void
    {
        $this->patchRecordBoolFlag($vaultSlug, $recordDiskPath, AcmsManifestPropertyBridge::PROP_ATTACHMENTS_FLAG, $value);
    }

    public function setMaterialsFlag(string $vaultSlug, string $recordDiskPath, bool $value): void
    {
        $this->patchRecordBoolFlag($vaultSlug, $recordDiskPath, AcmsManifestPropertyBridge::PROP_MATERIALS_FLAG, $value);
    }

    public function setCommentsFlag(string $vaultSlug, string $recordDiskPath, bool $value): void
    {
        $this->patchRecordBoolFlag($vaultSlug, $recordDiskPath, AcmsManifestPropertyBridge::PROP_COMMENTS_FLAG, $value);
    }

    private function patchRecordBoolFlag(string $vaultSlug, string $recordDiskPath, string $flagKey, bool $value): void
    {
        $recordDiskPath = trim(str_replace('\\', '/', $recordDiskPath), '/');
        if ($recordDiskPath === '' || str_contains($recordDiskPath, '..')) {
            return;
        }

        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $recordDiskPath);
        if ($diskNode === null) {
            return;
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $current = $this->acmsManifestPropertyBridge->boolProperty($properties, $flagKey);
        if ($current === $value) {
            return;
        }

        $this->acmsManifestPropertyBridge->applyBoolFlag($properties, $flagKey, $value);
        $this->acmsIdIncrementService->ensureAssignedToProperties($properties, $this->acmsManifestPropertyBridge);
        $this->acmsManifestPropertyBridge->stampUpdated($properties);

        $body = '';
        if (isset($diskNode['body']) && is_string($diskNode['body'])) {
            $body = $diskNode['body'];
        }

        $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $recordDiskPath);
        if ($absolutePath === null) {
            return;
        }

        $content = $this->manifestReader->buildFileContent($properties, $body);
        $this->vaultService->writeFileAtomicPublic($absolutePath, $content);

        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $recordDiskPath);
        $parentListingPath = dirname($recordDiskPath);
        if ($parentListingPath === '.' || $parentListingPath === '') {
            $parentListingPath = '';
        }
        $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $parentListingPath);
    }
}