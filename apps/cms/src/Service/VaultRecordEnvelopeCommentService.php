<?php

namespace App\Service;

class VaultRecordEnvelopeCommentService
{
    private const BODY_MAX_LENGTH = 12000;

    private VaultService $vaultService;

    private VaultManifestReader $manifestReader;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private AcmsIdIncrementService $acmsIdIncrementService;

    private VaultNodeScanner $vaultNodeScanner;

    private UiMenuService $uiMenuService;

    private VaultRecordEnvelopeFlagService $vaultRecordEnvelopeFlagService;

    private VaultDiskNodeEditService $vaultDiskNodeEditService;

    public function __construct(
        VaultService $vaultService,
        VaultManifestReader $manifestReader,
        TypeSchemaRegistry $typeSchemaRegistry,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        AcmsIdIncrementService $acmsIdIncrementService,
        VaultNodeScanner $vaultNodeScanner,
        UiMenuService $uiMenuService,
        VaultRecordEnvelopeFlagService $vaultRecordEnvelopeFlagService,
        VaultDiskNodeEditService $vaultDiskNodeEditService
    ) {
        $this->vaultService = $vaultService;
        $this->manifestReader = $manifestReader;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->acmsIdIncrementService = $acmsIdIncrementService;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->uiMenuService = $uiMenuService;
        $this->vaultRecordEnvelopeFlagService = $vaultRecordEnvelopeFlagService;
        $this->vaultDiskNodeEditService = $vaultDiskNodeEditService;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    public function buildViewContext(string $vaultSlug, string $nodeDiskPath, array $diskNode): array
    {
        $envelopeContext = $this->resolveEnvelopeContext($vaultSlug, $nodeDiskPath, $diskNode);
        if ($envelopeContext === null) {
            return [
                'record_envelope_comments_enabled' => false,
            ];
        }

        $envelopeNodeDiskPath = $envelopeContext['envelope_node_disk_path'];
        $nodeDirAbsolute = $envelopeContext['node_dir_absolute'];
        $manifestFile = $envelopeContext['manifest_file'];
        $vaultDir = $envelopeContext['vault_dir'];

        $commentsRelative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $envelopeNodeDiskPath,
            $nodeDirAbsolute,
            $manifestFile,
            VaultRecordEnvelope::SUBDIR_COMMENTS
        );
        if ($commentsRelative === '') {
            return [
                'record_envelope_comments_enabled' => false,
            ];
        }

        if (!$this->commentsAllowedForDiskNode($vaultSlug, $diskNode, $nodeDiskPath, $manifestFile)) {
            return [
                'record_envelope_comments_enabled' => false,
            ];
        }

        $envelopeBaseRelative = VaultRecordEnvelope::resolveEnvelopeBaseDiskRelative(
            $envelopeNodeDiskPath,
            $nodeDirAbsolute,
            $manifestFile
        );

        $commentDraftDiskPath = $commentsRelative . '/' . gmdate('Y-m-d_H-i-s') . '.md';
        $commentDraftDiskNode = $this->vaultDiskNodeEditService->buildSyntheticMarkdownDiskNodeForBodyPaste(
            $commentDraftDiskPath
        );
        $pasteContext = [
            'disk_node_body_paste_enabled' => false,
            'disk_node_edit_csrf_id' => '',
            'disk_node_body_paste_disk_path' => '',
            'disk_node_body_paste_storage_path' => '',
        ];
        if ($commentDraftDiskNode !== null) {
            $pasteContext = $this->vaultDiskNodeEditService->buildBodyPasteViewContext(
                $vaultSlug,
                $commentDraftDiskPath,
                $commentDraftDiskNode
            );
        }

        return array_merge(
            [
                'record_envelope_comments_enabled' => true,
                'record_envelope_comments' => $this->listComments($vaultDir, $commentsRelative),
                'record_envelope_comments_storage_path' => $commentsRelative,
                'record_envelope_base_storage_path' => $envelopeBaseRelative,
                'record_envelope_comments_action_suffix' => '~add-comment',
                'record_envelope_comment_draft_disk_path' => $commentDraftDiskPath,
            ],
            $pasteContext
        );
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    public function addComment(
        string $vaultSlug,
        string $nodeDiskPath,
        array $diskNode,
        string $body,
        string $draftCommentDiskPath = ''
    ): string {
        $body = trim($body);
        if ($body === '') {
            throw new \InvalidArgumentException('Введите текст комментария.');
        }
        if (mb_strlen($body) > self::BODY_MAX_LENGTH) {
            throw new \InvalidArgumentException('Слишком длинный комментарий.');
        }

        $envelopeContext = $this->resolveEnvelopeContext($vaultSlug, $nodeDiskPath, $diskNode);
        if ($envelopeContext === null) {
            throw new \RuntimeException('Не удалось определить конверт записи.');
        }

        $ownerNodeDiskPath = $envelopeContext['owner_node_disk_path'];
        $envelopeNodeDiskPath = $envelopeContext['envelope_node_disk_path'];
        $nodeDirAbsolute = $envelopeContext['node_dir_absolute'];
        $manifestFile = $envelopeContext['manifest_file'];
        $vaultDir = $envelopeContext['vault_dir'];
        $recordDiskPath = '';
        if (isset($envelopeContext['record_disk_path']) && is_string($envelopeContext['record_disk_path'])) {
            $recordDiskPath = trim($envelopeContext['record_disk_path']);
        }

        $commentsRelative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $envelopeNodeDiskPath,
            $nodeDirAbsolute,
            $manifestFile,
            VaultRecordEnvelope::SUBDIR_COMMENTS
        );
        if ($commentsRelative === '') {
            throw new \RuntimeException('Не удалось определить папку комментариев.');
        }

        $targetDiskPath = $recordDiskPath;
        if ($this->isRecordFileOnDisk($vaultDir, $targetDiskPath)) {
            $targetDiskPath = $recordDiskPath;
        } elseif ($manifestFile === ''
            && VaultRecordEnvelope::isDirectoryEnvelopeAnchorDiskPath($envelopeNodeDiskPath)) {
            $targetDiskPath = $envelopeNodeDiskPath;
        } else {
            $targetDiskPath = $ownerNodeDiskPath;
            if ($manifestFile !== '') {
                if ($targetDiskPath !== '') {
                    $targetDiskPath = $targetDiskPath . '/' . $manifestFile;
                } else {
                    $targetDiskPath = $manifestFile;
                }
            }
        }

        $filename = $this->resolveNewCommentFilename($commentsRelative, $draftCommentDiskPath);
        $filePath = $vaultDir . '/' . $commentsRelative . '/' . $filename;
        if (is_file($filePath)) {
            throw new \InvalidArgumentException('Комментарий с таким именем уже существует. Обновите страницу.');
        }

        $profile = $this->uiMenuService->getProfile();
        $authorName = '';
        if (isset($profile['display_name']) && is_string($profile['display_name'])) {
            $authorName = trim($profile['display_name']);
        }

        $commentProperties = [
            'acms-type' => $this->typeSchemaRegistry->publicTypeId('content/comment'),
            'awn-target' => $targetDiskPath,
        ];
        if ($authorName !== '') {
            $commentProperties['acms-author'] = $authorName;
        }
        $this->acmsManifestPropertyBridge->stampNewEntity($commentProperties);
        $this->acmsIdIncrementService->applyNextIdToProperties($commentProperties);

        $markdownBody = "\n" . $body . "\n";
        $this->vaultService->writeFileAtomicPublic(
            $filePath,
            $this->manifestReader->buildFileContent($commentProperties, $markdownBody)
        );

        if ($targetDiskPath !== '') {
            $this->vaultRecordEnvelopeFlagService->setCommentsFlag($vaultSlug, $targetDiskPath, true);
        }

        return $commentsRelative . '/' . $filename;
    }

