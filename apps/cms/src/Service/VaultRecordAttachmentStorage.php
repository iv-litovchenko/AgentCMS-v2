<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Вложения записи: {host-dir}/0--storage/{manifest-or-record}/attachments/
 */
class VaultRecordAttachmentStorage
{
    public static function isEnvelopeAttachmentFileDiskPath(string $diskPath): bool
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '') {
            return false;
        }

        return str_contains($diskPath, '/attachments/');
    }

    /**
     * Путь md-записи-владельца для файла в …/attachments/….
     */
    public static function resolveOwnerRecordDiskPathFromAttachmentFileDiskPath(string $attachmentFileDiskPath): string
    {
        $attachmentFileDiskPath = trim(str_replace('\\', '/', $attachmentFileDiskPath), '/');
        if ($attachmentFileDiskPath === '' || !str_contains($attachmentFileDiskPath, '/attachments/')) {
            return '';
        }

        $parts = explode('/attachments/', $attachmentFileDiskPath, 2);
        if (count($parts) < 1) {
            return '';
        }
        $envelopePath = trim($parts[0], '/');
        if ($envelopePath === '') {
            return '';
        }

        $envelopeKey = basename($envelopePath);
        $ownerDir = dirname($envelopePath);
        if ($ownerDir === '.' || $ownerDir === '') {
            return $envelopeKey;
        }

        return $ownerDir . '/' . $envelopeKey;
    }

    private string $vaultsDir;

    private SlugGenerator $slugGenerator;

    public function __construct(string $vaultsDir, SlugGenerator $slugGenerator)
    {
        $this->vaultsDir = rtrim($vaultsDir, '/');
        $this->slugGenerator = $slugGenerator;
    }

    /**
     * @return list<array{basename: string, size: int, size_label: string}>
     */
    public function listItems(string $vaultSlug, string $nodeDiskPath, string $manifestFile): array
    {
        $dir = $this->resolveAttachmentsDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($dir === null || !is_dir($dir)) {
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
            if (!$this->isValidBasename($entry)) {
                continue;
            }
            if (VaultRecordSidecarPaths::isSidecarFilename($entry)) {
                continue;
            }
            $absolute = $dir . '/' . $entry;
            if (!is_file($absolute)) {
                continue;
            }
            $size = filesize($absolute);
            if ($size === false) {
                $size = 0;
            }
            $items[] = [
                'basename' => $entry,
                'size' => $size,
                'size_label' => $this->formatBytes($size),
            ];
        }

        usort($items, function (array $a, array $b): int {
            return strcmp($a['basename'], $b['basename']);
        });

        return $items;
    }

    public function resolveAttachmentsDirectoryDiskPath(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile
    ): string {
        $absolute = $this->resolveAttachmentsDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($absolute === null) {
            return '';
        }
        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return '';
        }
        $prefix = $vaultDir . '/';
        if (!str_starts_with($absolute, $prefix)) {
            return '';
        }

        return trim(substr($absolute, strlen($prefix)), '/');
    }

    public function resolveAttachmentFileDiskPath(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        string $basename
    ): string {
        $dirDiskPath = $this->resolveAttachmentsDirectoryDiskPath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($dirDiskPath === '') {
            return '';
        }
        if (!$this->isValidBasename($basename)) {
            return '';
        }

        return $dirDiskPath . '/' . $basename;
    }

    public function storeUploaded(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        UploadedFile $file
    ): string {
        if (!$this->slugGenerator->isValidSlug($vaultSlug)) {
            throw new \InvalidArgumentException('Некорректный ключ хранилища.');
        }

        $attachmentsDir = $this->resolveAttachmentsDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($attachmentsDir === null) {
            throw new \RuntimeException('Каталог вложений узла не найден.');
        }
        $this->ensureDirExists($attachmentsDir);

        $filename = $this->resolveUniqueFilename($attachmentsDir, $file);
        $targetPath = $attachmentsDir . '/' . $filename;
        if (is_file($targetPath)) {
            throw new \RuntimeException('Конфликт имени файла вложения.');
        }

        $file->move($attachmentsDir, $filename);

        return $filename;
    }

    /**
     * @param list<UploadedFile>              $files
     * @param array<string, string> $conflictPolicies
     *
     * @return array{count: int, overwritten: int, renamed: int}
     */
    public function uploadFiles(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        array $files,
        array $conflictPolicies = []
    ): array {
        if (!$this->slugGenerator->isValidSlug($vaultSlug)) {
            throw new \InvalidArgumentException('Некорректный ключ хранилища.');
        }

        $attachmentsDir = $this->resolveAttachmentsDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($attachmentsDir === null) {
            throw new \RuntimeException('Каталог вложений узла не найден.');
        }
        $this->ensureDirExists($attachmentsDir);

        if (count($files) === 0) {
            throw new \InvalidArgumentException('Выберите один или несколько файлов.');
        }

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

            $safeName = $this->sanitizeOriginalFilename($file);
            if ($safeName === '') {
                $index++;
                continue;
            }

            $existingPolicy = 'rename';
            $policyKey = (string) $index;
            if (isset($conflictPolicies[$policyKey]) && $conflictPolicies[$policyKey] === 'overwrite') {
                $existingPolicy = 'overwrite';
            }

            $target = $attachmentsDir . '/' . $safeName;
            if (is_file($target)) {
                if ($existingPolicy === 'overwrite') {
                    $overwritten++;
                } else {
                    $before = $safeName;
                    $safeName = $this->resolveUniqueFilenameForBasename($attachmentsDir, $safeName);
                    $target = $attachmentsDir . '/' . $safeName;
                    if ($safeName !== $before) {
                        $renamed++;
                    }
                }
            }

            $file->move($attachmentsDir, $safeName);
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

    public function resolveAbsolutePath(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        string $basename
    ): ?string {
        if (!$this->isValidBasename($basename)) {
            return null;
        }

        $attachmentsDir = $this->resolveAttachmentsDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($attachmentsDir === null || !is_dir($attachmentsDir)) {
            return null;
        }

        $path = $attachmentsDir . '/' . $basename;
        if (!is_file($path)) {
            return null;
        }

        return $path;
    }

    public function remove(string $vaultSlug, string $nodeDiskPath, string $manifestFile, string $basename): void
    {
        if (!$this->isValidBasename($basename)) {
            return;
        }

        $path = $this->resolveAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile, $basename);
        if ($path === null) {
            return;
        }

        unlink($path);
    }

    public function isValidBasename(string $basename): bool
    {
        if ($basename === '') {
            return false;
        }

        if (str_contains($basename, '/') || str_contains($basename, '\\') || str_contains($basename, '..')) {
            return false;
        }

        return preg_match('/^[\p{L}\p{N}._\-() +@]+$/u', $basename) === 1;
    }

    private function resolveUniqueFilename(string $attachmentsDir, UploadedFile $file): string
    {
        $base = $this->sanitizeOriginalFilename($file);
        $filename = $base;
        $suffix = 2;
        while (is_file($attachmentsDir . '/' . $filename)) {
            $filename = $this->appendNumericSuffix($base, $suffix);
            $suffix = $suffix + 1;
            if ($suffix > 99) {
                throw new \RuntimeException('Слишком много одноимённых вложений.');
            }
        }

        return $filename;
    }

    private function sanitizeOriginalFilename(UploadedFile $file): string
    {
        $name = $file->getClientOriginalName();
        if (!is_string($name) || $name === '') {
            $name = 'attachment.bin';
        }
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = preg_replace('/[^\p{L}\p{N}._\-() +@]/u', '_', $name);
        if (!is_string($name) || $name === '' || $name === '.' || $name === '..') {
            $name = 'attachment.bin';
        }
        if (mb_strlen($name) > 120) {
            $name = mb_substr($name, 0, 120);
        }

        return $name;
    }

    private function resolveUniqueFilenameForBasename(string $attachmentsDir, string $basename): string
    {
        $filename = $basename;
        $suffix = 2;
        while (is_file($attachmentsDir . '/' . $filename)) {
            $filename = $this->appendNumericSuffix($basename, $suffix);
            $suffix = $suffix + 1;
            if ($suffix > 99) {
                throw new \RuntimeException('Слишком много одноимённых вложений.');
            }
        }

        return $filename;
    }

    private function appendNumericSuffix(string $basename, int $suffix): string
    {
        $dot = strrpos($basename, '.');
        if ($dot === false) {
            return $basename . '-' . (string) $suffix;
        }
        $stem = substr($basename, 0, $dot);
        $ext = substr($basename, $dot + 1);

        return $stem . '-' . (string) $suffix . '.' . $ext;
    }

    private function resolveAttachmentsDirAbsolutePath(string $vaultSlug, string $nodeDiskPath, string $manifestFile): ?string
    {
        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $manifestFile = trim(str_replace('\\', '/', $manifestFile));
        $ownerDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($nodeDiskPath, $manifestFile);

        $nodeDirAbsolute = $vaultDir;
        if ($ownerDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerDiskPath;
        }

        $relative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $nodeDiskPath,
            $nodeDirAbsolute,
            $manifestFile,
            VaultRecordEnvelope::SUBDIR_ATTACHMENTS
        );
        if ($relative === '') {
            return null;
        }

        return $vaultDir . '/' . $relative;
    }

    private function ensureDirExists(string $absolute): void
    {
        if (is_dir($absolute)) {
            return;
        }
        if (!@mkdir($absolute, 0775, true) && !is_dir($absolute)) {
            throw new \RuntimeException('Не удалось создать каталог вложений: ' . $absolute);
        }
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

    private function vaultDir(string $slug): ?string
    {
        if (!$this->slugGenerator->isValidSlug($slug)) {
            return null;
        }

        $path = $this->vaultsDir . '/' . $slug;
        if (!is_dir($path)) {
            return null;
        }

        return $path;
    }
}