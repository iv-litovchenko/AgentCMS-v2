<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Вставки из буфера в тело записи: {envelope}/pasted/
 */
class VaultRecordPastedStorage
{
    private const MAX_IMAGE_BYTES = 5242880;

    private const MAX_DOCUMENT_BYTES = 20971520;

    private string $vaultsDir;

    private SlugGenerator $slugGenerator;

    public function __construct(string $vaultsDir, SlugGenerator $slugGenerator)
    {
        $this->vaultsDir = rtrim($vaultsDir, '/');
        $this->slugGenerator = $slugGenerator;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array{basename: string, relative_path: string, markdown: string, is_image: bool}
     */
    public function storeUploaded(
        string $vaultSlug,
        string $nodeDiskPath,
        array $diskNode,
        UploadedFile $file
    ): array {
        if (!$this->slugGenerator->isValidSlug($vaultSlug)) {
            throw new \InvalidArgumentException('Некорректный ключ хранилища.');
        }

        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = trim($diskNode['manifest_file']);
        }
        if ($manifestFile === '') {
            throw new \InvalidArgumentException('Вставка в pasted недоступна для этого файла.');
        }

        $this->assertUploadLimits($file);

        $pastedDir = $this->resolvePastedDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($pastedDir === null) {
            throw new \RuntimeException('Каталог pasted не найден.');
        }
        $this->ensureDirExists($pastedDir);

        $basename = $this->slugifyUploadedBasename($file);
        if (!$this->isValidBasename($basename)) {
            throw new \InvalidArgumentException('Некорректное имя файла.');
        }

        $targetPath = $pastedDir . '/' . $basename;
        if (is_file($targetPath)) {
            throw new \InvalidArgumentException('Файл уже есть в pasted/ — загрузка невозможна.');
        }

        $file->move($pastedDir, $basename);

        $relativePath = $this->resolveRelativePathFromOwner($vaultSlug, $nodeDiskPath, $manifestFile, $basename);
        $isImage = $this->isImageBasename($basename);
        $displayName = $this->resolveOriginalDisplayName($file, $basename);
        $markdown = $this->buildGithubMarkdown($relativePath, $displayName, $isImage);

        return [
            'basename' => $basename,
            'relative_path' => $relativePath,
            'markdown' => $markdown,
            'is_image' => $isImage,
        ];
    }

    private function assertUploadLimits(UploadedFile $file): void
    {
        if (!$file->isValid()) {
            throw new \InvalidArgumentException('Не удалось загрузить файл.');
        }

        $size = $file->getSize();
        $mime = $file->getMimeType();
        $isImage = false;
        if (is_string($mime) && str_starts_with($mime, 'image/')) {
            $isImage = true;
        }
        if (!$isImage) {
            $isImage = $this->isImageBasename($file->getClientOriginalName());
        }

        if ($isImage) {
            if ($size > self::MAX_IMAGE_BYTES) {
                throw new \InvalidArgumentException('Изображение: не больше 5 МБ.');
            }
            $allowed = [
                'image/jpeg',
                'image/png',
                'image/gif',
                'image/webp',
            ];
            if ($mime !== null && !in_array($mime, $allowed, true)) {
                throw new \InvalidArgumentException('Изображение: JPEG, PNG, GIF или WebP.');
            }

            return;
        }

        if ($size > self::MAX_DOCUMENT_BYTES) {
            throw new \InvalidArgumentException('Файл: не больше 20 МБ.');
        }
    }

    private function buildGithubMarkdown(string $relativePath, string $displayName, bool $isImage): string
    {
        $label = trim($displayName);
        if ($label === '') {
            $label = basename($relativePath);
        }

        if ($isImage) {
            return '![' . $this->escapeMarkdownLabel($label) . '](' . $relativePath . ')';
        }

        return '[' . $this->escapeMarkdownLabel($label) . '](' . $relativePath . ')';
    }

    private function resolveOriginalDisplayName(UploadedFile $file, string $fallbackBasename): string
    {
        $name = $file->getClientOriginalName();
        if (!is_string($name) || trim($name) === '') {
            return $fallbackBasename;
        }

        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = trim($name);
        if ($name === '' || $name === '.' || $name === '..') {
            return $fallbackBasename;
        }

        if (mb_strlen($name) > 160) {
            $name = mb_substr($name, 0, 160);
        }

        return $name;
    }

    private function escapeMarkdownLabel(string $label): string
    {
        $label = str_replace('\\', '\\\\', $label);
        $label = str_replace('[', '\\[', $label);
        $label = str_replace(']', '\\]', $label);

        return $label;
    }

