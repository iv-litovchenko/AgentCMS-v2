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

        if (isset($chunk['file']) && is_string($chunk['file']) && $chunk['file'] !== '') {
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

        return ['stylesheets' => $stylesheets, 'scripts' => $scripts];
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