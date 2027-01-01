<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

class VaultSlotFolderWriter
{
    private VaultService $vaultService;

    private VaultNodeScanner $vaultNodeScanner;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private VaultManifestReader $manifestReader;

    private VaultRecordCreateExtensionCatalog $recordCreateExtensionCatalog;

    private SlugGenerator $slugGenerator;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private AcmsIdIncrementService $acmsIdIncrementService;

    private AcmsIdDirectoryMarkerService $acmsIdDirectoryMarkerService;

    private VaultRecordMaterialsStorage $vaultRecordMaterialsStorage;

    private VaultRecordEnvelopeFlagService $vaultRecordEnvelopeFlagService;

    public function __construct(
        VaultService $vaultService,
        VaultNodeScanner $vaultNodeScanner,
        TypeSchemaRegistry $typeSchemaRegistry,
        VaultManifestReader $manifestReader,
        VaultRecordCreateExtensionCatalog $recordCreateExtensionCatalog,
        SlugGenerator $slugGenerator,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        AcmsIdIncrementService $acmsIdIncrementService,
        AcmsIdDirectoryMarkerService $acmsIdDirectoryMarkerService,
        VaultRecordMaterialsStorage $vaultRecordMaterialsStorage,
        VaultRecordEnvelopeFlagService $vaultRecordEnvelopeFlagService
    ) {
        $this->vaultService = $vaultService;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->manifestReader = $manifestReader;
        $this->recordCreateExtensionCatalog = $recordCreateExtensionCatalog;
        $this->slugGenerator = $slugGenerator;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->acmsIdIncrementService = $acmsIdIncrementService;
        $this->acmsIdDirectoryMarkerService = $acmsIdDirectoryMarkerService;
        $this->vaultRecordMaterialsStorage = $vaultRecordMaterialsStorage;
        $this->vaultRecordEnvelopeFlagService = $vaultRecordEnvelopeFlagService;
    }

    public function isStorageFolderDiskPath(string $folderDiskPath): bool
    {
        $folderDiskPath = trim(str_replace('\\', '/', $folderDiskPath), '/');
        if ($folderDiskPath === '') {
            return false;
        }

        if ($this->vaultRecordMaterialsStorage->isDiskPathUnderRecordMaterialsFolder($folderDiskPath)) {
            return true;
        }

        $split = VaultNodeStorage::splitFolderDiskPath($folderDiskPath);

        return $split['folder_suffix'] !== '';
    }

    /**
     * @return list<string>
     */
    public function listRecordCreateExtensions(string $vaultSlug, string $folderDiskPath): array
    {
        $acceptFiles = $this->resolveAcceptFilesForFolder($vaultSlug, $folderDiskPath);

        return $this->typeSchemaRegistry->listRecordCreateExtensions($acceptFiles);
    }

    /**
     * @return list<array{label: string, items: list<array{ext: string, title: string, hint: string, option_label: string}>}>
     */
    public function listRecordCreateExtensionGroups(string $vaultSlug, string $folderDiskPath): array
    {
        $acceptFiles = $this->resolveAcceptFilesForFolder($vaultSlug, $folderDiskPath);

        return $this->typeSchemaRegistry->listRecordCreateExtensionGroups($acceptFiles);
    }

    public function allowsArbitraryRecordCreateExtension(string $vaultSlug, string $folderDiskPath): bool
    {
        $acceptFiles = $this->resolveAcceptFilesForFolder($vaultSlug, $folderDiskPath);

        return $this->typeSchemaRegistry->allowsArbitraryRecordCreateExtension($acceptFiles);
    }

