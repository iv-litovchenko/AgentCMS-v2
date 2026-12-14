<?php

namespace App\Service;

/**
 * Публичные SVG из material-icon-theme (sync-ui-icons.mjs → public/material-file-icons/).
 */
class MaterialFileIconService
{
    private const PUBLIC_PREFIX = '/material-file-icons/';

    private string $manifestPath;

    private string $iconsDir;

    /** @var array<string, mixed>|null */
    private ?array $manifest = null;

    public function __construct(string $projectDir)
    {
        $projectDir = rtrim($projectDir, '/');
        $this->manifestPath = $projectDir . '/resources/cms/ui/material-file-icons.json';
        $this->iconsDir = $projectDir . '/public/material-file-icons';
    }

    public function resolvePublicUrl(string $extension = '', string $fileName = '', bool $isDir = false): string
    {
        $basename = $this->resolveIconBasename($extension, $fileName, $isDir);
        $absolute = $this->iconsDir . '/' . $basename;
        if (!is_file($absolute)) {
            if ($isDir) {
                $basename = 'folder.svg';
            } else {
                $basename = 'file.svg';
            }
        }

        return self::PUBLIC_PREFIX . $basename;
    }

    public function resolveIconBasename(string $extension, string $fileName, bool $isDir): string
    {
        if ($isDir) {
            return $this->resolveFolderIconBasename($fileName);
        }

        $ext = $this->normalizeExtension($extension);
        if ($ext === '' && $fileName !== '') {
            $pos = strrpos($fileName, '.');
            if ($pos !== false) {
                $ext = strtolower(substr($fileName, $pos + 1));
            }
        }

        $definitionKey = $this->definitionKeyForExtension($ext);
        if ($definitionKey === '') {
            $definitionKey = $this->defaultFileDefinitionKey();
        }

        return $this->basenameFromDefinitionKey($definitionKey);
    }

    private function resolveFolderIconBasename(string $folderName): string
    {
        $manifest = $this->loadManifest();
        $folderKey = strtolower(trim($folderName));
        if ($folderKey !== '' && isset($manifest['folderNames']) && is_array($manifest['folderNames'])) {
            if (isset($manifest['folderNames'][$folderKey])) {
                $ref = $manifest['folderNames'][$folderKey];
                $definitionKey = $this->normalizeDefinitionRef($ref);
                if ($definitionKey !== '') {
                    return $this->basenameFromDefinitionKey($definitionKey);
                }
            }
        }

        return $this->basenameFromDefinitionKey($this->defaultFolderDefinitionKey());
    }

    private function definitionKeyForExtension(string $ext): string
    {
        if ($ext === '') {
            return '';
        }

        $manifest = $this->loadManifest();
        if (isset($manifest['fileExtensions']) && is_array($manifest['fileExtensions'])) {
            if (isset($manifest['fileExtensions'][$ext])) {
                $key = $this->normalizeDefinitionRef($manifest['fileExtensions'][$ext]);
                if ($key !== '') {
                    return $key;
                }
            }
        }
        if (isset($manifest['languageIds']) && is_array($manifest['languageIds'])) {
            if (isset($manifest['languageIds'][$ext])) {
                $key = $this->normalizeDefinitionRef($manifest['languageIds'][$ext]);
                if ($key !== '') {
                    return $key;
                }
            }
        }

        return '';
    }

    /**
     * @param mixed $ref
     */
    private function normalizeDefinitionRef($ref): string
    {
        if (is_string($ref)) {
            return trim($ref);
        }
        if (is_array($ref) && isset($ref['icon']) && is_string($ref['icon'])) {
            return trim($ref['icon']);
        }

        return '';
    }

    private function basenameFromDefinitionKey(string $definitionKey): string
    {
        if ($definitionKey === '') {
            return 'file.svg';
        }

        $manifest = $this->loadManifest();
        if (isset($manifest['iconDefinitions']) && is_array($manifest['iconDefinitions'])) {
            if (isset($manifest['iconDefinitions'][$definitionKey]) && is_array($manifest['iconDefinitions'][$definitionKey])) {
                $def = $manifest['iconDefinitions'][$definitionKey];
                if (isset($def['iconPath']) && is_string($def['iconPath']) && $def['iconPath'] !== '') {
                    return basename(str_replace('\\', '/', $def['iconPath']));
                }
            }
        }

        if (str_ends_with(strtolower($definitionKey), '.svg')) {
            return $definitionKey;
        }

        return $definitionKey . '.svg';
    }

    private function defaultFileDefinitionKey(): string
    {
        $manifest = $this->loadManifest();
        if (isset($manifest['file']) && is_string($manifest['file'])) {
            return trim($manifest['file']);
        }

        return 'file';
    }

    private function defaultFolderDefinitionKey(): string
    {
        $manifest = $this->loadManifest();
        if (isset($manifest['folder']) && is_string($manifest['folder'])) {
            return trim($manifest['folder']);
        }

        return 'folder';
    }

    private function normalizeExtension(string $extension): string
    {
        $extension = strtolower(trim($extension));
        if (str_starts_with($extension, '.')) {
            $extension = substr($extension, 1);
        }

        return $extension;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadManifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        $this->manifest = [];
        if (!is_file($this->manifestPath)) {
            return $this->manifest;
        }

        $raw = file_get_contents($this->manifestPath);
        if ($raw === false || $raw === '') {
            return $this->manifest;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $this->manifest;
        }

        $this->manifest = $decoded;

        return $this->manifest;
    }
}