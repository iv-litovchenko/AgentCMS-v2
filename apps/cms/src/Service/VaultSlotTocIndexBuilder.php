<?php

namespace App\Service;

use Symfony\Component\Finder\Finder;

class VaultSlotTocIndexBuilder
{
    public const INDEX_RELATIVE_PATH = 'index.md';

    private VaultService $vaultService;

    private VaultNodeScanner $vaultNodeScanner;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private VaultManifestReader $manifestReader;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    public function __construct(
        VaultService $vaultService,
        VaultNodeScanner $vaultNodeScanner,
        TypeSchemaRegistry $typeSchemaRegistry,
        VaultManifestReader $manifestReader,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge
    ) {
        $this->vaultService = $vaultService;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->manifestReader = $manifestReader;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
    }

    public function indexExists(string $vaultSlug, string $nodeDiskPath): bool
    {
        $absolute = $this->resolveIndexAbsolutePath($vaultSlug, $nodeDiskPath);
        if ($absolute === null) {
            return false;
        }

        return is_file($absolute);
    }

  /**
   * @return string относительный путь index.md от корня vault
   */
    public function writeIndex(string $vaultSlug, string $nodeDiskPath, string $typeId): string
    {
        $absolute = $this->resolveIndexAbsolutePath($vaultSlug, $nodeDiskPath);
        if ($absolute === null) {
            throw new \RuntimeException('Узел не найден.');
        }

        $markdown = $this->buildIndexMarkdown($vaultSlug, $nodeDiskPath, $typeId);
        $this->vaultService->writeFileAtomicPublic($absolute, $markdown);

        $diskPath = $nodeDiskPath;
        if ($diskPath !== '') {
            $diskPath = $diskPath . '/' . self::INDEX_RELATIVE_PATH;
        } else {
            $diskPath = self::INDEX_RELATIVE_PATH;
        }

        return $diskPath;
    }

    /**
     * @return list<array{acms_id: int, slot: string, path: string, name: string, description: string, name_check: string, description_check: string, size: string, lines: string, comments: string, content_type_id: string, sidecar_path: string, sidecar_name: string}>
     */
    public function collectRowsForNode(string $vaultSlug, string $nodeDiskPath, string $typeId): array
    {
        return $this->collectRows($vaultSlug, $nodeDiskPath, $typeId);
    }

