<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

class VaultService
{
    public const ROOT_MANIFEST_FILENAME = 'manifest.root.md';

    private const ROOT_VAULT_TYPE_ID = 'sections/root/vault';

    private string $vaultsDir;

    private VaultManifestReader $manifestReader;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private AcmsIdIncrementService $acmsIdIncrementService;

    private AcmsIdDirectoryMarkerService $acmsIdDirectoryMarkerService;

    private VaultVaultRootPreviewStorage $vaultRootPreviewStorage;

    public function __construct(
        string $vaultsDir,
        VaultManifestReader $manifestReader,
        TypeSchemaRegistry $typeSchemaRegistry,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        AcmsIdIncrementService $acmsIdIncrementService,
        AcmsIdDirectoryMarkerService $acmsIdDirectoryMarkerService,
        VaultVaultRootPreviewStorage $vaultRootPreviewStorage
    ) {
        $this->vaultsDir = rtrim($vaultsDir, '/');
        $this->manifestReader = $manifestReader;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->acmsIdIncrementService = $acmsIdIncrementService;
        $this->acmsIdDirectoryMarkerService = $acmsIdDirectoryMarkerService;
        $this->vaultRootPreviewStorage = $vaultRootPreviewStorage;
    }

    /**
     * @return list<array{id: string, slug: string, name: string, folder: string, location: string, description: string, avatar: string, sort_order: int, acms_id: int, created_at: string, updated_at: string}>
     */
    public function list(): array
    {
        $this->ensureDirectory();

        $items = [];
        $entries = scandir($this->vaultsDir);
        if ($entries === false) {
            return [];
        }

        foreach ($entries as $entry) {
            if (!$this->isVaultDirName($entry)) {
                continue;
            }

            $vault = $this->readVaultDir($entry);
            if ($vault !== null) {
                $items[] = $vault;
            }
        }

        usort($items, function (array $a, array $b): int {
            $aSort = 0;
            if (isset($a['sort_order'])) {
                $aSort = (int) $a['sort_order'];
            }
            $bSort = 0;
            if (isset($b['sort_order'])) {
                $bSort = (int) $b['sort_order'];
            }
            if ($aSort !== $bSort) {
                if ($aSort < $bSort) {
                    return -1;
                }

                return 1;
            }

            return strcmp($a['name'], $b['name']);
        });

        return $items;
    }

