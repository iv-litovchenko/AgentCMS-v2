<?php

namespace App\Service;

use Symfony\Component\Yaml\Yaml;

class NodeDiskManifestRegistry
{
    public const HUB_SECTION_MANIFEST = 'manifest.sec.md';

    public const LEGACY_HUB_SECTION_MANIFEST = 'manifest.section.md';

    public const LEGACY_HUB_SECTION_MANIFEST_SECT = 'manifest.sect.md';

    public const CATEGORY_MANIFEST = 'manifest.md';

    public const MATERIALS_MANIFEST = 'manifest.materials.md';

    private string $configPath;

    private TypeSchemaRegistry $typeSchemaRegistry;

    /** @var list<string>|null */
    private ?array $fixedCache = null;

    /** @var list<string>|null */
    private ?array $suffixesCache = null;

    public function __construct(string $configPath, TypeSchemaRegistry $typeSchemaRegistry)
    {
        $this->configPath = $configPath;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
    }

    public function isMaterialsManifestFilename(string $filename): bool
    {
        return strtolower(trim($filename)) === strtolower(self::MATERIALS_MANIFEST);
    }

    /**
     * Канон: manifest.md в 0--storage/{record}/materials/; legacy — 0m--, 0m-, manifest.materials.md.
     */
    public function resolveExistingMaterialsManifestPath(string $folderAbsolute): ?string
    {
        $folderAbsolute = rtrim(str_replace('\\', '/', $folderAbsolute), '/');
        if ($folderAbsolute === '' || !is_dir($folderAbsolute)) {
            return null;
        }

        $canonical = $folderAbsolute . '/' . self::CATEGORY_MANIFEST;
        if (is_file($canonical)) {
            return $canonical;
        }

        $legacy = $folderAbsolute . '/' . self::MATERIALS_MANIFEST;
        if (is_file($legacy)) {
            return $legacy;
        }

        return null;
    }

    public function isContentFolderManifestFilename(string $filename): bool
    {
        $lower = strtolower(trim($filename));

        return $lower === strtolower(self::CATEGORY_MANIFEST)
            || $lower === strtolower(self::MATERIALS_MANIFEST);
    }

    public function isHubSectionManifestFilename(string $filename): bool
    {
        $filename = trim($filename);

        return $filename === self::HUB_SECTION_MANIFEST
            || $filename === self::LEGACY_HUB_SECTION_MANIFEST
            || $filename === self::LEGACY_HUB_SECTION_MANIFEST_SECT;
    }

    /**
     * @return list<string>
     */
    public function hubSectionManifestFilenames(): array
    {
        return [
            self::HUB_SECTION_MANIFEST,
            self::LEGACY_HUB_SECTION_MANIFEST_SECT,
            self::LEGACY_HUB_SECTION_MANIFEST,
        ];
    }

    public function isManifestGlobFilename(string $filename): bool
    {
        $filename = trim($filename);
        if ($filename === '') {
            return false;
        }

        return str_starts_with(strtolower($filename), 'manifest.');
    }

    public function isNodeManifestFilename(string $filename): bool
    {
        $filename = trim($filename);
        if ($filename === '') {
            return false;
        }

        if ($this->isManifestGlobFilename($filename)) {
            return true;
        }

        foreach ($this->suffixes() as $suffix) {
            if ($suffix !== '' && str_ends_with($filename, $suffix)) {
                return true;
            }
        }

        return in_array($filename, $this->fixed(), true);
    }

    public function diskPathForRelativeFile(string $relativeToVault, string $filename): string
    {
        if ($this->isHubSectionManifestFilename($filename)
            || $filename === VaultService::ROOT_MANIFEST_FILENAME
            || $this->isContentFolderManifestFilename($filename)) {
            $dir = dirname($relativeToVault);
            if ($dir === '.' || $dir === '') {
                return '';
            }

            return $dir;
        }

        if (in_array($filename, $this->fixed(), true)) {
            return $relativeToVault;
        }

        $stripped = preg_replace('/\.section\.md$/', '', $relativeToVault);
        if (is_string($stripped)) {
            return $stripped;
        }

        return $relativeToVault;
    }

    /**
     * @return list<array{file: string, preset: string, label: string, type_id: string, description: string}>
     */
    public function listRootCreatableFiles(string $vaultSlug = ''): array
    {
        $fromTypes = $this->typeSchemaRegistry->listRootDiskManifestTypes($vaultSlug);
        $result = [];
        foreach ($fromTypes as $row) {
            $description = '';
            if (isset($row['description']) && is_string($row['description'])) {
                $description = $row['description'];
            }
            $result[] = [
                'file' => $row['file'],
                'preset' => $row['preset'],
                'label' => $row['label'],
                'type_id' => $row['type_id'],
                'description' => $description,
            ];
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    public function fixed(): array
    {
        if ($this->fixedCache !== null) {
            return $this->fixedCache;
        }

        $result = [];
        foreach ($this->listRootCreatableFiles() as $entry) {
            $result[] = $entry['file'];
        }

        $this->fixedCache = $result;

        return $this->fixedCache;
    }

    /**
     * @return list<string>
     */
    private function suffixes(): array
    {
        if ($this->suffixesCache !== null) {
            return $this->suffixesCache;
        }

        $config = $this->loadConfig();
        $suffixes = $config['suffixes'] ?? ['.section.md'];
        if (!is_array($suffixes)) {
            $this->suffixesCache = ['.section.md'];

            return $this->suffixesCache;
        }

        $result = [];
        foreach ($suffixes as $item) {
            if (is_string($item) && $item !== '') {
                $result[] = $item;
            }
        }
        if (count($result) === 0) {
            $result = ['.section.md'];
        }

        $this->suffixesCache = $result;

        return $this->suffixesCache;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        if (!is_file($this->configPath)) {
            return [];
        }

        $parsed = Yaml::parseFile($this->configPath);
        if (!is_array($parsed)) {
            return [];
        }

        return $parsed;
    }
}
