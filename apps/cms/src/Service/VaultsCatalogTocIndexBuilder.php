<?php

namespace App\Service;

class VaultsCatalogTocIndexBuilder
{
    public const INDEX_RELATIVE_PATH = 'index.md';

    public const CSRF_TOKEN_ID = 'vaults_toc_index_build';

    private string $vaultsDir;

    private VaultService $vaultService;

    private VaultStoragesSectionsCatalogService $vaultStoragesSectionsCatalogService;

    private VaultTocIndexHubTypesSectionBuilder $hubTypesSectionBuilder;

    private TypeSchemaRegistry $typeSchemaRegistry;

    public function __construct(
        string $vaultsDir,
        VaultService $vaultService,
        VaultStoragesSectionsCatalogService $vaultStoragesSectionsCatalogService,
        VaultTocIndexHubTypesSectionBuilder $hubTypesSectionBuilder,
        TypeSchemaRegistry $typeSchemaRegistry
    ) {
        $this->vaultsDir = rtrim($vaultsDir, '/');
        $this->vaultService = $vaultService;
        $this->vaultStoragesSectionsCatalogService = $vaultStoragesSectionsCatalogService;
        $this->hubTypesSectionBuilder = $hubTypesSectionBuilder;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
    }

    public function indexExists(): bool
    {
        return $this->resolveReadableIndexAbsolutePath() !== null;
    }

    public function readIndexBody(): string
    {
        $absolute = $this->resolveReadableIndexAbsolutePath();
        if ($absolute === null) {
            return '';
        }

        $content = file_get_contents($absolute);
        if (!is_string($content)) {
            return '';
        }

        return $content;
    }

    /**
     * @return string путь INDEX.md относительно каталога vaults/
     */
    public function writeIndex(): string
    {
        $absolute = $this->resolveIndexAbsolutePath();
        if ($absolute === null) {
            throw new \RuntimeException('Каталог vaults недоступен.');
        }

        $markdown = $this->buildIndexMarkdown();
        $this->vaultService->writeFileAtomicPublic($absolute, $markdown);

        return self::INDEX_RELATIVE_PATH;
    }

