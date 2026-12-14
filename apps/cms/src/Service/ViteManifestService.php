<?php

namespace App\Service;

class ViteManifestService
{
    private string $manifestPath;

    /** @var array<string, mixed>|null */
    private ?array $manifestCache = null;

    private ?bool $manifestMissing = null;

    public function __construct(string $manifestPath)
    {
        $this->manifestPath = $manifestPath;
    }

    public function isManifestMissing(): bool
    {
        if ($this->manifestMissing === null) {
            $this->loadManifest();
        }

        return $this->manifestMissing === true;
    }

    /**
     * @return array{stylesheets: list<string>, scripts: list<string>}
     */
    public function resolveEntryAssets(string $entryKey): array
    {
        $chunk = $this->getChunk($entryKey);
        if ($chunk === null) {
            return ['stylesheets' => [], 'scripts' => []];
        }

        $stylesheets = [];
        $scripts = [];
        $visitedImportKeys = [];

        $this->collectChunkAssets($chunk, $stylesheets, $scripts, $visitedImportKeys, true);

        return [
            'stylesheets' => array_values(array_unique($stylesheets)),
            'scripts' => array_values(array_unique($scripts)),
        ];
    }

    /**
     * @param list<string> $stylesheets
     * @param list<string> $scripts
     * @param array<string, bool> $visitedImportKeys
     * @param array<string, mixed> $chunk
     */
    private function collectChunkAssets(
        array $chunk,
        array &$stylesheets,
        array &$scripts,
        array &$visitedImportKeys,
        bool $isEntryRoot
    ): void {
        if ($isEntryRoot && isset($chunk['file']) && is_string($chunk['file']) && $chunk['file'] !== '') {
            if ($this->isStylePath($chunk['file'])) {
                $stylesheets[] = $this->publicUrl($chunk['file']);
            } else {
                $scripts[] = $this->publicUrl($chunk['file']);
            }
        }

        if (isset($chunk['css']) && is_array($chunk['css'])) {
            foreach ($chunk['css'] as $cssPath) {
                if (!is_string($cssPath) || $cssPath === '') {
                    continue;
                }
                $stylesheets[] = $this->publicUrl($cssPath);
            }
        }

        if (!isset($chunk['imports']) || !is_array($chunk['imports'])) {
            return;
        }

        $manifest = $this->loadManifest();
        if ($manifest === null) {
            return;
        }

        foreach ($chunk['imports'] as $importKey) {
            if (!is_string($importKey) || $importKey === '') {
                continue;
            }
            if (isset($visitedImportKeys[$importKey])) {
                continue;
            }
            $visitedImportKeys[$importKey] = true;

            if (!isset($manifest[$importKey]) || !is_array($manifest[$importKey])) {
                continue;
            }

            $this->collectChunkAssets($manifest[$importKey], $stylesheets, $scripts, $visitedImportKeys, false);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getChunk(string $entryKey): ?array
    {
        $manifest = $this->loadManifest();
        if ($manifest === null) {
            return null;
        }

        if (isset($manifest[$entryKey]) && is_array($manifest[$entryKey])) {
            return $manifest[$entryKey];
        }

        foreach ($manifest as $chunk) {
            if (!is_array($chunk)) {
                continue;
            }
            if (isset($chunk['name']) && is_string($chunk['name']) && $chunk['name'] === $entryKey) {
                return $chunk;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadManifest(): ?array
    {
        if ($this->manifestCache !== null) {
            return $this->manifestCache;
        }

        if (!is_file($this->manifestPath)) {
            $this->manifestMissing = true;
            $this->manifestCache = null;

            return null;
        }

        $raw = file_get_contents($this->manifestPath);
        if ($raw === false) {
            $this->manifestMissing = true;
            $this->manifestCache = null;

            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->manifestMissing = true;
            $this->manifestCache = null;

            return null;
        }

        $this->manifestMissing = false;
        $this->manifestCache = $decoded;

        return $this->manifestCache;
    }

    private function publicUrl(string $relativePath): string
    {
        return '/build/' . ltrim($relativePath, '/');
    }

    private function isStylePath(string $path): bool
    {
        $lower = strtolower($path);

        return str_ends_with($lower, '.css');
    }
}