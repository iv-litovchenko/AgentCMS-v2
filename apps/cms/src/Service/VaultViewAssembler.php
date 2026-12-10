<?php

namespace App\Service;

class VaultViewAssembler
{
    private VaultService $vaultService;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private VaultModuleRegistry $vaultModuleRegistry;

    private VaultNodeScanner $vaultNodeScanner;

    private NodeDiskManifestRegistry $nodeDiskManifestRegistry;

    public function __construct(
        VaultService $vaultService,
        TypeSchemaRegistry $typeSchemaRegistry,
        VaultModuleRegistry $vaultModuleRegistry,
        VaultNodeScanner $vaultNodeScanner,
        NodeDiskManifestRegistry $nodeDiskManifestRegistry
    ) {
        $this->vaultService = $vaultService;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->vaultModuleRegistry = $vaultModuleRegistry;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->nodeDiskManifestRegistry = $nodeDiskManifestRegistry;
    }

    /**
     * @param array<string, mixed> $vault
     *
     * @return array<string, mixed>
     */
    public function buildViewContext(array $vault, string $activeDiskNodePath = '', string $queryCreateParentDiskPath = ''): array
    {
        $typeSchema = $this->typeSchemaRegistry->resolveType($vault['type_id'], $vault['slug']);
        $typeLabel = $vault['type_id'];
        $typeKind = '';
        if (is_array($typeSchema)) {
            if (isset($typeSchema['name']) && is_string($typeSchema['name'])) {
                $typeLabel = $typeSchema['name'];
            }
            if (isset($typeSchema['kind']) && is_string($typeSchema['kind'])) {
                $typeKind = $typeSchema['kind'];
            }
        }

        $slug = $vault['slug'];
        $sidebarSections = $this->partitionSidebarSectionTree($slug);
        $hubTreeAcmsIdPadWidth = $this->resolveHubTreeAcmsIdPadWidth($sidebarSections);

        $createParent = $this->buildSectionCreateParentContext($slug, $activeDiskNodePath, $queryCreateParentDiskPath);
        $vaultsForDisplay = $this->vaultService->listForDisplay();

        return array_merge([
            'vault' => $vault,
            'vaults' => $vaultsForDisplay,
            'vaults_acms_id_pad_width' => $this->vaultService->acmsIdPadWidthForRows($vaultsForDisplay),
            'vault_modules' => $this->vaultModuleRegistry->listSidebarModules($slug),
            'hub_tree' => [],
            'hub_tree_root' => $this->typeSchemaRegistry->findHubTreeGroupByFamily('root', $slug),
            'hub_tree_root_sections' => $sidebarSections['root'],
            'hub_tree_sections' => $sidebarSections['rest'],
            'hub_tree_acms_id_pad_width' => $hubTreeAcmsIdPadWidth,
            'type_label' => $typeLabel,
            'type_kind' => $typeKind,
            'active_hub_path' => '',
            'active_hub_family' => '',
            'active_hub_family_page' => false,
            'active_disk_node_path' => '',
            'sidebar_root_note_body' => $this->vaultService->readRootMarkdownBody($slug, 'NOTE.md'),
            'sidebar_root_todo_body' => $this->vaultService->readRootMarkdownBody($slug, 'TODO.md'),
            'vault_toc_index_build_csrf_id' => 'vault_toc_index_build_' . md5($slug),
            'acms_status_choices' => $this->typeSchemaRegistry->listAcmsStatusChoices($slug),
            'acms_status_default' => $this->typeSchemaRegistry->defaultAcmsStatus($slug),
        ], $createParent);
    }

