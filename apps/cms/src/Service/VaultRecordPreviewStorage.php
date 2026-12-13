<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Превью узла vault: {host-dir}/0--storage/{manifest-or-record}/preview/
 * host-dir — каталог, в котором лежит manifest/файл записи (не путь к файлу).
 */
class VaultRecordPreviewStorage
{
    private string $vaultsDir;

    private NodeDiskManifestRegistry $nodeDiskManifestRegistry;

    private SlugGenerator $slugGenerator;

    public function __construct(
        string $vaultsDir,
        NodeDiskManifestRegistry $nodeDiskManifestRegistry,
        SlugGenerator $slugGenerator
    ) {
        $this->vaultsDir = rtrim($vaultsDir, '/');
        $this->nodeDiskManifestRegistry = $nodeDiskManifestRegistry;
        $this->slugGenerator = $slugGenerator;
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

        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $manifestFile = trim(str_replace('\\', '/', $manifestFile));
        if ($manifestFile === '' || str_contains($manifestFile, '..')) {
            throw new \InvalidArgumentException('Некорректный manifest узла.');
        }

        $previewDir = $this->resolvePreviewDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($previewDir === null) {
            throw new \RuntimeException('Каталог превью узла не найден.');
        }
        $this->ensurePreviewDirExists($previewDir);

        $extension = $file->getClientOriginalExtension();
        if ($extension === null || $extension === '') {
            $extension = 'jpg';
        }

        $extension = strtolower($extension);
        $extension = preg_replace('/[^a-z0-9]/', '', $extension);
        if ($extension === null || $extension === '') {
            $extension = 'jpg';
        }

        $filename = 'preview-' . bin2hex(random_bytes(6)) . '.' . $extension;
        $targetPath = $previewDir . '/' . $filename;
        if (is_file($targetPath)) {
            throw new \RuntimeException('Конфликт имени файла превью.');
        }

        $file->move($previewDir, $filename);

        return $filename;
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

        foreach ($this->listPreviewDirAbsoluteCandidates($vaultSlug, $nodeDiskPath, $manifestFile) as $previewDir) {
            if (!is_dir($previewDir)) {
                continue;
            }
            $path = $previewDir . '/' . $basename;
            if (is_file($path)) {
                return $path;
            }
        }

        $siblingDir = $this->resolveSiblingPreviewDirAbsolutePath($vaultSlug, $nodeDiskPath);
        if ($siblingDir === null || !is_dir($siblingDir)) {
            return null;
        }

        $siblingPath = $siblingDir . '/' . $basename;
        if (!is_file($siblingPath)) {
            return null;
        }

        return $siblingPath;
    }

    public function removeLocalPreviewFiles(string $vaultSlug, string $nodeDiskPath, string $manifestFile): void
    {
        foreach ($this->listPreviewDirAbsoluteCandidates($vaultSlug, $nodeDiskPath, $manifestFile) as $previewDir) {
            $this->unlinkAllPreviewImagesInDir($previewDir);
        }

        $siblingDir = $this->resolveSiblingPreviewDirAbsolutePath($vaultSlug, $nodeDiskPath);
        if ($siblingDir !== null) {
            $this->unlinkAllPreviewImagesInDir($siblingDir);
        }
    }

    private function unlinkAllPreviewImagesInDir(string $absoluteDir): void
    {
        if (!is_dir($absoluteDir)) {
            return;
        }

        $handle = opendir($absoluteDir);
        if ($handle === false) {
            return;
        }

        while (true) {
            $name = readdir($handle);
            if ($name === false) {
                break;
            }
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (!$this->isValidBasename($name)) {
                continue;
            }
            if (!$this->isPreviewImageBasename($name)) {
                continue;
            }
            $path = $absoluteDir . '/' . $name;
            if (is_file($path)) {
                unlink($path);
            }
        }

        closedir($handle);
    }

    public function remove(string $vaultSlug, string $nodeDiskPath, string $manifestFile, string $basename): void
    {
        if ($this->isExternalPreviewUrl($basename)) {
            return;
        }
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

        return preg_match('/^[a-zA-Z0-9._-]+$/', $basename) === 1;
    }

    public function isExternalPreviewUrl(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return false;
        }
        if (!str_starts_with($value, 'http://') && !str_starts_with($value, 'https://')) {
            return false;
        }

        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    public function normalizeExternalPreviewUrl(string $url): string
    {
        return trim($url);
    }

    public function resolveDisplayBasename(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        string $manifestBasename
    ): string {
        $manifestBasename = trim($manifestBasename);
        if ($manifestBasename !== '') {
            if ($this->isExternalPreviewUrl($manifestBasename)) {
                return $manifestBasename;
            }
            if ($this->resolveAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile, $manifestBasename) !== null) {
                return $manifestBasename;
            }
        }

