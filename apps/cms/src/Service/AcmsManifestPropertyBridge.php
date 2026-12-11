<?php

namespace App\Service;

/**
 * Ключи frontmatter manifest: канон acms-*, legacy awn-*.
 */
class AcmsManifestPropertyBridge
{
    public const PROP_ATTACHMENTS_FLAG = 'acms-attachments-flag';

    public const PROP_MATERIALS_FLAG = 'acms-materials-flag';

    public const PROP_COMMENTS_FLAG = 'acms-comments-flag';

    /**
     * @param array<string, mixed> $properties
     */
    public function stringProperty(array $properties, string $acmsKey): string
    {
        $acmsKey = trim($acmsKey);
        if ($acmsKey === '') {
            return '';
        }

        $value = $this->rawString($properties, $acmsKey);
        if ($value !== '') {
            return $value;
        }

        $legacy = $this->legacyKeyForAcms($acmsKey);
        if ($legacy === '') {
            return '';
        }

        return $this->rawString($properties, $legacy);
    }

    /**
     * @param array<string, mixed> $properties
     */
    /**
     * @param array<string, mixed> $properties
     */
    public function boolProperty(array $properties, string $acmsKey): bool
    {
        $acmsKey = trim($acmsKey);
        if ($acmsKey === '') {
            return false;
        }

        if (array_key_exists($acmsKey, $properties)) {
            return $this->normalizeBool($properties[$acmsKey]);
        }

        $legacy = $this->legacyKeyForAcms($acmsKey);
        if ($legacy !== '' && array_key_exists($legacy, $properties)) {
            return $this->normalizeBool($properties[$legacy]);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function applyBoolFlag(array &$properties, string $acmsKey, bool $value): void
    {
        $acmsKey = trim($acmsKey);
        if ($acmsKey === '') {
            return;
        }

        $legacy = $this->legacyKeyForAcms($acmsKey);

        if ($value) {
            $properties[$acmsKey] = true;
            if ($legacy !== '') {
                unset($properties[$legacy]);
            }

            return;
        }

        unset($properties[$acmsKey]);
        if ($legacy !== '') {
            unset($properties[$legacy]);
        }
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function intProperty(array $properties, string $acmsKey): int
    {
        $acmsKey = trim($acmsKey);
        if ($acmsKey === '') {
            return 0;
        }

        if (array_key_exists($acmsKey, $properties)) {
            return $this->normalizeInt($properties[$acmsKey]);
        }

        $legacy = $this->legacyKeyForAcms($acmsKey);
        if ($legacy !== '' && array_key_exists($legacy, $properties)) {
            return $this->normalizeInt($properties[$legacy]);
        }

        return 0;
    }

    public function acmsKeyFromAny(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }
        if (str_starts_with($key, 'acms-')) {
            return $key;
        }
        if (str_starts_with($key, 'awn-')) {
            return 'acms-' . substr($key, strlen('awn-'));
        }

        return $key;
    }

    public function isLegacyAwnKey(string $key): bool
    {
        return str_starts_with(trim($key), 'awn-');
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function hasCanonicalKey(array $properties, string $legacyAwnKey): bool
    {
        $acmsKey = $this->acmsKeyFromAny($legacyAwnKey);
        if ($acmsKey === '' || $acmsKey === $legacyAwnKey) {
            return false;
        }

        return array_key_exists($acmsKey, $properties);
    }

    public function legacyKeyForAcms(string $acmsKey): string
    {
        if (!str_starts_with($acmsKey, 'acms-')) {
            return '';
        }

        return 'awn-' . substr($acmsKey, strlen('acms-'));
    }

    /**
     * @return list<string>
     */
    public function parseTagsFromInput(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/[,;]+/u', $raw);
        if ($parts === false) {
            return [];
        }

        $seen = [];
        $tags = [];
        $i = 0;
        for ($i = 0; $i < count($parts); $i = $i + 1) {
            $tag = trim($parts[$i]);
            if ($tag === '') {
                continue;
            }
            $key = mb_strtolower($tag, 'UTF-8');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $tags[] = $tag;
        }

        return $tags;
    }

    /**
     * @param array<string, mixed> $properties
     * @param list<string>         $tags
     */
    public function applyTagsProperty(array &$properties, array $tags): void
    {
        if (count($tags) === 0) {
            return;
        }

        $properties['acms-tags'] = $tags;
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return array<string, mixed>
     */
    public function stripLegacyAwnDuplicates(array $properties): array
    {
        $result = $properties;
        foreach (array_keys($properties) as $key) {
            if (!is_string($key) || !$this->isLegacyAwnKey($key)) {
                continue;
            }
            if ($this->hasCanonicalKey($result, $key)) {
                unset($result[$key]);
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $properties
     */
    private function rawString(array $properties, string $key): string
    {
        if (!isset($properties[$key]) || !is_string($properties[$key])) {
            return '';
        }

        return trim($properties[$key]);
    }

    private function normalizeBool(mixed $value): bool
    {
        if ($value === true) {
            return true;
        }
        if ($value === false) {
            return false;
        }
        if (is_int($value) && $value === 1) {
            return true;
        }
        if (is_string($value)) {
            $lower = strtolower(trim($value));
            if ($lower === 'true' || $lower === '1' || $lower === 'yes') {
                return true;
            }
        }

        return false;
    }

    private function normalizeInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return 0;
    }

    public function nowTimestamp(): int
    {
        return time();
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function timestampProperty(array $properties, string $acmsKey): int
    {
        $acmsKey = trim($acmsKey);
        if ($acmsKey === '') {
            return 0;
        }

        if (array_key_exists($acmsKey, $properties)) {
            $parsed = $this->parseTimestampValue($properties[$acmsKey]);
            if ($parsed > 0) {
                return $parsed;
            }
        }

        $legacy = $this->legacyKeyForAcms($acmsKey);
        if ($legacy !== '' && array_key_exists($legacy, $properties)) {
            return $this->parseTimestampValue($properties[$legacy]);
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function stampNewEntity(array &$properties): void
    {
        $now = $this->nowTimestamp();
        $properties['acms-create'] = $now;
        $properties['acms-update'] = $now;
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function stampUpdated(array &$properties): void
    {
        $properties['acms-update'] = $this->nowTimestamp();
        unset($properties['awn-update']);
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function preserveCreateTimestamp(array &$properties): void
    {
        $created = $this->timestampProperty($properties, 'acms-create');
        if ($created > 0) {
            $properties['acms-create'] = $created;
        }
        if (array_key_exists('awn-create', $properties)) {
            unset($properties['awn-create']);
        }
    }

    private function parseTimestampValue(mixed $value): int
    {
        if (is_int($value)) {
            if ($value > 0) {
                return $value;
            }

            return 0;
        }
        if (is_float($value)) {
            $asInt = (int) $value;
            if ($asInt > 0) {
                return $asInt;
            }

            return 0;
        }
        if (!is_string($value)) {
            return 0;
        }

        $trim = trim($value);
        if ($trim === '') {
            return 0;
        }
        if (preg_match('/^-?\d+$/', $trim) === 1) {
            $asInt = (int) $trim;
            if ($asInt > 0) {
                return $asInt;
            }

            return 0;
        }

        try {
            $dt = new \DateTimeImmutable($trim);

            return $dt->getTimestamp();
        } catch (\Exception $exception) {
            return 0;
        }
    }
}
