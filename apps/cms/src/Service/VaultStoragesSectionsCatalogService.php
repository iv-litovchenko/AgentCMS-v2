<?php

namespace App\Service;

class VaultStoragesSectionsCatalogService
{
    private VaultService $vaultService;

    private VaultNodeScanner $vaultNodeScanner;

    private TypeSchemaRegistry $typeSchemaRegistry;

    public function __construct(
        VaultService $vaultService,
        VaultNodeScanner $vaultNodeScanner,
        TypeSchemaRegistry $typeSchemaRegistry
    ) {
        $this->vaultService = $vaultService;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
    }

    /**
     * Секции hub по всем хранилищам для каталога на главной.
     *
     * @return list<array{
     *     vault_slug: string,
     *     vault_name: string,
     *     vault_filter: string,
     *     sections: list<array{
     *         disk_path: string,
     *         name: string,
     *         type_id: string,
     *         filter_text: string
     *     }>
     * }>
     */
    public function buildGroupedByVault(): array
    {
        $vaults = $this->vaultService->listForDisplay();
        $groups = [];

        foreach ($vaults as $vault) {
            if (!is_array($vault)) {
                continue;
            }

            $slug = '';
            if (isset($vault['slug']) && is_string($vault['slug'])) {
                $slug = trim($vault['slug']);
            }
            if ($slug === '') {
                continue;
            }

            $vaultName = $slug;
            if (isset($vault['name']) && is_string($vault['name'])) {
                $nameTrim = trim($vault['name']);
                if ($nameTrim !== '') {
                    $vaultName = $nameTrim;
                }
            }

            $vaultDescription = '';
            if (isset($vault['description']) && is_string($vault['description'])) {
                $vaultDescription = trim($vault['description']);
            }

            $rawSections = $this->vaultNodeScanner->listHubZoneDiskSections($slug, '', true);
            $rows = [];
            $filterParts = [$vaultName, $slug, $vaultDescription];

            foreach ($rawSections as $section) {
                if (!is_array($section)) {
                    continue;
                }

                $diskPath = '';
                if (isset($section['disk_path']) && is_string($section['disk_path'])) {
                    $diskPath = trim(str_replace('\\', '/', $section['disk_path']), '/');
                }
                if ($diskPath === '') {
                    continue;
                }

                $sectionName = $diskPath;
                if (isset($section['name']) && is_string($section['name'])) {
                    $sectionNameTrim = trim($section['name']);
                    if ($sectionNameTrim !== '') {
                        $sectionName = $sectionNameTrim;
                    }
                }

                $typeId = '';
                if (isset($section['type_id']) && is_string($section['type_id'])) {
                    $typeId = trim($section['type_id']);
                }

                $typeLabel = $typeId;
                if ($typeId !== '') {
                    $typeDef = $this->typeSchemaRegistry->resolveType($typeId, $slug);
                    if (is_array($typeDef) && isset($typeDef['name']) && is_string($typeDef['name'])) {
                        $defName = trim($typeDef['name']);
                        if ($defName !== '') {
                            $typeLabel = $defName;
                        }
                    }
                }

                $sectionDescription = '';
                if (isset($section['description']) && is_string($section['description'])) {
                    $sectionDescription = trim($section['description']);
                }

                $acmsId = 0;
                if (isset($section['acms_id']) && is_int($section['acms_id'])) {
                    $acmsId = $section['acms_id'];
                }

                $acmsStatus = '';
                if (isset($section['acms_status']) && is_string($section['acms_status'])) {
                    $acmsStatus = trim($section['acms_status']);
                }

                $acmsCategory = '';
                if (isset($section['acms_category']) && is_string($section['acms_category'])) {
                    $acmsCategory = trim($section['acms_category']);
                }

                $treeIcon = 'folder';
                if (isset($section['tree_icon']) && is_string($section['tree_icon'])) {
                    $iconTrim = trim($section['tree_icon']);
                    if ($iconTrim !== '') {
                        $treeIcon = $iconTrim;
                    }
                }

                $treeIconClass = 'text-zinc-500';
                if (isset($section['tree_icon_class']) && is_string($section['tree_icon_class'])) {
                    $classTrim = trim($section['tree_icon_class']);
                    if ($classTrim !== '') {
                        $treeIconClass = $classTrim;
                    }
                }

                $allowsSectionChildren = false;
                if (isset($section['allows_section_children']) && $section['allows_section_children'] === true) {
                    $allowsSectionChildren = true;
                }

                $hubDisplayRank = 100;
                if (isset($section['hub_display_rank']) && is_int($section['hub_display_rank'])) {
                    $hubDisplayRank = $section['hub_display_rank'];
                } elseif (isset($section['hub_display_rank'])) {
                    $hubDisplayRank = (int) $section['hub_display_rank'];
                }

                $hubZoneTreeSort = 100;
                if (isset($section['hub_zone_tree_sort']) && is_int($section['hub_zone_tree_sort'])) {
                    $hubZoneTreeSort = $section['hub_zone_tree_sort'];
                } elseif (isset($section['hub_zone_tree_sort'])) {
                    $hubZoneTreeSort = (int) $section['hub_zone_tree_sort'];
                } elseif ($typeId !== '') {
                    $hubZoneTreeSort = $this->typeSchemaRegistry->hubZoneTreeSortForSectionType($typeId, $slug);
                }

                $rowFilter = strtolower(
                    $sectionName
                    . ' '
                    . $diskPath
                    . ' '
                    . $typeId
                    . ' '
                    . $typeLabel
                    . ' '
                    . $sectionDescription
                    . ' '
                    . (string) $acmsId
                );

                $filterParts[] = $sectionName;
                $filterParts[] = $diskPath;
                $filterParts[] = $typeId;
                $filterParts[] = $typeLabel;
                if ($acmsId > 0) {
                    $filterParts[] = (string) $acmsId;
                }

                $rows[] = [
                    'disk_path' => $diskPath,
                    'name' => $sectionName,
                    'type_id' => $typeId,
                    'type_label' => $typeLabel,
                    'acms_id' => $acmsId,
                    'acms_status' => $acmsStatus,
                    'acms_category' => $acmsCategory,
                    'tree_icon' => $treeIcon,
                    'tree_icon_class' => $treeIconClass,
                    'allows_section_children' => $allowsSectionChildren,
                    'hub_display_rank' => $hubDisplayRank,
                    'hub_zone_tree_sort' => $hubZoneTreeSort,
                    'filter_text' => $rowFilter,
                ];
            }

            usort($rows, function (array $a, array $b): int {
                return $this->typeSchemaRegistry->compareHubTreeDiskInstanceItems($a, $b);
            });

            $vaultFilter = strtolower(implode(' ', $filterParts));

            $groups[] = [
                'vault_slug' => $slug,
                'vault_name' => $vaultName,
                'vault_filter' => $vaultFilter,
                'sections' => $rows,
            ];
        }

        return $groups;
    }
}