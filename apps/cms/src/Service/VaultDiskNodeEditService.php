<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

class VaultDiskNodeEditService
{
    public const MODE_NODE_MANIFEST = 'node_manifest';

    public const MODE_MARKDOWN = 'markdown';

    public const MODE_TEXT = 'text';

    private VaultNodeScanner $vaultNodeScanner;

    private VaultManifestReader $manifestReader;

    private VaultService $vaultService;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private AcmsIdIncrementService $acmsIdIncrementService;

    private AcmsIdDirectoryMarkerService $acmsIdDirectoryMarkerService;

    private VaultRecordPreviewStorage $vaultRecordPreviewStorage;

    private VaultRecordAttachmentStorage $vaultRecordAttachmentStorage;

    private VaultRecordPastedStorage $vaultRecordPastedStorage;

    private VaultRecordHistoryService $vaultRecordHistoryService;

    private VaultCategoriesCsvReader $vaultCategoriesCsvReader;

    private VaultShieldSecretService $vaultShieldSecretService;

    public function __construct(
        VaultNodeScanner $vaultNodeScanner,
        VaultManifestReader $manifestReader,
        VaultService $vaultService,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        AcmsIdIncrementService $acmsIdIncrementService,
        AcmsIdDirectoryMarkerService $acmsIdDirectoryMarkerService,
        VaultRecordPreviewStorage $vaultRecordPreviewStorage,
        VaultRecordAttachmentStorage $vaultRecordAttachmentStorage,
        VaultRecordPastedStorage $vaultRecordPastedStorage,
        VaultRecordHistoryService $vaultRecordHistoryService,
        VaultCategoriesCsvReader $vaultCategoriesCsvReader,
        VaultShieldSecretService $vaultShieldSecretService
    ) {
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->manifestReader = $manifestReader;
        $this->vaultService = $vaultService;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->acmsIdIncrementService = $acmsIdIncrementService;
        $this->acmsIdDirectoryMarkerService = $acmsIdDirectoryMarkerService;
        $this->vaultRecordPreviewStorage = $vaultRecordPreviewStorage;
        $this->vaultRecordAttachmentStorage = $vaultRecordAttachmentStorage;
        $this->vaultRecordPastedStorage = $vaultRecordPastedStorage;
        $this->vaultRecordHistoryService = $vaultRecordHistoryService;
        $this->vaultCategoriesCsvReader = $vaultCategoriesCsvReader;
        $this->vaultShieldSecretService = $vaultShieldSecretService;
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    public function resolveEditMode(array $diskNode): string
    {
        $file = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $file = $diskNode['manifest_file'];
        }
        if ($file === NodeDiskManifestRegistry::HUB_SECTION_MANIFEST
            || $file === NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST
            || $file === NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST_SECT
            || $file === VaultService::ROOT_MANIFEST_FILENAME) {
            return self::MODE_NODE_MANIFEST;
        }
        if (str_ends_with($file, '.section.md')) {
            return self::MODE_NODE_MANIFEST;
        }
        if (str_ends_with($file, '.md')) {
            return self::MODE_MARKDOWN;
        }

        return self::MODE_TEXT;
    }

    public function resolveCsrfTokenId(string $diskPath): string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');