    /**
     * @return array{disk_path: string}
     */
    public function createCategory(
        string $vaultSlug,
        string $folderDiskPath,
        string $slug,
        string $name,
        string $description,
        string $tagsInput = '',
        string $status = ''
    ): array {
        $this->assertStorageFolder($folderDiskPath);
        $name = trim($name);
        $description = trim($description);
        if ($name === '') {
            throw new \InvalidArgumentException('Укажите название раздела.');
        }
        $slug = $this->slugGenerator->resolveFromRequest($slug, $name, 'section');
        if (!$this->slugGenerator->isValidSlug($slug)) {
            throw new \InvalidArgumentException('Slug: kebab-case, латиница и цифры.');
        }

        $parentAbsolute = $this->resolveWritableDirectory($vaultSlug, $folderDiskPath);
        $targetDir = $parentAbsolute . '/' . $slug;
        if (file_exists($targetDir)) {
            throw new \InvalidArgumentException('Раздел уже существует.');
        }

        if (!mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new \RuntimeException('Не удалось создать папку раздела.');
        }

        $properties = [
            'acms-type' => $this->typeSchemaRegistry->publicTypeId('content/folder/category'),
            'acms-name' => $name,
        ];
        if ($description !== '') {
            $properties['acms-description'] = $description;
        }
        $this->applyOptionalAcmsStatus($properties, $status);
        $this->acmsManifestPropertyBridge->stampNewEntity($properties);
        $acmsId = $this->acmsIdIncrementService->applyNextIdToProperties($properties);
        $this->acmsManifestPropertyBridge->applyTagsProperty(
            $properties,
            $this->acmsManifestPropertyBridge->parseTagsFromInput($tagsInput)
        );

        $manifestPath = $targetDir . '/manifest.md';
        $this->vaultService->writeFileAtomicPublic(
            $manifestPath,
            $this->manifestReader->buildFileContent($properties, "\n")
        );
        $this->acmsIdDirectoryMarkerService->ensureForDirectory($targetDir, $acmsId);

        $diskPath = $folderDiskPath . '/' . $slug;

        return [
            'disk_path' => $diskPath,
        ];
    }