    public function deleteComment(string $vaultSlug, string $commentDiskPath): void
    {
        $commentDiskPath = trim(str_replace('\\', '/', $commentDiskPath), '/');
        if ($commentDiskPath === '' || str_contains($commentDiskPath, '..')) {
            throw new \InvalidArgumentException('Некорректный путь.');
        }
        if (!str_ends_with($commentDiskPath, '.md')) {
            throw new \InvalidArgumentException('Можно удалять только файлы комментариев (.md).');
        }
        if (!preg_match('#/comments/[^/]+\.md$#', $commentDiskPath)) {
            throw new \InvalidArgumentException('Файл не является комментарием в конверте записи.');
        }

        $vaultDir = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($vaultDir === null) {
            throw new \RuntimeException('Хранилище не найдено.');
        }

        $absolute = $vaultDir . '/' . $commentDiskPath;
        $realVault = realpath($vaultDir);
        $realFile = realpath($absolute);
        if ($realVault === false || $realFile === false || !is_file($realFile)) {
            throw new \InvalidArgumentException('Комментарий не найден.');
        }
        if (!str_starts_with($realFile, $realVault . DIRECTORY_SEPARATOR)) {
            throw new \InvalidArgumentException('Некорректный путь.');
        }

        $targetDiskPath = '';
        $parsed = $this->manifestReader->parseFile($realFile);
        if ($parsed !== null) {
            $props = $parsed['properties'];
            if (is_array($props)) {
                $typeId = $this->acmsManifestPropertyBridge->stringProperty($props, 'acms-type');
                $expected = $this->typeSchemaRegistry->publicTypeId('content/comment');
                if ($typeId !== '' && $typeId !== $expected && $typeId !== 'awn.content.comment') {
                    throw new \InvalidArgumentException('Тип файла не является комментарием.');
                }
                $targetDiskPath = $this->acmsManifestPropertyBridge->stringProperty($props, 'acms-target');
            }
        }

        if (!unlink($realFile)) {
            throw new \RuntimeException('Не удалось удалить комментарий.');
        }

        if ($targetDiskPath !== '') {
            $commentsRelative = dirname($commentDiskPath);
            $hasComments = $this->commentMarkdownFilesCount($vaultDir, $commentsRelative) > 0;
            $this->vaultRecordEnvelopeFlagService->setCommentsFlag($vaultSlug, $targetDiskPath, $hasComments);
        }
    }