        return 'vault_disk_node_edit_' . md5($diskPath);
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    public function canPatchAcmsStatus(array $diskNode): bool
    {
        $mode = $this->resolveEditMode($diskNode);
        if ($mode === self::MODE_NODE_MANIFEST) {
            return true;
        }
        if ($mode === self::MODE_MARKDOWN) {
            return true;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    public function patchAcmsStatus(string $vaultSlug, string $diskPath, array $diskNode, string $status): void
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $status = trim($status);
        if ($status === '') {
            throw new \InvalidArgumentException('Укажите статус.');
        }
        if (!$this->canPatchAcmsStatus($diskNode)) {
            throw new \InvalidArgumentException('Статус нельзя изменить для этого узла.');
        }

        $mode = $this->resolveEditMode($diskNode);
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $name = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name');
        if ($name === '' && isset($properties['name']) && is_string($properties['name'])) {
            $name = trim($properties['name']);
        }
        $description = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-description');
        if ($description === '' && isset($properties['description']) && is_string($properties['description'])) {
            $description = trim($properties['description']);
        }
        $category = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-category');
        $body = '';
        if (isset($diskNode['body']) && is_string($diskNode['body'])) {
            $body = $diskNode['body'];
        }

        $this->save(
            $vaultSlug,
            $diskPath,
            $diskNode,
            $mode,
            $name,
            $description,
            $body,
            '',
            $status,
            $category
        );
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    public function resolveBodyPasteEnabled(array $diskNode): bool
    {
        $editMode = $this->resolveEditMode($diskNode);
        if ($editMode !== self::MODE_NODE_MANIFEST && $editMode !== self::MODE_MARKDOWN) {
            return false;
        }
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = trim($diskNode['manifest_file']);
        }
        if ($manifestFile === '') {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array{
     *     disk_node_body_paste_enabled: bool,
     *     disk_node_edit_csrf_id: string,
     *     disk_node_body_paste_disk_path: string,
     *     disk_node_body_paste_storage_path: string
     * }
     */
    public function buildBodyPasteViewContext(string $vaultSlug, string $diskPath, array $diskNode): array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $disabled = [
            'disk_node_body_paste_enabled' => false,
            'disk_node_edit_csrf_id' => '',
            'disk_node_body_paste_disk_path' => '',
            'disk_node_body_paste_storage_path' => '',
        ];
        if (!$this->resolveBodyPasteEnabled($diskNode)) {
            return $disabled;
        }

        return [
            'disk_node_body_paste_enabled' => true,
            'disk_node_edit_csrf_id' => $this->resolveCsrfTokenId($diskPath),
            'disk_node_body_paste_disk_path' => $diskPath,
            'disk_node_body_paste_storage_path' => $this->resolveBodyPasteStorageDiskPath(
                $vaultSlug,
                $diskPath,
                $diskNode
            ),
        ];
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function resolveBodyPasteStorageDiskPath(string $vaultSlug, string $diskPath, array $diskNode): string
    {
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = trim($diskNode['manifest_file']);
        }
        if ($manifestFile === '') {
            return '';
        }

        $vaultDir = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($vaultDir === null) {
            return '';
        }

        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        $ownerDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($diskPath, $manifestFile);
        $nodeDirAbsolute = $vaultDir;
        if ($ownerDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerDiskPath;
        }

        $relative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $diskPath,
            $nodeDirAbsolute,
            $manifestFile,
            VaultRecordEnvelope::SUBDIR_PASTED
        );
        if ($relative === '') {
            return '';
        }

        $ownerDiskPath = trim($ownerDiskPath, '/');
        if ($ownerDiskPath !== '') {
            $prefix = $ownerDiskPath . '/';
            if (str_starts_with($relative, $prefix)) {
                $relative = substr($relative, strlen($prefix));
            }
        }

        return VaultNodeStorage::canonicalizeRecordRelativeStoragePrefix($relative);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolveDiskNodeForBodyPaste(string $vaultSlug, string $diskPath): ?array
    {
        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $diskPath);
        if ($diskNode !== null) {
            return $diskNode;
        }

        return $this->buildSyntheticMarkdownDiskNodeForBodyPaste($diskPath);
    }

    /**
     * Черновик комментария: pasted/ у файла, который появится при сохранении формы.
     *
     * @return array<string, mixed>|null
     */
    public function buildSyntheticMarkdownDiskNodeForBodyPaste(string $diskPath): ?array
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return null;
        }
        if (!str_ends_with($diskPath, '.md')) {
            return null;
        }
        if (preg_match('#/comments/[^/]+\.md$#', $diskPath) !== 1) {
            return null;
        }

