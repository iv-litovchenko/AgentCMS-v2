<?php

namespace App\Service;

class VaultBreadcrumbBuilder
{
    private TypeSchemaRegistry $typeSchemaRegistry;

    private VaultNodeScanner $vaultNodeScanner;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    public function __construct(
        TypeSchemaRegistry $typeSchemaRegistry,
        VaultNodeScanner $vaultNodeScanner,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge
    ) {
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
    }

    /**
     * @param array<string, mixed> $vault
     *
     * @return list<array{label: string, route: string, route_params: array<string, string>, current: bool}>
     */
    public function buildForModule(array $vault, string $moduleLabel, string $moduleSlug): array
    {
        $crumbs = $this->buildVaultRootCrumb($vault, false);

        $slug = '';
        if (isset($vault['slug']) && is_string($vault['slug'])) {
            $slug = $vault['slug'];
        }

        $crumbs[] = [
            'label' => $moduleLabel,
            'route' => 'vault_module_show',
            'route_params' => [
                'slug' => $slug,
                'module' => $moduleSlug,
            ],
            'current' => true,
        ];

        return $crumbs;
    }

    public function buildForVaultOverview(array $vault): array
    {
        $slug = '';
        if (isset($vault['slug']) && is_string($vault['slug'])) {
            $slug = $vault['slug'];
        }
        $name = $slug;
        if (isset($vault['name']) && is_string($vault['name']) && $vault['name'] !== '') {
            $name = $vault['name'];
        }

        return [
            [
                'label' => $name,
                'route' => 'vault_show',
                'route_params' => ['slug' => $slug],
                'current' => true,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $vault
     * @param array<string, mixed> $hubGroup
     *
     * @return list<array{label: string, route: string, route_params: array<string, string>, current: bool}>
     */
    public function buildForHubFamily(array $vault, array $hubGroup): array
    {
        $crumbs = $this->buildVaultRootCrumb($vault, false);

        $family = '';
        if (isset($hubGroup['family']) && is_string($hubGroup['family'])) {
            $family = $hubGroup['family'];
        }

        $label = $family;
        if (isset($hubGroup['label']) && is_string($hubGroup['label']) && $hubGroup['label'] !== '') {
            $label = $hubGroup['label'];
        }

        $slug = '';
        if (isset($vault['slug']) && is_string($vault['slug'])) {
            $slug = $vault['slug'];
        }

        $hubIcon = 'folder';
        $hubIconClass = 'text-amber-500';
        if (isset($hubGroup['tree_icon']) && is_string($hubGroup['tree_icon']) && $hubGroup['tree_icon'] !== '') {
            $hubIcon = $hubGroup['tree_icon'];
        }
        if (isset($hubGroup['tree_icon_class']) && is_string($hubGroup['tree_icon_class']) && $hubGroup['tree_icon_class'] !== '') {
            $hubIconClass = $hubGroup['tree_icon_class'];
        }

        $urlZone = $family;
        if (isset($hubGroup['url_segment']) && is_string($hubGroup['url_segment']) && $hubGroup['url_segment'] !== '') {
            $urlZone = $hubGroup['url_segment'];
        }

        $crumbs[] = [
            'label' => $label,
            'route' => 'vault_hub_family_show',
            'route_params' => [
                'slug' => $slug,
                'zone' => $urlZone,
                'family' => $family,
            ],
            'current' => true,
            'tree_icon' => $hubIcon,
            'tree_icon_class' => $hubIconClass,
        ];

        return $crumbs;
    }

    /**
     * @param array<string, mixed> $vault
     *
     * @return list<array{label: string, route: string, route_params: array<string, string>, current: bool}>
     */
    public function buildForDiskNode(
        array $vault,
        string $nodePath,
        string $nodeLabel,
        string $hubFamily,
        string $typeId = ''
    ): array {
        $nodePath = trim(str_replace('\\', '/', $nodePath), '/');
        $split = VaultNodeStorage::splitFolderDiskPath($nodePath);
        $sectionPath = $split['node_disk_path'];
        $suffix = $split['folder_suffix'];

        $slug = $this->vaultSlug($vault);
        $sectionLabel = $nodeLabel;
        $sectionTypeId = $typeId;
        if ($suffix !== '') {
            $sectionLabel = $this->resolveLabelForDiskPath($slug, $sectionPath, $sectionPath);
            $sectionTypeId = $this->resolveTypeIdForDiskPath($slug, $sectionPath, $typeId);
        }

        $crumbs = $this->buildVaultRootCrumb($vault, false);
        $crumbs = array_merge($crumbs, $this->buildHubCrumbs($vault, $hubFamily));

        $sectionUi = $this->typeSchemaRegistry->resolveTreeUiForTypeId($sectionTypeId, $slug);
        $crumbs[] = [
            'label' => $sectionLabel,
            'route' => 'vault_disk_node_show',
            'route_params' => [
                'slug' => $slug,
                'nodePath' => $sectionPath !== '' ? $sectionPath : '_',
            ],
            'current' => $suffix === '',
            'tree_icon' => $sectionUi['icon'],
            'tree_icon_class' => 'text-zinc-500',
        ];

        if ($suffix !== '') {
            $crumbs = $this->appendStorageSuffixCrumbs(
                $vault,
                $crumbs,
                $sectionPath,
                $sectionTypeId,
                $suffix,
                $nodePath,
                $nodeLabel
            );
        }

        return $crumbs;
    }

    /**
     * @param array<string, mixed> $vault
     *
     * @return list<array{label: string, route: string, route_params: array<string, string>, current: bool}>
     */
    public function buildForDiskFolder(
        array $vault,
        string $folderDiskPath,
        string $nodeDiskPath,
        string $nodeLabel,
        string $hubFamily
    ): array {
        $folderDiskPath = trim(str_replace('\\', '/', $folderDiskPath), '/');
        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $slug = $this->vaultSlug($vault);
        $sectionTypeId = $this->resolveTypeIdForDiskPath($slug, $nodeDiskPath, '');

        $crumbs = $this->buildVaultRootCrumb($vault, false);
        $crumbs = array_merge($crumbs, $this->buildHubCrumbs($vault, $hubFamily));

        $sectionUi = $this->typeSchemaRegistry->resolveTreeUiForTypeId($sectionTypeId, $slug);
        $crumbs[] = [
            'label' => $nodeLabel,
            'route' => 'vault_disk_node_show',
            'route_params' => [
                'slug' => $slug,
                'nodePath' => $nodeDiskPath !== '' ? $nodeDiskPath : '_',
            ],
            'current' => false,
            'tree_icon' => $sectionUi['icon'],
            'tree_icon_class' => 'text-zinc-500',
        ];

        $split = VaultNodeStorage::splitFolderDiskPath($folderDiskPath);
        $suffix = $split['folder_suffix'];
        if ($suffix === '') {
            $lastIndex = count($crumbs) - 1;
            $crumbs[$lastIndex]['current'] = true;

            return $crumbs;
        }

        $terminalLabel = $nodeLabel;
        $folderLabel = $folderDiskPath;
        if (str_contains($folderDiskPath, '/')) {
            $parts = explode('/', $folderDiskPath);
            $folderLabel = $parts[count($parts) - 1];
        }
        if ($folderLabel !== '') {
            $terminalLabel = $this->resolveLabelForDiskPath($slug, $folderDiskPath, $folderLabel);
        }

        return $this->appendStorageSuffixCrumbs(
            $vault,
            $crumbs,
            $nodeDiskPath,
            $sectionTypeId,
            $suffix,
            $folderDiskPath,
            $terminalLabel
        );
    }

    /**
     * @param array<string, mixed> $vault
     * @param array<string, mixed> $hubGroup
     *
     * @return array{reveal_enabled: bool, reveal_relative_path: string}
     */
    public function buildToolbarForHubFamily(array $vault, array $hubGroup): array
    {
        $folder = '';
        if (isset($hubGroup['folder']) && is_string($hubGroup['folder'])) {
            $folder = trim($hubGroup['folder']);
        }
        $relative = '';
        if ($folder !== '' && $folder !== '.') {
            $relative = $folder;
        }

        return $this->buildToolbar($vault, $relative);
    }

    /**
     * @param array<string, mixed> $vault
     *
     * @return array{reveal_enabled: bool, reveal_relative_path: string}
     */
    public function buildToolbarForDiskNode(array $vault, string $nodePath): array
    {
        $nodePath = trim(str_replace('\\', '/', $nodePath), '/');

        return $this->buildToolbar($vault, $nodePath);
    }

    /**
     * @param array<string, mixed> $vault
     *
     * @return array{reveal_enabled: bool, reveal_relative_path: string}
     */
    private function buildToolbar(array $vault, string $relativePath): array
    {
        $local = false;
        if (isset($vault['location']) && is_string($vault['location']) && $vault['location'] === 'local') {
            $local = true;
        }

        return [
            'reveal_enabled' => $local,
            'reveal_relative_path' => $relativePath,
        ];
    }

    /**
     * @param array<string, mixed> $vault
     *
     * @return list<array{label: string, route: string, route_params: array<string, string>, current: bool}>
     */
    /**
     * @param array<string, mixed> $vault
     *
     * @return list<array{label: string, route: string, route_params: array<string, string>, current: bool, tree_icon?: string, tree_icon_class?: string}>
     */
    private function buildHubCrumbs(array $vault, string $hubFamily): array
    {
        if ($hubFamily === '') {
            return [];
        }

        $slug = $this->vaultSlug($vault);
        $group = $this->typeSchemaRegistry->findHubTreeGroupByFamily($hubFamily, $slug);

        $familyLabel = $hubFamily;
        if ($group !== null && isset($group['label']) && is_string($group['label']) && $group['label'] !== '') {
            $familyLabel = $group['label'];
        }

        $hubIcon = 'folder';
        $hubIconClass = 'text-amber-500';
        if ($group !== null) {
            if (isset($group['tree_icon']) && is_string($group['tree_icon']) && $group['tree_icon'] !== '') {
                $hubIcon = $group['tree_icon'];
            }
            if (isset($group['tree_icon_class']) && is_string($group['tree_icon_class']) && $group['tree_icon_class'] !== '') {
                $hubIconClass = $group['tree_icon_class'];
            }
        }

        $urlZone = $hubFamily;
        if ($group !== null && isset($group['url_segment']) && is_string($group['url_segment']) && $group['url_segment'] !== '') {
            $urlZone = $group['url_segment'];
        }

        return [
            [
                'label' => $familyLabel,
                'route' => 'vault_hub_family_show',
                'route_params' => [
                    'slug' => $slug,
                    'zone' => $urlZone,
                    'family' => $hubFamily,
                ],
                'current' => false,
                'tree_icon' => $hubIcon,
                'tree_icon_class' => $hubIconClass,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $vault
     * @param list<array<string, mixed>> $crumbs
     *
     * @return list<array<string, mixed>>
     */
    private function appendStorageSuffixCrumbs(
        array $vault,
        array $crumbs,
        string $sectionDiskPath,
        string $sectionTypeId,
        string $suffix,
        string $terminalDiskPath,
        string $terminalLabel
    ): array {
        $slug = $this->vaultSlug($vault);
        $suffix = trim(str_replace('\\', '/', $suffix), '/');
        if ($suffix === '') {
            return $crumbs;
        }

        $parts = explode('/', $suffix);
        $accum = $sectionDiskPath;
        $lastPartIndex = count($parts) - 1;
        $lastAddedIndex = null;
        foreach ($parts as $index => $part) {
            if ($accum === '') {
                $accum = $part;
            } else {
                $accum = $accum . '/' . $part;
            }

            $isLast = $index === $lastPartIndex;
            $label = $this->resolveStorageSuffixBreadcrumbLabel(
                $slug,
                $accum,
                $isLast,
                $terminalLabel
            );
            if ($label === null) {
                if ($isLast) {
                    if ($lastAddedIndex !== null) {
                        $crumbs[$lastAddedIndex]['current'] = true;
                    } else {
                        $lastCrumbIndex = count($crumbs) - 1;
                        $crumbs[$lastCrumbIndex]['current'] = true;
                    }
                }

                continue;
            }

            $isFile = str_contains($part, '.');
            $icon = 'folder';
            if ($isFile) {
                $icon = 'file';
            }

            $crumbs[] = [
                'label' => $label,
                'route' => 'vault_disk_node_show',
                'route_params' => [
                    'slug' => $slug,
                    'nodePath' => $accum,
                ],
                'current' => false,
                'tree_icon' => $icon,
                'tree_icon_class' => 'text-zinc-500',
            ];
            $lastAddedIndex = count($crumbs) - 1;
            if ($isLast) {
                $crumbs[$lastAddedIndex]['current'] = true;
            }
        }

        return $crumbs;
    }

    private function resolveStorageSuffixBreadcrumbLabel(
        string $vaultSlug,
        string $diskPath,
        bool $isLast,
        string $terminalLabel
    ): ?string {
        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $diskPath);
        if ($diskNode === null) {
            return null;
        }
        if (!isset($diskNode['properties']) || !is_array($diskNode['properties'])) {
            return null;
        }

        $acmsName = $this->acmsManifestPropertyBridge->stringProperty($diskNode['properties'], 'acms-name');
        if ($acmsName !== '') {
            return $acmsName;
        }

        if ($isLast && $terminalLabel !== '') {
            return $terminalLabel;
        }

        return null;
    }

    private function resolveLabelForDiskPath(string $vaultSlug, string $diskPath, string $fallback): string
    {
        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $diskPath);
        if ($diskNode !== null && isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $acmsName = $this->acmsManifestPropertyBridge->stringProperty($diskNode['properties'], 'acms-name');
            if ($acmsName !== '') {
                return $acmsName;
            }
        }

        $sectionPath = VaultNodeStorage::splitFolderDiskPath($diskPath)['node_disk_path'];
        $sectionTypeId = $this->resolveTypeIdForDiskPath($vaultSlug, $sectionPath, '');
        $relative = $this->relativePathFromSection($sectionPath, $diskPath);
        if ($relative !== '' && $sectionTypeId !== '') {
            $slotName = $this->resolveStorageSlotName($sectionTypeId, $vaultSlug, $relative);
            if ($slotName !== '') {
                return $slotName;
            }
        }

        if ($fallback === VaultNodeStorage::DIR_NAME
            || $fallback === VaultNodeStorage::PREVIOUS_DIR_NAME
            || $fallback === VaultNodeStorage::FLEX_DIR_NAME) {
            return 'Память';
        }

        return $fallback;
    }

    private function resolveTypeIdForDiskPath(string $vaultSlug, string $diskPath, string $fallback): string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '') {
            return $fallback;
        }

        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $diskPath);
        if ($diskNode === null || !isset($diskNode['properties']) || !is_array($diskNode['properties'])) {
            return $fallback;
        }

        $typeId = $this->acmsManifestPropertyBridge->stringProperty($diskNode['properties'], 'acms-type');
        if ($typeId === '') {
            return $fallback;
        }

        $canonical = $this->typeSchemaRegistry->normalizeTypeId($typeId);
        if ($canonical !== '') {
            return $canonical;
        }

        return $typeId;
    }

    private function resolveStorageSlotName(string $typeId, string $vaultSlug, string $relativePath): string
    {
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '') {
            return '';
        }

        $slots = $this->typeSchemaRegistry->listStorageSlotsForNodeType($typeId, $vaultSlug);
        foreach ($slots as $slot) {
            if (isset($slot['single_file']) && $slot['single_file'] === true) {
                continue;
            }
            $displayPath = '';
            if (isset($slot['display_path']) && is_string($slot['display_path'])) {
                $displayPath = trim($slot['display_path'], '/');
            }
            if ($displayPath === '') {
                continue;
            }
            if ($relativePath !== $displayPath && !str_starts_with($relativePath, $displayPath . '/')) {
                continue;
            }
            if (isset($slot['name']) && is_string($slot['name']) && $slot['name'] !== '') {
                return $slot['name'];
            }
        }

        return '';
    }

    private function relativePathFromSection(string $sectionPath, string $diskPath): string
    {
        $sectionPath = trim(str_replace('\\', '/', $sectionPath), '/');
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($sectionPath === '') {
            return $diskPath;
        }
        $prefix = $sectionPath . '/';
        if (!str_starts_with($diskPath, $prefix)) {
            return '';
        }

        return substr($diskPath, strlen($prefix));
    }

    /**
     * @param array<string, mixed> $vault
     */
    private function vaultSlug(array $vault): string
    {
        if (isset($vault['slug']) && is_string($vault['slug'])) {
            return $vault['slug'];
        }

        return '';
    }

    private function buildVaultRootCrumb(array $vault, bool $current): array
    {
        $slug = '';
        if (isset($vault['slug']) && is_string($vault['slug'])) {
            $slug = $vault['slug'];
        }
        $name = $slug;
        if (isset($vault['name']) && is_string($vault['name']) && $vault['name'] !== '') {
            $name = $vault['name'];
        }

        return [
            [
                'label' => $name,
                'route' => 'vault_show',
                'route_params' => ['slug' => $slug],
                'current' => $current,
                'tree_icon' => 'root',
                'tree_icon_class' => 'text-zinc-500',
            ],
        ];
    }
}
