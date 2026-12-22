<?php

namespace App\Service;

use Symfony\Component\Finder\Finder;

class VaultStorageTocIndexBuilder
{
    public const INDEX_RELATIVE_PATH = 'index.md';

    private VaultService $vaultService;

    private VaultNodeScanner $vaultNodeScanner;

    private NodeDiskManifestRegistry $nodeDiskManifestRegistry;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private VaultManifestReader $manifestReader;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private VaultTocIndexHubTypesSectionBuilder $hubTypesSectionBuilder;

    public function __construct(
        VaultService $vaultService,
        VaultNodeScanner $vaultNodeScanner,
        NodeDiskManifestRegistry $nodeDiskManifestRegistry,
        TypeSchemaRegistry $typeSchemaRegistry,
        VaultManifestReader $manifestReader,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        VaultTocIndexHubTypesSectionBuilder $hubTypesSectionBuilder
    ) {
        $this->vaultService = $vaultService;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->nodeDiskManifestRegistry = $nodeDiskManifestRegistry;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->manifestReader = $manifestReader;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->hubTypesSectionBuilder = $hubTypesSectionBuilder;
    }

    /**
     * @return string относительный путь INDEX.md от корня vault
     */
    public function writeIndex(string $vaultSlug): string
    {
        $absolute = $this->resolveIndexAbsolutePath($vaultSlug);
        if ($absolute === null) {
            throw new \RuntimeException('Хранилище не найдено.');
        }

        $markdown = $this->buildIndexMarkdown($vaultSlug);
        $this->vaultService->writeFileAtomicPublic($absolute, $markdown);

        return self::INDEX_RELATIVE_PATH;
    }

