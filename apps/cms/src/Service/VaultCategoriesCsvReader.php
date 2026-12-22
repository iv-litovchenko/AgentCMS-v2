<?php

namespace App\Service;

class VaultCategoriesCsvReader
{
    public const ROOT_FILENAME = 'categories.csv';

    /** @var array<string, list<array{slug: string, name: string, emoji: string}>> */
    private array $choicesCache = [];

    private VaultNodeScanner $vaultNodeScanner;

    public function __construct(VaultNodeScanner $vaultNodeScanner)
    {
        $this->vaultNodeScanner = $vaultNodeScanner;
    }

    /**
     * @return list<array{slug: string, name: string, emoji: string}>
     */
    public function listChoices(string $vaultSlug): array
    {
        $vaultSlug = trim($vaultSlug);
        if ($vaultSlug === '') {
            return [];
        }

        if (isset($this->choicesCache[$vaultSlug])) {
            return $this->choicesCache[$vaultSlug];
        }

        $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, self::ROOT_FILENAME);
        if ($absolutePath === null || !is_file($absolutePath)) {
            $legacy = VaultRootServiceFilename::legacyBasename(self::ROOT_FILENAME);
            if ($legacy !== null) {
                $legacyPath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $legacy);
                if ($legacyPath !== null && is_file($legacyPath)) {
                    $absolutePath = $legacyPath;
                }
            }
        }
        if ($absolutePath === null || !is_file($absolutePath)) {
            $this->choicesCache[$vaultSlug] = [];

            return [];
        }

        $raw = file_get_contents($absolutePath);
        if ($raw === false || trim($raw) === '') {
            $this->choicesCache[$vaultSlug] = [];

            return [];
        }

        $choices = $this->parseCsvContent($raw);
        $this->choicesCache[$vaultSlug] = $choices;

        return $choices;
    }

    /**
     * @return array{emoji: string, name: string}
     */
    public function resolveMarkers(string $vaultSlug, string $categorySlug): array
    {
        $categorySlug = trim($categorySlug);
        if ($categorySlug === '') {
            return [
                'emoji' => '',
                'name' => '',
            ];
        }

        $choices = $this->listChoices($vaultSlug);
        $i = 0;
        for ($i = 0; $i < count($choices); $i = $i + 1) {
            if ($choices[$i]['slug'] === $categorySlug) {
                return [
                    'emoji' => $choices[$i]['emoji'],
                    'name' => $choices[$i]['name'],
                ];
            }
        }

        return [
            'emoji' => '',
            'name' => '',
        ];
    }

    public function isKnownCategorySlug(string $vaultSlug, string $slug): bool
    {
        $slug = trim($slug);
        if ($slug === '') {
            return true;
        }

        $choices = $this->listChoices($vaultSlug);
        $i = 0;
        for ($i = 0; $i < count($choices); $i = $i + 1) {
            if ($choices[$i]['slug'] === $slug) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{slug: string, name: string, emoji: string}>
     */
    private function parseCsvContent(string $raw): array
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (!is_string($raw)) {
            return [];
        }

        $lines = preg_split("/\r\n|\n|\r/", trim($raw));
        if (!is_array($lines) || count($lines) === 0) {
            return [];
        }

        $headerLine = array_shift($lines);
        if (!is_string($headerLine) || trim($headerLine) === '') {
            return [];
        }

        $headers = str_getcsv($headerLine);
        if (!is_array($headers)) {
            return [];
        }

        $slugIndex = $this->resolveColumnIndex($headers, ['slug', 'acms-slug']);
        $nameIndex = $this->resolveColumnIndex($headers, ['name', 'acms-name']);
        $emojiIndex = $this->resolveColumnIndex($headers, ['emoji', 'acms-emoji']);
        if ($slugIndex < 0 || $nameIndex < 0) {
            return [];
        }

        $choices = [];
        $lineIndex = 0;
        for ($lineIndex = 0; $lineIndex < count($lines); $lineIndex = $lineIndex + 1) {
            $line = $lines[$lineIndex];
            if (!is_string($line) || trim($line) === '') {
                continue;
            }

            $row = str_getcsv($line);
            if (!is_array($row)) {
                continue;
            }

            $slug = $this->cellAt($row, $slugIndex);
            if ($slug === '') {
                continue;
            }

            $name = $this->cellAt($row, $nameIndex);
            $emoji = '';
            if ($emojiIndex >= 0) {
                $emoji = $this->cellAt($row, $emojiIndex);
            }

            $choices[] = [
                'slug' => $slug,
                'name' => $name,
                'emoji' => $emoji,
            ];
        }

        return $choices;
    }

    /**
     * @param list<string> $headers
     * @param list<string> $candidates
     */
    private function resolveColumnIndex(array $headers, array $candidates): int
    {
        $headerIndex = 0;
        for ($headerIndex = 0; $headerIndex < count($headers); $headerIndex = $headerIndex + 1) {
            $normalized = strtolower(trim($headers[$headerIndex]));
            $candidateIndex = 0;
            for ($candidateIndex = 0; $candidateIndex < count($candidates); $candidateIndex = $candidateIndex + 1) {
                if ($normalized === strtolower($candidates[$candidateIndex])) {
                    return $headerIndex;
                }
            }
        }

        return -1;
    }

    /**
     * @param list<string|null> $row
     */
    private function cellAt(array $row, int $index): string
    {
        if ($index < 0 || $index >= count($row)) {
            return '';
        }

        $value = $row[$index];
        if (!is_string($value)) {
            if ($value === null) {
                return '';
            }

            return trim((string) $value);
        }

        return trim($value);
    }
}