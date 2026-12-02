<?php

namespace App\Service;

class VaultDiskNodeEditService
{
    public const MODE_NODE_MANIFEST = 'node_manifest';

    public const MODE_MARKDOWN = 'markdown';

    public const MODE_TEXT = 'text';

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

    /**
     * @param array<string, mixed> $diskNode
     */
    public function resolveEditMode(array $diskNode): string
    {
        $file = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $file = $diskNode['manifest_file'];
        }
        if ($file === NodeDiskManifestRegistry::HUB_SECTION_MANIFEST
            || $file === NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST
            || $file === NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST_SECT
            || $file === VaultService::ROOT_MANIFEST_FILENAME) {
            return self::MODE_NODE_MANIFEST;
        }
        if (str_ends_with($file, '.section.md')) {
            return self::MODE_NODE_MANIFEST;
        }
        if (str_ends_with($file, '.md')) {
            return self::MODE_MARKDOWN;
        }

        return self::MODE_TEXT;
    }

    public function resolveCsrfTokenId(string $diskPath): string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');

        return 'vault_disk_node_edit_' . md5($diskPath);
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    public function save(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        string $mode,
        string $name,
        string $description,
        string $body,
        string $rawText
    ): void {
        $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $diskPath);
        if ($absolutePath === null) {
            throw new \InvalidArgumentException('Файл узла не найден.');
        }

        $content = '';
        if ($mode === self::MODE_NODE_MANIFEST) {
            $content = $this->buildNodeManifestContent($diskNode, $name, $description, $body);
        } elseif ($mode === self::MODE_MARKDOWN) {
            $content = $this->buildMarkdownContent($diskNode, $name, $description, $body);
        } else {
            $content = $rawText;
        }

        $this->vaultService->writeFileAtomicPublic($absolutePath, $content);
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function buildNodeManifestContent(array $diskNode, string $name, string $description, string $body): string
    {
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $properties['acms-name'] = $name;
        $properties['acms-description'] = $description;
        $this->acmsIdIncrementService->ensureAssignedToProperties($properties, $this->acmsManifestPropertyBridge);
        $this->acmsManifestPropertyBridge->stampUpdated($properties);

        return $this->manifestReader->buildFileContent($properties, $body);
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function buildMarkdownContent(array $diskNode, string $name, string $description, string $body): string
    {
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        if (count($properties) === 0) {
            return $body;
        }

        if ($this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name') !== ''
            || isset($properties['acms-name'])
            || isset($properties['awn-name'])) {
            $properties['acms-name'] = $name;
            unset($properties['awn-name']);
        } elseif (isset($properties['name'])) {
            $properties['name'] = $name;
        } else {
            $properties['acms-name'] = $name;
        }

        if ($this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-description') !== ''
            || isset($properties['acms-description'])
            || isset($properties['awn-description'])) {
            $properties['acms-description'] = $description;
            unset($properties['awn-description']);
        } elseif (isset($properties['description'])) {
            $properties['description'] = $description;
        } else {
            $properties['acms-description'] = $description;
        }

        $this->acmsIdIncrementService->ensureAssignedToProperties($properties, $this->acmsManifestPropertyBridge);

        if (isset($properties['acms-update']) || isset($properties['awn-update'])) {
            $this->acmsManifestPropertyBridge->stampUpdated($properties);
        }

        return $this->manifestReader->buildFileContent($properties, $body);
    }
}
