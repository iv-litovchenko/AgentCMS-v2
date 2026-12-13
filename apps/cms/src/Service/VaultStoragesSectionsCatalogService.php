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
                );

                $filterParts[] = $sectionName;
                $filterParts[] = $diskPath;
                $filterParts[] = $typeId;
                $filterParts[] = $typeLabel;

                $rows[] = [
                    'disk_path' => $diskPath,
                    'name' => $sectionName,
                    'type_id' => $typeId,
                    'filter_text' => $rowFilter,
                ];
            }

            usort($rows, function (array $a, array $b): int {
                return strnatcasecmp($a['name'], $b['name']);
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