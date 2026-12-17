<?php

namespace App\Service;

class VaultShieldSecretService
{
    public const MASTER_PASSWORD_FILENAME = 'acms-master-password.txt';

    public const FRONTMATTER_FLAG = 'acms-shield-secrets';

    public const PAYLOAD_PREFIX = 'acms-encrypt-v1:';

    private const LEGACY_PAYLOAD_PREFIX = 'acms1:';

    private const SHIELD_PATTERN = '/\x{1F6E1}\x{FE0F}?\s*\(([^)]+)\)/u';

    private const ALIAS_PATTERN = '/\x{1F3AD}\x{FE0F}?\s*\(([^)]+)\)/u';

    private VaultService $vaultService;

    public function __construct(VaultService $vaultService)
    {
        $this->vaultService = $vaultService;
    }

    public function readMasterPassword(): ?string
    {
        $path = $this->vaultService->getVaultsRootDirectory() . '/' . self::MASTER_PASSWORD_FILENAME;
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        return $trimmed;
    }

    public function sealFileContentForDisk(string $vaultSlug, string $content): string
    {
        $master = $this->readMasterPassword();
        if ($master === null) {
            return $content;
        }

        $content = $this->transformAliasMarkers(
            $content,
            function (string $inner) use ($master): string {
                if ($this->isSealedAliasPayload($inner)) {
                    return $inner;
                }
                $parsed = $this->parseAliasInner($inner);
                $encrypted = $this->encryptPayload($parsed['value'], $master);

                return $this->appendAliasToInner($encrypted, $parsed['alias']);
            }
        );

        return $this->transformShieldMarkers(
            $content,
            function (string $inner) use ($master): string {
                if ($this->isSealedPayload($inner)) {
                    return $inner;
                }
                $parsed = $this->parseShieldInner($inner);
                $encrypted = $this->encryptPayload($parsed['value'], $master);

                return $this->appendMaskToInner($encrypted, $parsed['s'], $parsed['e']);
            }
        );
    }

    public function revealFileContentForUi(string $vaultSlug, string $content): string
    {
        $master = $this->readMasterPassword();
        if ($master === null) {
            return $content;
        }

        $content = $this->transformAliasMarkers(
            $content,
            function (string $inner) use ($master): string {
                if (!$this->isSealedAliasPayload($inner)) {
                    return $inner;
                }
                $parsed = $this->parseAliasInner($inner);
                $plain = $this->decryptPayload($parsed['value'], $master);
                if ($plain === null) {
                    return $inner;
                }

                return $this->appendAliasToInner($plain, $parsed['alias']);
            }
        );

        return $this->transformShieldMarkers(
            $content,
            function (string $inner) use ($master): string {
                if (!$this->isSealedPayload($inner)) {
                    return $inner;
                }
                $parsed = $this->parseShieldInner($inner);
                $plain = $this->decryptPayload($parsed['value'], $master);
                if ($plain === null) {
                    return $inner;
                }

                return $this->appendMaskToInner($plain, $parsed['s'], $parsed['e']);
            }
        );
    }

    /**
     * Контекст для AI: 🎭(…|подпись) → только подпись (реальное имя не отдаётся).
     */
    /**
     * Расшифровка inner маркера 🛡️ или 🎭 (только sealed) для AJAX-reveal в превью.
     *
     * @return array{value: string}|null
     */
    /**
     * Расшифровка вставленной строки: blob, inner с маской или целый маркер 🛡️(…)/🎭(…).
     */
    public function decryptUserSuppliedCipherText(string $input): ?string
    {
        $master = $this->readMasterPassword();
        if ($master === null) {
            return null;
        }

        $text = trim($input);
        if ($text === '') {
            return null;
        }

        if (preg_match(self::SHIELD_PATTERN, $text, $shieldMatches)) {
            $innerReveal = $this->revealSealedMarkerInner('shield', $shieldMatches[1]);
            if ($innerReveal !== null) {
                return $innerReveal['value'];
            }
        }

        if (preg_match(self::ALIAS_PATTERN, $text, $aliasMatches)) {
            $innerReveal = $this->revealSealedMarkerInner('alias', $aliasMatches[1]);
            if ($innerReveal !== null) {
                return $innerReveal['value'];
            }
        }

        $parsed = $this->parseShieldInner($text);
        if ($this->sealedPayloadPrefixLength($parsed['value']) > 0) {
            $plain = $this->decryptPayload($parsed['value'], $master);
            if ($plain !== null) {
                return $plain;
            }
        }

        if ($this->sealedPayloadPrefixLength($text) > 0) {
            return $this->decryptPayload($text, $master);
        }

        return null;
    }