        return $this->findLatestPreviewBasename($vaultSlug, $nodeDiskPath, $manifestFile);
    }

    public function findLatestPreviewBasename(string $vaultSlug, string $nodeDiskPath, string $manifestFile): string
    {
        $previewDir = $this->resolvePreviewDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($previewDir === null || !is_dir($previewDir)) {
            return '';
        }

        $bestName = '';
        $bestMtime = 0;
        $handle = opendir($previewDir);
        if ($handle === false) {
            return '';
        }

        while (true) {
            $name = readdir($handle);
            if ($name === false) {
                break;
            }
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (!$this->isValidBasename($name)) {
                continue;
            }
            if (!str_starts_with($name, 'preview-')) {
                continue;
            }

            $path = $previewDir . '/' . $name;
            if (!is_file($path)) {
                continue;
            }

            $mtime = filemtime($path);
            if ($mtime === false) {
                continue;
            }
            if ($mtime > $bestMtime) {
                $bestMtime = $mtime;
                $bestName = $name;
            }
        }

        closedir($handle);

        return $bestName;
    }

    /**
     * Превью для строк листинга: acms-preview, иначе одна картинка в preview/ (любое имя).
     */
    public function resolveListingPreviewBasename(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        string $manifestBasename
    ): string {
        $manifestBasename = trim($manifestBasename);
        if ($manifestBasename !== '') {
            if ($this->isExternalPreviewUrl($manifestBasename)) {
                return $manifestBasename;
            }
            if ($this->resolveAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile, $manifestBasename) !== null) {
                return $manifestBasename;
            }
        }

        $fromEnvelope = $this->findSingleImagePreviewBasename($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($fromEnvelope !== '') {
            return $fromEnvelope;
        }

        return $this->findSingleImageInDiskPreviewSubdir($vaultSlug, $nodeDiskPath);
    }

    public function findSingleImagePreviewBasename(string $vaultSlug, string $nodeDiskPath, string $manifestFile): string
    {
        foreach ($this->listPreviewDirAbsoluteCandidates($vaultSlug, $nodeDiskPath, $manifestFile) as $previewDir) {
            if (!is_dir($previewDir)) {
                continue;
            }
            $found = $this->scanAbsoluteDirForSingleImage($previewDir);
            if ($found !== '') {
                return $found;
            }
        }

        return '';
    }

    public function findSingleImageInDiskPreviewSubdir(string $vaultSlug, string $nodeDiskPath): string
    {
        $previewDir = $this->resolveSiblingPreviewDirAbsolutePath($vaultSlug, $nodeDiskPath);
        if ($previewDir === null || !is_dir($previewDir)) {
            return '';
        }

        return $this->scanDirectoryForSingleImageBasename($previewDir);
    }

    public function scanDirectoryForSingleImageBasename(string $absoluteDir): string
    {
        if (!is_dir($absoluteDir)) {
            return '';
        }

        return $this->scanAbsoluteDirForSingleImage($absoluteDir);
    }

    private function scanAbsoluteDirForSingleImage(string $absoluteDir): string
    {
        $bestName = '';
        $bestMtime = 0;
        $firstName = '';
        $count = 0;
        $handle = opendir($absoluteDir);
        if ($handle === false) {
            return '';
        }

        while (true) {
            $name = readdir($handle);
            if ($name === false) {
                break;
            }
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (!$this->isValidBasename($name)) {
                continue;
            }
            if (!$this->isPreviewImageBasename($name)) {
                continue;
            }

            $path = $absoluteDir . '/' . $name;
            if (!is_file($path)) {
                continue;
            }

            $count++;
            if ($firstName === '') {
                $firstName = $name;
            }

            $mtime = filemtime($path);
            if ($mtime === false) {
                continue;
            }
            if ($mtime > $bestMtime) {
                $bestMtime = $mtime;
                $bestName = $name;
            }
        }

        closedir($handle);

        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            if ($firstName !== '') {
                return $firstName;
            }

            return '';
        }
        if ($bestName !== '') {
            return $bestName;
        }

        return $firstName;
    }

    private function resolveSiblingPreviewDirAbsolutePath(string $vaultSlug, string $nodeDiskPath): ?string
    {
        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return null;
        }

        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        if ($nodeDiskPath === '' || str_contains($nodeDiskPath, '..')) {
            return null;
        }

        return $vaultDir . '/' . $nodeDiskPath . '/' . VaultRecordEnvelope::SUBDIR_PREVIEW;
    }

    private function isPreviewImageBasename(string $basename): bool
    {
        $ext = pathinfo($basename, PATHINFO_EXTENSION);
        if (!is_string($ext) || $ext === '') {
            return false;
        }
        $ext = strtolower($ext);
        if ($ext === 'jpg') {
            return true;
        }
        if ($ext === 'jpeg') {
            return true;
        }
        if ($ext === 'png') {
            return true;
        }
        if ($ext === 'gif') {
            return true;
        }
        if ($ext === 'webp') {
            return true;
        }

        return false;
    }

    private function resolvePreviewDirAbsolutePath(string $vaultSlug, string $nodeDiskPath, string $manifestFile): ?string
    {
        $candidates = $this->listPreviewDirAbsoluteCandidates($vaultSlug, $nodeDiskPath, $manifestFile);
        if (count($candidates) === 0) {
            return null;
        }

        return $candidates[0];
    }

    /**
     * @return list<string>
     */
    private function listPreviewDirAbsoluteCandidates(string $vaultSlug, string $nodeDiskPath, string $manifestFile): array
    {
        $vaultDir = $this->vaultDir($vaultSlug);
        if ($vaultDir === null) {
            return [];
        }

        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $manifestFile = trim(str_replace('\\', '/', $manifestFile));
        $ownerDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($nodeDiskPath, $manifestFile);

        $nodeDirAbsolute = $vaultDir;
        if ($ownerDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerDiskPath;
        }

        $seen = [];
        $absolutePaths = [];

        $pushRelative = function (string $relative) use ($vaultDir, &$seen, &$absolutePaths): void {
            $relative = trim(str_replace('\\', '/', $relative), '/');
            if ($relative === '' || str_contains($relative, '..')) {
                return;
            }
            if (isset($seen[$relative])) {
                return;
            }
            $seen[$relative] = true;
            $absolutePaths[] = $vaultDir . '/' . $relative;
        };

        $envelopePreview = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $nodeDiskPath,
            $nodeDirAbsolute,
            $manifestFile,
            VaultRecordEnvelope::SUBDIR_PREVIEW
        );
        if ($envelopePreview !== '') {
            $pushRelative($envelopePreview);
        }

        $envelopeKey = VaultRecordEnvelope::resolveEnvelopeKey($nodeDiskPath, $manifestFile);
        if ($ownerDiskPath !== '') {
            $pushRelative($ownerDiskPath . '/' . $envelopeKey . '/' . VaultRecordEnvelope::SUBDIR_PREVIEW);
            $storageIndex = 0;
            $storageNames = VaultNodeStorage::storageContainerDirNamesNewestFirst();
            for ($storageIndex = 0; $storageIndex < count($storageNames); $storageIndex = $storageIndex + 1) {
                $storageDirName = $storageNames[$storageIndex];
                $pushRelative($ownerDiskPath . '/' . $storageDirName . '/' . $envelopeKey . '/' . VaultRecordEnvelope::SUBDIR_PREVIEW);
            }
        } else {
            $pushRelative($envelopeKey . '/' . VaultRecordEnvelope::SUBDIR_PREVIEW);
        }

        if ($ownerDiskPath !== '') {
            $pushRelative($ownerDiskPath . '/' . VaultRecordEnvelope::SUBDIR_PREVIEW);
        }

        return $absolutePaths;
    }

    private function ensurePreviewDirExists(string $absolute): void
    {
        if (is_dir($absolute)) {
            return;
        }
        if (!@mkdir($absolute, 0775, true) && !is_dir($absolute)) {
            throw new \RuntimeException('Не удалось создать каталог превью: ' . $absolute);
        }
    }

    private function resolveDiskNodeManifestAbsolutePath(string $vaultDir, string $diskPath): ?string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        foreach ($this->resolveReadCandidates($vaultDir, $diskPath) as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function resolveReadCandidates(string $base, string $diskPath): array
    {
        $candidates = [];

        if ($diskPath === '') {
            $candidates[] = $base . '/' . VaultService::ROOT_MANIFEST_FILENAME;
            $candidates[] = $base . '/' . NodeDiskManifestRegistry::HUB_SECTION_MANIFEST;
            $candidates[] = $base . '/' . NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST_SECT;
            $candidates[] = $base . '/' . NodeDiskManifestRegistry::LEGACY_HUB_SECTION_MANIFEST;
            $candidates[] = $base . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST;
            foreach ($this->nodeDiskManifestRegistry->fixed() as $fixed) {
                $candidates[] = $base . '/' . $fixed;
            }

            return $candidates;
        }

        $directFile = $base . '/' . $diskPath;
        if (is_file($directFile)) {
            $candidates[] = $directFile;
        }

        foreach ($this->nodeDiskManifestRegistry->hubSectionManifestFilenames() as $hubManifest) {
            $candidates[] = $base . '/' . $diskPath . '/' . $hubManifest;
        }
        $candidates[] = $base . '/' . $diskPath . '/' . NodeDiskManifestRegistry::CATEGORY_MANIFEST;
        $candidates[] = $base . '/' . $diskPath . '.section.md';

        $basename = basename($diskPath);
        if ($this->nodeDiskManifestRegistry->isNodeManifestFilename($basename)) {
            $candidates[] = $base . '/' . $diskPath;
        }

        return $candidates;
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