    public function buildIndexMarkdown(string $vaultSlug, string $nodeDiskPath, string $typeId): string
    {
        $rows = $this->collectRows($vaultSlug, $nodeDiskPath, $typeId);
        $manifestBody = $this->resolveNodeManifestBody($vaultSlug, $nodeDiskPath);
        $briefHeading = $this->typeSchemaRegistry->resolveManifestBodyLabel($typeId, $vaultSlug);
        $lines = VaultTocIndexPreamble::introLines($manifestBody, $briefHeading);
        $lines[] = '## Индекс оглавлений содержимого слотов';
        $lines[] = '';

        $lines[] = '| ID | Слот | Путь | Название | Проверка названия | Описание | Проверка описания | Размер файла | Кол-во строк | Кол-во комментариев | Сайдкар | Название сайдкара |';
        $lines[] = '| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |';

        $i = 0;
        for ($i = 0; $i < count($rows); $i = $i + 1) {
            $row = $rows[$i];
            $lines[] = '| '
                . $this->escapeTableCell(VaultTocIndexPreamble::acmsIdTableCell($row['acms_id'])) . ' | '
                . $this->escapeTableCell($row['slot']) . ' | '
                . $this->escapeTableCell($row['path']) . ' | '
                . $this->escapeTableCell($row['name']) . ' | '
                . $this->escapeTableCell($row['name_check']) . ' | '
                . $this->escapeTableCell($row['description']) . ' | '
                . $this->escapeTableCell($row['description_check']) . ' | '
                . $this->escapeTableCell($row['size']) . ' | '
                . $this->escapeTableCell($row['lines']) . ' | '
                . $this->escapeTableCell($row['comments']) . ' | '
                . $this->escapeTableCell($row['sidecar_path']) . ' | '
                . $this->escapeTableCell($row['sidecar_name']) . ' |';
        }

        if (count($rows) === 0) {
            $lines[] = '| — | — | — | — | — | Нет файлов в слотах | — | — | — | — | — | — |';
        }

        $lines[] = '';

        foreach ($this->buildContentTypesCatalogLines($vaultSlug, $typeId, $rows) as $catalogLine) {
            $lines[] = $catalogLine;
        }
        foreach ($this->buildSlotsCatalogLines($vaultSlug, $typeId) as $catalogLine) {
            $lines[] = $catalogLine;
        }
        foreach ($this->buildAcmsStatusCatalogLines($vaultSlug) as $catalogLine) {
            $lines[] = $catalogLine;
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function buildAcmsStatusCatalogLines(string $vaultSlug): array
    {
        $lines = [];
        $lines[] = '## Описание статусов записей';
        $lines[] = '';

        $def = $this->typeSchemaRegistry->resolveType('statuses/catalog', $vaultSlug);
        if (is_array($def)) {
            if (isset($def['description']) && is_string($def['description'])) {
                $description = trim($def['description']);
                if ($description !== '') {
                    $lines[] = $description;
                    $lines[] = '';
                }
            }
        }

        $typeIdLabel = $this->typeSchemaRegistry->publicTypeId('statuses/catalog');
        $defaultStatus = $this->typeSchemaRegistry->defaultAcmsStatus($vaultSlug);
        $lines[] = 'Справочник: `' . $typeIdLabel . '`, по умолчанию: `' . $defaultStatus . '`.';
        $lines[] = '';

        $choices = $this->typeSchemaRegistry->listAcmsStatusChoices($vaultSlug);
        if (count($choices) === 0) {
            $lines[] = '_Каталог статусов пуст._';
            $lines[] = '';

            return $lines;
        }

        $lines[] = '| Ключ | Название |';
        $lines[] = '| --- | --- |';

        $i = 0;
        for ($i = 0; $i < count($choices); $i = $i + 1) {
            $choice = $choices[$i];
            if (!is_array($choice)) {
                continue;
            }

            $key = '';
            if (isset($choice['key']) && is_string($choice['key'])) {
                $key = trim($choice['key']);
            }

            $name = '';
            if (isset($choice['name']) && is_string($choice['name'])) {
                $name = trim($choice['name']);
            }
            if ($key === '') {
                continue;
            }
            if ($name === '') {
                $name = $key;
            }

            $lines[] = '| '
                . $this->escapeTableCell($key) . ' | '
                . $this->escapeTableCell($name) . ' |';
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function buildSlotsCatalogLines(string $vaultSlug, string $typeId): array
    {
        $lines = [];
        $lines[] = '## Список типов слотов';
        $lines[] = '';

        $slots = $this->typeSchemaRegistry->listStorageSlotsForNodeType($typeId, $vaultSlug);
        if (count($slots) === 0) {
            $lines[] = '_Нет слотов в типе узла._';
            $lines[] = '';

            return $lines;
        }

        $lines[] = '| Ключ | Название | Путь | Принимает |';
        $lines[] = '| --- | --- | --- | --- |';

        $i = 0;
        for ($i = 0; $i < count($slots); $i = $i + 1) {
            $slot = $slots[$i];
            if (!is_array($slot)) {
                continue;
            }

            $name = '';
            if (isset($slot['name']) && is_string($slot['name'])) {
                $name = trim($slot['name']);
            }

            $folder = '';
            if (isset($slot['folder']) && is_string($slot['folder'])) {
                $folder = trim($slot['folder']);
            }

            $path = '';
            if (isset($slot['display_path']) && is_string($slot['display_path'])) {
                $path = trim($slot['display_path']);
            }
            if ($path === '' && isset($slot['relative_path']) && is_string($slot['relative_path'])) {
                $path = trim($slot['relative_path']);
            }

            $acceptLabel = '';
            if (isset($slot['accept_files_label']) && is_string($slot['accept_files_label'])) {
                $acceptLabel = trim($slot['accept_files_label']);
            }

            $lines[] = '| '
                . $this->escapeTableCell($folder) . ' | '
                . $this->escapeTableCell($name) . ' | '
                . $this->escapeTableCell($path) . ' | '
                . $this->escapeTableCell($acceptLabel) . ' |';
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * @return list<string>
     */
    /**
     * @param list<array{content_type_id?: string}> $rows
     *
     * @return list<string>
     */
    private function buildContentTypesCatalogLines(string $vaultSlug, string $typeId, array $rows): array
    {
        $lines = [];
        $lines[] = '## Список типов контента';
        $lines[] = '';

        $catalog = $this->mergeContentTypesCatalog($vaultSlug, $typeId, $rows);
        if (count($catalog) === 0) {
            $lines[] = '_Типы allowed-content не заданы в слотах и в файлах acms-type не найден._';
            $lines[] = '';

            return $lines;
        }

        $lines[] = '| Тип | Название | Описание | В схеме | В allowed-content |';
        $lines[] = '| --- | --- | --- | --- | --- |';

        $i = 0;
        for ($i = 0; $i < count($catalog); $i = $i + 1) {
            $item = $catalog[$i];
            if (!is_array($item)) {
                continue;
            }

            $typeIdLabel = '';
            if (isset($item['type_id']) && is_string($item['type_id'])) {
                $typeIdLabel = trim($item['type_id']);
            }

            $name = '';
            if (isset($item['name']) && is_string($item['name'])) {
                $name = trim($item['name']);
            }

            $description = '';
            if (isset($item['description']) && is_string($item['description'])) {
                $description = trim($item['description']);
            }

            $inSchema = 'нет';
            if (isset($item['in_schema']) && $item['in_schema'] === true) {
                $inSchema = 'да';
            }

            $inAllowed = 'нет';
            if (isset($item['in_allowed']) && $item['in_allowed'] === true) {
                $inAllowed = 'да';
            }

            $lines[] = '| '
                . $this->escapeTableCell($typeIdLabel) . ' | '
                . $this->escapeTableCell($name) . ' | '
                . $this->escapeTableCell($description) . ' | '
                . $this->escapeTableCell($inSchema) . ' | '
                . $this->escapeTableCell($inAllowed) . ' |';
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * @param list<array{content_type_id?: string}> $rows
     *
     * @return list<array{type_id: string, name: string, description: string, in_schema: bool, in_allowed: bool}>
     */
    private function mergeContentTypesCatalog(string $vaultSlug, string $nodeTypeId, array $rows): array
    {
        /** @var array<string, array{type_id: string, name: string, description: string, in_schema: bool, in_allowed: bool}> $byKey */
        $byKey = [];

        $allowed = $this->typeSchemaRegistry->listAllowedContentTypesForNodeType($nodeTypeId, $vaultSlug);
        $i = 0;
        for ($i = 0; $i < count($allowed); $i = $i + 1) {
            $item = $allowed[$i];
            if (!is_array($item)) {
                continue;
            }
            $entry = $this->buildContentTypeCatalogEntry($vaultSlug, $item, true);
            if ($entry === null) {
                continue;
            }
            $byKey[$entry['type_id']] = $entry;
        }

        $r = 0;
        for ($r = 0; $r < count($rows); $r = $r + 1) {
            $row = $rows[$r];
            if (!is_array($row)) {
                continue;
            }
            $publicId = '';
            if (isset($row['content_type_id']) && is_string($row['content_type_id'])) {
                $publicId = trim($row['content_type_id']);
            }
            if ($publicId === '') {
                continue;
            }
            if (isset($byKey[$publicId])) {
                continue;
            }
            $entry = $this->buildContentTypeCatalogEntry($vaultSlug, ['type_id' => $publicId, 'name' => ''], false);
            if ($entry === null) {
                $byKey[$publicId] = [
                    'type_id' => $publicId,
                    'name' => $publicId,
                    'description' => '',
                    'in_schema' => false,
                    'in_allowed' => false,
                ];
            } else {
                $byKey[$publicId] = $entry;
            }
        }

        $out = array_values($byKey);
        usort($out, function (array $a, array $b): int {
            return strcmp($a['type_id'], $b['type_id']);
        });

        return $out;
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array{type_id: string, name: string, description: string, in_schema: bool, in_allowed: bool}|null
     */
    private function buildContentTypeCatalogEntry(string $vaultSlug, array $item, bool $inAllowed): ?array
    {
        $publicId = '';
        if (isset($item['type_id']) && is_string($item['type_id'])) {
            $publicId = trim($item['type_id']);
        }
        if ($publicId === '') {
            return null;
        }

        $canonical = $this->typeSchemaRegistry->normalizeTypeId($publicId);
        if ($canonical === '') {
            $canonical = $this->typeSchemaRegistry->normalizeTypeId($this->typeSchemaRegistry->publicTypeId($publicId));
        }

        $def = null;
        if ($canonical !== '') {
            $def = $this->typeSchemaRegistry->resolveType($canonical, $vaultSlug);
        }

        $name = $publicId;
        if (isset($item['name']) && is_string($item['name'])) {
            $trimmed = trim($item['name']);
            if ($trimmed !== '') {
                $name = $trimmed;
            }
        }
        if (is_array($def) && isset($def['name']) && is_string($def['name'])) {
            $defName = trim($def['name']);
            if ($defName !== '') {
                $name = $defName;
            }
        }

        $description = '';
        if (is_array($def) && isset($def['description']) && is_string($def['description'])) {
            $description = trim($def['description']);
        }

        $inSchema = false;
        if (is_array($def)) {
            $inSchema = true;
        }

        return [
            'type_id' => $publicId,
            'name' => $name,
            'description' => $description,
            'in_schema' => $inSchema,
            'in_allowed' => $inAllowed,
        ];
    }

    /**
     * @return list<array{acms_id: int, slot: string, path: string, name: string, description: string, name_check: string, description_check: string, size: string, lines: string, comments: string, content_type_id: string, sidecar_path: string, sidecar_name: string}>
     */
    private function collectRows(string $vaultSlug, string $nodeDiskPath, string $typeId): array
    {
        $slots = $this->typeSchemaRegistry->listStorageSlotsForNodeType($typeId, $vaultSlug);
        $rows = [];

        foreach ($slots as $slot) {
            $slotName = '';
            if (isset($slot['name']) && is_string($slot['name'])) {
                $slotName = $slot['name'];
            }
            if ($slotName === '' && isset($slot['folder']) && is_string($slot['folder'])) {
                $slotName = $slot['folder'];
            }

            $isSingle = false;
            if (isset($slot['single_file']) && $slot['single_file'] === true) {
                $isSingle = true;
            }

            $relativePath = '';
            if (isset($slot['relative_path']) && is_string($slot['relative_path'])) {
                $relativePath = $slot['relative_path'];
            }

            if ($isSingle) {
                $content = $this->vaultNodeScanner->readFileRelativeToDiskNode($vaultSlug, $nodeDiskPath, $relativePath);
                if ($content === null) {
                    continue;
                }
                $fileDiskPath = $nodeDiskPath;
                if ($relativePath !== '') {
                    if ($fileDiskPath !== '') {
                        $fileDiskPath = $fileDiskPath . '/' . $relativePath;
                    } else {
                        $fileDiskPath = $relativePath;
                    }
                }
                $absolute = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vaultSlug, $fileDiskPath);
                if ($absolute === null || !is_file($absolute)) {
                    continue;
                }
                $meta = $this->resolveFileMeta($absolute);
                $rows[] = $this->buildRow($vaultSlug, $nodeDiskPath, $slotName, $relativePath, $absolute, $meta);
                continue;
            }

            $displayPath = '';
            if (isset($slot['display_path']) && is_string($slot['display_path'])) {
                $displayPath = rtrim($slot['display_path'], '/');
            }
            if ($displayPath === '' && isset($slot['folder']) && is_string($slot['folder'])) {
                $slotFolder = $slot['folder'];
                if ($slotFolder === 'flexible') {
                    $displayPath = VaultNodeStorage::FLEX_DIR_NAME;
                } else {
                    $displayPath = $slotFolder;
                }
            }

            $absoluteDir = $this->vaultNodeScanner->resolveAbsoluteDiskPath(
                $vaultSlug,
                $nodeDiskPath !== '' ? $nodeDiskPath . '/' . $displayPath : $displayPath
            );
            if ($absoluteDir === null || !is_dir($absoluteDir)) {
                continue;
            }

            $slotDiskPath = $nodeDiskPath;
            if ($displayPath !== '') {
                if ($slotDiskPath !== '') {
                    $slotDiskPath = $slotDiskPath . '/' . $displayPath;
                } else {
                    $slotDiskPath = $displayPath;
                }
            }
            $slotDiskPath = trim(str_replace('\\', '/', $slotDiskPath), '/');
            $scanInsideLegacy = VaultNodeStorage::diskPathInsideLegacyStorageContainer($slotDiskPath);

            $finder = new Finder();
            $finder->files()->in($absoluteDir)->ignoreDotFiles(true)->sortByName();

            foreach ($finder as $file) {
                $relInSlot = $file->getRelativePathname();
                if (VaultNodeStorage::relativePathCrossesOmittedLegacyStorageContainer($relInSlot, $scanInsideLegacy)) {
                    continue;
                }

                $fileAbsolute = $file->getRealPath();
                if ($fileAbsolute === false) {
                    continue;
                }
                $relToNode = $this->relativePathFromNode($vaultSlug, $nodeDiskPath, $fileAbsolute);
                if ($relToNode === '') {
                    continue;
                }
                if ($relToNode === self::INDEX_RELATIVE_PATH) {
                    continue;
                }
                if ($this->shouldSkipSlotIndexPath($relToNode)) {
                    continue;
                }
                $baseName = basename($fileAbsolute);
                if (VaultRecordSidecarPaths::isSidecarFilename($baseName)) {
                    continue;
                }
                if ($baseName === NodeDiskManifestRegistry::HUB_SECTION_MANIFEST
                    || $baseName === NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST
                    || $baseName === NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST_SECT
                    || $baseName === VaultService::ROOT_MANIFEST_FILENAME
                    || $baseName === NodeDiskManifestRegistry::CATEGORY_MANIFEST
                    || $baseName === NodeDiskManifestRegistry::MATERIALS_MANIFEST) {
                    continue;
                }

                $meta = $this->resolveFileMeta($fileAbsolute);
                $rows[] = $this->buildRow($vaultSlug, $nodeDiskPath, $slotName, $relToNode, $fileAbsolute, $meta);
            }
        }

        usort($rows, function (array $a, array $b): int {
            return strcmp($a['path'], $b['path']);
        });

        return $rows;
    }

    /**
     * @param array{acms_id: int, name: string, description: string, acms_name_set: bool, acms_description_set: bool, description_from_body: bool, content_type_id: string} $meta
     *
     * @return array{acms_id: int, slot: string, path: string, name: string, description: string, name_check: string, description_check: string, size: string, lines: string, comments: string, content_type_id: string, sidecar_path: string, sidecar_name: string}
     */
    private function buildRow(
        string $vaultSlug,
        string $nodeDiskPath,
        string $slotName,
        string $path,
        string $absoluteFile,
        array $meta
    ): array {
        $sizeBytes = filesize($absoluteFile);
        $sizeLabel = '—';
        if ($sizeBytes !== false) {
            $sizeLabel = $this->formatBytes($sizeBytes);
        }

        $lineCount = 0;
        $content = file_get_contents($absoluteFile);
        if (is_string($content)) {
            $lineCount = $this->countLines($content);
        }

        $commentCount = $this->countRecordComments($vaultSlug, $nodeDiskPath, $path, $absoluteFile);
        $sidecarFields = $this->resolveSidecarFieldsForSource($vaultSlug, $path, $absoluteFile);

        return [
            'acms_id' => $meta['acms_id'],
            'slot' => $slotName,
            'path' => VaultTocIndexDisplayPath::withVaultPrefix($vaultSlug, $path),
            'name' => $meta['name'],
            'description' => $meta['description'],
            'name_check' => $this->formatNameCheck($meta),
            'description_check' => $this->formatDescriptionCheck($meta),
            'size' => $sizeLabel,
            'lines' => (string) $lineCount,
            'comments' => (string) $commentCount,
            'content_type_id' => $meta['content_type_id'],
            'sidecar_path' => $sidecarFields['path'],
            'sidecar_name' => $sidecarFields['name'],
        ];
    }

    /**
     * @return array{path: string, name: string}
     */
    private function resolveSidecarFieldsForSource(string $vaultSlug, string $sourceRelToNode, string $sourceAbsolute): array
    {
        $empty = [
            'path' => '—',
            'name' => '—',
        ];

        $sidecarAbsolute = VaultRecordSidecarPaths::findSidecarAbsoluteForSource($sourceAbsolute);
        if ($sidecarAbsolute === null) {
            return $empty;
        }

        $sidecarBasename = basename($sidecarAbsolute);
        $sidecarRel = VaultRecordSidecarPaths::sidecarDiskPathFromSourceAndSidecarBasename(
            $sourceRelToNode,
            $sidecarBasename
        );
        if ($sidecarRel === '') {
            return $empty;
        }

        $sidecarMeta = $this->resolveFileMeta($sidecarAbsolute);
        $sidecarName = $sidecarMeta['name'];
        if ($sidecarName === '') {
            $sidecarName = $sidecarBasename;
        }

        return [
            'path' => VaultTocIndexDisplayPath::withVaultPrefix($vaultSlug, $sidecarRel),
            'name' => $sidecarName,
        ];
    }

    /**
     * @return array{acms_id: int, name: string, description: string, acms_name_set: bool, acms_description_set: bool, description_from_body: bool, content_type_id: string}
     */
    private function resolveFileMeta(string $absoluteFile): array
    {
        $name = basename($absoluteFile);
        $description = '';
        $acmsId = 0;
        $acmsNameSet = false;
        $acmsDescriptionSet = false;
        $descriptionFromBody = false;
        $contentTypeId = '';

        $parsed = $this->manifestReader->parseFile($absoluteFile);
        if ($parsed !== null) {
            $properties = $parsed['properties'];
            $body = $parsed['body'];
            $acmsId = $this->acmsManifestPropertyBridge->intProperty($properties, 'acms-id');
            $acmsName = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name');
            if ($acmsName !== '') {
                $name = $acmsName;
                $acmsNameSet = true;
            }
            $acmsDescription = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-description');
            if ($acmsDescription !== '') {
                $description = $acmsDescription;
                $acmsDescriptionSet = true;
            } elseif (is_string($body) && $body !== '') {
                $description = $this->firstLine($body);
                $descriptionFromBody = true;
            }
            $rawType = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');
            if ($rawType !== '') {
                $canonical = $this->typeSchemaRegistry->normalizeTypeId($rawType);
                if ($canonical === '') {
                    $canonical = $this->typeSchemaRegistry->normalizeTypeId(
                        $this->typeSchemaRegistry->publicTypeId($rawType)
                    );
                }
                $contentTypeId = $this->typeSchemaRegistry->publicTypeId($canonical !== '' ? $canonical : $rawType);
            }
        }

        return [
            'acms_id' => $acmsId,
            'name' => $name,
            'description' => $description,
            'acms_name_set' => $acmsNameSet,
            'acms_description_set' => $acmsDescriptionSet,
            'description_from_body' => $descriptionFromBody,
            'content_type_id' => $contentTypeId,
        ];
    }

    private function shouldSkipSlotIndexPath(string $relToNode): bool
    {
        $relToNode = trim(str_replace('\\', '/', $relToNode), '/');
        if ($relToNode === '') {
            return true;
        }
        if (preg_match('#/(comments|history|preview|attachments|files)/[^/]+$#', $relToNode) === 1) {
            return true;
        }
        $base = basename($relToNode);
        if (str_ends_with($base, '.vhist')) {
            return true;
        }

        return false;
    }

  /**
   * @param array{acms_name_set?: bool} $meta
   */
    private function formatNameCheck(array $meta): string
    {
        if (isset($meta['acms_name_set']) && $meta['acms_name_set'] === true) {
            return 'да';
        }

        return 'нет';
    }

    /**
     * @param array{acms_description_set?: bool, description_from_body?: bool, description?: string} $meta
     */
    private function formatDescriptionCheck(array $meta): string
    {
        if (isset($meta['acms_description_set']) && $meta['acms_description_set'] === true) {
            return 'да';
        }
        if (isset($meta['description_from_body']) && $meta['description_from_body'] === true) {
            return 'из тела';
        }
        if (isset($meta['description']) && is_string($meta['description']) && trim($meta['description']) !== '') {
            return 'из тела';
        }

        return 'нет';
    }

    private function countRecordComments(
        string $vaultSlug,
        string $nodeDiskPath,
        string $relToNode,
        string $absoluteFile
    ): int {
        if (!is_file($absoluteFile)) {
            return 0;
        }

        $vaultDir = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($vaultDir === null) {
            return 0;
        }

        $relToNode = trim(str_replace('\\', '/', $relToNode), '/');
        if ($relToNode === '') {
            return 0;
        }

        $manifestFile = basename($relToNode);
        $envelopeNodeDiskPath = $nodeDiskPath;
        if ($envelopeNodeDiskPath !== '') {
            $envelopeNodeDiskPath = $envelopeNodeDiskPath . '/' . $relToNode;
        } else {
            $envelopeNodeDiskPath = $relToNode;
        }

        $ownerNodeDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($envelopeNodeDiskPath, $manifestFile);
        $nodeDirAbsolute = $vaultDir;
        if ($ownerNodeDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerNodeDiskPath;
        }

        $commentsRelative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $envelopeNodeDiskPath,
            $nodeDirAbsolute,
            $manifestFile,
            VaultRecordEnvelope::SUBDIR_COMMENTS
        );
        if ($commentsRelative === '') {
            return 0;
        }

        $dir = $vaultDir . '/' . $commentsRelative;
        if (!is_dir($dir)) {
            return 0;
        }

        $entries = scandir($dir);
        if ($entries === false) {
            return 0;
        }

        $count = 0;
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (!str_ends_with($entry, '.md')) {
                continue;
            }
            $absolute = $dir . '/' . $entry;
            if (!is_file($absolute)) {
                continue;
            }
            $count = $count + 1;
        }

        return $count;
    }

    private function relativePathFromNode(string $vaultSlug, string $nodeDiskPath, string $fileAbsolute): string
    {
        $manifestPath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $nodeDiskPath);
        if ($manifestPath === null) {
            return '';
        }

        $nodeDir = dirname($manifestPath);
        $nodeReal = realpath($nodeDir);
        $fileReal = realpath($fileAbsolute);
        if ($nodeReal === false || $fileReal === false) {
            return '';
        }

        if (!str_starts_with($fileReal, $nodeReal . DIRECTORY_SEPARATOR) && $fileReal !== $nodeReal) {
            return '';
        }

        $relative = substr($fileReal, strlen($nodeReal) + 1);
        $relative = str_replace('\\', '/', $relative);

        return $relative;
    }

    private function resolveIndexAbsolutePath(string $vaultSlug, string $nodeDiskPath): ?string
    {
        $manifestPath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $nodeDiskPath);
        if ($manifestPath === null) {
            return null;
        }

        return dirname($manifestPath) . '/' . self::INDEX_RELATIVE_PATH;
    }

    private function resolveNodeManifestBody(string $vaultSlug, string $nodeDiskPath): string
    {
        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $nodeDiskPath);
        if ($diskNode === null) {
            return '';
        }

        $body = '';
        if (isset($diskNode['body']) && is_string($diskNode['body'])) {
            $body = $diskNode['body'];
        }

        return trim($body);
    }

    private function escapeTableCell(string $value): string
    {
        $value = str_replace("\r", '', $value);
        $value = str_replace('|', '\\|', $value);
        $value = str_replace("\n", ' ', $value);

        return trim($value);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            $kb = round($bytes / 1024, 1);

            return $kb . ' KB';
        }
        $mb = round($bytes / 1048576, 2);

        return $mb . ' MB';
    }

    private function countLines(string $content): int
    {
        if ($content === '') {
            return 0;
        }
        $lines = substr_count($content, "\n");
        if (!str_ends_with($content, "\n")) {
            $lines = $lines + 1;
        }

        return $lines;
    }

    private function firstLine(string $body): string
    {
        $body = trim($body);
        if ($body === '') {
            return '';
        }
        $parts = explode("\n", $body);
        if (count($parts) === 0) {
            return '';
        }

        return trim($parts[0]);
    }
}