    /**
     * @return list<array{id: string, slug: string, name: string, description: string, path: string, initials: string, location: string, avatar: string, acms_id: int, acms_status: string}>
     */
    public function listForDisplay(): array
    {
        $storages = [];
        foreach ($this->list() as $vault) {
            $acmsStatus = '';
            if (isset($vault['acms_status']) && is_string($vault['acms_status'])) {
                $acmsStatus = $vault['acms_status'];
            }
            $storages[] = [
                'id' => $vault['slug'],
                'slug' => $vault['slug'],
                'name' => $vault['name'],
                'description' => $vault['description'],
                'path' => $vault['folder'],
                'initials' => $this->initialsFromName($vault['name']),
                'location' => $vault['location'],
                'avatar' => $vault['avatar'],
                'acms_id' => $vault['acms_id'],
                'acms_status' => $acmsStatus,
            ];
        }

        return $storages;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    public function acmsIdPadWidthForRows(array $rows): int
    {
        $maxId = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['acms_id'])) {
                $id = (int) $row['acms_id'];
                if ($id > $maxId) {
                    $maxId = $id;
                }
            }
        }
        if ($maxId <= 0) {
            return 0;
        }

        return strlen((string) $maxId);
    }

    /**
     * @param list<array<string, mixed>> $nodes
     */
    public function acmsIdPadWidthForListingTree(array $nodes): int
    {
        $maxId = $this->maxEffectiveAcmsIdInListingTreeNodes($nodes);
        $width = 3;
        if ($maxId > 0) {
            $idLen = strlen((string) $maxId);
            if ($idLen > $width) {
                $width = $idLen;
            }
        }

        return $width;
    }

    /**
     * @param list<array<string, mixed>> $nodes
     */
    private function maxEffectiveAcmsIdInListingTreeNodes(array $nodes): int
    {
        $maxId = 0;
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            $effectiveId = $this->effectiveListingTreeAcmsId($node);
            if ($effectiveId > $maxId) {
                $maxId = $effectiveId;
            }
            if (isset($node['children']) && is_array($node['children'])) {
                $childMax = $this->maxEffectiveAcmsIdInListingTreeNodes($node['children']);
                if ($childMax > $maxId) {
                    $maxId = $childMax;
                }
            }
        }

        return $maxId;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function effectiveListingTreeAcmsId(array $node): int
    {
        $isDir = false;
        if (isset($node['is_dir']) && $node['is_dir']) {
            $isDir = true;
        }
        $sidecarDiskPath = '';
        if (isset($node['sidecar_disk_path']) && is_string($node['sidecar_disk_path'])) {
            $sidecarDiskPath = $node['sidecar_disk_path'];
        }
        $hasSidecar = !$isDir && $sidecarDiskPath !== '';
        if ($hasSidecar) {
            $sidecarId = 0;
            if (isset($node['sidecar_acms_id'])) {
                $sidecarId = (int) $node['sidecar_acms_id'];
            }
            if ($sidecarId > 0) {
                return $sidecarId;
            }
        }
        if (isset($node['acms_id'])) {
            return (int) $node['acms_id'];
        }

        return 0;
    }

    /**
     * @return array{id: string, slug: string, name: string, folder: string, location: string, description: string, avatar: string, sort_order: int, created_at: string, updated_at: string}|null
     */
    public function findById(string $id): ?array
    {
        return $this->findBySlug($id);
    }

    /**
     * @return array{id: string, slug: string, name: string, folder: string, location: string, description: string, avatar: string, sort_order: int, created_at: string, updated_at: string}|null
     */
    public function findBySlug(string $slug): ?array
    {
        if (!$this->isValidSlug($slug)) {
            return null;
        }

        if (!is_dir($this->vaultPath($slug))) {
            return null;
        }

        return $this->readVaultDir($slug);
    }

    /**
     * @param array{name: string, description?: string, slug: string, location: string, sort_order?: int} $input
     */
    public function create(array $input, ?UploadedFile $previewFile = null): array
    {
        $this->ensureDirectory();

        $name = trim($input['name']);
        $slug = $this->normalizeVaultCatalogSlug($input['slug']);
        if (!$this->isValidSlug($slug)) {
            throw new \InvalidArgumentException('Ключ папки: латиница, цифры и дефис (например demo-main).');
        }
        if (is_dir($this->vaultPath($slug))) {
            throw new \InvalidArgumentException('Папка «' . $slug . '» уже существует в vaults/.');
        }

        $location = $input['location'];
        if ($location !== 'local' && $location !== 'server') {
            $location = 'local';
        }

        $access = $this->normalizeVaultAccess($input['access'] ?? '');

        $sortOrder = $this->normalizeSortOrder($input['sort_order'] ?? 0);

        $description = '';
        if (isset($input['description']) && is_string($input['description'])) {
            $description = trim($input['description']);
        }

        if (!mkdir($this->vaultPath($slug), 0775, true) && !is_dir($this->vaultPath($slug))) {
            throw new \RuntimeException('Не удалось создать каталог хранилища.');
        }

        $properties = [
            'acms-type' => 'acms.root.vault',
            'acms-name' => $name,
            'acms-description' => $description,
            'cms-location' => $location,
            'acms-access' => $access,
            'acms-sort' => $sortOrder,
        ];
        $status = '';
        if (isset($input['status']) && is_string($input['status'])) {
            $status = trim($input['status']);
        }
        if ($status === '') {
            $status = $this->typeSchemaRegistry->defaultAcmsStatus($slug);
        }
        $properties['acms-status'] = $status;
        $this->acmsManifestPropertyBridge->stampNewEntity($properties);
        $acmsId = $this->acmsIdIncrementService->applyNextIdToProperties($properties);
        $this->acmsIdDirectoryMarkerService->ensureForDirectory($this->vaultPath($slug), $acmsId);

        if ($previewFile !== null) {
            $basename = $this->vaultRootPreviewStorage->storeUploaded($slug, $previewFile);
            $properties['acms-preview'] = $basename;
        }

        $manifestPath = $this->manifestPath($slug);
        $this->writeFileAtomic($manifestPath, $this->manifestReader->buildFileContent($properties, "\n"));

        $vault = $this->readVaultDir($slug);
        if ($vault === null) {
            throw new \RuntimeException('Vault создан, но manifest не прочитан.');
        }

        return $vault;
    }

    /**
     * @param array{name: string, description?: string, slug: string, location: string, sort_order?: int} $input
     *
     * @return array{id: string, slug: string, name: string, folder: string, location: string, description: string, avatar: string, sort_order: int, created_at: string, updated_at: string}|null
     */
    public function update(string $id, array $input, ?UploadedFile $previewFile = null, bool $removePreview = false): ?array
    {
        $existing = $this->findBySlug($id);
        if ($existing === null) {
            return null;
        }

        $name = trim($input['name']);
        $newSlug = $this->normalizeVaultCatalogSlug($input['slug']);
        if (!$this->isValidSlug($newSlug)) {
            throw new \InvalidArgumentException('Ключ папки: латиница, цифры и дефис.');
        }

        $location = $input['location'];
        if ($location !== 'local' && $location !== 'server') {
            $location = 'local';
        }

        $access = $this->normalizeVaultAccess($input['access'] ?? '');

        $sortOrder = $this->normalizeSortOrder($input['sort_order'] ?? $existing['sort_order']);

        if ($newSlug !== $existing['slug'] && is_dir($this->vaultPath($newSlug))) {
            throw new \InvalidArgumentException('Папка «' . $newSlug . '» уже занята.');
        }

        $manifestPath = $this->manifestPathForRead($existing['slug']);
        $parts = $this->manifestReader->parseFile($manifestPath);
        if ($parts === null) {
            throw new \RuntimeException(self::ROOT_MANIFEST_FILENAME . ' не найден или повреждён.');
        }

        $properties = $parts['properties'];
        $properties['acms-name'] = $name;
        $properties['cms-location'] = $location;
        $properties['acms-access'] = $access;
        $properties['acms-sort'] = $sortOrder;
        $status = '';
        if (isset($input['status']) && is_string($input['status'])) {
            $status = trim($input['status']);
        }
        if ($status !== '') {
            $properties['acms-status'] = $status;
            unset($properties['awn-status']);
        }
        $acmsId = $this->acmsIdIncrementService->ensureAssignedToProperties($properties, $this->acmsManifestPropertyBridge);
        $this->acmsManifestPropertyBridge->stampUpdated($properties);

        $typeRaw = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');
        if ($typeRaw === '') {
            $properties['acms-type'] = 'acms.root.vault';
        } elseif (str_contains($typeRaw, '/')) {
            $properties['acms-type'] = $this->typeSchemaRegistry->publicTypeId($typeRaw);
        } else {
            $properties['acms-type'] = $typeRaw;
        }

        $this->acmsManifestPropertyBridge->preserveCreateTimestamp($properties);

        $description = '';
        if (isset($input['description']) && is_string($input['description'])) {
            $description = trim($input['description']);
        }
        $properties['acms-description'] = $description;

        foreach (array_keys($properties) as $propKey) {
            if (is_string($propKey) && $this->acmsManifestPropertyBridge->isLegacyAwnKey($propKey)) {
                unset($properties[$propKey]);
            }
        }

        if ($previewFile !== null) {
            $previousPreview = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-preview');
            if ($previousPreview === '') {
                $previousPreview = $existing['avatar'];
            }
            $newPreview = $this->vaultRootPreviewStorage->storeUploaded($newSlug, $previewFile);
            $properties['acms-preview'] = $newPreview;
            unset($properties['cms-avatar']);
            unset($properties['awn-preview']);
            if ($previousPreview !== '' && $previousPreview !== $newPreview) {
                $this->removeVaultPreviewAsset($existing['slug'], $previousPreview);
            }
        } elseif ($removePreview) {
            $previousPreview = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-preview');
            if ($previousPreview === '') {
                $previousPreview = $existing['avatar'];
            }
            if ($previousPreview !== '') {
                $this->removeVaultPreviewAsset($existing['slug'], $previousPreview);
            }
            unset($properties['acms-preview']);
            unset($properties['cms-avatar']);
            unset($properties['awn-preview']);
        }

        $this->writeFileAtomic($manifestPath, $this->manifestReader->buildFileContent($properties, $parts['body']));

        if ($newSlug !== $existing['slug']) {
            $oldPath = $this->vaultPath($existing['slug']);
            $newPath = $this->vaultPath($newSlug);
            if (!rename($oldPath, $newPath)) {
                throw new \RuntimeException('Не удалось переименовать папку хранилища.');
            }
        }

        if ($acmsId > 0) {
            $this->acmsIdDirectoryMarkerService->ensureForDirectory($this->vaultPath($newSlug), $acmsId);
        }

        return $this->readVaultDir($newSlug);
    }

    public function delete(string $id): bool
    {
        if (!$this->isValidSlug($id)) {
            return false;
        }

        $dir = $this->vaultPath($id);
        if (!is_dir($dir)) {
            return false;
        }

        $vault = $this->readVaultDir($id);
        if ($vault !== null && $vault['avatar'] !== '') {
            $this->removeVaultPreviewAsset($id, $vault['avatar']);
        }

        return $this->removeDirectory($dir);
    }

    public function resolveAvatarPath(string $filename): ?string
    {
        if (!$this->isValidAvatarFilename($filename)) {
            return null;
        }

        $path = $this->avatarsDir() . '/' . $filename;
        if (!is_file($path)) {
            return null;
        }

        return $path;
    }

    public function resolveVaultPreviewPath(string $vaultSlug, string $basename): ?string
    {
        $path = $this->vaultRootPreviewStorage->resolveAbsolutePath($vaultSlug, $basename);
        if ($path !== null) {
            return $path;
        }

        return $this->resolveAvatarPath($basename);
    }

    private function removeVaultPreviewAsset(string $vaultSlug, string $basename): void
    {
        if ($basename === '') {
            return;
        }

        if ($this->vaultRootPreviewStorage->resolveAbsolutePath($vaultSlug, $basename) !== null) {
            $this->vaultRootPreviewStorage->remove($vaultSlug, $basename);

            return;
        }

        $this->removeAvatarFile($basename);
    }

    public function isValidAvatarFilename(string $filename): bool
    {
        if ($filename === '') {
            return false;
        }

        if (str_contains($filename, '/') || str_contains($filename, '\\')) {
            return false;
        }

        return (bool) preg_match('/^[a-zA-Z0-9._-]+$/', $filename);
    }

    public function readRootManifestStatus(string $slug): string
    {
        if (!$this->isValidSlug($slug)) {
            return $this->typeSchemaRegistry->defaultAcmsStatus('');
        }

        $manifestPath = $this->manifestPathForRead($slug);
        $parts = $this->manifestReader->parseFile($manifestPath);
        if ($parts === null) {
            return $this->typeSchemaRegistry->defaultAcmsStatus($slug);
        }

        $properties = $parts['properties'];
        if (!is_array($properties)) {
            return $this->typeSchemaRegistry->defaultAcmsStatus($slug);
        }

        $status = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-status');
        if ($status === '') {
            return $this->typeSchemaRegistry->defaultAcmsStatus($slug);
        }

        return $status;
    }

    /**
     * @return array<string, string>
     */
    public function acmsStatusFormChoices(): array
    {
        $choices = [];
        foreach ($this->typeSchemaRegistry->listAcmsStatusChoices('') as $row) {
            if (!isset($row['key']) || !is_string($row['key'])) {
                continue;
            }
            $label = $row['key'];
            if (isset($row['name']) && is_string($row['name']) && $row['name'] !== '') {
                $label = $row['name'];
            }
            $choices[$label] = $row['key'];
        }

        return $choices;
    }

    public function initialsFromName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '?';
        }

        $parts = preg_split('/\s+/u', $name);
        if ($parts === false || count($parts) === 0) {
            return mb_strtoupper(mb_substr($name, 0, 1));
        }

        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2));
        }

        $first = mb_substr($parts[0], 0, 1);
        $second = mb_substr($parts[1], 0, 1);

        return mb_strtoupper($first . $second);
    }

    /**
     * @return array{id: string, slug: string, name: string, folder: string, location: string, description: string, avatar: string, sort_order: int, acms_id: int, created_at: string, updated_at: string}|null
     */
    private function readVaultDir(string $slug): ?array
    {
        if (!$this->isValidSlug($slug)) {
            return null;
        }

        $manifestPath = $this->manifestPathForRead($slug);
        if (!is_file($manifestPath)) {
            return null;
        }

        $meta = $this->manifestReader->readVaultMeta($manifestPath);
        if ($meta === null) {
            return null;
        }

        $name = $meta['name'];
        if ($name === '') {
            $name = $slug;
        }

        $createdAt = $meta['created_at'];
        if ($createdAt <= 0) {
            $createdAt = $this->acmsManifestPropertyBridge->nowTimestamp();
        }

        $updatedAt = $meta['updated_at'];
        if ($updatedAt <= 0) {
            $updatedAt = $createdAt;
        }

        $typeId = 'sections/root/vault';
        if (isset($meta['type_id']) && is_string($meta['type_id']) && $meta['type_id'] !== '') {
            $typeId = $meta['type_id'];
        }

        return [
            'id' => $slug,
            'slug' => $slug,
            'name' => $name,
            'folder' => 'vaults/' . $slug,
            'location' => $meta['location'],
            'access' => $meta['access'],
            'description' => $meta['description'],
            'avatar' => $meta['avatar'],
            'type_id' => $typeId,
            'sort_order' => $meta['sort_order'],
            'acms_id' => $meta['acms_id'],
            'acms_status' => $meta['acms_status'],
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ];
    }

    private function isVaultDirName(string $name): bool
    {
        if ($name === '.' || $name === '..') {
            return false;
        }

        if ($name === 'avatars') {
            return false;
        }

        if (str_starts_with($name, '.')) {
            return false;
        }

        return $this->isValidSlug($name);
    }

    private function vaultPath(string $slug): string
    {
        return $this->vaultsDir . '/' . $slug;
    }

    public function getVaultDirectory(string $slug): ?string
    {
        $path = $this->vaultPath($slug);
        if (!is_dir($path)) {
            return null;
        }

        return $path;
    }

    public function getVaultsRootDirectory(): string
    {
        return $this->vaultsDir;
    }

    /**
     * @return list<string>
     */
    public function rootManifestReadCandidateFilenames(): array
    {
        return [
            self::ROOT_MANIFEST_FILENAME,
            NodeDiskManifestRegistry::HUB_SECTION_MANIFEST,
            NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST_SECT,
            NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST,
            NodeDiskManifestRegistry::CATEGORY_MANIFEST,
        ];
    }

    public function resolveRootManifestAbsolutePath(string $slug): ?string
    {
        $base = $this->vaultPath($slug);
        if (!is_dir($base)) {
            return null;
        }

        $i = 0;
        $candidates = $this->rootManifestReadCandidateFilenames();
        for ($i = 0; $i < count($candidates); $i = $i + 1) {
            $path = $base . '/' . $candidates[$i];
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function manifestPath(string $slug): string
    {
        return $this->vaultPath($slug) . '/' . self::ROOT_MANIFEST_FILENAME;
    }

    private function manifestPathForRead(string $slug): string
    {
        $resolved = $this->resolveRootManifestAbsolutePath($slug);
        if ($resolved !== null) {
            return $resolved;
        }

        return $this->manifestPath($slug);
    }

    /**
     * @return array{properties: array<string, mixed>, body: string, manifest_file: string}|null
     */
    public function readRootNodeManifest(string $slug): ?array
    {
        $base = $this->vaultPath($slug);
        $candidates = $this->rootManifestReadCandidateFilenames();
        foreach ($candidates as $file) {
            $path = $base . '/' . $file;
            $parsed = $this->manifestReader->parseFile($path);
            if ($parsed !== null) {
                return [
                    'properties' => $parsed['properties'],
                    'body' => $parsed['body'],
                    'manifest_file' => $file,
                ];
            }
        }

        return null;
    }

    public function readRootMarkdownBody(string $slug, string $filename): string
    {
        $filename = trim(str_replace('\\', '/', $filename), '/');
        if ($filename === '' || str_contains($filename, '/')) {
            return '';
        }

        $filename = VaultRootServiceFilename::canonicalize($filename);
        $base = $this->vaultPath($slug);
        $path = VaultRootServiceFilename::resolveExistingFilePath($base, $filename);
        if ($path === null) {
            $path = $base . '/' . $filename;
        }
        $parsed = $this->manifestReader->parseFile($path);
        if ($parsed === null) {
            return '';
        }

        return trim($parsed['body']);
    }

    private function removeAvatarFile(string $filename): void
    {
        if (!$this->isValidAvatarFilename($filename)) {
            return;
        }

        $path = $this->avatarsDir() . '/' . $filename;
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function avatarsDir(): string
    {
        return $this->vaultsDir . '/avatars';
    }

    private function ensureDirectory(): void
    {
        if (is_dir($this->vaultsDir)) {
            return;
        }
        if (!@mkdir($this->vaultsDir, 0775, true) && !is_dir($this->vaultsDir)) {
            throw new \RuntimeException(
                'Не удалось создать каталог vaults: ' . $this->vaultsDir
                . ' (проверьте VAULTS_DIR и права на запись для PHP-FPM).'
            );
        }
    }

    private function ensureAvatarsDirectory(): void
    {
        $this->ensureDirectory();
        $avatarsDir = $this->avatarsDir();
        if (is_dir($avatarsDir)) {
            return;
        }
        if (!@mkdir($avatarsDir, 0775, true) && !is_dir($avatarsDir)) {
            throw new \RuntimeException(
                'Не удалось создать каталог avatars: ' . $avatarsDir
                . ' (на хосте: chmod u+w vaults или ugo+rwx vaults для Docker).'
            );
        }
    }

    private function isValidSlug(string $slug): bool
    {
        if ($slug === '') {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $slug);
    }

    private function normalizeVaultCatalogSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return '';
        }

        return $this->typeSchemaRegistry->applyFolderSlugPrefix(self::ROOT_VAULT_TYPE_ID, $slug, '');
    }

    private function normalizeVaultAccess(mixed $value): string
    {
        if (is_string($value) && $value === 'public') {
            return 'public';
        }

        return 'private';
    }

    private function normalizeSortOrder(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return 0;
    }

    public function writeFileAtomicPublic(string $path, string $content): void
    {
        $this->writeFileAtomic($path, $content);
    }

    private function writeFileAtomic(string $path, string $content): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException('Не удалось создать каталог: ' . $dir);
            }
        }

        $tmpPath = $path . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        $handle = fopen($tmpPath, 'cb');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open temp manifest file.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Cannot lock manifest file.');
            }

            ftruncate($handle, 0);
            $written = fwrite($handle, $content);
            if ($written === false) {
                throw new \RuntimeException('Cannot write manifest file.');
            }

            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        if (!rename($tmpPath, $path)) {
            @unlink($tmpPath);
            throw new \RuntimeException('Cannot save manifest file.');
        }
    }

    private function removeDirectory(string $dir): bool
    {
        $realDir = realpath($dir);
        $realRoot = realpath($this->vaultsDir);
        if ($realDir === false || $realRoot === false) {
            return false;
        }

        if (!str_starts_with($realDir, $realRoot . DIRECTORY_SEPARATOR)) {
            return false;
        }

        $entries = scandir($realDir);
        if ($entries === false) {
            return false;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $realDir . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path)) {
                if (!$this->removeDirectory($path)) {
                    return false;
                }
                continue;
            }

            if (!unlink($path)) {
                return false;
            }
        }

        return rmdir($realDir);
    }

    public function resolveRevealAbsolutePath(string $slug, string $relativePath): ?string
    {
        $base = $this->getVaultDirectory($slug);
        if ($base === null) {
            return null;
        }

        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if (str_contains($relativePath, '..')) {
            return null;
        }

        if ($relativePath === '') {
            $realBase = realpath($base);
            if ($realBase === false) {
                return null;
            }

            return $realBase;
        }

        $target = $base . '/' . $relativePath;
        $realBase = realpath($base);
        if ($realBase === false) {
            return null;
        }

        $realTarget = realpath($target);
        if ($realTarget === false) {
            $parent = dirname($target);
            $realTarget = realpath($parent);
            if ($realTarget === false) {
                return null;
            }
        }

        if (!str_starts_with($realTarget, $realBase)) {
            return null;
        }

        return $realTarget;
    }

    public function revealInFileManager(string $slug, string $relativePath): bool
    {
        return $this->openPathInApplication($slug, $relativePath, 'finder');
    }

    public function openPathInApplication(string $slug, string $relativePath, string $application): bool
    {
        $path = $this->resolveRevealAbsolutePath($slug, $relativePath);
        if ($path === null) {
            return false;
        }

        if (PHP_OS_FAMILY !== 'Darwin') {
            return false;
        }

        if ($application === 'finder') {
            if (is_file($path)) {
                exec('open -R ' . escapeshellarg($path));
            } else {
                exec('open ' . escapeshellarg($path));
            }

            return true;
        }

        $appName = null;
        if ($application === 'cursor') {
            $appName = 'Cursor';
        } elseif ($application === 'vscode') {
            $appName = 'Visual Studio Code';
        } elseif ($application === 'antigravity') {
            $appName = 'Antigravity IDE';
        }

        if ($appName === null) {
            return false;
        }

        exec('open -a ' . escapeshellarg($appName) . ' ' . escapeshellarg($path));

        return true;
    }
}
