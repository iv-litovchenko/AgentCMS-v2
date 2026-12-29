<?php

namespace App\Service;

use Symfony\Component\Finder\Finder;
use Symfony\Contracts\Service\ResetInterface;

class VaultNodeScanner implements ResetInterface
{
    public const DISK_LISTING_TREE_MAX_DEPTH_DEFAULT = 48;
    /** @var array<string, array{properties: array<string, mixed>, body: string, manifest_file: string, disk_path: string}|null> */
    private array $diskNodeReadCache = [];

    /** @var array<string, array<string, mixed>|null> */
    private array $diskDirectoryListingCache = [];

    /** @var array<string, array<string, int>> */
    private array $storageSlotBatchCountCache = [];

    /** @var array<string, string> */
    private array $listingPreviewBasenameCache = [];

    private VaultService $vaultService;

    private VaultManifestReader $manifestReader;

    private NodeDiskManifestRegistry $nodeDiskManifestRegistry;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private VaultRecordPreviewStorage $vaultRecordPreviewStorage;

    private VaultDiskMediaDimensionsService $vaultDiskMediaDimensionsService;

    private VaultDiskFileRecordSidecarListingSupport $diskFileRecordSidecarListingSupport;

    public function __construct(
        VaultService $vaultService,
        VaultManifestReader $manifestReader,
        NodeDiskManifestRegistry $nodeDiskManifestRegistry,
        TypeSchemaRegistry $typeSchemaRegistry,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        VaultRecordPreviewStorage $vaultRecordPreviewStorage,
        VaultDiskMediaDimensionsService $vaultDiskMediaDimensionsService,
        VaultDiskFileRecordSidecarListingSupport $diskFileRecordSidecarListingSupport
    ) {
        $this->vaultService = $vaultService;
        $this->manifestReader = $manifestReader;
        $this->nodeDiskManifestRegistry = $nodeDiskManifestRegistry;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->vaultRecordPreviewStorage = $vaultRecordPreviewStorage;
        $this->vaultDiskMediaDimensionsService = $vaultDiskMediaDimensionsService;
        $this->diskFileRecordSidecarListingSupport = $diskFileRecordSidecarListingSupport;
    }

    public function reset(): void
    {
        $this->diskNodeReadCache = [];
        $this->diskDirectoryListingCache = [];
        $this->storageSlotBatchCountCache = [];
        $this->listingPreviewBasenameCache = [];
    }

    private function requestCacheKey(string $vaultSlug, string $diskPath): string
    {
        $vaultSlug = trim($vaultSlug);
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');

        return $vaultSlug . "\0" . $diskPath;
    }