    /**
     * manifest.md (content/folder/category) в существующей папке без manifest.
     *
     * @return array{disk_path: string}
     */
    public function bootstrapCategoryManifest(
        string $vaultSlug,
        string $directoryDiskPath,
        string $name,
        string $description,
        string $tagsInput = '',
        string $slugInput = '',
        string $status = ''
    ): array {
        $directoryDiskPath = trim(str_replace('\\', '/', $directoryDiskPath), '/');
        if ($directoryDiskPath === '' || str_contains($directoryDiskPath, '..')) {
            throw new \InvalidArgumentException('Некорректный путь.');
        }
        if (!$this->vaultNodeScanner->isPlainDirectoryWithoutManifest($vaultSlug, $directoryDiskPath)) {
            throw new \InvalidArgumentException('Manifest уже есть или это не пустая папка без manifest.');
        }

        $name = trim($name);
        if ($name === '') {
            $name = basename($directoryDiskPath);
        }
        $description = trim($description);

        $slug = $this->slugGenerator->resolveFromRequest($slugInput, $name, 'section');
        if (!$this->slugGenerator->isValidSlug($slug)) {
            throw new \InvalidArgumentException('Slug: kebab-case, латиница и цифры.');
        }

        $absolute = $this->resolveWritableDirectory($vaultSlug, $directoryDiskPath);
        $finalDiskPath = $directoryDiskPath;
        $currentBase = basename($absolute);
        if ($currentBase !== $slug) {
            $parentAbsolute = dirname($absolute);
            $targetAbsolute = $parentAbsolute . '/' . $slug;
            if (file_exists($targetAbsolute)) {
                throw new \InvalidArgumentException('Папка с таким slug уже существует.');
            }
            if (!rename($absolute, $targetAbsolute)) {
                throw new \RuntimeException('Не удалось переименовать папку.');
            }
            $absolute = $targetAbsolute;
            $parentDiskPath = dirname($directoryDiskPath);
            if ($parentDiskPath === '.' || $parentDiskPath === '') {
                $finalDiskPath = $slug;
            } else {
                $finalDiskPath = $parentDiskPath . '/' . $slug;
            }
            $finalDiskPath = trim(str_replace('\\', '/', $finalDiskPath), '/');

            $parentListingPath = dirname($directoryDiskPath);
            if ($parentListingPath === '.' || $parentListingPath === '') {
                $parentListingPath = '';
            }
            $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $parentListingPath);
            $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $directoryDiskPath);
        }

        $manifestPath = $absolute . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST;
        if (is_file($manifestPath)) {
            throw new \InvalidArgumentException('Manifest уже существует.');
        }

        $properties = [
            'acms-type' => $this->typeSchemaRegistry->publicTypeId('content/folder/category'),
            'acms-name' => $name,
        ];
        if ($description !== '') {
            $properties['acms-description'] = $description;
        }
        $this->applyOptionalAcmsStatus($properties, $status);
        $this->acmsManifestPropertyBridge->stampNewEntity($properties);
        $acmsId = $this->acmsIdIncrementService->applyNextIdToProperties($properties);
        $this->acmsManifestPropertyBridge->applyTagsProperty(
            $properties,
            $this->acmsManifestPropertyBridge->parseTagsFromInput($tagsInput)
        );

        $this->vaultService->writeFileAtomicPublic(
            $manifestPath,
            $this->manifestReader->buildFileContent($properties, "\n")
        );
        $this->acmsIdDirectoryMarkerService->ensureForDirectory($absolute, $acmsId);

        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $finalDiskPath);
        $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $finalDiskPath);

        return [
            'disk_path' => $finalDiskPath,
        ];
    }

    /**
     * content/sidecar рядом с исходным файлом (0-sidecar--{basename}.md).
     *
     * @return array{disk_path: string}
     */
    public function bootstrapRecordSidecar(
        string $vaultSlug,
        string $sourceDiskPath,
        string $contentTypeCanonical,
        string $name,
        string $description,
        string $tagsInput = '',
        string $slugInput = '',
        string $status = ''
    ): array {
        $sourceDiskPath = trim(str_replace('\\', '/', $sourceDiskPath), '/');
        if ($sourceDiskPath === '' || str_contains($sourceDiskPath, '..')) {
            throw new \InvalidArgumentException('Некорректный путь.');
        }

        $basename = basename($sourceDiskPath);
        if (VaultRecordSidecarPaths::isSidecarFilename($basename)) {
            throw new \InvalidArgumentException('Нельзя создать сайдкар для файла сайдкара.');
        }

        $contentTypeCanonical = trim($contentTypeCanonical);
        $attachmentSource = VaultRecordAttachmentStorage::isEnvelopeAttachmentFileDiskPath($sourceDiskPath);
        if (!$attachmentSource) {
            if (!$this->typeSchemaRegistry->typeSupportsRecordSidecar($contentTypeCanonical, $vaultSlug)) {
                throw new \InvalidArgumentException('Для этого типа файл сайдкар не поддерживается.');
            }
        }

        $sourceAbsolute = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($sourceAbsolute === null || !is_file($sourceAbsolute)) {
            $sourceAbsolute = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vaultSlug, $sourceDiskPath);
        }
        if ($sourceAbsolute === null || !is_file($sourceAbsolute)) {
            throw new \InvalidArgumentException('Исходный файл не найден.');
        }

        $name = trim($name);
        if ($name === '') {
            $name = $basename;
        }
        $description = trim($description);

        $basenameParts = VaultRecordSidecarPaths::splitSourceBasename($basename);
        $extensionSuffix = $basenameParts['extension_suffix'];

        $nameForSlug = $name;
        if ($extensionSuffix !== '' && strlen($nameForSlug) > strlen($extensionSuffix)) {
            $nameTail = substr($nameForSlug, -strlen($extensionSuffix));
            if (strtolower($nameTail) === strtolower($extensionSuffix)) {
                $nameForSlug = substr($nameForSlug, 0, -strlen($extensionSuffix));
            }
        }
        if (trim($nameForSlug) === '') {
            $nameForSlug = $basenameParts['stem'];
        }

        $slug = $this->slugGenerator->resolveFromRequest($slugInput, $nameForSlug, 'file');
        if (!$this->slugGenerator->isValidSlug($slug)) {
            throw new \InvalidArgumentException('Slug: kebab-case, латиница и цифры.');
        }

        $newBasename = $slug . $extensionSuffix;
        $finalDiskPath = $sourceDiskPath;
        $finalAbsolute = $sourceAbsolute;
        if ($basename !== $newBasename) {
            $parentAbsolute = dirname($sourceAbsolute);
            $targetAbsolute = $parentAbsolute . '/' . $newBasename;
            if (file_exists($targetAbsolute)) {
                throw new \InvalidArgumentException('Файл с таким slug уже существует.');
            }
            if (!rename($sourceAbsolute, $targetAbsolute)) {
                throw new \RuntimeException('Не удалось переименовать файл.');
            }
            $finalAbsolute = $targetAbsolute;
            $parentDiskPath = dirname($sourceDiskPath);
            if ($parentDiskPath === '.' || $parentDiskPath === '') {
                $finalDiskPath = $newBasename;
            } else {
                $finalDiskPath = $parentDiskPath . '/' . $newBasename;
            }
            $finalDiskPath = trim(str_replace('\\', '/', $finalDiskPath), '/');

            $parentListingPath = dirname($sourceDiskPath);
            if ($parentListingPath === '.' || $parentListingPath === '') {
                $parentListingPath = '';
            }
            $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $parentListingPath);
            $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $sourceDiskPath);
        }

        $sidecarDiskPath = VaultRecordSidecarPaths::sidecarDiskPathForSource($finalDiskPath);
        if ($sidecarDiskPath === '') {
            throw new \InvalidArgumentException('Некорректный путь.');
        }

        $existingSidecar = VaultRecordSidecarPaths::findSidecarAbsoluteForSource($finalAbsolute);
        if ($existingSidecar !== null) {
            throw new \InvalidArgumentException('Файл сайдкар уже существует.');
        }

        $sidecarAbsolute = null;
        $sidecarCandidates = VaultRecordSidecarPaths::sidecarAbsoluteCandidatesForSource($finalAbsolute);
        if (count($sidecarCandidates) > 0) {
            $sidecarAbsolute = $sidecarCandidates[0];
        }
        if ($sidecarAbsolute === null || $sidecarAbsolute === '') {
            throw new \RuntimeException('Не удалось определить путь сайдкара.');
        }

        $mime = '';
        if (function_exists('mime_content_type')) {
            $guessed = mime_content_type($finalAbsolute);
            if (is_string($guessed) && $guessed !== '') {
                $mime = $guessed;
            }
        }
        if ($mime === '') {
            $mime = 'application/octet-stream';
        }

        $size = filesize($finalAbsolute);
        if ($size === false) {
            $size = 0;
        }

        $properties = [
            'acms-type' => $this->typeSchemaRegistry->publicTypeId('content/sidecar'),
            'acms-name' => $name,
            'awn-mime' => $mime,
            'awn-size' => (int) $size,
            'awn-ocr-source' => $finalDiskPath,
        ];
        if ($description !== '') {
            $properties['acms-description'] = $description;
        }
        $this->applyOptionalAcmsStatus($properties, $status);
        $this->acmsManifestPropertyBridge->stampNewEntity($properties);
        $this->acmsIdIncrementService->applyNextIdToProperties($properties);
        $this->acmsManifestPropertyBridge->applyTagsProperty(
            $properties,
            $this->acmsManifestPropertyBridge->parseTagsFromInput($tagsInput)
        );

        $body = "\n";
        $this->vaultService->writeFileAtomicPublic(
            $sidecarAbsolute,
            $this->manifestReader->buildFileContent($properties, $body)
        );

        $parentListingPath = dirname($finalDiskPath);
        if ($parentListingPath === '.' || $parentListingPath === '') {
            $parentListingPath = '';
        }
        $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $parentListingPath);
        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $sidecarDiskPath);
        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $finalDiskPath);

        return [
            'disk_path' => $sidecarDiskPath,
            'source_disk_path' => $finalDiskPath,
        ];
    }

    /**
     * content/folder/materials в 0--storage/{record.md}/materials/manifest.md
     *
     * @return array{disk_path: string}
     */
    public function bootstrapRecordMaterials(string $vaultSlug, string $sourceDiskPath, string $contentTypeId): array
    {
        $sourceDiskPath = trim(str_replace('\\', '/', $sourceDiskPath), '/');
        if ($sourceDiskPath === '' || str_contains($sourceDiskPath, '..')) {
            throw new \InvalidArgumentException('Некорректный путь.');
        }

        $contentTypeId = trim($contentTypeId);
        if (!$this->typeSchemaRegistry->typeSupportsRecordMaterials($contentTypeId, $vaultSlug)) {
            throw new \InvalidArgumentException('Материалы доступны только для md-записей с конвертом.');
        }

        $sourceAbsolute = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($sourceAbsolute === null || !is_file($sourceAbsolute)) {
            throw new \InvalidArgumentException('Запись не найдена.');
        }

        if ($this->vaultRecordMaterialsStorage->materialsFolderExists($vaultSlug, $sourceDiskPath)) {
            throw new \InvalidArgumentException('Папка материалов уже существует.');
        }

        $materialsAbsolute = $this->vaultRecordMaterialsStorage->resolveMaterialsFolderAbsolutePath($vaultSlug, $sourceDiskPath);
        if ($materialsAbsolute === null) {
            throw new \InvalidArgumentException('Не удалось определить путь материалов.');
        }

        if (!is_dir($materialsAbsolute) && !@mkdir($materialsAbsolute, 0775, true) && !is_dir($materialsAbsolute)) {
            throw new \RuntimeException('Не удалось создать каталог материалов.');
        }

        $manifestPath = $materialsAbsolute . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST;
        $legacyManifestPath = $materialsAbsolute . '/' . NodeDiskManifestRegistry::MATERIALS_MANIFEST;
        if (is_file($manifestPath) || is_file($legacyManifestPath)) {
            throw new \InvalidArgumentException('Manifest материалов уже существует.');
        }

        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $sourceDiskPath);
        $recordName = basename($sourceDiskPath);
        if (is_array($diskNode) && isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $fromProps = $this->acmsManifestPropertyBridge->stringProperty($diskNode['properties'], 'acms-name');
            if ($fromProps !== '') {
                $recordName = $fromProps;
            }
        }

        $materialsName = $recordName . ' — материалы';
        $properties = [
            'acms-type' => $this->typeSchemaRegistry->publicTypeId('content/folder/materials'),
            'acms-name' => $materialsName,
        ];
        $this->acmsManifestPropertyBridge->stampNewEntity($properties);
        $acmsId = $this->acmsIdIncrementService->applyNextIdToProperties($properties);

        $this->vaultService->writeFileAtomicPublic(
            $manifestPath,
            $this->manifestReader->buildFileContent($properties, "\n")
        );
        $this->acmsIdDirectoryMarkerService->ensureForDirectory($materialsAbsolute, $acmsId);

        $materialsDiskPath = $this->vaultRecordMaterialsStorage->resolveMaterialsFolderDiskPath($vaultSlug, $sourceDiskPath);

        $parentListingPath = dirname($sourceDiskPath);
        if ($parentListingPath === '.' || $parentListingPath === '') {
            $parentListingPath = '';
        }
        $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $parentListingPath);
        $this->vaultRecordEnvelopeFlagService->setMaterialsFlag($vaultSlug, $sourceDiskPath, true);

        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $sourceDiskPath);
        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $materialsDiskPath);

        return [
            'disk_path' => $materialsDiskPath,
        ];
    }

    /**
     * @return array{disk_path: string}
     */
    public function createRecord(
        string $vaultSlug,
        string $folderDiskPath,
        string $title,
        string $slug,
        string $description,
        string $extension,
        string $tagsInput = '',
        string $status = '',
        string $category = ''
    ): array {
        $this->assertStorageFolder($folderDiskPath);
        $title = trim($title);
        $description = trim($description);
        if ($title === '') {
            throw new \InvalidArgumentException('Укажите название записи.');
        }

        $extension = strtolower(trim($extension));
        if ($extension === '') {
            $extension = 'md';
        }
        $acceptFiles = $this->resolveAcceptFilesForFolder($vaultSlug, $folderDiskPath);
        if (!$this->typeSchemaRegistry->isRecordCreateExtensionAllowed($extension, $acceptFiles)) {
            throw new \InvalidArgumentException('Недопустимое расширение файла для этого слота.');
        }

        $slug = $this->slugGenerator->resolveFromRequest($slug, $title, 'record');
        if (!$this->slugGenerator->isValidSlug($slug)) {
            throw new \InvalidArgumentException('Slug: kebab-case, латиница и цифры.');
        }

        $filename = $slug . '.' . $extension;
        $parentAbsolute = $this->resolveWritableDirectory($vaultSlug, $folderDiskPath);
        $filePath = $parentAbsolute . '/' . $filename;
        if (file_exists($filePath)) {
            throw new \InvalidArgumentException('Файл уже существует.');
        }

        $finalDiskPath = $folderDiskPath . '/' . $filename;

        if ($this->recordCreateExtensionCatalog->isBinaryExtension($extension)) {
            $this->vaultService->writeFileAtomicPublic($filePath, '');

            return [
                'disk_path' => $finalDiskPath,
            ];
        }

        if ($extension === 'md') {
            $contentTypeId = $this->typeSchemaRegistry->resolveRecordContentTypeIdForExtension($extension);
            $properties = [
                'acms-type' => $this->typeSchemaRegistry->publicTypeId($contentTypeId),
                'acms-name' => $title,
            ];
            if ($description !== '') {
                $properties['acms-description'] = $description;
            }
            $this->applyOptionalAcmsStatus($properties, $status);
            $this->applyOptionalAcmsCategory($properties, $category);
            $this->acmsManifestPropertyBridge->stampNewEntity($properties);
            $this->acmsIdIncrementService->applyNextIdToProperties($properties);
            $this->acmsManifestPropertyBridge->applyTagsProperty(
                $properties,
                $this->acmsManifestPropertyBridge->parseTagsFromInput($tagsInput)
            );

            $body = $this->resolveMarkdownRecordBody($vaultSlug, $folderDiskPath, $title);
            $this->vaultService->writeFileAtomicPublic(
                $filePath,
                $this->manifestReader->buildFileContent($properties, $body)
            );

            return [
                'disk_path' => $finalDiskPath,
            ];
        }

        $this->vaultService->writeFileAtomicPublic($filePath, '');
        $this->writeRecordCreateSidecarForPlainSource(
            $vaultSlug,
            $finalDiskPath,
            $filePath,
            $title,
            $description,
            $tagsInput,
            $status,
            $category
        );

        return [
            'disk_path' => $finalDiskPath,
        ];
    }

    /**
     * @param list<UploadedFile>              $files
     * @param array<string, string> $conflictPolicies ключ — индекс файла в запросе, значение rename|overwrite
     *
     * @return array{count: int, overwritten: int, renamed: int}
     */
    public function uploadFiles(string $vaultSlug, string $folderDiskPath, array $files, array $conflictPolicies = []): array
    {
        $this->assertStorageFolder($folderDiskPath);
        if (count($files) === 0) {
            throw new \InvalidArgumentException('Выберите один или несколько файлов.');
        }

        $parentAbsolute = $this->resolveWritableDirectory($vaultSlug, $folderDiskPath);
        $saved = 0;
        $overwritten = 0;
        $renamed = 0;
        $index = 0;

        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) {
                $index++;
                continue;
            }
            if (!$file->isValid()) {
                $index++;
                continue;
            }

            $original = $file->getClientOriginalName();
            $safeName = $this->sanitizeUploadFilename($original);
            if ($safeName === '') {
                $index++;
                continue;
            }

            $existingPolicy = 'rename';
            $policyKey = (string) $index;
            if (isset($conflictPolicies[$policyKey]) && $conflictPolicies[$policyKey] === 'overwrite') {
                $existingPolicy = 'overwrite';
            }

            $target = $parentAbsolute . '/' . $safeName;
            if (file_exists($target)) {
                if ($existingPolicy === 'overwrite') {
                    $overwritten++;
                } else {
                    $before = $safeName;
                    $safeName = $this->uniqueFilename($parentAbsolute, $safeName);
                    $target = $parentAbsolute . '/' . $safeName;
                    if ($safeName !== $before) {
                        $renamed++;
                    }
                }
            }

            $file->move($parentAbsolute, $safeName);
            $saved++;
            $index++;
        }

        if ($saved === 0) {
            throw new \InvalidArgumentException('Не удалось сохранить файлы.');
        }

        return [
            'count' => $saved,
            'overwritten' => $overwritten,
            'renamed' => $renamed,
        ];
    }

    private function resolveMarkdownRecordBody(string $vaultSlug, string $folderDiskPath, string $title): string
    {
        $title = trim($title);
        $defaultBody = "# " . $title . "\n\n";

        $slotFolderKey = $this->resolveSlotFolderKeyForStoragePath($vaultSlug, $folderDiskPath);
        if ($slotFolderKey === '') {
            return $defaultBody;
        }

        $presetId = $this->typeSchemaRegistry->resolveStorageSlotCreatePreset($slotFolderKey, $vaultSlug);
        if ($presetId === '') {
            return $defaultBody;
        }

        $presetBody = $this->typeSchemaRegistry->resolvePresetBodyText($presetId, $vaultSlug);
        if ($presetBody === '') {
            return $defaultBody;
        }

        $presetBody = str_replace('{{title}}', $title, $presetBody);

        return $presetBody;
    }

    private function resolveSlotFolderKeyForStoragePath(string $vaultSlug, string $folderDiskPath): string
    {
        $split = VaultNodeStorage::splitFolderDiskPath($folderDiskPath);
        if ($split['folder_suffix'] === '') {
            return '';
        }

        $ownerNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $split['node_disk_path']);
        if ($ownerNode === null) {
            return '';
        }

        $typeId = '';
        $properties = $ownerNode['properties'];
        if (is_array($properties) && isset($properties['acms-type']) && is_string($properties['acms-type'])) {
            $typeId = trim($properties['acms-type']);
        }
        if ($typeId === '') {
            return '';
        }

        $slot = $this->typeSchemaRegistry->resolveMultiFileSlotContainingFolderSuffix(
            $vaultSlug,
            $typeId,
            $split['folder_suffix']
        );
        if ($slot === null) {
            return '';
        }
        if (!isset($slot['folder']) || !is_string($slot['folder'])) {
            return '';
        }

        return trim($slot['folder']);
    }

    /**
     * @return list<string>
     */
    private function resolveAcceptFilesForFolder(string $vaultSlug, string $folderDiskPath): array
    {
        if ($this->vaultRecordMaterialsStorage->isDiskPathUnderRecordMaterialsFolder($folderDiskPath)) {
            $rules = $this->typeSchemaRegistry->resolveRecordEnvelopeSubdirRules('materials', $vaultSlug);
            if (isset($rules['accept_files']) && is_array($rules['accept_files'])) {
                return $rules['accept_files'];
            }

            return [];
        }

        $split = VaultNodeStorage::splitFolderDiskPath($folderDiskPath);
        if ($split['folder_suffix'] === '') {
            return [];
        }

        $ownerNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $split['node_disk_path']);
        if ($ownerNode === null) {
            return [];
        }

        $typeId = '';
        $properties = $ownerNode['properties'];
        if (is_array($properties) && isset($properties['acms-type']) && is_string($properties['acms-type'])) {
            $typeId = trim($properties['acms-type']);
        }
        if ($typeId === '') {
            return [];
        }

        $slot = $this->typeSchemaRegistry->resolveMultiFileSlotContainingFolderSuffix(
            $vaultSlug,
            $typeId,
            $split['folder_suffix']
        );
        if ($slot === null) {
            return [];
        }

        if (!isset($slot['accept_files']) || !is_array($slot['accept_files'])) {
            return [];
        }

        $acceptFiles = [];
        foreach ($slot['accept_files'] as $item) {
            if (is_string($item) && trim($item) !== '') {
                $acceptFiles[] = trim($item);
            }
        }

        return $acceptFiles;
    }

    private function assertStorageFolder(string $folderDiskPath): void
    {
        if (!$this->isStorageFolderDiskPath($folderDiskPath)) {
            throw new \InvalidArgumentException('Действие доступно только внутри слота (flat-слот, flex/ или node-mount).');
        }
    }

    private function resolveWritableDirectory(string $vaultSlug, string $folderDiskPath): string
    {
        $folderDiskPath = trim(str_replace('\\', '/', $folderDiskPath), '/');
        $absolute = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vaultSlug, $folderDiskPath);
        if ($absolute === null || !is_dir($absolute)) {
            throw new \InvalidArgumentException('Папка не найдена.');
        }

        return $absolute;
    }

    private function isValidSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $slug);
    }

    private function sanitizeUploadFilename(string $name): string
    {
        $name = trim(str_replace('\\', '/', $name));
        if ($name === '' || str_contains($name, '..')) {
            return '';
        }

        $base = basename($name);
        if ($base === '' || $base === '.' || $base === '..') {
            return '';
        }

        $base = preg_replace('/[^\w.\-()+ @]/u', '_', $base);
        if (!is_string($base) || $base === '') {
            return '';
        }

        return $base;
    }

    private function uniqueFilename(string $directory, string $filename): string
    {
        $dot = strrpos($filename, '.');
        $stem = $filename;
        $ext = '';
        if ($dot !== false && $dot > 0) {
            $stem = substr($filename, 0, $dot);
            $ext = substr($filename, $dot);
        }

        $index = 2;
        while (file_exists($directory . '/' . $filename)) {
            $filename = $stem . '-' . (string) $index . $ext;
            $index++;
        }

        return $filename;
    }

    private function writeRecordCreateSidecarForPlainSource(
        string $vaultSlug,
        string $sourceDiskPath,
        string $sourceAbsolute,
        string $title,
        string $description,
        string $tagsInput,
        string $status,
        string $category
    ): void {
        $sidecarDiskPath = VaultRecordSidecarPaths::sidecarDiskPathForSource($sourceDiskPath);
        if ($sidecarDiskPath === '') {
            throw new \RuntimeException('Не удалось определить путь сайдкара.');
        }

        $sidecarAbsolute = null;
        $sidecarCandidates = VaultRecordSidecarPaths::sidecarAbsoluteCandidatesForSource($sourceAbsolute);
        if (count($sidecarCandidates) > 0) {
            $sidecarAbsolute = $sidecarCandidates[0];
        }
        if ($sidecarAbsolute === null || $sidecarAbsolute === '') {
            throw new \RuntimeException('Не удалось определить путь сайдкара.');
        }

        if (file_exists($sidecarAbsolute)) {
            throw new \RuntimeException('Файл сайдкар уже существует.');
        }

        $mime = '';
        if (function_exists('mime_content_type')) {
            $guessed = mime_content_type($sourceAbsolute);
            if (is_string($guessed) && $guessed !== '') {
                $mime = $guessed;
            }
        }
        if ($mime === '') {
            $mime = 'application/octet-stream';
        }

        $size = filesize($sourceAbsolute);
        if ($size === false) {
            $size = 0;
        }

        $properties = [
            'acms-type' => $this->typeSchemaRegistry->publicTypeId('content/sidecar'),
            'acms-name' => $title,
            'awn-mime' => $mime,
            'awn-size' => (int) $size,
            'awn-ocr-source' => $sourceDiskPath,
        ];
        if ($description !== '') {
            $properties['acms-description'] = $description;
        }
        $this->applyOptionalAcmsStatus($properties, $status);
        $this->applyOptionalAcmsCategory($properties, $category);
        $this->acmsManifestPropertyBridge->stampNewEntity($properties);
        $this->acmsIdIncrementService->applyNextIdToProperties($properties);
        $this->acmsManifestPropertyBridge->applyTagsProperty(
            $properties,
            $this->acmsManifestPropertyBridge->parseTagsFromInput($tagsInput)
        );

        $this->vaultService->writeFileAtomicPublic(
            $sidecarAbsolute,
            $this->manifestReader->buildFileContent($properties, "\n")
        );

        $parentListingPath = dirname($sourceDiskPath);
        if ($parentListingPath === '.' || $parentListingPath === '') {
            $parentListingPath = '';
        }
        $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $parentListingPath);
        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $sidecarDiskPath);
        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $sourceDiskPath);
    }

    /**
     * @param array<string, mixed> $properties
     */
    private function applyOptionalAcmsStatus(array &$properties, string $status): void
    {
        $status = trim($status);
        if ($status === '') {
            return;
        }

        $properties['acms-status'] = $status;
    }

    /**
     * @param array<string, mixed> $properties
     */
    private function applyOptionalAcmsCategory(array &$properties, string $categorySlug): void
    {
        $categorySlug = trim($categorySlug);
        if ($categorySlug === '') {
            return;
        }

        $properties['acms-category'] = $categorySlug;
    }
}