    /**
     * @return array{create_parent_disk_path: string, create_parent_label: string}
     */
    public function buildSectionCreateParentContext(
        string $vaultSlug,
        string $contextDiskPath,
        string $queryParentDiskPath = ''
    ): array {
        $queryParentDiskPath = trim(str_replace('\\', '/', $queryParentDiskPath), '/');
        if ($queryParentDiskPath !== '') {
            if (str_contains($queryParentDiskPath, '..')) {
                return $this->emptySectionCreateParentContext();
            }
            $fromQuery = $this->resolveSectionContainerDiskPath($vaultSlug, $queryParentDiskPath);
            if ($fromQuery['disk_path'] !== '') {
                return [
                    'create_parent_disk_path' => $fromQuery['disk_path'],
                    'create_parent_label' => $fromQuery['label'],
                ];
            }

            return $this->emptySectionCreateParentContext();
        }

        $contextDiskPath = trim(str_replace('\\', '/', $contextDiskPath), '/');
        if ($contextDiskPath === '' || str_contains($contextDiskPath, '..')) {
            return $this->emptySectionCreateParentContext();
        }

        $fromContext = $this->resolveSectionContainerForNestedCreate($vaultSlug, $contextDiskPath);

        return [
            'create_parent_disk_path' => $fromContext['disk_path'],
            'create_parent_label' => $fromContext['label'],
        ];
    }

    /**
     * @return array{root: list<array<string, mixed>>, rest: list<array<string, mixed>>}
     */
    private function partitionSidebarSectionTree(string $vaultSlug): array
    {
        $tree = $this->vaultNodeScanner->buildVaultSidebarSectionTree($vaultSlug);
        $root = [];
        $rest = [];
        foreach ($tree as $item) {
            if (!is_array($item)) {
                continue;
            }
            if ($this->isSidebarRootHubFileItem($item, $vaultSlug)) {
                $root[] = $item;
            } else {
                $rest[] = $item;
            }
        }

        return [
            'root' => $root,
            'rest' => $rest,
        ];
    }

    /**
     * @param array<string, mixed> $item
     */
    private function isSidebarRootHubFileItem(array $item, string $vaultSlug): bool
    {
        $diskPath = '';
        if (isset($item['disk_path']) && is_string($item['disk_path'])) {
            $diskPath = trim(str_replace('\\', '/', $item['disk_path']), '/');
        }
        if ($diskPath === '' || str_contains($diskPath, '/')) {
            return false;
        }

        $manifestFile = '';
        if (isset($item['manifest_file']) && is_string($item['manifest_file'])) {
            $manifestFile = $item['manifest_file'];
        }
        if ($this->nodeDiskManifestRegistry->isHubSectionManifestFilename($manifestFile)) {
            return false;
        }

        $typeId = '';
        if (isset($item['type_id']) && is_string($item['type_id'])) {
            $typeId = trim($item['type_id']);
        }
        if ($typeId === 'sections/root/vault') {
            return false;
        }
        if ($typeId !== '' && str_starts_with($typeId, 'sections/root/')) {
            return true;
        }

        foreach ($this->nodeDiskManifestRegistry->listRootCreatableFiles($vaultSlug) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (!isset($entry['file']) || !is_string($entry['file'])) {
                continue;
            }
            if ($entry['file'] === $diskPath) {
                return true;
            }
        }

        return false;
    }

    public function resolveHubFamilyForDiskPath(string $diskPath, string $vaultSlug): string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $folderPrefix = $diskPath;
        $slashPos = strpos($diskPath, '/');
        if ($slashPos !== false) {
            $folderPrefix = substr($diskPath, 0, $slashPos);
        }
        if ($diskPath === '') {
            $folderPrefix = '.';
        }

        foreach ($this->typeSchemaRegistry->listHubTreeGroups($vaultSlug) as $group) {
            $folder = '';
            if (isset($group['folder']) && is_string($group['folder'])) {
                $folder = $group['folder'];
            }
            if ($folder === $folderPrefix) {
                return $group['family'];
            }
        }

