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
    public function buildViewContext(array $vault): array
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

        return [
            'vault' => $vault,
            'vaults' => $this->vaultService->listForDisplay(),
            'vault_modules' => $this->vaultModuleRegistry->listSidebarModules($slug),
            'hub_tree' => [],
            'hub_tree_root' => $this->typeSchemaRegistry->findHubTreeGroupByFamily('root', $slug),
            'hub_tree_root_sections' => $sidebarSections['root'],
            'hub_tree_sections' => $sidebarSections['rest'],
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
}