    public function revealSealedMarkerInner(string $markerKind, string $inner): ?array
    {
        $master = $this->readMasterPassword();
        if ($master === null) {
            return null;
        }

        $kind = trim($markerKind);
        if ($kind === 'shield') {
            $parsed = $this->parseShieldInner($inner);
            if (!$this->isSealedPayload($inner)) {
                if ($parsed['value'] === '') {
                    return null;
                }

                return ['value' => $parsed['value']];
            }
            $plain = $this->decryptPayload($parsed['value'], $master);
            if ($plain === null) {
                return null;
            }

            return ['value' => $plain];
        }

        if ($kind === 'alias') {
            $parsed = $this->parseAliasInner($inner);
            if (!$this->isSealedAliasPayload($inner)) {
                if ($parsed['value'] === '') {
                    return null;
                }

                return ['value' => $parsed['value']];
            }
            $plain = $this->decryptPayload($parsed['value'], $master);
            if ($plain === null) {
                return null;
            }

            return ['value' => $plain];
        }

        return null;
    }

    public function substituteAliasMarkersForContext(string $content): string
    {
        $result = preg_replace_callback(
            self::ALIAS_PATTERN,
            function (array $matches): string {
                $parsed = $this->parseAliasInner($matches[1]);
                if ($parsed['alias'] !== '') {
                    return $parsed['alias'];
                }

                return '•••';
            },
            $content
        );
        if ($result === null) {
            return $content;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    public function revealDiskNodeForUi(string $vaultSlug, array $diskNode): array
    {
        if ($this->readMasterPassword() === null) {
            return $diskNode;
        }
        if (isset($diskNode['body']) && is_string($diskNode['body'])) {
            $diskNode['body'] = $this->revealFileContentForUi($vaultSlug, $diskNode['body']);
        }
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $diskNode['properties'] = $this->revealPropertiesForUi($vaultSlug, $diskNode['properties']);
        }

        return $diskNode;
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return array<string, mixed>
     */
    private function revealPropertiesForUi(string $vaultSlug, array $properties): array
    {
        $out = [];
        foreach ($properties as $key => $value) {
            if (is_string($value)) {
                $out[$key] = $this->revealFileContentForUi($vaultSlug, $value);
            } elseif (is_array($value)) {
                $out[$key] = $this->revealPropertiesForUi($vaultSlug, $value);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * @param callable(string): string $mapInner
     */
    /**
     * @param callable(string): string $mapInner
     */
    private function transformAliasMarkers(string $content, callable $mapInner): string
    {
        $result = preg_replace_callback(
            self::ALIAS_PATTERN,
            function (array $matches) use ($mapInner): string {
                $full = $matches[0];
                $inner = $matches[1];
                $mapped = $mapInner($inner);
                $openPos = mb_strpos($full, '(');
                if ($openPos === false) {
                    return $full;
                }
                $prefix = mb_substr($full, 0, $openPos + 1);

                return $prefix . $mapped . ')';
            },
            $content
        );
        if ($result === null) {
            return $content;
        }

        return $result;
    }

    /**
     * @param callable(string): string $mapInner
     */
    private function transformShieldMarkers(string $content, callable $mapInner): string
    {
        $result = preg_replace_callback(
            self::SHIELD_PATTERN,
            function (array $matches) use ($mapInner): string {
                $full = $matches[0];
                $inner = $matches[1];
                $mapped = $mapInner($inner);
                $openPos = mb_strpos($full, '(');
                if ($openPos === false) {
                    return $full;
                }
                $prefix = mb_substr($full, 0, $openPos + 1);

                return $prefix . $mapped . ')';
            },
            $content
        );
        if ($result === null) {
            return $content;
        }

        return $result;
    }

    /**
     * @return array{value: string, s: int, e: int}
     */
    /**
     * @return array{value: string, alias: string}
     */
    private function parseAliasInner(string $inner): array
    {
        $pipePos = strpos($inner, '|');
        if ($pipePos === false) {
            return [
                'value' => $inner,
                'alias' => '',
            ];
        }
        $alias = substr($inner, $pipePos + 1);
        if ($alias === '') {
            return [
                'value' => $inner,
                'alias' => '',
            ];
        }

        return [
            'value' => substr($inner, 0, $pipePos),
            'alias' => $alias,
        ];
    }

    private function appendAliasToInner(string $inner, string $alias): string
    {
        if ($alias === '') {
            return $inner;
        }

        return $inner . '|' . $alias;
    }

    private function isSealedAliasPayload(string $inner): bool
    {
        $parsed = $this->parseAliasInner($inner);

        return $this->sealedPayloadPrefixLength($parsed['value']) > 0;
    }

    /**
     * @return array{value: string, s: int, e: int}
     */
    private function parseShieldInner(string $inner): array
    {
        $value = $inner;
        $s = 0;
        $e = 0;
        $pipePos = strrpos($inner, '|');
        if ($pipePos === false) {
            return [
                'value' => $value,
                's' => 0,
                'e' => 0,
            ];
        }
        $suffix = substr($inner, $pipePos + 1);
        if (!preg_match('/^(?:s(\d+))?(?:e(\d+))?$/', $suffix, $m)) {
            return [
                'value' => $value,
                's' => 0,
                'e' => 0,
            ];
        }
        $sVal = 0;
        $eVal = 0;
        if (isset($m[1]) && $m[1] !== '') {
            $sVal = (int) $m[1];
        }
        if (isset($m[2]) && $m[2] !== '') {
            $eVal = (int) $m[2];
        }
        if ($sVal <= 0 && $eVal <= 0) {
            return [
                'value' => $value,
                's' => 0,
                'e' => 0,
            ];
        }

        return [
            'value' => substr($inner, 0, $pipePos),
            's' => $sVal,
            'e' => $eVal,
        ];
    }

    private function appendMaskToInner(string $inner, int $s, int $e): string
    {
        $suffix = $this->formatMaskSuffix($s, $e);
        if ($suffix === '') {
            return $inner;
        }

        return $inner . $suffix;
    }

    private function formatMaskSuffix(int $s, int $e): string
    {
        $parts = '';
        if ($s > 0) {
            $parts = $parts . 's' . (string) $s;
        }
        if ($e > 0) {
            $parts = $parts . 'e' . (string) $e;
        }
        if ($parts === '') {
            return '';
        }

        return '|' . $parts;
    }

    private function isSealedPayload(string $inner): bool
    {
        $parsed = $this->parseShieldInner($inner);

        return $this->sealedPayloadPrefixLength($parsed['value']) > 0;
    }

    private function sealedPayloadPrefixLength(string $value): int
    {
        if (str_starts_with($value, self::PAYLOAD_PREFIX)) {
            return strlen(self::PAYLOAD_PREFIX);
        }
        if (str_starts_with($value, self::LEGACY_PAYLOAD_PREFIX)) {
            return strlen(self::LEGACY_PAYLOAD_PREFIX);
        }

        return 0;
    }

    private function encryptPayload(string $plaintext, string $master): string
    {
        $key = hash('sha256', $master, true);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            return $plaintext;
        }

        return self::PAYLOAD_PREFIX . base64_encode($iv . $cipher);
    }

    private function decryptPayload(string $sealed, string $master): ?string
    {
        $prefixLen = $this->sealedPayloadPrefixLength($sealed);
        if ($prefixLen === 0) {
            return null;
        }
        $encoded = substr($sealed, $prefixLen);
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 17) {
            return null;
        }
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $key = hash('sha256', $master, true);
        $plain = openssl_decrypt($cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($plain === false) {
            return null;
        }

        return $plain;
    }
}