        return '';
    }

    /**
     * @return array{disk_path: string, label: string}
     */
    private function resolveSectionContainerForNestedCreate(string $vaultSlug, string $diskPath): array
    {
        $resolved = $this->resolveSectionContainerDiskPath($vaultSlug, $diskPath);
        if ($resolved['disk_path'] !== '') {
            return $resolved;
        }

        $parentPath = $this->parentDiskPath($diskPath);
        if ($parentPath === '') {
            return $this->emptySectionContainer();
        }

        return $this->resolveSectionContainerForNestedCreate($vaultSlug, $parentPath);
    }

    /**
     * @return array{disk_path: string, label: string}
     */
    private function resolveSectionContainerDiskPath(string $vaultSlug, string $diskPath): array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return $this->emptySectionContainer();
        }

        $node = $this->vaultNodeScanner->readDiskNode($vaultSlug, $diskPath);
        if ($node === null) {
            return $this->emptySectionContainer();
        }

        $typeId = $this->typeIdFromNode($node, $vaultSlug);
        if (!$this->typeSchemaRegistry->sectionAllowsSectionChildren($typeId, $vaultSlug)) {
            return $this->emptySectionContainer();
        }

        return [
            'disk_path' => $diskPath,
            'label' => $this->nodeLabelFromNode($node),
        ];
    }

    /**
     * @param array{properties: array<string, mixed>, body: string, manifest_file: string, disk_path: string} $node
     */
    private function typeIdFromNode(array $node, string $vaultSlug): string
    {
        $properties = $node['properties'];
        if (!is_array($properties)) {
            return '';
        }

        $raw = '';
        if (isset($properties['acms-type']) && is_string($properties['acms-type'])) {
            $raw = trim($properties['acms-type']);
        }
        if ($raw === '') {
            return '';
        }

        $canonical = $this->typeSchemaRegistry->normalizeTypeId($raw);
        if ($canonical !== '') {
            return $canonical;
        }

        return $raw;
    }

    /**
     * @param array{properties: array<string, mixed>, body: string, manifest_file: string, disk_path: string} $node
     */
    private function nodeLabelFromNode(array $node): string
    {
        $properties = $node['properties'];
        if (!is_array($properties)) {
            return '';
        }

        if (isset($properties['acms-name']) && is_string($properties['acms-name'])) {
            $name = trim($properties['acms-name']);
            if ($name !== '') {
                return $name;
            }
        }

        if (isset($node['disk_path']) && is_string($node['disk_path'])) {
            return trim($node['disk_path'], '/');
        }

        return '';
    }

    private function parentDiskPath(string $diskPath): string
    {
        $slashPos = strrpos($diskPath, '/');
        if ($slashPos === false) {
            return '';
        }

        return substr($diskPath, 0, $slashPos);
    }

    /**
     * @return array{create_parent_disk_path: string, create_parent_label: string}
     */
    private function emptySectionCreateParentContext(): array
    {
        return [
            'create_parent_disk_path' => '',
            'create_parent_label' => '',
        ];
    }

    /**
     * @return array{disk_path: string, label: string}
     */
    private function emptySectionContainer(): array
    {
        return [
            'disk_path' => '',
            'label' => '',
        ];
    }

    /**
     * @param array{root: list<array<string, mixed>>, rest: list<array<string, mixed>>} $sidebarSections
     */
    private function resolveHubTreeAcmsIdPadWidth(array $sidebarSections): int
    {
        $nodes = [];
        if (isset($sidebarSections['root']) && is_array($sidebarSections['root'])) {
            foreach ($sidebarSections['root'] as $item) {
                if (is_array($item)) {
                    $nodes[] = $item;
                }
            }
        }
        if (isset($sidebarSections['rest']) && is_array($sidebarSections['rest'])) {
            foreach ($sidebarSections['rest'] as $item) {
                if (is_array($item)) {
                    $nodes[] = $item;
                }
            }
        }

        $maxId = $this->maxAcmsIdInHubTreeNodes($nodes);
        if ($maxId <= 0) {
            return 0;
        }

        return strlen((string) $maxId);
    }

    /**
     * @param list<array<string, mixed>> $nodes
     */
    private function maxAcmsIdInHubTreeNodes(array $nodes): int
    {
        $maxId = 0;
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            if (isset($node['acms_id'])) {
                $id = (int) $node['acms_id'];
                if ($id > $maxId) {
                    $maxId = $id;
                }
            }
            if (isset($node['children']) && is_array($node['children'])) {
                $childMax = $this->maxAcmsIdInHubTreeNodes($node['children']);
                if ($childMax > $maxId) {
                    $maxId = $childMax;
                }
            }
        }

        return $maxId;
    }
}