    public function forgetDiskNodeRead(string $vaultSlug, string $diskPath): void
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        unset($this->diskNodeReadCache[$this->requestCacheKey($vaultSlug, $diskPath)]);
    }

    public function forgetDiskDirectoryListing(string $vaultSlug, string $diskPath): void
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        unset($this->diskDirectoryListingCache[$this->requestCacheKey($vaultSlug, $diskPath)]);

        $parent = dirname($diskPath);
        if ($parent === '.' || $parent === '') {
            $parent = '';
        } else {
            $parent = trim(str_replace('\\', '/', $parent), '/');
        }
        unset($this->diskDirectoryListingCache[$this->requestCacheKey($vaultSlug, $parent)]);
    }

    /**
     * @param list<array<string, mixed>> $groups
     *
     * @return list<array<string, mixed>>
     */
    public function attachDiskNodesToHubTree(array $groups, string $vaultSlug): array
    {
        foreach ($groups as $index => $group) {
            $sectionChildren = true;
            if (isset($group['tree_section_children']) && $group['tree_section_children'] === false) {
                $sectionChildren = false;
            }
            if (!$sectionChildren) {
                $groups[$index]['items'] = [];
                continue;
            }
            $folder = '';
            if (isset($group['folder']) && is_string($group['folder'])) {
                $folder = $group['folder'];
            }
            $items = $this->listNodeFilesInHubFolder($vaultSlug, $folder);
            $items = $this->filterItemsExcludedByNestedHubZones($items, $folder, $groups);
            $family = '';
            if (isset($group['family']) && is_string($group['family'])) {
                $family = trim($group['family']);
            }
            if ($family === 'spaces') {
                $items = $this->filterItemsForHubFamily($items, $family, $vaultSlug);
            }
            $groups[$index]['items'] = $items;
        }

        return $groups;
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    private function filterItemsForHubFamily(array $items, string $family, string $vaultSlug): array
    {
        $family = trim($family);
        if ($family === '') {
            return $items;
        }

        $filtered = [];
        foreach ($items as $item) {
            $typeId = '';
            if (isset($item['type_id']) && is_string($item['type_id'])) {
                $typeId = trim($item['type_id']);
            }
            if ($typeId === '') {
                continue;
            }

            $families = $this->typeSchemaRegistry->sectionTypeHubFamilies($typeId, $vaultSlug);
            if (in_array($family, $families, true)) {
                $filtered[] = $item;
            }
        }

        return $filtered;
    }

    /**
     * @param list<array<string, mixed>> $groups
     *
     * @return list<array<string, mixed>>
     */
    public function attachNestedDiskNodesToHubTree(array $groups, string $vaultSlug): array
    {
        $groups = $this->attachDiskNodesToHubTree($groups, $vaultSlug);
        foreach ($groups as $index => $group) {
            $items = [];
            if (isset($group['items']) && is_array($group['items'])) {
                $items = $group['items'];
            }
            $groups[$index]['items'] = $this->nestDiskNodeItems($items);
        }

        return $groups;
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    public function nestDiskNodeItems(array $items): array
    {
        if (count($items) === 0) {
            return [];
        }

        /** @var array<string, array<string, mixed>> $nodes */
        $nodes = [];
        foreach ($items as $item) {
            $path = '';
            if (isset($item['disk_path']) && is_string($item['disk_path'])) {
                $path = trim(str_replace('\\', '/', $item['disk_path']), '/');
            }
            $nodes[$path] = $item;
            $nodes[$path]['children'] = [];
        }

        /** @var list<string> $rootPaths */
        $rootPaths = [];
        foreach (array_keys($nodes) as $path) {
            $parent = $this->parentDiskPath($path);
            if ($parent === '' || !isset($nodes[$parent])) {
                $rootPaths[] = $path;
            } else {
                $childList = $nodes[$parent]['children'];
                if (!is_array($childList)) {
                    $childList = [];
                }
                $childList[] = $path;
                $nodes[$parent]['children'] = $childList;
            }
        }

        usort($rootPaths, function (string $a, string $b) use ($nodes): int {
            if (!isset($nodes[$a]) || !isset($nodes[$b])) {
                return 0;
            }

            return $this->compareHubTreeDiskItems($nodes[$a], $nodes[$b]);
        });

        $result = [];
        foreach ($rootPaths as $path) {
            $result[] = $this->buildNestedHubTreeNode($nodes, $path);
        }

        return $result;
    }

    /**
     * @param array<string, array<string, mixed>> $nodes
     *
     * @return array<string, mixed>
     */
    private function buildNestedHubTreeNode(array $nodes, string $path): array
    {
        $node = $nodes[$path];
        $childPaths = [];
        if (isset($node['children']) && is_array($node['children'])) {
            $childPaths = $node['children'];
        }

        $children = [];
        foreach ($childPaths as $childPath) {
            if (!is_string($childPath)) {
                continue;
            }
            if (!isset($nodes[$childPath])) {
                continue;
            }
            $children[] = $this->buildNestedHubTreeNode($nodes, $childPath);
        }

        usort($children, function (array $a, array $b): int {
            return $this->compareHubTreeDiskItems($a, $b);
        });

        unset($node['children']);
        $node['children'] = $children;

        return $node;
    }

    private function parentDiskPath(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        if ($path === '') {
            return '';
        }
        $pos = strrpos($path, '/');
        if ($pos === false) {
            return '';
        }

        return substr($path, 0, $pos);
    }

    /**
     * @return list<array{disk_path: string, hub_path: string, name: string, manifest_file: string, type_id: string}>
     */
    public function listNodeFilesInHubFolder(string $vaultSlug, string $hubFolder): array
    {
        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            return [];
        }

        $scanRoot = $base;
        $hubFolder = trim($hubFolder);
        $isVaultRoot = ($hubFolder === '' || $hubFolder === '.');
        if (!$isVaultRoot) {
            $scanRoot = $base . '/' . $hubFolder;
        }

        if (!is_dir($scanRoot)) {
            return [];
        }

        if (!$isVaultRoot) {
            $items = $this->collectHubSectionDiskItemsByWaves($vaultSlug, $hubFolder);
            usort($items, function (array $a, array $b): int {
                return $this->compareHubTreeDiskItems($a, $b);
            });

            return $items;
        }

        $items = $this->listVaultRootHubManifestFileItems($vaultSlug);
        foreach ($this->collectHubSectionDiskItemsByWaves($vaultSlug, '') as $waveItem) {
            $items[] = $waveItem;
        }

        usort($items, function (array $a, array $b): int {
            return $this->compareHubTreeDiskItems($a, $b);
        });

        return $items;
    }

    /**
     * Прямые дочерние секции (папка с manifest.sec.md), без обхода вложенных контейнеров.
     *
     * @return list<array<string, mixed>>
     */
    public function listDirectChildHubSectionItems(string $vaultSlug, string $parentDiskPath): array
    {
        $parentDiskPath = trim(str_replace('\\', '/', $parentDiskPath), '/');
        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            return [];
        }

        $items = [];
        foreach ($this->listDirectChildDirectoryDiskPaths($vaultSlug, $parentDiskPath) as $childDiskPath) {
            $childDiskPath = trim(str_replace('\\', '/', $childDiskPath), '/');
            if ($childDiskPath === '') {
                continue;
            }

            $manifest = $this->findHubSectionManifestInDirectory($vaultSlug, $childDiskPath);
            if ($manifest === null) {
                continue;
            }

            $item = $this->buildHubTreeDiskItemFromManifestFile(
                $vaultSlug,
                $base,
                $manifest['absolute_path'],
                $manifest['filename'],
                false
            );
            if ($item === null) {
                continue;
            }

            $items[] = $item;
        }

        usort($items, function (array $a, array $b): int {
            return $this->compareHubTreeDiskItems($a, $b);
        });

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function buildVaultSidebarSectionTree(string $vaultSlug): array
    {
        $items = $this->listHubZoneDiskSections($vaultSlug, '', false);
        $rootItems = $this->listVaultRootHubManifestFileItems($vaultSlug);
        $byPath = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $diskPath = '';
            if (isset($item['disk_path']) && is_string($item['disk_path'])) {
                $diskPath = trim(str_replace('\\', '/', $item['disk_path']), '/');
            }
            if ($diskPath === '') {
                continue;
            }
            $byPath[$diskPath] = $item;
        }
        foreach ($rootItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $diskPath = '';
            if (isset($item['disk_path']) && is_string($item['disk_path'])) {
                $diskPath = trim(str_replace('\\', '/', $item['disk_path']), '/');
            }
            if ($diskPath === '') {
                continue;
            }
            if (!isset($byPath[$diskPath])) {
                $byPath[$diskPath] = $item;
            }
        }
        $merged = array_values($byPath);
        usort($merged, function (array $a, array $b): int {
            return $this->compareHubTreeDiskItems($a, $b);
        });

        return $this->nestDiskNodeItems($merged);
    }

    public function listHubZoneDiskSections(string $vaultSlug, string $hubFolder, bool $excludeNestedHubZones = true): array
    {
        $hubFolder = trim(str_replace('\\', '/', $hubFolder), '/');
        if ($hubFolder === '') {
            $items = $this->collectAllHubZoneSectionItemsByWaves($vaultSlug);
        } else {
            $items = $this->collectHubSectionDiskItemsByWaves($vaultSlug, $hubFolder);
        }

        if ($excludeNestedHubZones) {
            $groups = $this->typeSchemaRegistry->listHubTreeGroups($vaultSlug);
            $items = $this->filterItemsExcludedByNestedHubZones($items, $hubFolder, $groups);
        }

        usort($items, function (array $a, array $b): int {
            return $this->compareHubTreeDiskItems($a, $b);
        });

        return $items;
    }

    /**
     * Секции hub по волнам: прямые потомки контейнеров (allows-section-children), без обхода слотов.
     *
     * @return list<array<string, mixed>>
     */
    private function collectAllHubZoneSectionItemsByWaves(string $vaultSlug): array
    {
        /** @var array<string, array<string, mixed>> $byPath */
        $byPath = [];
        /** @var array<string, true> $seenZoneFolders */
        $seenZoneFolders = [];
        foreach ($this->typeSchemaRegistry->listHubTreeGroups($vaultSlug) as $group) {
            if (!is_array($group)) {
                continue;
            }
            $folder = '';
            if (isset($group['folder']) && is_string($group['folder'])) {
                $folder = trim(str_replace('\\', '/', $group['folder']), '/');
            }
            $zoneKey = $folder;
            if ($zoneKey === '' || $zoneKey === '.') {
                $zoneKey = '.';
            }
            if (isset($seenZoneFolders[$zoneKey])) {
                continue;
            }
            $seenZoneFolders[$zoneKey] = true;

            foreach ($this->collectHubSectionDiskItemsByWaves($vaultSlug, $folder) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $diskPath = '';
                if (isset($item['disk_path']) && is_string($item['disk_path'])) {
                    $diskPath = trim(str_replace('\\', '/', $item['disk_path']), '/');
                }
                if ($diskPath === '') {
                    continue;
                }
                $byPath[$diskPath] = $item;
            }
        }

        return array_values($byPath);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectHubSectionDiskItemsByWaves(string $vaultSlug, string $hubFolder): array
    {
        $hubFolder = trim(str_replace('\\', '/', $hubFolder), '/');
        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            return [];
        }

        $scanDiskPath = $hubFolder;
        $scanAbsolute = $base;
        if ($hubFolder !== '' && $hubFolder !== '.') {
            $scanAbsolute = $base . '/' . $hubFolder;
        } else {
            $scanDiskPath = '';
        }

        if (!is_dir($scanAbsolute)) {
            return [];
        }

        /** @var list<array<string, mixed>> $items */
        $items = [];
        $frontier = $this->listDirectChildDirectoryDiskPaths($vaultSlug, $scanDiskPath);

        while (count($frontier) > 0) {
            $foundThisWave = 0;
            /** @var list<string> $nextFrontier */
            $nextFrontier = [];

            foreach ($frontier as $childDiskPath) {
                $childDiskPath = trim(str_replace('\\', '/', $childDiskPath), '/');
                if ($childDiskPath === '') {
                    continue;
                }

                $manifest = $this->findHubSectionManifestInDirectory($vaultSlug, $childDiskPath);
                if ($manifest === null) {
                    continue;
                }

                $item = $this->buildHubTreeDiskItemFromManifestFile(
                    $vaultSlug,
                    $base,
                    $manifest['absolute_path'],
                    $manifest['filename'],
                    false
                );
                if ($item === null) {
                    continue;
                }

                $items[] = $item;
                $foundThisWave = $foundThisWave + 1;

                $allowsChildren = false;
                if (isset($item['allows_section_children']) && $item['allows_section_children'] === true) {
                    $allowsChildren = true;
                }
                if (!$allowsChildren) {
                    continue;
                }

                foreach ($this->listDirectChildDirectoryDiskPaths($vaultSlug, $childDiskPath) as $grandchildDiskPath) {
                    $nextFrontier[] = $grandchildDiskPath;
                }
            }

            if ($foundThisWave === 0) {
                break;
            }

            $frontier = $nextFrontier;
        }

        return $items;
    }

    /**
     * Служебные manifest в корне vault (AGENTS.md и т.д.) — только depth 0, без папок-секций.
     *
     * @return list<array<string, mixed>>
     */
    private function listVaultRootHubManifestFileItems(string $vaultSlug): array
    {
        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null || !is_dir($base)) {
            return [];
        }

        $finder = new Finder();
        $finder->files()->in($base)->sortByName();
        $finder->depth('== 0');
        $finder->ignoreDotFiles(false);

        $items = [];
        foreach ($finder as $file) {
            $filename = $file->getFilename();
            if (!$this->nodeDiskManifestRegistry->isNodeManifestFilename($filename)) {
                continue;
            }

            $fullPath = $file->getRealPath();
            if ($fullPath === false) {
                continue;
            }

            $item = $this->buildHubTreeDiskItemFromManifestFile($vaultSlug, $base, $fullPath, $filename, true);
            if ($item === null) {
                continue;
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * @return list<string>
     */
    private function listDirectChildDirectoryDiskPaths(string $vaultSlug, string $parentDiskPath): array
    {
        $parentDiskPath = trim(str_replace('\\', '/', $parentDiskPath), '/');
        $listing = $this->readDiskDirectoryListing($vaultSlug, $parentDiskPath);
        if ($listing === null) {
            return [];
        }

        $entries = [];
        if (isset($listing['entries']) && is_array($listing['entries'])) {
            $entries = $listing['entries'];
        }

        $paths = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $isDir = false;
            if (isset($entry['is_dir']) && $entry['is_dir'] === true) {
                $isDir = true;
            }
            if (!$isDir) {
                continue;
            }
            $diskPath = '';
            if (isset($entry['disk_path']) && is_string($entry['disk_path'])) {
                $diskPath = trim(str_replace('\\', '/', $entry['disk_path']), '/');
            }
            if ($diskPath === '') {
                continue;
            }
            $paths[] = $diskPath;
        }

        sort($paths);

        return $paths;
    }

    /**
     * @return array{absolute_path: string, filename: string}|null
     */
    private function findHubSectionManifestInDirectory(string $vaultSlug, string $directoryDiskPath): ?array
    {
        $directoryDiskPath = trim(str_replace('\\', '/', $directoryDiskPath), '/');
        if ($directoryDiskPath === '' || str_contains($directoryDiskPath, '..')) {
            return null;
        }

        $directoryAbsolute = $this->resolveAbsoluteDiskPath($vaultSlug, $directoryDiskPath);
        if ($directoryAbsolute === null || !is_dir($directoryAbsolute)) {
            return null;
        }

        foreach ($this->nodeDiskManifestRegistry->hubSectionManifestFilenames() as $filename) {
            $candidate = $directoryAbsolute . '/' . $filename;
            if (!is_file($candidate)) {
                continue;
            }

            return [
                'absolute_path' => $candidate,
                'filename' => $filename,
            ];
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildHubTreeDiskItemFromManifestFile(
        string $vaultSlug,
        string $vaultBaseAbsolute,
        string $manifestAbsolutePath,
        string $filename,
        bool $isVaultRootFile
    ): ?array {
        if (strtolower($filename) === 'index.md') {
            return null;
        }

        $relativeToVault = $this->relativePath($vaultBaseAbsolute, $manifestAbsolutePath);
        if ($relativeToVault === null) {
            return null;
        }

        $diskPath = $this->nodeDiskManifestRegistry->diskPathForRelativeFile($relativeToVault, $filename);
        $parsed = $this->manifestReader->parseFile($manifestAbsolutePath);
        $name = $this->resolveInstanceName($parsed, $diskPath, $filename);

        $typeId = '';
        if (is_array($parsed) && isset($parsed['properties']) && is_array($parsed['properties'])) {
            $rawTypeId = $this->acmsManifestPropertyBridge->stringProperty($parsed['properties'], 'acms-type');
            if ($rawTypeId !== '') {
                $canonicalTypeId = $this->typeSchemaRegistry->normalizeTypeId($rawTypeId);
                if ($canonicalTypeId !== '') {
                    $typeId = $canonicalTypeId;
                } else {
                    $typeId = $rawTypeId;
                }
            }
        }
        if ($typeId === '' && $isVaultRootFile) {
            $typeId = $this->resolveRootMarkdownFileTypeId($filename, $vaultSlug);
        }

        if ($isVaultRootFile && $name === $filename && $typeId !== '') {
            $typeDef = $this->typeSchemaRegistry->resolveType($typeId, $vaultSlug);
            if (is_array($typeDef) && isset($typeDef['name']) && is_string($typeDef['name']) && trim($typeDef['name']) !== '') {
                $name = trim($typeDef['name']);
            }
        }

        if ($typeId === 'sections/root/vault') {
            return null;
        }

        $treeUi = $this->typeSchemaRegistry->resolveTreeUiForTypeId($typeId, $vaultSlug);
        $allowsChildren = $this->typeSchemaRegistry->sectionAllowsSectionChildren($typeId, $vaultSlug);
        $previewFields = $this->resolveHubItemPreviewFields($vaultSlug, $diskPath, $filename, $parsed, $name);
        $acmsWizard = false;
        if (is_array($parsed) && isset($parsed['properties']) && is_array($parsed['properties'])) {
            $acmsWizard = $this->acmsManifestPropertyBridge->boolProperty($parsed['properties'], 'acms-wizard');
        }

        return array_merge([
            'disk_path' => $diskPath,
            'hub_path' => $diskPath,
            'manifest_vault_path' => $relativeToVault,
            'name' => $name,
            'manifest_file' => $filename,
            'type_id' => $typeId,
            'acms_id' => $this->resolveAcmsIdFromParsed($parsed),
            'acms_status' => $this->resolveAcmsStatusFromParsed($parsed),
            'acms_category' => $this->resolveAcmsCategoryFromParsed($parsed),
            'description' => $this->resolveAcmsDescriptionFromParsed($parsed),
            'tree_icon' => $treeUi['icon'],
            'tree_icon_class' => $treeUi['icon_class'],
            'allows_section_children' => $allowsChildren,
            'acms_wizard' => $acmsWizard,
            'hub_display_rank' => $this->typeSchemaRegistry->hubDiskItemDisplayRank($typeId, $vaultSlug),
            'hub_zone_tree_sort' => $this->typeSchemaRegistry->hubZoneTreeSortForSectionType($typeId, $vaultSlug),
        ], $previewFields);
    }

    /**
     * Секции vault с acms-wizard / awn-wizard — для мастера «Создать».
     *
     * @return list<array{disk_path: string, name: string, type_id: string, tree_icon: string, tree_icon_class: string}>
     */
    public function listCreateWizardParticipantSections(string $vaultSlug): array
    {
        $vaultSlug = trim($vaultSlug);
        if ($vaultSlug === '') {
            return [];
        }

        $result = [];
        foreach ($this->collectAllHubZoneSectionItemsByWaves($vaultSlug) as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!isset($item['acms_wizard']) || $item['acms_wizard'] !== true) {
                continue;
            }

            $diskPath = '';
            if (isset($item['disk_path']) && is_string($item['disk_path'])) {
                $diskPath = trim(str_replace('\\', '/', $item['disk_path']), '/');
            }
            if ($diskPath === '') {
                continue;
            }

            $name = $diskPath;
            if (isset($item['name']) && is_string($item['name']) && trim($item['name']) !== '') {
                $name = trim($item['name']);
            }

            $typeId = '';
            if (isset($item['type_id']) && is_string($item['type_id'])) {
                $typeId = trim($item['type_id']);
            }

            $treeIcon = 'folder';
            if (isset($item['tree_icon']) && is_string($item['tree_icon']) && $item['tree_icon'] !== '') {
                $treeIcon = $item['tree_icon'];
            }
            $treeIconClass = 'text-zinc-400';
            if (isset($item['tree_icon_class']) && is_string($item['tree_icon_class']) && $item['tree_icon_class'] !== '') {
                $treeIconClass = $item['tree_icon_class'];
            }

            $result[] = [
                'disk_path' => $diskPath,
                'name' => $name,
                'type_id' => $typeId,
                'tree_icon' => $treeIcon,
                'tree_icon_class' => $treeIconClass,
            ];
        }

        usort($result, function (array $a, array $b): int {
            $nameA = '';
            $nameB = '';
            if (isset($a['name']) && is_string($a['name'])) {
                $nameA = $a['name'];
            }
            if (isset($b['name']) && is_string($b['name'])) {
                $nameB = $b['name'];
            }

            return strcasecmp($nameA, $nameB);
        });

        return $result;
    }

    public function filterItemsToHubZoneRoots(array $items, string $hubFolder): array
    {
        $hubFolder = trim(str_replace('\\', '/', $hubFolder), '/');
        $filtered = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $diskPath = '';
            if (isset($item['disk_path']) && is_string($item['disk_path'])) {
                $diskPath = trim(str_replace('\\', '/', $item['disk_path']), '/');
            }
            if ($diskPath === '') {
                continue;
            }

            $relative = $diskPath;
            if ($hubFolder !== '' && $hubFolder !== '.') {
                $prefix = $hubFolder . '/';
                if (!str_starts_with($diskPath, $prefix)) {
                    continue;
                }
                $relative = substr($diskPath, strlen($prefix));
            }

            if ($relative === '') {
                continue;
            }
            if (str_contains($relative, '/')) {
                continue;
            }

            $filtered[] = $item;
        }

        usort($filtered, function (array $a, array $b): int {
            return $this->compareHubTreeDiskItems($a, $b);
        });

        return $filtered;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param list<array<string, mixed>> $groups
     *
     * @return list<array<string, mixed>>
     */
    private function filterItemsExcludedByNestedHubZones(array $items, string $hubFolder, array $groups): array
    {
        $hubFolder = trim(str_replace('\\', '/', $hubFolder), '/');
        $excludePrefixes = [];
        foreach ($groups as $other) {
            if (!is_array($other)) {
                continue;
            }
            $otherFolder = '';
            if (isset($other['folder']) && is_string($other['folder'])) {
                $otherFolder = trim(str_replace('\\', '/', $other['folder']), '/');
            }
            if ($otherFolder === '' || $otherFolder === $hubFolder) {
                continue;
            }
            if ($hubFolder === '' || str_starts_with($otherFolder, $hubFolder . '/')) {
                $excludePrefixes[] = $otherFolder . '/';
            }
        }
        if (count($excludePrefixes) === 0) {
            return $items;
        }

        $filtered = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $diskPath = '';
            if (isset($item['disk_path']) && is_string($item['disk_path'])) {
                $diskPath = trim(str_replace('\\', '/', $item['disk_path']), '/');
            }
            if ($diskPath === '') {
                continue;
            }
            $skip = false;
            foreach ($excludePrefixes as $prefix) {
                if (str_starts_with($diskPath, $prefix)) {
                    $skip = true;
                    break;
                }
            }
            if (!$skip) {
                $filtered[] = $item;
            }
        }

        return $filtered;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    public function compareHubTreeDiskItems(array $a, array $b): int
    {
        return $this->typeSchemaRegistry->compareHubTreeDiskInstanceItems($a, $b);
    }

    /**
     * @return array{properties: array<string, mixed>, body: string, manifest_file: string, disk_path: string}|null
     */
    public function readDiskNode(string $vaultSlug, string $diskPath): ?array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $cacheKey = $this->requestCacheKey($vaultSlug, $diskPath);
        if (array_key_exists($cacheKey, $this->diskNodeReadCache)) {
            return $this->diskNodeReadCache[$cacheKey];
        }

        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            $this->diskNodeReadCache[$cacheKey] = null;

            return null;
        }

        $candidates = $this->resolveReadCandidates($base, $diskPath);

        foreach ($candidates as $path) {
            $parsed = $this->manifestReader->parseFile($path);
            if ($parsed !== null) {
                $hadYamlFrontmatter = false;
                if (isset($parsed['had_yaml_frontmatter']) && $parsed['had_yaml_frontmatter'] === true) {
                    $hadYamlFrontmatter = true;
                }
                $node = [
                    'properties' => $parsed['properties'],
                    'body' => $parsed['body'],
                    'manifest_file' => basename($path),
                    'disk_path' => $diskPath,
                    'had_yaml_frontmatter' => $hadYamlFrontmatter,
                ];
                $this->diskNodeReadCache[$cacheKey] = $node;

                return $node;
            }
        }

        $this->diskNodeReadCache[$cacheKey] = null;

        return null;
    }

    /**
     * Медиафайл в слоте без собственного manifest (jpg, mov, …) — метаданные из sidecar при наличии.
     *
     * @return array{properties: array<string, mixed>, body: string, manifest_file: string, disk_path: string, had_yaml_frontmatter: bool, is_plain_disk_media: bool}|null
     */
    public function resolvePlainDiskMediaFileNode(string $vaultSlug, string $diskPath): ?array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return null;
        }

        if ($this->readDiskNode($vaultSlug, $diskPath) !== null) {
            return null;
        }

        if (!VaultDiskPlainMediaPaths::isPlainViewableDiskPath($diskPath)) {
            return null;
        }

        $absolute = $this->resolveAbsoluteDiskPath($vaultSlug, $diskPath);
        if ($absolute === null || !is_file($absolute)) {
            return null;
        }

        $properties = [];

        $sidecarAbsolute = VaultRecordSidecarPaths::findSidecarAbsoluteForSource($absolute);
        if ($sidecarAbsolute !== null) {
            $sidecarFilename = basename($sidecarAbsolute);
            $sidecarDiskPath = VaultRecordSidecarPaths::sidecarDiskPathFromSourceAndSidecarBasename(
                $diskPath,
                $sidecarFilename
            );
            if ($sidecarDiskPath !== '') {
                $sidecarNode = $this->readDiskNode($vaultSlug, $sidecarDiskPath);
                if ($sidecarNode !== null && isset($sidecarNode['properties']) && is_array($sidecarNode['properties'])) {
                    $properties = $sidecarNode['properties'];
                }
            }
        }

        return [
            'properties' => $properties,
            'body' => '',
            'manifest_file' => basename($diskPath),
            'disk_path' => $diskPath,
            'had_yaml_frontmatter' => false,
            'is_plain_disk_media' => true,
        ];
    }

    /**
     * Узел для show/edit/view: manifest → plain media → любой существующий файл в vault.
     *
     * @return array<string, mixed>|null
     */
    public function resolveDiskFileNodeForPath(string $vaultSlug, string $diskPath): ?array
    {
        $node = $this->readDiskNode($vaultSlug, $diskPath);
        if ($node !== null) {
            return $node;
        }

        $plain = $this->resolvePlainDiskMediaFileNode($vaultSlug, $diskPath);
        if ($plain !== null) {
            return $plain;
        }

        return $this->resolveGenericDiskFileNode($vaultSlug, $diskPath);
    }

    /**
     * @param array<string, mixed> $entry
     */
    public function applyListingEntryFileEditFlags(string $vaultSlug, array &$entry, string $diskPath): void
    {
        $entry['record_file_edit_enabled'] = false;
        $entry['record_file_edit_disk_path'] = '';

        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '') {
            return;
        }

        $diskNode = $this->resolveDiskFileNodeForPath($vaultSlug, $diskPath);
        if ($diskNode === null) {
            return;
        }

        $entry['record_file_edit_enabled'] = true;
        $entry['record_file_edit_disk_path'] = $diskPath;
    }

    /**
     * Файл на диске без распознанного manifest (slot--main.env, .docx, …).
     *
     * @return array{properties: array<string, mixed>, body: string, manifest_file: string, disk_path: string, had_yaml_frontmatter: bool, is_generic_disk_file: bool}|null
     */
    public function resolveGenericDiskFileNode(string $vaultSlug, string $diskPath): ?array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return null;
        }

        $absolute = $this->resolveAbsoluteDiskPath($vaultSlug, $diskPath);
        if ($absolute === null || !is_file($absolute)) {
            return null;
        }

        $properties = [];

        $sidecarAbsolute = VaultRecordSidecarPaths::findSidecarAbsoluteForSource($absolute);
        if ($sidecarAbsolute !== null) {
            $sidecarFilename = basename($sidecarAbsolute);
            $sidecarDiskPath = VaultRecordSidecarPaths::sidecarDiskPathFromSourceAndSidecarBasename(
                $diskPath,
                $sidecarFilename
            );
            if ($sidecarDiskPath !== '') {
                $sidecarNode = $this->readDiskNode($vaultSlug, $sidecarDiskPath);
                if ($sidecarNode !== null && isset($sidecarNode['properties']) && is_array($sidecarNode['properties'])) {
                    $properties = $sidecarNode['properties'];
                }
            }
        }

        $body = $this->readGenericDiskFileBody($absolute, $diskPath);

        return [
            'properties' => $properties,
            'body' => $body,
            'manifest_file' => basename($diskPath),
            'disk_path' => $diskPath,
            'had_yaml_frontmatter' => false,
            'is_generic_disk_file' => true,
        ];
    }

    private function readGenericDiskFileBody(string $absolutePath, string $diskPath): string
    {
        if (!VaultDiskPlainMediaPaths::isGenericTextBodyDiskPath($diskPath)) {
            return '';
        }

        $maxBytes = 2 * 1024 * 1024;
        $size = filesize($absolutePath);
        if ($size === false || $size > $maxBytes) {
            return '';
        }

        $content = file_get_contents($absolutePath);
        if ($content === false) {
            return '';
        }

        if (str_contains($content, "\0")) {
            return '';
        }

        return $content;
    }

    public function isPlainDirectoryWithoutManifest(string $vaultSlug, string $diskPath): bool
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return false;
        }
        if (!VaultRecordEnvelope::isDirectoryEnvelopeAnchorDiskPath($diskPath)) {
            return false;
        }

        $absolute = $this->resolveAbsoluteDiskPath($vaultSlug, $diskPath);
        if ($absolute === null || !is_dir($absolute)) {
            return false;
        }

        if ($this->readDiskNode($vaultSlug, $diskPath) !== null) {
            return false;
        }

        $baseName = basename($diskPath);
        if (VaultRecordMaterialsStorage::isMaterialsSiblingDirectoryName($baseName)) {
            return false;
        }

        return true;
    }

    /**
     * main.md / main.txt отсутствует на диске — открыть родительскую папку с manifest (категория/запись).
     */
    public function resolveMissingMainAnchorRedirectDiskPath(string $vaultSlug, string $diskPath): ?string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return null;
        }

        $basename = strtolower(basename($diskPath));
        if ($basename !== 'main.txt' && $basename !== 'main.md') {
            return null;
        }

        $absolute = $this->resolveAbsoluteDiskPath($vaultSlug, $diskPath);
        if ($absolute !== null && is_file($absolute)) {
            return null;
        }

        $parentPath = dirname($diskPath);
        if ($parentPath === '.' || $parentPath === '') {
            return null;
        }
        $parentPath = trim(str_replace('\\', '/', $parentPath), '/');
        if ($parentPath === '') {
            return null;
        }

        if ($this->readDiskNode($vaultSlug, $parentPath) === null) {
            return null;
        }

        return $parentPath;
    }

    public function resolveDiskNodeAbsolutePath(string $vaultSlug, string $diskPath): ?string
    {
        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            return null;
        }

        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        foreach ($this->resolveReadCandidates($base, $diskPath) as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    public function readFileRelativeToDiskNode(string $vaultSlug, string $diskPath, string $relativePath): ?string
    {
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return null;
        }

        $manifestPath = $this->resolveDiskNodeAbsolutePath($vaultSlug, $diskPath);
        if ($manifestPath === null) {
            return null;
        }

        $nodeDir = dirname($manifestPath);
        $filePath = $nodeDir . '/' . $relativePath;
        if (!is_file($filePath)) {
            return null;
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            return null;
        }

        $maxBytes = 524288;
        if (strlen($content) > $maxBytes) {
            return substr($content, 0, $maxBytes) . "\n…";
        }

        return $content;
    }

    public function countFilesInDiskNodeSubtree(string $vaultSlug, string $diskPath, string $relativeDir): int
    {
        $relativeDir = trim(str_replace('\\', '/', $relativeDir), '/');
        if ($relativeDir === '' || str_contains($relativeDir, '..')) {
            return 0;
        }

        $slotDiskPath = $relativeDir;
        if ($diskPath !== '') {
            $slotDiskPath = $diskPath . '/' . $relativeDir;
        }
        $slotDiskPath = trim(str_replace('\\', '/', $slotDiskPath), '/');

        $counts = $this->countFilesInStorageSlotSubtreesByDiskPath($vaultSlug, $diskPath, [$slotDiskPath]);
        if (isset($counts[$slotDiskPath])) {
            return $counts[$slotDiskPath];
        }

        return 0;
    }

    /**
     * Счётчики файлов в каждом слоте (рекурсивно в каталоге слота на диске).
     *
     * @param list<string> $slotDiskPaths пути слотов от корня vault (inbox/, 0--storage/inbox/, …)
     *
     * @return array<string, int> ключ — нормализованный disk_path слота
     */
    public function countFilesInStorageSlotSubtreesByDiskPath(string $vaultSlug, string $nodeDiskPath, array $slotDiskPaths): array
    {
        $normalizedPaths = [];
        foreach ($slotDiskPaths as $path) {
            if (!is_string($path)) {
                continue;
            }
            $norm = trim(str_replace('\\', '/', $path), '/');
            if ($norm === '') {
                continue;
            }
            $normalizedPaths[] = $norm;
        }

        $sortedForKey = $normalizedPaths;
        sort($sortedForKey);
        $batchKey = $this->requestCacheKey($vaultSlug, $nodeDiskPath) . "\0batch\x00" . implode("\x1e", $sortedForKey);
        if (array_key_exists($batchKey, $this->storageSlotBatchCountCache)) {
            return $this->storageSlotBatchCountCache[$batchKey];
        }

        $result = [];
        foreach ($normalizedPaths as $norm) {
            $result[$norm] = 0;
        }

        foreach ($normalizedPaths as $slotNorm) {
            $absolute = $this->resolveAbsoluteDiskPath($vaultSlug, $slotNorm);
            if ($absolute === null || !is_dir($absolute)) {
                continue;
            }

            $scanInsideLegacy = VaultNodeStorage::diskPathInsideLegacyStorageContainer($slotNorm);
            $result[$slotNorm] = $this->countVisibleFilesInStorageSlotDirectory($absolute, $scanInsideLegacy);
        }

        $this->storageSlotBatchCountCache[$batchKey] = $result;

        return $result;
    }

    private function countVisibleFilesInStorageSlotDirectory(string $absoluteSlotDir, bool $scanRootInsideLegacyContainer): int
    {
        $resolved = realpath($absoluteSlotDir);
        if ($resolved === false || !is_dir($resolved)) {
            return 0;
        }

        return $this->countVisibleFilesInStorageSlotDirectoryRecursive($resolved, '', $scanRootInsideLegacyContainer);
    }

    private function countVisibleFilesInStorageSlotDirectoryRecursive(
        string $absoluteDir,
        string $relativePath,
        bool $scanRootInsideLegacyContainer
    ): int {
        $handle = opendir($absoluteDir);
        if ($handle === false) {
            return 0;
        }

        $count = 0;
        while (true) {
            $name = readdir($handle);
            if ($name === false) {
                break;
            }
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (str_starts_with($name, '.')) {
                continue;
            }

            $childAbsolute = $absoluteDir . '/' . $name;
            $childRelative = $name;
            if ($relativePath !== '') {
                $childRelative = $relativePath . '/' . $name;
            }

            if (is_dir($childAbsolute)) {
                if (VaultNodeStorage::shouldOmitLegacyStorageContainerDirInSubtreeScan(
                    $name,
                    $relativePath,
                    $scanRootInsideLegacyContainer
                )) {
                    continue;
                }
                if ($this->shouldOmitDirectoryFromStorageSlotFileCount($name)) {
                    continue;
                }
                $count += $this->countVisibleFilesInStorageSlotDirectoryRecursive(
                    $childAbsolute,
                    $childRelative,
                    $scanRootInsideLegacyContainer
                );
                continue;
            }

            if (is_file($childAbsolute)) {
                if ($this->shouldOmitFileFromStorageSlotFileCount($name)) {
                    continue;
                }
                $count++;
            }
        }
        closedir($handle);

        return $count;
    }

    private function shouldOmitFileFromStorageSlotFileCount(string $filename): bool
    {
        $filename = trim($filename);
        if ($filename === '') {
            return true;
        }
        if ($this->nodeDiskManifestRegistry->isManifestGlobFilename($filename)) {
            return true;
        }
        if ($this->nodeDiskManifestRegistry->isHubSectionManifestFilename($filename)) {
            return true;
        }
        if (VaultRecordSidecarPaths::isSidecarFilename($filename)) {
            return true;
        }

        return false;
    }

    private function shouldOmitDirectoryFromStorageSlotFileCount(string $dirName): bool
    {
        $dirName = trim($dirName);
        if ($dirName === '') {
            return true;
        }
        if ($dirName === VaultRecordEnvelope::SUBDIR_MATERIALS) {
            return true;
        }
        if (VaultRecordMaterialsStorage::isMaterialsSiblingDirectoryName($dirName)) {
            return true;
        }

        return false;
    }

    private function normalizeAbsolutePathForCompare(string $path): string
    {
        $real = realpath($path);
        if ($real === false) {
            return '';
        }

        return str_replace('\\', '/', $real);
    }

    public function resolveAbsoluteDiskPath(string $vaultSlug, string $diskPath): ?string
    {
        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            return null;
        }

        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if (str_contains($diskPath, '..')) {
            return null;
        }

        $realBase = realpath($base);
        if ($realBase === false) {
            return null;
        }

        $absolute = $base . '/' . $diskPath;
        if (!file_exists($absolute)) {
            $mapped = $this->mapCanonicalStoragePathToDisk($vaultSlug, $diskPath);
            if ($mapped !== null) {
                $absolute = $mapped;
            }
        }
        if (!file_exists($absolute)) {
            $alternates = VaultRecordEnvelope::diskPathsWithInsertedStorageSegment($diskPath);
            for ($alternateIndex = 0; $alternateIndex < count($alternates); $alternateIndex = $alternateIndex + 1) {
                $alternatePath = $alternates[$alternateIndex];
                $alternateAbsolute = $base . '/' . $alternatePath;
                if (file_exists($alternateAbsolute)) {
                    $absolute = $alternateAbsolute;
                    break;
                }
            }
        }

        if (!file_exists($absolute)) {
            return null;
        }

        $real = realpath($absolute);
        if ($real === false) {
            return null;
        }
        if (!str_starts_with($real, $realBase)) {
            return null;
        }

        return $real;
    }

    public function hasVisibleDiskDirectoryEntries(string $vaultSlug, string $diskPath): bool
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $absolute = $this->resolveAbsoluteDiskPath($vaultSlug, $diskPath);
        if ($absolute === null || !is_dir($absolute)) {
            return false;
        }

        $handle = opendir($absolute);
        if ($handle === false) {
            return false;
        }

        $hasVisible = false;
        while (true) {
            $name = readdir($handle);
            if ($name === false) {
                break;
            }
            if ($name === '.' || $name === '..') {
                continue;
            }
            $childAbsolute = $absolute . '/' . $name;
            $isDir = is_dir($childAbsolute);
            if ($isDir && VaultNodeStorage::omitLegacyStorageContainerFromDiskListing($name, $diskPath)) {
                continue;
            }
            if ($isDir && VaultRecordMaterialsStorage::shouldOmitNestedStorageContainerFromEnvelopeMaterialsListing($name, $diskPath)) {
                continue;
            }
            if (VaultNodeStorage::omitSlotStorageEntryFromDiskListing($name, $diskPath, $isDir)) {
                continue;
            }
            if ($isDir && VaultRecordMaterialsStorage::isMaterialsSiblingDirectoryName($name)) {
                continue;
            }
            if (!$isDir) {
                if ($this->nodeDiskManifestRegistry->isContentFolderManifestFilename($name)
                    || $this->nodeDiskManifestRegistry->isHubSectionManifestFilename($name)) {
                    continue;
                }
            }
            $hasVisible = true;
            break;
        }
        closedir($handle);

        return $hasVisible;
    }

    /**
     * @return array{disk_path: string, parent_disk_path: string, label: string, entries: list<array{name: string, disk_path: string, is_dir: bool, label: string, acms_id: int, file_extension: string}>}|null
     */
    public function readDiskDirectoryListing(string $vaultSlug, string $diskPath): ?array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $cacheKey = $this->requestCacheKey($vaultSlug, $diskPath);
        if (array_key_exists($cacheKey, $this->diskDirectoryListingCache)) {
            return $this->diskDirectoryListingCache[$cacheKey];
        }

        $absolute = $this->resolveAbsoluteDiskPath($vaultSlug, $diskPath);
        if ($absolute === null || !is_dir($absolute)) {
            $this->diskDirectoryListingCache[$cacheKey] = null;

            return null;
        }

        $parentDiskPath = '';
        if ($diskPath !== '') {
            $parentDiskPath = dirname($diskPath);
            if ($parentDiskPath === '.') {
                $parentDiskPath = '';
            }
        }

        $label = basename($absolute);
        if ($label === '' || $label === '.') {
            $label = $diskPath;
        }

        $entries = [];
        $handle = opendir($absolute);
        if ($handle === false) {
            $this->diskDirectoryListingCache[$cacheKey] = null;

            return null;
        }

        while (true) {
            $name = readdir($handle);
            if ($name === false) {
                break;
            }
            if ($name === '.' || $name === '..') {
                continue;
            }

            $childDiskPath = $diskPath === '' ? $name : $diskPath . '/' . $name;
            $childAbsolute = $absolute . '/' . $name;
            $isDir = is_dir($childAbsolute);
            if ($isDir && VaultNodeStorage::omitLegacyStorageContainerFromDiskListing($name, $diskPath)) {
                continue;
            }
            if ($isDir && VaultRecordMaterialsStorage::shouldOmitNestedStorageContainerFromEnvelopeMaterialsListing($name, $diskPath)) {
                continue;
            }
            if (VaultNodeStorage::omitSlotStorageEntryFromDiskListing($name, $diskPath, $isDir)) {
                continue;
            }
            if ($isDir && VaultRecordMaterialsStorage::isMaterialsSiblingDirectoryName($name)) {
                continue;
            }
            if (!$isDir) {
                if ($this->nodeDiskManifestRegistry->isContentFolderManifestFilename($name)
                    || $this->nodeDiskManifestRegistry->isHubSectionManifestFilename($name)) {
                    continue;
                }
                if (VaultRecordSidecarPaths::isSidecarFilename($name)) {
                    continue;
                }
            }
            $fileExtension = '';
            $isListingCategory = false;
            $sidecarDiskPath = '';
            $sidecarLabel = '';
            $sidecarAcmsId = 0;
            $acmsStatusEditDiskPath = $childDiskPath;
            if ($isDir) {
                $meta = $this->resolveDiskListingEntryMeta($vaultSlug, $childDiskPath, $name, true);
                $isListingCategory = $this->isDiskListingCategoryDirectory($childAbsolute);
            } else {
                $fileExtension = $this->resolveDiskListingFileExtension($name);
                $fileMeta = $this->resolveDiskListingFileMetaWithSidecar(
                    $vaultSlug,
                    $childDiskPath,
                    $name,
                    $childAbsolute
                );
                $meta = $fileMeta['meta'];
                $sidecarDiskPath = $fileMeta['sidecar_disk_path'];
                $sidecarLabel = $fileMeta['sidecar_label'];
                $sidecarAcmsId = $fileMeta['sidecar_acms_id'];
                if (isset($fileMeta['acms_status_edit_disk_path']) && is_string($fileMeta['acms_status_edit_disk_path'])) {
                    $acmsStatusEditDiskPath = trim($fileMeta['acms_status_edit_disk_path']);
                }
                if ($acmsStatusEditDiskPath === '') {
                    $acmsStatusEditDiskPath = $childDiskPath;
                }
            }
            $hasManifestLabel = false;
            if (isset($meta['has_manifest_label']) && $meta['has_manifest_label'] === true) {
                $hasManifestLabel = true;
            }
            $fileSizeBytes = 0;
            if (!$isDir) {
                $sizeRaw = @filesize($childAbsolute);
                if ($sizeRaw !== false) {
                    $fileSizeBytes = (int) $sizeRaw;
                }
            }
            $typeSort = $this->resolveDiskListingTypeSort($vaultSlug, $meta, $isDir, $isListingCategory, $childAbsolute);
            $listingEntry = [
                'name' => $name,
                'disk_path' => $childDiskPath,
                'is_dir' => $isDir,
                'is_listing_category' => $isListingCategory,
                'has_manifest_label' => $hasManifestLabel,
                'label' => $meta['label'],
                'type_id' => $typeSort['type_id'],
                'type_sort_rank' => $typeSort['type_sort_rank'],
                'acms_id' => $meta['acms_id'],
                'acms_status' => $meta['acms_status'],
                'acms_category' => $meta['acms_category'],
                'envelope_attachments_flag' => $meta['envelope_attachments_flag'],
                'envelope_materials_flag' => $meta['envelope_materials_flag'],
                'envelope_comments_flag' => $meta['envelope_comments_flag'],
                'acms_web_url' => isset($meta['acms_web_url']) && is_string($meta['acms_web_url']) ? trim($meta['acms_web_url']) : '',
                'preview' => '',
                'use_file_media_preview' => false,
                'initials' => $meta['initials'],
                'file_extension' => $fileExtension,
                'file_size_bytes' => $fileSizeBytes,
                'sidecar_disk_path' => $sidecarDiskPath,
                'sidecar_label' => $sidecarLabel,
                'sidecar_acms_id' => $sidecarAcmsId,
                'acms_status_edit_disk_path' => $acmsStatusEditDiskPath,
            ];
            if (!$isDir) {
                $diskNodeForSidecar = $this->readDiskNode($vaultSlug, $childDiskPath);
                $this->diskFileRecordSidecarListingSupport->applyListingEntryFlags(
                    $vaultSlug,
                    $listingEntry,
                    false,
                    $childAbsolute,
                    $diskNodeForSidecar
                );
                $this->applyListingEntryFileEditFlags($vaultSlug, $listingEntry, $childDiskPath);
            }
            $entries[] = $listingEntry;
        }
        closedir($handle);

        $this->enrichDiskListingEntriesWithPreviews($vaultSlug, $entries);
        $this->enrichDiskListingEntriesWithImageDimensions($vaultSlug, $entries);

        usort($entries, function (array $a, array $b): int {
            return $this->compareDiskListingEntries($a, $b);
        });

        $listing = [
            'disk_path' => $diskPath,
            'parent_disk_path' => $parentDiskPath,
            'label' => $label,
            'entries' => $entries,
        ];
        $this->diskDirectoryListingCache[$cacheKey] = $listing;

        return $listing;
    }

    /**
     * Рекурсивное дерево содержимого относительно {@see $diskPath} (только этот уровень в корне дерева).
     *
     * @return array{disk_path: string, parent_disk_path: string, label: string, entries: list<array<string, mixed>>}|null
     */
    public function readDiskDirectoryListingTree(
        string $vaultSlug,
        string $diskPath,
        ?int $maxDepth = null
    ): ?array {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $base = $this->readDiskDirectoryListing($vaultSlug, $diskPath);
        if ($base === null) {
            return null;
        }

        $treeMaxDepth = self::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
        if ($maxDepth !== null) {
            $treeMaxDepth = $maxDepth;
            if ($treeMaxDepth < 0) {
                $treeMaxDepth = 0;
            }
            if ($treeMaxDepth > self::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT) {
                $treeMaxDepth = self::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
            }
        }

        if ($treeMaxDepth === 0) {
            return $base;
        }

        $flat = [];
        $this->collectDiskListingEntriesRecursive($vaultSlug, $diskPath, $flat, 0, $treeMaxDepth, $base);

        $treeEntries = $this->nestDiskListingEntries($flat, $diskPath);
        $base['entries'] = $treeEntries;

        return $base;
    }

    /**
     * @param list<array<string, mixed>> $accumulator
     */
    private function collectDiskListingEntriesRecursive(
        string $vaultSlug,
        string $diskPath,
        array &$accumulator,
        int $depth,
        int $maxDepth,
        ?array $prefetchedListing = null
    ): void {
        if ($depth > $maxDepth) {
            return;
        }

        $listing = null;
        if ($prefetchedListing !== null) {
            $listing = $prefetchedListing;
        } else {
            $listing = $this->readDiskDirectoryListing($vaultSlug, $diskPath);
        }
        if ($listing === null) {
            return;
        }

        $entries = [];
        if (isset($listing['entries']) && is_array($listing['entries'])) {
            $entries = $listing['entries'];
        }

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $accumulator[] = $entry;
            $isDir = false;
            if (isset($entry['is_dir']) && $entry['is_dir'] === true) {
                $isDir = true;
            }
            if (!$isDir) {
                continue;
            }
            $childPath = '';
            if (isset($entry['disk_path']) && is_string($entry['disk_path'])) {
                $childPath = trim($entry['disk_path'], '/');
            }
            if ($childPath === '') {
                continue;
            }
            $this->collectDiskListingEntriesRecursive($vaultSlug, $childPath, $accumulator, $depth + 1, $maxDepth, null);
        }
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    private function nestDiskListingEntries(array $items, string $rootDiskPath): array
    {
        $rootDiskPath = trim(str_replace('\\', '/', $rootDiskPath), '/');
        if (count($items) === 0) {
            return [];
        }

        /** @var array<string, array<string, mixed>> $nodes */
        $nodes = [];
        foreach ($items as $item) {
            $path = '';
            if (isset($item['disk_path']) && is_string($item['disk_path'])) {
                $path = trim(str_replace('\\', '/', $item['disk_path']), '/');
            }
            if ($path === '') {
                continue;
            }
            $nodes[$path] = $item;
            $nodes[$path]['children'] = [];
        }

        /** @var list<string> $rootPaths */
        $rootPaths = [];
        foreach (array_keys($nodes) as $path) {
            $parent = $this->parentDiskPath($path);
            if ($parent === $rootDiskPath) {
                $rootPaths[] = $path;
            } elseif ($parent !== '' && isset($nodes[$parent])) {
                $childList = $nodes[$parent]['children'];
                if (!is_array($childList)) {
                    $childList = [];
                }
                if (!in_array($path, $childList, true)) {
                    $childList[] = $path;
                }
                $nodes[$parent]['children'] = $childList;
            }
        }

        usort($rootPaths, function (string $a, string $b) use ($nodes): int {
            if (!isset($nodes[$a]) || !isset($nodes[$b])) {
                return 0;
            }

            return $this->compareDiskListingEntries($nodes[$a], $nodes[$b]);
        });

        $result = [];
        foreach ($rootPaths as $path) {
            $result[] = $this->buildNestedDiskListingNode($nodes, $path);
        }

        return $result;
    }

    /**
     * @param array<string, array<string, mixed>> $nodes
     *
     * @return array<string, mixed>
     */
    private function buildNestedDiskListingNode(array $nodes, string $path): array
    {
        $node = $nodes[$path];
        $childPaths = [];
        if (isset($node['children']) && is_array($node['children'])) {
            $childPaths = $node['children'];
        }

        $children = [];
        foreach ($childPaths as $childPath) {
            if (!is_string($childPath)) {
                continue;
            }
            if (!isset($nodes[$childPath])) {
                continue;
            }
            $children[] = $this->buildNestedDiskListingNode($nodes, $childPath);
        }

        usort($children, function (array $a, array $b): int {
            return $this->compareDiskListingEntries($a, $b);
        });

        unset($node['children']);
        $node['children'] = $children;

        return $node;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function compareDiskListingEntries(array $a, array $b): int
    {
        $categoryCmp = $this->compareDiskListingCategoryRank($a, $b);
        if ($categoryCmp !== 0) {
            return $categoryCmp;
        }

        $aDir = false;
        if (isset($a['is_dir']) && $a['is_dir'] === true) {
            $aDir = true;
        }
        $bDir = false;
        if (isset($b['is_dir']) && $b['is_dir'] === true) {
            $bDir = true;
        }
        if ($aDir !== $bDir) {
            if ($aDir) {
                return -1;
            }

            return 1;
        }

        if ($aDir && $bDir) {
            return strcasecmp($this->diskListingSortLabel($a), $this->diskListingSortLabel($b));
        }

        $aRank = $this->diskListingTypeSortRank($a);
        $bRank = $this->diskListingTypeSortRank($b);
        if ($aRank !== $bRank) {
            if ($aRank < $bRank) {
                return -1;
            }

            return 1;
        }

        $extCmp = $this->compareDiskListingFileExtensions($a, $b);
        if ($extCmp !== 0) {
            return $extCmp;
        }

        $idCmp = $this->compareDiskListingEntryIds($a, $b, true);
        if ($idCmp !== 0) {
            return $idCmp;
        }

        return strcasecmp($this->diskListingSortLabel($a), $this->diskListingSortLabel($b));
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function diskListingFileExtensionKey(array $entry): string
    {
        $ext = '';
        if (isset($entry['file_extension']) && is_string($entry['file_extension'])) {
            $ext = strtolower(trim($entry['file_extension']));
        }
        if ($ext === '' && isset($entry['name']) && is_string($entry['name'])) {
            $pathExt = pathinfo($entry['name'], PATHINFO_EXTENSION);
            if (is_string($pathExt) && $pathExt !== '') {
                $ext = strtolower($pathExt);
            }
        }

        return $ext;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function compareDiskListingFileExtensions(array $a, array $b): int
    {
        $aExt = $this->diskListingFileExtensionKey($a);
        $bExt = $this->diskListingFileExtensionKey($b);
        if ($aExt === $bExt) {
            return 0;
        }
        if ($aExt === '') {
            return 1;
        }
        if ($bExt === '') {
            return -1;
        }

        return strcasecmp($aExt, $bExt);
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function diskListingTypeSortRank(array $entry): int
    {
        if (isset($entry['type_sort_rank']) && is_int($entry['type_sort_rank'])) {
            return $entry['type_sort_rank'];
        }
        if (isset($entry['type_sort_rank'])) {
            return (int) $entry['type_sort_rank'];
        }

        return 100;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function compareDiskListingEntryIds(array $a, array $b, bool $desc): int
    {
        $aId = 0;
        if (isset($a['acms_id']) && is_int($a['acms_id'])) {
            $aId = $a['acms_id'];
        } elseif (isset($a['acms_id'])) {
            $aId = (int) $a['acms_id'];
        }
        $bId = 0;
        if (isset($b['acms_id']) && is_int($b['acms_id'])) {
            $bId = $b['acms_id'];
        } elseif (isset($b['acms_id'])) {
            $bId = (int) $b['acms_id'];
        }
        if ($aId === $bId) {
            return 0;
        }
        if ($desc) {
            if ($aId > $bId) {
                return -1;
            }

            return 1;
        }
        if ($aId < $bId) {
            return -1;
        }

        return 1;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function compareDiskListingCategoryRank(array $a, array $b): int
    {
        $aCategory = false;
        if (isset($a['is_listing_category']) && $a['is_listing_category'] === true) {
            $aCategory = true;
        }
        $bCategory = false;
        if (isset($b['is_listing_category']) && $b['is_listing_category'] === true) {
            $bCategory = true;
        }
        if ($aCategory === $bCategory) {
            return 0;
        }
        if ($aCategory) {
            return -1;
        }

        return 1;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function diskListingSortLabel(array $entry): string
    {
        if (isset($entry['label']) && is_string($entry['label'])) {
            $label = trim($entry['label']);
            if ($label !== '') {
                return $label;
            }
        }

        if (isset($entry['name']) && is_string($entry['name'])) {
            return $entry['name'];
        }

        return '';
    }

    private function mapCanonicalStoragePathToDisk(string $vaultSlug, string $diskPath): ?string
    {
        $split = VaultNodeStorage::splitFolderDiskPath($diskPath);
        if ($split['folder_suffix'] === '') {
            return null;
        }

        $manifestPath = $this->resolveDiskNodeAbsolutePath($vaultSlug, $split['node_disk_path']);
        if ($manifestPath === null) {
            return null;
        }

        $nodeDir = dirname($manifestPath);
        $resolved = VaultNodeStorage::resolveSubtreeAbsolutePath($nodeDir, $split['folder_suffix']);
        if ($resolved === null || !file_exists($resolved)) {
            return null;
        }

        return $resolved;
    }

    /**
     * Путь ведёт на корень многофайлового слота (0--storage/{folder}), папки ещё нет.
     *
     * @return array{node_disk_path: string, slot_disk_path: string, slot_folder: string, slot: array<string, mixed>}|null
     */
    public function resolveMissingStorageSlot(string $vaultSlug, string $diskPath): ?array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return null;
        }

        $slotAbsolute = $this->resolveAbsoluteDiskPath($vaultSlug, $diskPath);
        if ($slotAbsolute !== null) {
            if (!is_dir($slotAbsolute)) {
                return null;
            }
            $slotManifest = $slotAbsolute . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST;
            if (is_file($slotManifest)) {
                return null;
            }
        }

        $split = VaultNodeStorage::splitFolderDiskPath($diskPath);
        if ($split['node_disk_path'] === '' || $split['folder_suffix'] === '') {
            return null;
        }

        $folderSuffix = $split['folder_suffix'];
        $ownerNode = $this->readDiskNode($vaultSlug, $split['node_disk_path']);
        if ($ownerNode === null) {
            return null;
        }

        $typeId = $this->acmsManifestPropertyBridge->stringProperty($ownerNode['properties'], 'acms-type');
        $slots = $this->typeSchemaRegistry->listStorageSlotsForNodeType($typeId, $vaultSlug);
        $slotMeta = null;
        $slotFolder = '';
        foreach ($slots as $slot) {
            if (!isset($slot['folder']) || !is_string($slot['folder'])) {
                continue;
            }
            $isSingle = false;
            if (isset($slot['single_file']) && $slot['single_file'] === true) {
                $isSingle = true;
            }
            if ($isSingle) {
                continue;
            }

            $slotRelative = '';
            if (isset($slot['relative_path']) && is_string($slot['relative_path'])) {
                $slotRelative = trim($slot['relative_path'], '/');
            }
            if ($slotRelative === '' || $slotRelative !== $folderSuffix) {
                continue;
            }

            $slotMeta = $slot;
            $slotFolder = $slot['folder'];
            break;
        }

        if ($slotMeta === null || $slotFolder === '') {
            return null;
        }

        return [
            'node_disk_path' => $split['node_disk_path'],
            'slot_disk_path' => $diskPath,
            'slot_folder' => $slotFolder,
            'slot' => $slotMeta,
        ];
    }

    public function storageSlotManifestExists(string $vaultSlug, string $slotDiskPath): bool
    {
        $slotDiskPath = trim(str_replace('\\', '/', $slotDiskPath), '/');
        if ($slotDiskPath === '' || str_contains($slotDiskPath, '..')) {
            return false;
        }

        $absolute = $this->resolveAbsoluteDiskPath($vaultSlug, $slotDiskPath);
        if ($absolute === null || !is_dir($absolute)) {
            return false;
        }

        return is_file($absolute . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST);
    }

    /**
     * @return list<string>
     */
    private function resolveReadCandidates(string $base, string $diskPath): array
    {
        $candidates = [];

        if ($diskPath === '') {
            foreach ($this->vaultService->rootManifestReadCandidateFilenames() as $manifestFile) {
                $candidates[] = $base . '/' . $manifestFile;
            }
            foreach ($this->nodeDiskManifestRegistry->fixed() as $fixed) {
                $candidates[] = $base . '/' . $fixed;
            }

            return $candidates;
        }

        $directFile = $base . '/' . $diskPath;
        if (is_file($directFile)) {
            $candidates[] = $directFile;
        }

        $directoryPath = $base . '/' . $diskPath;
        if (is_dir($directoryPath)) {
            foreach ($this->nodeDiskManifestRegistry->hubSectionManifestFilenames() as $hubManifest) {
                $candidates[] = $directoryPath . '/' . $hubManifest;
            }
            $candidates[] = $directoryPath . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST;
            $candidates[] = $directoryPath . '/' . NodeDiskManifestRegistry::MATERIALS_MANIFEST;
        } else {
            foreach ($this->nodeDiskManifestRegistry->hubSectionManifestFilenames() as $hubManifest) {
                $candidates[] = $base . '/' . $diskPath . '/' . $hubManifest;
            }
            $candidates[] = $base . '/' . $diskPath . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST;
            $candidates[] = $base . '/' . $diskPath . '/' . NodeDiskManifestRegistry::MATERIALS_MANIFEST;
        }
        $candidates[] = $base . '/' . $diskPath . '.section.md';

        $basename = basename($diskPath);
        if ($this->nodeDiskManifestRegistry->isNodeManifestFilename($basename)) {
            $candidates[] = $base . '/' . $diskPath;
        }

        return $candidates;
    }

    /**
     * @param array{properties: array<string, mixed>, body: string}|null $parsed
     */
    public function resolveRootCreatableFileTypeId(string $filename, string $vaultSlug): string
    {
        return $this->resolveRootMarkdownFileTypeId($filename, $vaultSlug);
    }

    /**
     * @return array<string, true>
     */
    public function mapExistingRootCreatableFiles(string $vaultSlug): array
    {
        $result = [];
        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            return $result;
        }

        foreach ($this->nodeDiskManifestRegistry->listRootCreatableFiles($vaultSlug) as $entry) {
            if (!isset($entry['file']) || !is_string($entry['file'])) {
                continue;
            }
            $file = trim($entry['file']);
            if ($file === '') {
                continue;
            }
            if (VaultRootServiceFilename::resolveExistingFilePath($base, $file) !== null) {
                $result[$file] = true;
            }
        }

        return $result;
    }

    private function resolveRootMarkdownFileTypeId(string $filename, string $vaultSlug): string
    {
        $filename = trim($filename);
        if ($filename === '') {
            return '';
        }

        $filename = VaultRootServiceFilename::canonicalize($filename);

        if ($filename === VaultService::ROOT_MANIFEST_FILENAME
            || $this->nodeDiskManifestRegistry->isContentFolderManifestFilename($filename)
            || $this->nodeDiskManifestRegistry->isHubSectionManifestFilename($filename)) {
            return 'sections/root/vault';
        }

        foreach ($this->nodeDiskManifestRegistry->listRootCreatableFiles($vaultSlug) as $entry) {
            if (!isset($entry['file']) || !is_string($entry['file'])) {
                continue;
            }
            if ($entry['file'] !== $filename) {
                continue;
            }
            if (isset($entry['type_id']) && is_string($entry['type_id']) && $entry['type_id'] !== '') {
                return $entry['type_id'];
            }
        }

        return 'sections/root/_file';
    }

    private function resolveInstanceName(?array $parsed, string $diskPath, string $filename): string
    {
        if (is_array($parsed)) {
            $properties = $parsed['properties'];
            $acmsName = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name');
            if ($acmsName !== '') {
                return $acmsName;
            }
            if (isset($properties['name']) && is_string($properties['name']) && $properties['name'] !== '') {
                return $properties['name'];
            }
        }

        if ($diskPath !== '' && !str_contains($diskPath, '/')) {
            if (str_ends_with($diskPath, '.md')) {
                return preg_replace('/\.md$/', '', $diskPath) ?? $diskPath;
            }
        }

        if ($diskPath !== '') {
            $parts = explode('/', $diskPath);
            $last = $parts[count($parts) - 1];
            if ($last !== '') {
                return $last;
            }
        }

        if ($this->nodeDiskManifestRegistry->isHubSectionManifestFilename($filename)
            || $filename === VaultService::ROOT_MANIFEST_FILENAME) {
            return 'manifest';
        }

        if (str_ends_with($filename, '.md')) {
            return preg_replace('/\.md$/', '', $filename) ?? $filename;
        }

        return preg_replace('/\.section\.md$/', '', $filename) ?? $filename;
    }

    private function relativePath(string $base, string $fullPath): ?string
    {
        $baseReal = realpath($base);
        $fileReal = realpath($fullPath);
        if ($baseReal === false || $fileReal === false) {
            return null;
        }

        $baseReal = rtrim($baseReal, '/') . '/';
        if (!str_starts_with($fileReal, $baseReal)) {
            return null;
        }

        return substr($fileReal, strlen($baseReal));
    }

    private function isDiskListingCategoryDirectory(string $absoluteDirPath): bool
    {
        if (!is_dir($absoluteDirPath)) {
            return false;
        }

        return $this->nodeDiskManifestRegistry->resolveExistingMaterialsManifestPath($absoluteDirPath) !== null;
    }

    /**
     * Метаданные файла в листинге: manifest исходника, при отсутствии — из co-located sidecar.
     *
     * @return array{meta: array{label: string, acms_id: int, acms_status: string, acms_category: string, has_manifest_label: bool, initials: string}, sidecar_disk_path: string, sidecar_label: string, sidecar_acms_id: int}
     */
    private function resolveDiskListingFileMetaWithSidecar(
        string $vaultSlug,
        string $childDiskPath,
        string $fallbackName,
        string $childAbsolute
    ): array {
        $emptySidecar = [
            'sidecar_disk_path' => '',
            'sidecar_label' => '',
            'sidecar_acms_id' => 0,
        ];

        $meta = $this->resolveDiskListingEntryMeta($vaultSlug, $childDiskPath, $fallbackName, false);

        $sidecarAbsolute = VaultRecordSidecarPaths::findSidecarAbsoluteForSource($childAbsolute);
        if ($sidecarAbsolute === null) {
            return array_merge($emptySidecar, [
                'meta' => $meta,
                'acms_status_edit_disk_path' => $childDiskPath,
            ]);
        }

        $sidecarFilename = basename($sidecarAbsolute);
        $sidecarDiskPath = VaultRecordSidecarPaths::sidecarDiskPathFromSourceAndSidecarBasename(
            $childDiskPath,
            $sidecarFilename
        );
        if ($sidecarDiskPath === '') {
            return array_merge($emptySidecar, [
                'meta' => $meta,
                'acms_status_edit_disk_path' => $childDiskPath,
            ]);
        }

        $sidecarMeta = $this->resolveDiskListingEntryMeta($vaultSlug, $sidecarDiskPath, $sidecarFilename, false);

        $statusEditDiskPath = $childDiskPath;
        if (trim($meta['acms_status']) === '') {
            $statusEditDiskPath = $sidecarDiskPath;
        }

        $label = $meta['label'];
        $hasManifestLabel = $meta['has_manifest_label'];
        $acmsId = $meta['acms_id'];
        $acmsStatus = $meta['acms_status'];
        $acmsCategory = $meta['acms_category'];

        if (!$hasManifestLabel && $sidecarMeta['has_manifest_label']) {
            $label = $sidecarMeta['label'];
            $hasManifestLabel = true;
        }
        if ($acmsId === 0 && $sidecarMeta['acms_id'] > 0) {
            $acmsId = $sidecarMeta['acms_id'];
        }
        if ($acmsStatus === '' && $sidecarMeta['acms_status'] !== '') {
            $acmsStatus = $sidecarMeta['acms_status'];
        }
        if ($acmsCategory === '' && $sidecarMeta['acms_category'] !== '') {
            $acmsCategory = $sidecarMeta['acms_category'];
        }

        $typeId = $meta['type_id'];
        if ($typeId === '' && isset($sidecarMeta['type_id']) && is_string($sidecarMeta['type_id'])) {
            $typeId = trim($sidecarMeta['type_id']);
        }

        $envelopeAttachmentsFlag = false;
        if (isset($meta['envelope_attachments_flag']) && $meta['envelope_attachments_flag'] === true) {
            $envelopeAttachmentsFlag = true;
        }
        $envelopeMaterialsFlag = false;
        if (isset($meta['envelope_materials_flag']) && $meta['envelope_materials_flag'] === true) {
            $envelopeMaterialsFlag = true;
        }
        $envelopeCommentsFlag = false;
        if (isset($meta['envelope_comments_flag']) && $meta['envelope_comments_flag'] === true) {
            $envelopeCommentsFlag = true;
        }
        if (!$envelopeAttachmentsFlag
            && isset($sidecarMeta['envelope_attachments_flag'])
            && $sidecarMeta['envelope_attachments_flag'] === true) {
            $envelopeAttachmentsFlag = true;
        }
        if (!$envelopeMaterialsFlag
            && isset($sidecarMeta['envelope_materials_flag'])
            && $sidecarMeta['envelope_materials_flag'] === true) {
            $envelopeMaterialsFlag = true;
        }
        if (!$envelopeCommentsFlag
            && isset($sidecarMeta['envelope_comments_flag'])
            && $sidecarMeta['envelope_comments_flag'] === true) {
            $envelopeCommentsFlag = true;
        }

        $acmsWebUrl = '';
        if (isset($meta['acms_web_url']) && is_string($meta['acms_web_url'])) {
            $acmsWebUrl = trim($meta['acms_web_url']);
        }
        if ($acmsWebUrl === '' && isset($sidecarMeta['acms_web_url']) && is_string($sidecarMeta['acms_web_url'])) {
            $acmsWebUrl = trim($sidecarMeta['acms_web_url']);
        }

        $mergedMeta = [
            'label' => $label,
            'type_id' => $typeId,
            'acms_id' => $acmsId,
            'acms_status' => $acmsStatus,
            'acms_category' => $acmsCategory,
            'has_manifest_label' => $hasManifestLabel,
            'initials' => $this->vaultService->initialsFromName($label),
            'envelope_attachments_flag' => $envelopeAttachmentsFlag,
            'envelope_materials_flag' => $envelopeMaterialsFlag,
            'envelope_comments_flag' => $envelopeCommentsFlag,
            'acms_web_url' => $acmsWebUrl,
        ];

        return [
            'meta' => $mergedMeta,
            'sidecar_disk_path' => $sidecarDiskPath,
            'sidecar_label' => $sidecarMeta['label'],
            'sidecar_acms_id' => $sidecarMeta['acms_id'],
            'acms_status_edit_disk_path' => $statusEditDiskPath,
        ];
    }

    /**
     * @return array{label: string, acms_id: int, acms_status: string, acms_category: string, has_manifest_label: bool, initials: string}
     */
    private function resolveDiskListingEntryMeta(string $vaultSlug, string $childDiskPath, string $fallbackName, bool $isDir): array
    {
        $label = $fallbackName;
        $acmsId = 0;
        $acmsStatus = '';
        $acmsCategory = '';
        $hasManifestLabel = false;

        $diskNode = $this->readDiskNode($vaultSlug, $childDiskPath);
        if ($diskNode !== null && isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
            $displayName = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name');
            if ($displayName !== '') {
                $label = $displayName;
                $hasManifestLabel = true;
            }
            $acmsId = $this->acmsManifestPropertyBridge->intProperty($properties, 'acms-id');
            $acmsStatus = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-status');
            $acmsCategory = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-category');
        }

        $typeId = '';
        $envelopeAttachmentsFlag = false;
        $envelopeMaterialsFlag = false;
        $envelopeCommentsFlag = false;
        $acmsWebUrl = '';
        if ($diskNode !== null && isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
            $typeId = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');
            $acmsWebUrl = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-web-url');
            if (!$isDir) {
                $envelopeAttachmentsFlag = $this->acmsManifestPropertyBridge->boolProperty(
                    $properties,
                    AcmsManifestPropertyBridge::PROP_ATTACHMENTS_FLAG
                );
                $envelopeMaterialsFlag = $this->acmsManifestPropertyBridge->boolProperty(
                    $properties,
                    AcmsManifestPropertyBridge::PROP_MATERIALS_FLAG
                );
                $envelopeCommentsFlag = $this->acmsManifestPropertyBridge->boolProperty(
                    $properties,
                    AcmsManifestPropertyBridge::PROP_COMMENTS_FLAG
                );
            }
        }

        return [
            'label' => $label,
            'type_id' => $typeId,
            'acms_id' => $acmsId,
            'acms_status' => $acmsStatus,
            'acms_category' => $acmsCategory,
            'has_manifest_label' => $hasManifestLabel,
            'initials' => $this->vaultService->initialsFromName($label),
            'envelope_attachments_flag' => $envelopeAttachmentsFlag,
            'envelope_materials_flag' => $envelopeMaterialsFlag,
            'envelope_comments_flag' => $envelopeCommentsFlag,
            'acms_web_url' => $acmsWebUrl,
        ];
    }

    /**
     * @param array{label: string, type_id?: string, acms_id: int, acms_status: string, acms_category: string, has_manifest_label: bool, initials: string} $meta
     *
     * @return array{type_id: string, type_sort_rank: int}
     */
    private function resolveDiskListingTypeSort(
        string $vaultSlug,
        array $meta,
        bool $isDir,
        bool $isListingCategory,
        string $absolutePath
    ): array {
        $typeId = '';
        if (isset($meta['type_id']) && is_string($meta['type_id'])) {
            $typeId = trim($meta['type_id']);
        }
        if ($typeId === '' && $isListingCategory && $isDir) {
            $dirName = basename($absolutePath);
            $legacyOnly = is_file($absolutePath . '/' . NodeDiskManifestRegistry::MATERIALS_MANIFEST)
                && !is_file($absolutePath . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST);
            $normalized = str_replace('\\', '/', $absolutePath);
            $isEnvelopeMaterials = VaultNodeStorage::diskPathContainsStorageEnvelopeSegment($normalized)
                && str_ends_with(rtrim($normalized, '/'), '/materials');
            if (VaultRecordMaterialsStorage::isMaterialsSiblingDirectoryName($dirName)
                || $legacyOnly
                || $isEnvelopeMaterials) {
                $typeId = 'content/folder/materials';
            } else {
                $typeId = 'content/folder/category';
            }
        }

        $rank = 100;
        if ($typeId !== '') {
            $rank = $this->typeSchemaRegistry->hubDiskItemDisplayRank($typeId, $vaultSlug);
        }

        return [
            'type_id' => $typeId,
            'type_sort_rank' => $rank,
        ];
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    private function enrichDiskListingEntriesWithImageDimensions(string $vaultSlug, array &$entries): void
    {
        foreach ($entries as $index => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $isDir = false;
            if (isset($entry['is_dir']) && $entry['is_dir'] === true) {
                $isDir = true;
            }
            if ($isDir) {
                continue;
            }

            $fileExtension = '';
            if (isset($entry['file_extension']) && is_string($entry['file_extension'])) {
                $fileExtension = $entry['file_extension'];
            }
            if (!$this->isListingImageExtension($fileExtension)) {
                continue;
            }

            $childDiskPath = '';
            if (isset($entry['disk_path']) && is_string($entry['disk_path'])) {
                $childDiskPath = $entry['disk_path'];
            }
            if ($childDiskPath === '') {
                continue;
            }

            $absolute = $this->resolveAbsoluteDiskPath($vaultSlug, $childDiskPath);
            if ($absolute === null || !is_file($absolute)) {
                continue;
            }

            $dimensions = $this->vaultDiskMediaDimensionsService->ensureDimensions($vaultSlug, $childDiskPath, $absolute);
            if ($dimensions === null) {
                continue;
            }

            $entries[$index]['image_width'] = $dimensions['width'];
            $entries[$index]['image_height'] = $dimensions['height'];
        }
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    private function enrichDiskListingEntriesWithPreviews(string $vaultSlug, array &$entries): void
    {
        foreach ($entries as $index => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $childDiskPath = '';
            if (isset($entry['disk_path']) && is_string($entry['disk_path'])) {
                $childDiskPath = $entry['disk_path'];
            }
            if ($childDiskPath === '') {
                continue;
            }

            $isDir = false;
            if (isset($entry['is_dir']) && $entry['is_dir'] === true) {
                $isDir = true;
            }

            if (!$isDir) {
                $fileExtension = '';
                if (isset($entry['file_extension']) && is_string($entry['file_extension'])) {
                    $fileExtension = $entry['file_extension'];
                }
                if ($this->isListingImageExtension($fileExtension)) {
                    $entries[$index]['use_file_media_preview'] = true;
                    continue;
                }
                $preview = $this->resolveListingPreviewBasenameForDiskPath($vaultSlug, $childDiskPath);
                if ($preview !== '') {
                    $previewExt = $this->resolveDiskListingFileExtension($preview);
                    if ($this->isListingImageExtension($previewExt)) {
                        $entries[$index]['preview'] = $preview;
                    }
                }
                continue;
            }

            $preview = $this->resolveListingPreviewBasenameForDiskPath($vaultSlug, $childDiskPath, true);
            if ($preview !== '') {
                $previewExt = $this->resolveDiskListingFileExtension($preview);
                if ($this->isListingImageExtension($previewExt)) {
                    $entries[$index]['preview'] = $preview;
                }
            }
        }
    }

    private function resolveListingPreviewBasenameForDiskPath(
        string $vaultSlug,
        string $childDiskPath,
        bool $folderExplicitPreviewOnly = false
    ): string {
        $cacheKey = $this->requestCacheKey($vaultSlug, $childDiskPath);
        if ($folderExplicitPreviewOnly) {
            $cacheKey = $cacheKey . '|folder-explicit';
        }
        if (array_key_exists($cacheKey, $this->listingPreviewBasenameCache)) {
            return $this->listingPreviewBasenameCache[$cacheKey];
        }

        $preview = '';
        $diskNode = $this->readDiskNode($vaultSlug, $childDiskPath);
        if ($diskNode !== null && isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $fromManifest = $this->acmsManifestPropertyBridge->stringProperty($diskNode['properties'], 'acms-preview');
            $manifestFile = '';
            if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
                $manifestFile = $diskNode['manifest_file'];
            }
            if ($manifestFile !== '') {
                if ($folderExplicitPreviewOnly) {
                    if ($fromManifest !== '') {
                        $preview = $this->vaultRecordPreviewStorage->resolveListingPreviewBasename(
                            $vaultSlug,
                            $childDiskPath,
                            $manifestFile,
                            $fromManifest
                        );
                    }
                } else {
                    $preview = $this->vaultRecordPreviewStorage->resolveListingPreviewBasename(
                        $vaultSlug,
                        $childDiskPath,
                        $manifestFile,
                        $fromManifest
                    );
                }
            }
        }
        if (!$folderExplicitPreviewOnly && $preview === '') {
            $preview = $this->vaultRecordPreviewStorage->findSingleImageInDiskPreviewSubdir($vaultSlug, $childDiskPath);
        }

        $this->listingPreviewBasenameCache[$cacheKey] = $preview;

        return $preview;
    }

    private function isListingImageExtension(string $extension): bool
    {
        return VaultDiskPlainMediaPaths::isStillImageExtension($extension);
    }

    private function resolveDiskListingFileExtension(string $filename): string
    {
        if ($filename === '') {
            return '';
        }
        if ($filename[0] === '.') {
            $withoutLeading = substr($filename, 1);
            if ($withoutLeading === '') {
                return '';
            }
            $secondDot = strpos($withoutLeading, '.');
            if ($secondDot === false) {
                return '';
            }
            $ext = substr($withoutLeading, $secondDot + 1);
            if ($ext === '') {
                return '';
            }

            return strtolower($ext);
        }
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        if (!is_string($ext) || $ext === '') {
            return '';
        }

        return strtolower($ext);
    }

    /**
     * @param array{properties?: array<string, mixed>, body?: string}|null $parsed
     *
     * @return array{preview: string, initials: string}
     */
    private function resolveHubItemPreviewFields(
        string $vaultSlug,
        string $diskPath,
        string $manifestFile,
        ?array $parsed,
        string $displayName
    ): array {
        $preview = '';
        if (is_array($parsed) && isset($parsed['properties']) && is_array($parsed['properties'])) {
            $fromManifest = $this->acmsManifestPropertyBridge->stringProperty($parsed['properties'], 'acms-preview');
            $preview = $this->vaultRecordPreviewStorage->resolveDisplayBasename(
                $vaultSlug,
                $diskPath,
                $manifestFile,
                $fromManifest
            );
        }

        return [
            'preview' => $preview,
            'initials' => $this->vaultService->initialsFromName($displayName),
        ];
    }

    /**
     * @param array{properties?: array<string, mixed>, body?: string}|null $parsed
     */
    private function resolveAcmsIdFromParsed(?array $parsed): int
    {
        if ($parsed === null || !isset($parsed['properties']) || !is_array($parsed['properties'])) {
            return 0;
        }

        return $this->acmsManifestPropertyBridge->intProperty($parsed['properties'], 'acms-id');
    }

    /**
     * @param array{properties?: array<string, mixed>, body?: string}|null $parsed
     */
    private function resolveAcmsStatusFromParsed(?array $parsed): string
    {
        if ($parsed === null || !isset($parsed['properties']) || !is_array($parsed['properties'])) {
            return '';
        }

        return $this->acmsManifestPropertyBridge->stringProperty($parsed['properties'], 'acms-status');
    }

    /**
     * @param array{properties?: array<string, mixed>, body?: string}|null $parsed
     */
    private function resolveAcmsCategoryFromParsed(?array $parsed): string
    {
        if ($parsed === null || !isset($parsed['properties']) || !is_array($parsed['properties'])) {
            return '';
        }

        return $this->acmsManifestPropertyBridge->stringProperty($parsed['properties'], 'acms-category');
    }

    /**
     * @param array{properties?: array<string, mixed>, body?: string}|null $parsed
     */
    private function resolveAcmsDescriptionFromParsed(?array $parsed): string
    {
        if ($parsed === null || !isset($parsed['properties']) || !is_array($parsed['properties'])) {
            return '';
        }

        $description = $this->acmsManifestPropertyBridge->stringProperty($parsed['properties'], 'acms-description');
        $description = trim(preg_replace('/\s+/u', ' ', $description) ?? '');

        return $description;
    }

    /**
     * Файлы и каталоги узла вне зарегистрированных слотов (относительно каталога узла).
     *
     * @param list<array<string, mixed>> $folderSlots
     * @param list<array<string, mixed>> $singleFileSlots
     *
     * @return list<array{relative_path: string, name: string, is_dir: bool}>
     */
    public function findEntriesOutsideStorageSlots(
        string $vaultSlug,
        string $nodeDiskPath,
        array $folderSlots,
        array $singleFileSlots
    ): array {
        $manifestPath = $this->resolveDiskNodeAbsolutePath($vaultSlug, $nodeDiskPath);
        if ($manifestPath === null) {
            return [];
        }

        $nodeDir = dirname($manifestPath);
        if (!is_dir($nodeDir)) {
            return [];
        }

        $folderPrefixes = $this->collectFolderSlotPrefixesRelativeToNode($folderSlots);
        $singleFilePaths = $this->collectSingleFileSlotPathsRelativeToNode($singleFileSlots);

        if (count($folderPrefixes) === 0 && count($singleFilePaths) === 0) {
            return [];
        }

        $finder = new Finder();
        $finder->in($nodeDir)->depth('== 0')->ignoreDotFiles(true);

        $outside = [];
        foreach ($finder as $item) {
            $rel = str_replace('\\', '/', $item->getRelativePathname());
            $rel = trim($rel, '/');
            if ($rel === '') {
                continue;
            }

            $basename = $item->getFilename();
            $isDir = $item->isDir();
            if ($this->isNodeDiskPathAllowedBySlots($rel, $isDir, $basename, $folderPrefixes, $singleFilePaths)) {
                continue;
            }

            $outside[] = [
                'relative_path' => $rel,
                'name' => $basename,
                'is_dir' => $isDir,
            ];
        }

        usort($outside, function (array $a, array $b): int {
            $pathA = '';
            $pathB = '';
            if (isset($a['relative_path']) && is_string($a['relative_path'])) {
                $pathA = $a['relative_path'];
            }
            if (isset($b['relative_path']) && is_string($b['relative_path'])) {
                $pathB = $b['relative_path'];
            }

            return strcmp($pathA, $pathB);
        });

        return $outside;
    }

    /**
     * Убрать из «вне слотов» дочерние секции hub (repo--*, темы внутри area/group).
     *
     * @param list<array{relative_path: string, name: string, is_dir: bool}> $entries
     *
     * @return list<array{relative_path: string, name: string, is_dir: bool}>
     */
    public function filterOutsideSlotEntriesExcludingHubSectionChildren(
        string $vaultSlug,
        string $nodeDiskPath,
        array $entries
    ): array {
        if (count($entries) === 0) {
            return [];
        }

        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $children = $this->listDirectChildHubSectionItems($vaultSlug, $nodeDiskPath);
        if (count($children) === 0) {
            return $entries;
        }

        $allowedRelative = [];
        foreach ($children as $child) {
            if (!is_array($child)) {
                continue;
            }
            $childPath = '';
            if (isset($child['disk_path']) && is_string($child['disk_path'])) {
                $childPath = trim(str_replace('\\', '/', $child['disk_path']), '/');
            }
            if ($childPath === '') {
                continue;
            }
            if ($nodeDiskPath !== '' && str_starts_with($childPath, $nodeDiskPath . '/')) {
                $rel = substr($childPath, strlen($nodeDiskPath) + 1);
                if ($rel !== '' && !str_contains($rel, '/')) {
                    $allowedRelative[$rel] = true;
                }
            } elseif ($nodeDiskPath === '') {
                $allowedRelative[$childPath] = true;
            }
            $basename = basename($childPath);
            if ($basename !== '') {
                $allowedRelative[$basename] = true;
            }
        }

        if (count($allowedRelative) === 0) {
            return $entries;
        }

        $filtered = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $isDir = false;
            if (isset($entry['is_dir']) && $entry['is_dir'] === true) {
                $isDir = true;
            }
            if (!$isDir) {
                $filtered[] = $entry;
                continue;
            }

            $relative = '';
            if (isset($entry['relative_path']) && is_string($entry['relative_path'])) {
                $relative = trim(str_replace('\\', '/', $entry['relative_path']), '/');
            }
            if ($relative === '') {
                $name = '';
                if (isset($entry['name']) && is_string($entry['name'])) {
                    $name = trim($entry['name']);
                }
                $relative = $name;
            }
            if ($relative !== '' && isset($allowedRelative[$relative])) {
                continue;
            }

            $filtered[] = $entry;
        }

        return $filtered;
    }

    /**
     * Только непосредственные дочерние элементы корня vault: хабы (каталоги зон) и корневые слоты.
     *
     * @param list<string>               $hubFolders
     * @param list<array<string, mixed>> $folderSlots
     * @param list<array<string, mixed>> $singleFileSlots
     *
     * @return list<array{relative_path: string, name: string, is_dir: bool}>
     */
    public function findEntriesOutsideHubsAtVaultRoot(
        string $vaultSlug,
        array $hubFolders,
        array $folderSlots,
        array $singleFileSlots
    ): array {
        $nodeDir = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($nodeDir === null) {
            return [];
        }

        $folderPrefixes = $this->collectFolderSlotPrefixesRelativeToNode($folderSlots);
        foreach ($hubFolders as $hubFolder) {
            if (!is_string($hubFolder)) {
                continue;
            }
            $hubFolder = trim(str_replace('\\', '/', $hubFolder), '/');
            if ($hubFolder === '' || $hubFolder === '.') {
                continue;
            }
            $folderPrefixes[] = $hubFolder;
        }
        foreach ($this->listHubZoneDiskSections($vaultSlug, '', true) as $hubItem) {
            if (!is_array($hubItem)) {
                continue;
            }
            $diskPath = '';
            if (isset($hubItem['disk_path']) && is_string($hubItem['disk_path'])) {
                $diskPath = trim(str_replace('\\', '/', $hubItem['disk_path']), '/');
            }
            if ($diskPath === '' || str_contains($diskPath, '/')) {
                continue;
            }
            $folderPrefixes[] = $diskPath;
        }
        $singleFilePaths = $this->collectSingleFileSlotPathsRelativeToNode($singleFileSlots);

        $finder = new Finder();
        $finder->in($nodeDir)->depth('== 0')->ignoreDotFiles(true);

        $outside = [];
        foreach ($finder as $item) {
            $basename = $item->getFilename();
            $rel = $basename;
            $isDir = $item->isDir();
            if ($this->isNodeDiskPathAllowedBySlots($rel, $isDir, $basename, $folderPrefixes, $singleFilePaths)) {
                continue;
            }

            $outside[] = [
                'relative_path' => $rel,
                'name' => $basename,
                'is_dir' => $isDir,
            ];
        }

        usort($outside, function (array $a, array $b): int {
            $pathA = '';
            $pathB = '';
            if (isset($a['relative_path']) && is_string($a['relative_path'])) {
                $pathA = $a['relative_path'];
            }
            if (isset($b['relative_path']) && is_string($b['relative_path'])) {
                $pathB = $b['relative_path'];
            }

            return strcmp($pathA, $pathB);
        });

        return $outside;
    }

    /**
     * @param list<array<string, mixed>> $folderSlots
     *
     * @return list<string>
     */
    private function collectFolderSlotPrefixesRelativeToNode(array $folderSlots): array
    {
        $prefixes = [];
        foreach ($folderSlots as $slot) {
            $display = '';
            if (isset($slot['display_path']) && is_string($slot['display_path'])) {
                $display = rtrim(trim(str_replace('\\', '/', $slot['display_path'])), '/');
            }
            if ($display === '' && isset($slot['relative_path']) && is_string($slot['relative_path'])) {
                $display = trim(str_replace('\\', '/', $slot['relative_path']), '/');
            }
            if ($display === '') {
                continue;
            }
            $prefixes[] = $display;
        }

        return $prefixes;
    }

    /**
     * @param list<array<string, mixed>> $singleFileSlots
     *
     * @return list<string>
     */
    private function collectSingleFileSlotPathsRelativeToNode(array $singleFileSlots): array
    {
        $paths = [];
        foreach ($singleFileSlots as $slot) {
            $relative = '';
            if (isset($slot['relative_path']) && is_string($slot['relative_path'])) {
                $relative = trim(str_replace('\\', '/', $slot['relative_path']), '/');
            }
            if ($relative === '') {
                continue;
            }
            $paths[] = $relative;
        }

        return $paths;
    }

    /**
     * @param list<string> $folderPrefixes
     * @param list<string> $singleFilePaths
     */
    private function isNodeDiskPathAllowedBySlots(
        string $relativePath,
        bool $isDir,
        string $basename,
        array $folderPrefixes,
        array $singleFilePaths
    ): bool {
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '') {
            return true;
        }

        if ($this->nodeDiskManifestRegistry->isNodeManifestFilename($basename)) {
            return true;
        }

        if (!$isDir && AcmsIdDirectoryMarkerService::isMarkerBasename($basename)) {
            return true;
        }

        $lowerBase = strtolower($basename);
        if ($lowerBase === 'index.md') {
            return true;
        }

        if (VaultNodeStorage::relativePathStartsWithStorageContainer($relativePath)) {
            return true;
        }

        foreach ($singleFilePaths as $singlePath) {
            $singlePath = trim(str_replace('\\', '/', $singlePath), '/');
            if ($singlePath === '') {
                continue;
            }
            if (!$isDir && $relativePath === $singlePath) {
                return true;
            }
        }

        foreach ($folderPrefixes as $prefix) {
            $prefix = trim(str_replace('\\', '/', $prefix), '/');
            if ($prefix === '') {
                continue;
            }
            if ($relativePath === $prefix) {
                return true;
            }
            if (str_starts_with($relativePath, $prefix . '/')) {
                return true;
            }
            if ($isDir && str_starts_with($prefix, $relativePath . '/')) {
                return true;
            }
        }

        return false;
    }
}