    public function buildIndexMarkdown(string $vaultSlug): string
    {
        $rows = $this->collectRows($vaultSlug);
        $manifestBody = $this->resolveVaultRootManifestBody($vaultSlug);
        $typeId = $this->resolveVaultRootTypeId($vaultSlug);
        $briefHeading = $this->typeSchemaRegistry->resolveManifestBodyLabel($typeId, $vaultSlug);
        $lines = VaultTocIndexPreamble::introLines($manifestBody, $briefHeading);
        $lines[] = '## Индекс оглавлений содержимого хранилища';
        $lines[] = '';
        $lines[] = '| ID | Тип | Путь | Название | Описание |';
        $lines[] = '| --- | --- | --- | --- | --- |';

        $i = 0;
        for ($i = 0; $i < count($rows); $i = $i + 1) {
            $row = $rows[$i];
            $lines[] = '| '
                . $this->escapeTableCell(VaultTocIndexPreamble::acmsIdTableCell($row['acms_id'])) . ' | '
                . $this->escapeTableCell($row['type']) . ' | '
                . $this->escapeTableCell($row['path']) . ' | '
                . $this->escapeTableCell($row['name']) . ' | '
                . $this->escapeTableCell($row['description']) . ' |';
        }

        if (count($rows) === 0) {
            $lines[] = '| — | — | — | — | Нет файлов |';
        }

        $lines[] = '';

        foreach ($this->hubTypesSectionBuilder->buildGroupedSectionLines($vaultSlug) as $sectionLine) {
            $lines[] = $sectionLine;
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<array{acms_id: int, type: string, path: string, name: string, description: string}>
     */
    private function collectRows(string $vaultSlug): array
    {
        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            return [];
        }

        /** @var array<string, array{acms_id: int, type: string, path: string, name: string, description: string}> $byPath */
        $byPath = [];

        $finder = new Finder();
        $finder->files()->in($base)->sortByName();

        foreach ($finder as $file) {
            $filename = $file->getFilename();
            if (!$this->nodeDiskManifestRegistry->isNodeManifestFilename($filename)) {
                continue;
            }
            if ($this->isIndexOutputFile($filename)) {
                continue;
            }

            $fullPath = $file->getRealPath();
            if ($fullPath === false) {
                continue;
            }

            $relativeToVault = $this->relativePath($base, $fullPath);
            if ($relativeToVault === null) {
                continue;
            }
            if (VaultNodeStorage::relativePathCrossesOmittedLegacyStorageContainer($relativeToVault, false)) {
                continue;
            }

            $row = $this->buildRowForManifestFile($vaultSlug, $relativeToVault, $filename, $fullPath);
            if ($row === null) {
                continue;
            }

            $byPath[$row['path']] = $row;
        }

        $rootFinder = new Finder();
        $rootFinder->files()->in($base)->depth('== 0')->sortByName();

        foreach ($rootFinder as $file) {
            $filename = $file->getFilename();
            if ($this->isIndexOutputFile($filename)) {
                continue;
            }
            if ($this->nodeDiskManifestRegistry->isNodeManifestFilename($filename)) {
                continue;
            }

            $fullPath = $file->getRealPath();
            if ($fullPath === false) {
                continue;
            }

            $relativeToVault = $this->relativePath($base, $fullPath);
            if ($relativeToVault === null) {
                continue;
            }
            if (VaultNodeStorage::relativePathCrossesOmittedLegacyStorageContainer($relativeToVault, false)) {
                continue;
            }

            if (isset($byPath[$relativeToVault])) {
                continue;
            }

            $meta = $this->resolveFileMeta($fullPath);
            $typeLabel = '-';
            $typeId = $this->vaultNodeScanner->resolveRootCreatableFileTypeId($filename, $vaultSlug);
            if ($typeId !== '') {
                $typeDef = $this->typeSchemaRegistry->resolveType($typeId, $vaultSlug);
                if (is_array($typeDef) && isset($typeDef['name']) && is_string($typeDef['name']) && trim($typeDef['name']) !== '') {
                    $typeLabel = trim($typeDef['name']);
                }
            }

            $byPath[$relativeToVault] = [
                'acms_id' => $meta['acms_id'],
                'type' => $typeLabel,
                'path' => VaultTocIndexDisplayPath::withVaultPrefix($vaultSlug, $relativeToVault),
                'name' => $meta['name'],
                'description' => $meta['description'],
            ];
        }

        $rows = array_values($byPath);
        usort($rows, function (array $a, array $b): int {
            return strcmp($a['path'], $b['path']);
        });

        return $rows;
    }

    /**
     * @return array{acms_id: int, type: string, path: string, name: string, description: string}|null
     */
    private function buildRowForManifestFile(
        string $vaultSlug,
        string $relativeToVault,
        string $filename,
        string $fullPath
    ): ?array {
        $diskPath = $this->nodeDiskManifestRegistry->diskPathForRelativeFile($relativeToVault, $filename);

        $typeId = '';
        $parsed = $this->manifestReader->parseFile($fullPath);
        if ($parsed !== null && isset($parsed['properties']) && is_array($parsed['properties'])) {
            $rawTypeId = $this->acmsManifestPropertyBridge->stringProperty($parsed['properties'], 'acms-type');
            if ($rawTypeId !== '') {
                $canonical = $this->typeSchemaRegistry->normalizeTypeId($rawTypeId);
                if ($canonical !== '') {
                    $typeId = $canonical;
                } else {
                    $typeId = $rawTypeId;
                }
            }
        }

        if ($typeId === '' && $diskPath !== '' && !str_contains($relativeToVault, '/')) {
            $typeId = $this->vaultNodeScanner->resolveRootCreatableFileTypeId($filename, $vaultSlug);
        }

        $name = basename($relativeToVault);
        $acmsId = 0;
        if ($parsed !== null) {
            $properties = $parsed['properties'];
            $acmsId = $this->acmsManifestPropertyBridge->intProperty($properties, 'acms-id');
            $acmsName = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name');
            if ($acmsName !== '') {
                $name = $acmsName;
            }
        }

        $description = '';
        if ($diskPath !== '' && $this->nodeDiskManifestRegistry->isHubSectionManifestFilename($filename)) {
            $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $diskPath);
            if ($diskNode !== null) {
                if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
                    if ($acmsId <= 0) {
                        $acmsId = $this->acmsManifestPropertyBridge->intProperty($diskNode['properties'], 'acms-id');
                    }
                    $description = $this->acmsManifestPropertyBridge->stringProperty(
                        $diskNode['properties'],
                        'acms-description'
                    );
                }
                if ($description === '' && isset($diskNode['body']) && is_string($diskNode['body'])) {
                    $description = $this->firstLine($diskNode['body']);
                }
            }
        } else {
            $meta = $this->resolveFileMeta($fullPath);
            $name = $meta['name'];
            $description = $meta['description'];
        }