    public function deleteCommentCsrfId(string $commentDiskPath): string
    {
        return 'record_envelope_comment_delete_' . md5($commentDiskPath);
    }

    private function resolveNewCommentFilename(string $commentsRelative, string $draftCommentDiskPath): string
    {
        $commentsRelative = trim(str_replace('\\', '/', $commentsRelative), '/');
        $draftCommentDiskPath = trim(str_replace('\\', '/', $draftCommentDiskPath), '/');
        if ($draftCommentDiskPath !== '' && !str_contains($draftCommentDiskPath, '..')) {
            $prefix = $commentsRelative . '/';
            if (str_starts_with($draftCommentDiskPath, $prefix)) {
                $filename = basename($draftCommentDiskPath);
                if ($filename !== '' && str_ends_with($filename, '.md')) {
                    if (preg_match('/^[\w.\-()+ @]+$/u', $filename) === 1) {
                        return $filename;
                    }
                }
            }
        }

        return gmdate('Y-m-d_H-i-s') . '.md';
    }

    private function commentMarkdownFilesCount(string $vaultDir, string $commentsRelative): int
    {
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

    /**
     * @return list<array<string, mixed>>
     */
    private function listComments(string $vaultDir, string $commentsRelative): array
    {
        $dir = $vaultDir . '/' . $commentsRelative;
        if (!is_dir($dir)) {
            return [];
        }

        $entries = scandir($dir);
        if ($entries === false) {
            return [];
        }

        $items = [];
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

            $parsed = $this->manifestReader->parseFile($absolute);
            $body = '';
            $created = 0;
            $acmsId = 0;
            $acmsStatus = '';
            $authorName = '';
            if ($parsed !== null) {
                $body = trim($parsed['body']);
                $props = $parsed['properties'];
                if (is_array($props)) {
                    $created = $this->acmsManifestPropertyBridge->timestampProperty($props, 'acms-create');
                    $acmsId = $this->acmsManifestPropertyBridge->intProperty($props, 'acms-id');
                    $acmsStatus = $this->acmsManifestPropertyBridge->stringProperty($props, 'acms-status');
                    $authorName = $this->acmsManifestPropertyBridge->stringProperty($props, 'acms-author');
                }
            }
            if ($authorName === '') {
                $authorName = 'Пользователь';
            }
            if ($created <= 0) {
                $fromName = $this->parseTimestampFromCommentFilename($entry);
                if ($fromName > 0) {
                    $created = $fromName;
                }
            }

            $diskPath = $commentsRelative . '/' . $entry;
            $authorInitials = $this->vaultService->initialsFromName($authorName);
            $profile = $this->uiMenuService->getProfile();
            if (isset($profile['display_name']) && is_string($profile['display_name'])) {
                if (trim($profile['display_name']) === $authorName) {
                    if (isset($profile['initials']) && is_string($profile['initials'])) {
                        $fromProfile = trim($profile['initials']);
                        if ($fromProfile !== '') {
                            $authorInitials = mb_strtoupper($fromProfile);
                        }
                    }
                }
            }

            $items[] = [
                'filename' => $entry,
                'disk_path' => $diskPath,
                'author_name' => $authorName,
                'author_initials' => $authorInitials,
                'preview' => '',
                'body' => $body,
                'created_at' => $created,
                'acms_id' => $acmsId,
                'acms_status' => $acmsStatus,
                'delete_csrf_id' => $this->deleteCommentCsrfId($diskPath),
            ];
        }

        usort($items, function (array $a, array $b): int {
            $fa = '';
            $fb = '';
            if (isset($a['filename']) && is_string($a['filename'])) {
                $fa = $a['filename'];
            }
            if (isset($b['filename']) && is_string($b['filename'])) {
                $fb = $b['filename'];
            }
            if ($fa === $fb) {
                return 0;
            }
            if ($fa < $fb) {
                return -1;
            }

            return 1;
        });

        return $items;
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function commentsAllowedForDiskNode(
        string $vaultSlug,
        array $diskNode,
        string $nodeDiskPath,
        string $manifestFile
    ): bool {
        $path = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        if ($path === '') {
            return false;
        }

        if (!preg_match('/\.[^\/]+$/', $path)) {
            if ($manifestFile !== '') {
                return true;
            }

            return $this->vaultNodeScanner->isPlainDirectoryWithoutManifest($vaultSlug, $path);
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $acmsType = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');
        if ($acmsType !== '') {
            $canonical = $this->typeSchemaRegistry->normalizeTypeId($acmsType);
            if ($canonical === '') {
                $canonical = $this->typeSchemaRegistry->normalizeTypeId(
                    $this->typeSchemaRegistry->publicTypeId($acmsType)
                );
            }
            if ($canonical === 'content/comment' || $canonical === 'content/sidecar') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array{
     *     vault_dir: string,
     *     owner_node_disk_path: string,
     *     envelope_node_disk_path: string,
     *     node_dir_absolute: string,
     *     manifest_file: string,
     *     record_disk_path: string
     * }|null
     */
    private function resolveEnvelopeContext(string $vaultSlug, string $nodeDiskPath, array $diskNode): ?array
    {
        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $vaultDir = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        $anchorDiskPath = $nodeDiskPath;
        if (isset($diskNode['disk_path']) && is_string($diskNode['disk_path'])) {
            $fromNode = trim(str_replace('\\', '/', $diskNode['disk_path']), '/');
            if ($fromNode !== '') {
                $anchorDiskPath = $fromNode;
            }
        }

        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = trim($diskNode['manifest_file']);
        }

        $envelopeNodeDiskPath = $anchorDiskPath;
        $recordFileDiskPath = '';
        if ($this->isRecordFileOnDisk($vaultDir, $anchorDiskPath)) {
            $recordFileDiskPath = $anchorDiskPath;
            $manifestFile = basename($anchorDiskPath);
            $envelopeNodeDiskPath = $recordFileDiskPath;
        } elseif ($this->isRecordFileOnDisk($vaultDir, $nodeDiskPath)) {
            $recordFileDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
            $manifestFile = basename($recordFileDiskPath);
            $envelopeNodeDiskPath = $recordFileDiskPath;
        }

        $ownerNodeDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($envelopeNodeDiskPath, $manifestFile);

        $nodeDirAbsolute = $vaultDir;
        if ($ownerNodeDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerNodeDiskPath;
        }

        return [
            'vault_dir' => $vaultDir,
            'owner_node_disk_path' => $ownerNodeDiskPath,
            'envelope_node_disk_path' => $envelopeNodeDiskPath,
            'node_dir_absolute' => $nodeDirAbsolute,
            'manifest_file' => $manifestFile,
            'record_disk_path' => $recordFileDiskPath !== '' ? $recordFileDiskPath : $anchorDiskPath,
        ];
    }

    private function isRecordFileOnDisk(string $vaultDir, string $diskPath): bool
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return false;
        }

        return is_file($vaultDir . '/' . $diskPath);
    }

    private function parseTimestampFromCommentFilename(string $filename): int
    {
        $filename = trim($filename);
        if (!str_ends_with($filename, '.md')) {
            return 0;
        }
        $stem = substr($filename, 0, -3);
        $parsed = false;
        if (preg_match('/^\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}$/', $stem) === 1) {
            $parsed = \DateTimeImmutable::createFromFormat('Y-m-d_H-i-s', $stem, new \DateTimeZone('UTC'));
        } elseif (preg_match('/^\d{8}T\d{6}Z$/', $stem) === 1) {
            $parsed = \DateTimeImmutable::createFromFormat('Ymd\THis\Z', $stem, new \DateTimeZone('UTC'));
        }
        if ($parsed === false) {
            return 0;
        }

        return $parsed->getTimestamp();
    }
}