    public function buildIndexMarkdown(): string
    {
        $lines = [];
        $lines[] = '# Индекс каталога хранилищ';
        $lines[] = '';
        $lines[] = '## Хранилища';
        $lines[] = '';
        $lines[] = '| ID | Slug | Название | Описание | Расположение |';
        $lines[] = '| --- | --- | --- | --- | --- |';

        $vaults = $this->vaultService->listForDisplay();
        if (count($vaults) === 0) {
            $lines[] = '| — | — | — | — | Нет хранилищ |';
        } else {
            $i = 0;
            for ($i = 0; $i < count($vaults); $i = $i + 1) {
                $vault = $vaults[$i];
                $location = 'локально';
                if (isset($vault['location']) && $vault['location'] === 'server') {
                    $location = 'сервер';
                }

                $slug = '';
                if (isset($vault['slug']) && is_string($vault['slug'])) {
                    $slug = $vault['slug'];
                }

                $name = '';
                if (isset($vault['name']) && is_string($vault['name'])) {
                    $name = $vault['name'];
                }

                $description = '';
                if (isset($vault['description']) && is_string($vault['description'])) {
                    $description = $vault['description'];
                }

                $acmsId = 0;
                if (isset($vault['acms_id'])) {
                    $acmsId = (int) $vault['acms_id'];
                }

                $lines[] = '| '
                    . $this->escapeTableCell(VaultTocIndexPreamble::acmsIdTableCell($acmsId)) . ' | '
                    . $this->escapeTableCell($slug) . ' | '
                    . $this->escapeTableCell($name) . ' | '
                    . $this->escapeTableCell($description) . ' | '
                    . $this->escapeTableCell($location) . ' |';
            }
        }

        $lines[] = '';
        $lines[] = '## Секции по хранилищам';
        $lines[] = '';

        $catalogGroups = $this->vaultStoragesSectionsCatalogService->buildGroupedByVault();
        if (count($catalogGroups) === 0) {
            $lines[] = '_Нет хранилищ._';
            $lines[] = '';
        } else {
            $g = 0;
            for ($g = 0; $g < count($catalogGroups); $g = $g + 1) {
                $group = $catalogGroups[$g];
                if (!is_array($group)) {
                    continue;
                }

                $vaultSlug = '';
                if (isset($group['vault_slug']) && is_string($group['vault_slug'])) {
                    $vaultSlug = trim($group['vault_slug']);
                }

                $vaultName = $vaultSlug;
                if (isset($group['vault_name']) && is_string($group['vault_name'])) {
                    $nameTrim = trim($group['vault_name']);
                    if ($nameTrim !== '') {
                        $vaultName = $nameTrim;
                    }
                }

                $heading = $vaultName;
                if ($vaultSlug !== '') {
                    $heading = $vaultName . ' (`' . $vaultSlug . '`)';
                }
                $lines[] = '### ' . $heading;
                $lines[] = '';

                $sections = [];
                if (isset($group['sections']) && is_array($group['sections'])) {
                    $sections = $group['sections'];
                }

                if (count($sections) === 0) {
                    $lines[] = '_Нет секций в корне хабов._';
                    $lines[] = '';
                    continue;
                }

                $lines[] = '| ID | Тип | Путь | Название |';
                $lines[] = '| --- | --- | --- | --- |';

                $s = 0;
                for ($s = 0; $s < count($sections); $s = $s + 1) {
                    $section = $sections[$s];
                    if (!is_array($section)) {
                        continue;
                    }

                    $diskPath = '';
                    if (isset($section['disk_path']) && is_string($section['disk_path'])) {
                        $diskPath = trim(str_replace('\\', '/', $section['disk_path']), '/');
                    }

                    $sectionName = $diskPath;
                    if (isset($section['name']) && is_string($section['name'])) {
                        $sectionNameTrim = trim($section['name']);
                        if ($sectionNameTrim !== '') {
                            $sectionName = $sectionNameTrim;
                        }
                    }

                    $typeLabel = '';
                    if (isset($section['type_label']) && is_string($section['type_label'])) {
                        $typeLabel = trim($section['type_label']);
                    }
                    if ($typeLabel === '' && isset($section['type_id']) && is_string($section['type_id'])) {
                        $typeId = trim($section['type_id']);
                        if ($typeId !== '') {
                            $typeLabel = $this->typeSchemaRegistry->publicTypeId($typeId);
                            if ($typeLabel === '') {
                                $typeLabel = $typeId;
                            }
                        }
                    }

                    $acmsId = 0;
                    if (isset($section['acms_id'])) {
                        $acmsId = (int) $section['acms_id'];
                    }

                    $lines[] = '| '
                        . $this->escapeTableCell(VaultTocIndexPreamble::acmsIdTableCell($acmsId)) . ' | '
                        . $this->escapeTableCell($typeLabel) . ' | '
                        . $this->escapeTableCell($diskPath) . ' | '
                        . $this->escapeTableCell($sectionName) . ' |';
                }

                $lines[] = '';
            }
        }

        foreach ($this->hubTypesSectionBuilder->buildGroupedSectionLines('') as $sectionLine) {
            $lines[] = $sectionLine;
        }

        return implode("\n", $lines);
    }

    public function resolveIndexAbsolutePath(): ?string
    {
        if ($this->vaultsDir === '') {
            return null;
        }

        return $this->vaultsDir . '/' . self::INDEX_RELATIVE_PATH;
    }

    private function resolveReadableIndexAbsolutePath(): ?string
    {
        if ($this->vaultsDir === '') {
            return null;
        }

        return VaultRootServiceFilename::resolveExistingFilePath($this->vaultsDir, self::INDEX_RELATIVE_PATH);
    }

    private function escapeTableCell(string $value): string
    {
        $value = str_replace("\r", '', $value);
        $value = str_replace('|', '\\|', $value);
        $value = str_replace("\n", ' ', $value);

        return trim($value);
    }
}