        $displayPath = $relativeToVault;
        if ($this->nodeDiskManifestRegistry->isHubSectionManifestFilename($filename) && $diskPath !== '') {
            $displayPath = $diskPath . '/' . $filename;
        }

        $rawPublicTypeId = '';
        if (is_array($parsed) && isset($parsed['properties']) && is_array($parsed['properties'])) {
            $rawPublicTypeId = $this->acmsManifestPropertyBridge->stringProperty($parsed['properties'], 'acms-type');
        }
        if ($typeId === 'sections/root/vault' || $rawPublicTypeId === 'acms.root.vault') {
            return null;
        }

        $typeLabel = $typeId;
        if ($typeId !== '') {
            $typeDef = $this->typeSchemaRegistry->resolveType($typeId, $vaultSlug);
            if (is_array($typeDef) && isset($typeDef['name']) && is_string($typeDef['name']) && trim($typeDef['name']) !== '') {
                $typeLabel = trim($typeDef['name']);
            }
        }

        return [
            'acms_id' => $acmsId,
            'type' => $typeLabel,
            'path' => VaultTocIndexDisplayPath::withVaultPrefix($vaultSlug, $displayPath),
            'name' => $name,
            'description' => $description,
        ];
    }

    /**
     * @return array{acms_id: int, name: string, description: string}
     */
    private function resolveFileMeta(string $absoluteFile): array
    {
        $name = basename($absoluteFile);
        $description = '';
        $acmsId = 0;

        $parsed = $this->manifestReader->parseFile($absoluteFile);
        if ($parsed !== null) {
            $properties = $parsed['properties'];
            $body = $parsed['body'];
            $acmsId = $this->acmsManifestPropertyBridge->intProperty($properties, 'acms-id');
            $acmsName = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name');
            if ($acmsName !== '') {
                $name = $acmsName;
            }
            $acmsDescription = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-description');
            if ($acmsDescription !== '') {
                $description = $acmsDescription;
            } elseif ($body !== '') {
                $description = $this->firstLine($body);
            }
        }

        return [
            'acms_id' => $acmsId,
            'name' => $name,
            'description' => $description,
        ];
    }

    private function isIndexOutputFile(string $filename): bool
    {
        if (VaultRootServiceFilename::canonicalize($filename) === self::INDEX_RELATIVE_PATH) {
            return true;
        }
        if ($filename === 'VAULT-MAP.md') {
            return true;
        }

        return false;
    }

    private function relativePath(string $base, string $absolute): ?string
    {
        $baseReal = realpath($base);
        $fileReal = realpath($absolute);
        if ($baseReal === false || $fileReal === false) {
            return null;
        }

        if (!str_starts_with($fileReal, $baseReal . DIRECTORY_SEPARATOR) && $fileReal !== $baseReal) {
            return null;
        }

        if ($fileReal === $baseReal) {
            return '';
        }

        $relative = substr($fileReal, strlen($baseReal) + 1);
        $relative = str_replace('\\', '/', $relative);

        return $relative;
    }

    private function resolveVaultRootManifestBody(string $vaultSlug): string
    {
        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, '');
        if ($diskNode === null) {
            return '';
        }

        $body = '';
        if (isset($diskNode['body']) && is_string($diskNode['body'])) {
            $body = $diskNode['body'];
        }

        return trim($body);
    }

    private function resolveVaultRootTypeId(string $vaultSlug): string
    {
        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, '');
        if ($diskNode === null) {
            return '';
        }

        if (!isset($diskNode['properties']) || !is_array($diskNode['properties'])) {
            return '';
        }

        return $this->acmsManifestPropertyBridge->stringProperty($diskNode['properties'], 'acms-type');
    }

    private function resolveIndexAbsolutePath(string $vaultSlug): ?string
    {
        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            return null;
        }

        return $base . '/' . self::INDEX_RELATIVE_PATH;
    }

    private function escapeTableCell(string $value): string
    {
        $value = str_replace("\r", '', $value);
        $value = str_replace('|', '\\|', $value);
        $value = str_replace("\n", ' ', $value);

        return trim($value);
    }

    private function firstLine(string $body): string
    {
        $parts = explode("\n", str_replace("\r", '', $body));
        if (count($parts) === 0) {
            return '';
        }

        return trim($parts[0]);
    }
}