    private function slugifyUploadedBasename(UploadedFile $file): string
    {
        $name = $file->getClientOriginalName();
        if (!is_string($name) || $name === '') {
            if ($this->isImageMime($file->getMimeType())) {
                $name = 'image.png';
            } else {
                $name = 'file.bin';
            }
        }
        $name = str_replace('\\', '/', $name);
        $name = basename($name);

        $ext = '';
        $dot = strrpos($name, '.');
        if ($dot !== false) {
            $ext = strtolower(substr($name, $dot + 1));
            $name = substr($name, 0, $dot);
        }
        if ($ext === '' && $this->isImageMime($file->getMimeType())) {
            $ext = $this->extensionFromImageMime($file->getMimeType());
        }
        if ($ext === '') {
            $ext = 'bin';
        }

        $stem = $this->slugGenerator->slugify($name);
        if ($stem === '') {
            $stem = 'file';
        }
        if (strlen($stem) > 80) {
            $stem = substr($stem, 0, 80);
            $stem = rtrim($stem, '-');
        }

        return $stem . '.' . $ext;
    }

    private function isImageMime(?string $mime): bool
    {
        if ($mime === null) {
            return false;
        }

        return str_starts_with($mime, 'image/');
    }

    private function extensionFromImageMime(?string $mime): string
    {
        if ($mime === 'image/jpeg') {
            return 'jpg';
        }
        if ($mime === 'image/png') {
            return 'png';
        }
        if ($mime === 'image/gif') {
            return 'gif';
        }
        if ($mime === 'image/webp') {
            return 'webp';
        }

        return 'png';
    }

    private function isImageBasename(string $basename): bool
    {
        $lower = strtolower($basename);
        if (str_ends_with($lower, '.jpg')) {
            return true;
        }
        if (str_ends_with($lower, '.jpeg')) {
            return true;
        }
        if (str_ends_with($lower, '.png')) {
            return true;
        }
        if (str_ends_with($lower, '.gif')) {
            return true;
        }
        if (str_ends_with($lower, '.webp')) {
            return true;
        }

        return false;
    }

    private function isValidBasename(string $basename): bool
    {
        if ($basename === '' || $basename === '.' || $basename === '..') {
            return false;
        }
        if (str_contains($basename, '/') || str_contains($basename, '\\')) {
            return false;
        }

        return preg_match('/^[\p{L}\p{N}._\-]+$/u', $basename) === 1;
    }

    public function resolveRelativePathFromOwner(
        string $vaultSlug,
        string $nodeDiskPath,
        string $manifestFile,
        string $basename
    ): string {
        $vaultDir = $this->vaultDir($vaultSlug);
        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $manifestFile = trim(str_replace('\\', '/', $manifestFile));
        if ($vaultDir === null) {
            return $this->fallbackPastedRelativePath($nodeDiskPath, '', $manifestFile, $basename);
        }

        $ownerDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($nodeDiskPath, $manifestFile);

        $nodeDirAbsolute = $vaultDir;
        if ($ownerDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerDiskPath;
        }

        $pastedDir = $this->resolvePastedDirAbsolutePath($vaultSlug, $nodeDiskPath, $manifestFile);
        if ($pastedDir === null) {
            return $this->fallbackPastedRelativePath($nodeDiskPath, $nodeDirAbsolute, $manifestFile, $basename);
        }

        $fileAbsolute = $pastedDir . '/' . $basename;
        $ownerAbsolutePrefix = rtrim(str_replace('\\', '/', $nodeDirAbsolute), '/');
        $fileAbsolute = str_replace('\\', '/', $fileAbsolute);
        if (!str_starts_with($fileAbsolute, $ownerAbsolutePrefix . '/')) {
            $relative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
                $nodeDiskPath,
                $nodeDirAbsolute,
                $manifestFile,
                VaultRecordEnvelope::SUBDIR_PASTED
            );
            return $this->fallbackPastedRelativePath($nodeDiskPath, $nodeDirAbsolute, $manifestFile, $basename);
        }

        $relative = substr($fileAbsolute, strlen($ownerAbsolutePrefix) + 1);

        return trim($relative, '/');
    }

    private function fallbackPastedRelativePath(
        string $nodeDiskPath,
        string $nodeDirAbsolute,
        string $manifestFile,
        string $basename
    ): string {
        if ($nodeDirAbsolute !== '') {
            $relative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
                $nodeDiskPath,
                $nodeDirAbsolute,
                $manifestFile,
                VaultRecordEnvelope::SUBDIR_PASTED
            );
            if ($relative !== '') {
                return $relative . '/' . $basename;
            }
        }

        return VaultRecordEnvelope::SUBDIR_PASTED . '/' . $basename;
    }

    private function resolvePastedDirAbsolutePath(string $vaultSlug, string $nodeDiskPath, string $manifestFile): ?string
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
            VaultRecordEnvelope::SUBDIR_PASTED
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
            throw new \RuntimeException('Не удалось создать каталог pasted: ' . $absolute);
        }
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