        $filename = basename($diskPath);
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return null;
        }

        return [
            'properties' => [],
            'body' => '',
            'manifest_file' => $filename,
            'disk_path' => $diskPath,
            'had_yaml_frontmatter' => false,
        ];
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    public function save(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        string $mode,
        string $name,
        string $description,
        string $body,
        string $rawText,
        string $status = '',
        string $category = '',
        ?UploadedFile $previewFile = null,
        bool $removePreview = false,
        string $previewUrl = '',
        string $webUrl = '',
        array $attachmentFiles = [],
        array $removeAttachmentBasenames = []
    ): void {
        $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $diskPath);
        if ($absolutePath === null) {
            throw new \InvalidArgumentException('Файл узла не найден.');
        }

        $category = trim($category);
        if ($category !== '' && !$this->vaultCategoriesCsvReader->isKnownCategorySlug($vaultSlug, $category)) {
            throw new \InvalidArgumentException('Выберите категорию из CATEGORIES.csv.');
        }

        if ($previewFile !== null) {
            $previewBasename = $this->applyPreviewUpload($vaultSlug, $diskPath, $diskNode, $previewFile);
            if (!isset($diskNode['properties']) || !is_array($diskNode['properties'])) {
                $diskNode['properties'] = [];
            }
            $diskNode['properties']['acms-preview'] = $previewBasename;
            unset($diskNode['properties']['awn-preview']);
        } elseif ($removePreview) {
            $diskNode = $this->clearPreviewOnDiskNode($vaultSlug, $diskPath, $diskNode);
        } else {
            $diskNode = $this->applyPreviewExternalUrlOnSave($vaultSlug, $diskPath, $diskNode, $previewUrl);
        }

        if (!isset($diskNode['properties']) || !is_array($diskNode['properties'])) {
            $diskNode['properties'] = [];
        }
        $diskNode['properties'] = $this->applyAcmsWebUrlToProperties($diskNode['properties'], $webUrl);

        $this->applyAttachmentChanges($vaultSlug, $diskPath, $diskNode, $attachmentFiles, $removeAttachmentBasenames);
        $this->syncAttachmentsFlagInDiskNode($vaultSlug, $diskPath, $diskNode);

        $previousFileContent = file_get_contents($absolutePath);
        if ($previousFileContent === false) {
            $previousFileContent = '';
        }

        $content = '';
        if ($mode === self::MODE_NODE_MANIFEST) {
            $content = $this->buildNodeManifestContent($diskNode, $name, $description, $body, $status, $category);
        } elseif ($mode === self::MODE_MARKDOWN) {
            $content = $this->buildMarkdownContent($diskNode, $name, $description, $body, $status, $category);
        } else {
            $content = $rawText;
        }

        $contentForDisk = $this->vaultShieldSecretService->sealFileContentForDisk($vaultSlug, $content);

        $nextVersion = $this->vaultRecordHistoryService->archiveBeforeWriteIfNeeded(
            $vaultSlug,
            $diskPath,
            $diskNode,
            $absolutePath,
            $previousFileContent,
            $contentForDisk
        );
        if ($nextVersion > 0) {
            if (!isset($diskNode['properties']) || !is_array($diskNode['properties'])) {
                $diskNode['properties'] = [];
            }
            $diskNode['properties']['acms-version'] = $nextVersion;
            unset($diskNode['properties']['awn-version']);
            if ($mode === self::MODE_NODE_MANIFEST) {
                $content = $this->buildNodeManifestContent($diskNode, $name, $description, $body, $status, $category);
            } elseif ($mode === self::MODE_MARKDOWN) {
                $content = $this->buildMarkdownContent($diskNode, $name, $description, $body, $status, $category);
            }
            $contentForDisk = $this->vaultShieldSecretService->sealFileContentForDisk($vaultSlug, $content);
        }

        $this->vaultService->writeFileAtomicPublic($absolutePath, $contentForDisk);
        $this->ensureFolderIdMarkerAfterManifestWrite($absolutePath);

        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $diskPath);
        $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $diskPath);
    }

    public function validateExternalHttpUrl(string $url, string $fieldLabel): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (!$this->vaultRecordPreviewStorage->isExternalPreviewUrl($url)) {
            return $fieldLabel . ': укажите корректный URL (http или https).';
        }

        return null;
    }

    public function validatePreviewExternalUrl(string $url): ?string
    {
        return $this->validateExternalHttpUrl($url, 'Превью');
    }

    public function validateWebUrl(string $url): ?string
    {
        return $this->validateExternalHttpUrl($url, 'Веб-источник');
    }

    public function validatePreviewUpload(?UploadedFile $file): ?string
    {
        if ($file === null) {
            return null;
        }
        if (!$file->isValid()) {
            return 'Не удалось загрузить файл превью.';
        }

        $maxBytes = 5 * 1024 * 1024;
        if ($file->getSize() > $maxBytes) {
            return 'Превью: не больше 5 МБ.';
        }

        $mime = $file->getMimeType();
        if ($mime === null) {
            return 'Не удалось определить тип файла.';
        }

        $allowed = [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
        ];
        if (!in_array($mime, $allowed, true)) {
            return 'Загрузите изображение JPEG, PNG, GIF или WebP.';
        }

        return null;
    }

    /**
     * @param list<UploadedFile> $files
     */
    public function validateAttachmentUploads(array $files): ?string
    {
        if (count($files) === 0) {
            return null;
        }

        $maxBytes = 25 * 1024 * 1024;
        $i = 0;
        for ($i = 0; $i < count($files); $i = $i + 1) {
            $file = $files[$i];
            if (!$file instanceof UploadedFile) {
                continue;
            }
            if (!$file->isValid()) {
                return 'Не удалось загрузить одно из вложений.';
            }
            if ($file->getSize() > $maxBytes) {
                return 'Вложение: не больше 25 МБ на файл.';
            }
        }

        return null;
    }

    /**
     * @param list<UploadedFile> $attachmentFiles
     * @param list<string> $removeAttachmentBasenames
     * @param array<string, mixed> $diskNode
     */
    private function applyAttachmentChanges(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        array $attachmentFiles,
        array $removeAttachmentBasenames
    ): void {
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            return;
        }

        $r = 0;
        for ($r = 0; $r < count($removeAttachmentBasenames); $r = $r + 1) {
            $basename = $removeAttachmentBasenames[$r];
            if (!is_string($basename)) {
                continue;
            }
            $basename = trim($basename);
            if ($basename === '') {
                continue;
            }
            $this->vaultRecordAttachmentStorage->remove($vaultSlug, $diskPath, $manifestFile, $basename);
        }

        $f = 0;
        for ($f = 0; $f < count($attachmentFiles); $f = $f + 1) {
            $file = $attachmentFiles[$f];
            if (!$file instanceof UploadedFile) {
                continue;
            }
            $this->vaultRecordAttachmentStorage->storeUploaded($vaultSlug, $diskPath, $manifestFile, $file);
        }
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function syncAttachmentsFlagInDiskNode(string $vaultSlug, string $diskPath, array &$diskNode): void
    {
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            return;
        }

        $items = $this->vaultRecordAttachmentStorage->listItems($vaultSlug, $diskPath, $manifestFile);
        if (!isset($diskNode['properties']) || !is_array($diskNode['properties'])) {
            $diskNode['properties'] = [];
        }

        $hasAttachments = count($items) > 0;
        $this->acmsManifestPropertyBridge->applyBoolFlag(
            $diskNode['properties'],
            AcmsManifestPropertyBridge::PROP_ATTACHMENTS_FLAG,
            $hasAttachments
        );
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function applyPreviewUpload(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        UploadedFile $previewFile
    ): string {
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            throw new \InvalidArgumentException('Не удалось определить manifest узла для превью.');
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $previousPreview = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-preview');
        if ($previousPreview !== '' && !$this->vaultRecordPreviewStorage->isExternalPreviewUrl($previousPreview)) {
            $this->vaultRecordPreviewStorage->remove($vaultSlug, $diskPath, $manifestFile, $previousPreview);
        }
        $this->vaultRecordPreviewStorage->removeLocalPreviewFiles($vaultSlug, $diskPath, $manifestFile);

        $basename = $this->vaultRecordPreviewStorage->storeUploaded(
            $vaultSlug,
            $diskPath,
            $manifestFile,
            $previewFile
        );

        return $basename;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    public function clearPreviewOnDiskNode(string $vaultSlug, string $diskPath, array $diskNode): array
    {
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            return $diskNode;
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $basename = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-preview');
        if ($basename !== '' && $this->vaultRecordPreviewStorage->isExternalPreviewUrl($basename)) {
            unset($properties['acms-preview']);
            unset($properties['awn-preview']);
            $diskNode['properties'] = $properties;

            return $diskNode;
        }

        if ($basename === '') {
            $basename = $this->vaultRecordPreviewStorage->findLatestPreviewBasename(
                $vaultSlug,
                $diskPath,
                $manifestFile
            );
        }

        if ($basename !== '') {
            $this->vaultRecordPreviewStorage->remove($vaultSlug, $diskPath, $manifestFile, $basename);
        }

        unset($properties['acms-preview']);
        unset($properties['awn-preview']);
        $diskNode['properties'] = $properties;

        return $diskNode;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    private function applyPreviewExternalUrlOnSave(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        string $previewUrl
    ): array {
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            return $diskNode;
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $current = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-preview');
        $previewUrl = $this->vaultRecordPreviewStorage->normalizeExternalPreviewUrl($previewUrl);

        if ($previewUrl !== '') {
            $this->vaultRecordPreviewStorage->removeLocalPreviewFiles($vaultSlug, $diskPath, $manifestFile);
            $properties['acms-preview'] = $previewUrl;
            unset($properties['awn-preview']);
            $diskNode['properties'] = $properties;

            return $diskNode;
        }

        if ($this->vaultRecordPreviewStorage->isExternalPreviewUrl($current)) {
            unset($properties['acms-preview']);
            unset($properties['awn-preview']);
            $diskNode['properties'] = $properties;
        }

        return $diskNode;
    }

    /**
     * Если файл превью на диске есть, а acms-preview в manifest потерян — дописывает свойство.
     *
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    public function repairPreviewInManifestIfFileOnDisk(string $vaultSlug, string $diskPath, array $diskNode): array
    {
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            return $diskNode;
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $fromManifest = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-preview');
        if ($this->vaultRecordPreviewStorage->isExternalPreviewUrl($fromManifest)) {
            return $diskNode;
        }

        $display = $this->vaultRecordPreviewStorage->resolveDisplayBasename(
            $vaultSlug,
            $diskPath,
            $manifestFile,
            $fromManifest
        );
        if ($display === '') {
            return $diskNode;
        }

        if ($fromManifest === $display) {
            return $diskNode;
        }

        $properties['acms-preview'] = $display;
        unset($properties['awn-preview']);
        $this->acmsManifestPropertyBridge->stampUpdated($properties);

        $body = '';
        if (isset($diskNode['body']) && is_string($diskNode['body'])) {
            $body = $diskNode['body'];
        }

        $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $diskPath);
        if ($absolutePath === null) {
            return $diskNode;
        }

        $content = $this->manifestReader->buildFileContent($properties, $body);
        $content = $this->vaultShieldSecretService->sealFileContentForDisk($vaultSlug, $content);
        $this->vaultService->writeFileAtomicPublic($absolutePath, $content);

        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $diskPath);
        $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $diskPath);

        $diskNode['properties'] = $properties;

        return $diskNode;
    }

    /**
     * Загрузка превью с диска (paste / ajax) без правки остальных полей записи.
     *
     * @param array<string, mixed> $diskNode
     *
     * @return string basename файла в preview/
     */
    public function uploadPreviewImage(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        UploadedFile $previewFile
    ): string {
        $validationError = $this->validatePreviewUpload($previewFile);
        if ($validationError !== null) {
            throw new \InvalidArgumentException($validationError);
        }

        $basename = $this->applyPreviewUpload($vaultSlug, $diskPath, $diskNode, $previewFile);

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $properties['acms-preview'] = $basename;
        unset($properties['awn-preview']);
        $this->acmsManifestPropertyBridge->stampUpdated($properties);

        $body = '';
        if (isset($diskNode['body']) && is_string($diskNode['body'])) {
            $body = $diskNode['body'];
        }

        $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $diskPath);
        if ($absolutePath === null) {
            throw new \InvalidArgumentException('Файл узла не найден.');
        }

        $content = $this->manifestReader->buildFileContent($properties, $body);
        $content = $this->vaultShieldSecretService->sealFileContentForDisk($vaultSlug, $content);
        $this->vaultService->writeFileAtomicPublic($absolutePath, $content);

        $this->vaultNodeScanner->forgetDiskNodeRead($vaultSlug, $diskPath);
        $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $diskPath);

        return $basename;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array{basename: string, relative_path: string, markdown: string, is_image: bool}
     */
    public function uploadBodyPastedFile(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        UploadedFile $file
    ): array {
        $result = $this->vaultRecordPastedStorage->storeUploaded($vaultSlug, $diskPath, $diskNode, $file);
        $this->vaultNodeScanner->forgetDiskDirectoryListing($vaultSlug, $diskPath);

        return $result;
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return array<string, mixed>
     */
    private function applyAcmsWebUrlToProperties(array $properties, string $webUrl): array
    {
        $webUrl = trim($webUrl);
        if ($webUrl === '') {
            unset($properties['acms-web-url']);
            unset($properties['awn-web-url']);

            return $properties;
        }

        $properties['acms-web-url'] = $webUrl;
        unset($properties['awn-web-url']);

        return $properties;
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function buildNodeManifestContent(
        array $diskNode,
        string $name,
        string $description,
        string $body,
        string $status = '',
        string $category = ''
    ): string {
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $properties['acms-name'] = $name;
        $properties['acms-description'] = $description;
        $properties = $this->applyAcmsStatusToProperties($properties, $status);
        $properties = $this->applyAcmsCategoryToProperties($properties, $category);
        $this->acmsIdIncrementService->ensureAssignedToProperties($properties, $this->acmsManifestPropertyBridge);
        $this->acmsManifestPropertyBridge->stampUpdated($properties);

        return $this->manifestReader->buildFileContent($properties, $body);
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function buildMarkdownContent(
        array $diskNode,
        string $name,
        string $description,
        string $body,
        string $status = '',
        string $category = ''
    ): string {
        if (isset($diskNode['had_yaml_frontmatter']) && $diskNode['had_yaml_frontmatter'] === false) {
            return $body;
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        if (count($properties) === 0) {
            return $body;
        }

        if ($this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name') !== ''
            || isset($properties['acms-name'])
            || isset($properties['awn-name'])) {
            $properties['acms-name'] = $name;
            unset($properties['awn-name']);
        } elseif (isset($properties['name'])) {
            $properties['name'] = $name;
        } else {
            $properties['acms-name'] = $name;
        }

        if ($this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-description') !== ''
            || isset($properties['acms-description'])
            || isset($properties['awn-description'])) {
            $properties['acms-description'] = $description;
            unset($properties['awn-description']);
        } elseif (isset($properties['description'])) {
            $properties['description'] = $description;
        } else {
            $properties['acms-description'] = $description;
        }

        $properties = $this->applyAcmsStatusToProperties($properties, $status);
        $properties = $this->applyAcmsCategoryToProperties($properties, $category);

        $this->acmsIdIncrementService->ensureAssignedToProperties($properties, $this->acmsManifestPropertyBridge);

        if (isset($properties['acms-update']) || isset($properties['awn-update'])) {
            $this->acmsManifestPropertyBridge->stampUpdated($properties);
        }

        return $this->manifestReader->buildFileContent($properties, $body);
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return array<string, mixed>
     */
    private function applyAcmsStatusToProperties(array $properties, string $status): array
    {
        $status = trim($status);
        if ($status === '') {
            return $properties;
        }

        $properties['acms-status'] = $status;
        unset($properties['awn-status']);

        return $properties;
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return array<string, mixed>
     */
    private function applyAcmsCategoryToProperties(array $properties, string $categorySlug): array
    {
        $categorySlug = trim($categorySlug);
        if ($categorySlug === '') {
            unset($properties['acms-category']);
            unset($properties['awn-category']);

            return $properties;
        }

        $properties['acms-category'] = $categorySlug;
        unset($properties['awn-category']);

        return $properties;
    }

    private function ensureFolderIdMarkerAfterManifestWrite(string $manifestAbsolutePath): void
    {
        if (!$this->isFolderEntityManifestPath($manifestAbsolutePath)) {
            return;
        }

        $parts = $this->manifestReader->parseFile($manifestAbsolutePath);
        if ($parts === null) {
            return;
        }

        $acmsId = $this->acmsManifestPropertyBridge->intProperty($parts['properties'], 'acms-id');
        if ($acmsId < 1) {
            return;
        }

        $folder = dirname($manifestAbsolutePath);
        $this->acmsIdDirectoryMarkerService->ensureForDirectory($folder, $acmsId);
    }

    private function isFolderEntityManifestPath(string $absolutePath): bool
    {
        $basename = basename($absolutePath);
        if ($basename === NodeDiskManifestRegistry::HUB_SECTION_MANIFEST) {
            return true;
        }
        if ($basename === VaultService::ROOT_MANIFEST_FILENAME) {
            return true;
        }
        if ($basename === NodeDiskManifestRegistry::CATEGORY_MANIFEST) {
            return true;
        }
        if (str_ends_with($basename, '.section.md')) {
            return true;
        }

        return false;
    }
}
