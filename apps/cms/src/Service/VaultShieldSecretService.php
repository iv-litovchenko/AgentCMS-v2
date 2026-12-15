<?php

namespace App\Service;

class VaultShieldSecretService
{
    public const MASTER_PASSWORD_FILENAME = 'acms-master-password.txt';

    public const FRONTMATTER_FLAG = 'acms-shield-secrets';

    public const PAYLOAD_PREFIX = 'acms-encrypt-v1:';

    private const LEGACY_PAYLOAD_PREFIX = 'acms1:';

    private const SHIELD_PATTERN = '/\x{1F6E1}\x{FE0F}?\s*\(([^)]+)\)/u';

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

        return $this->transformShieldMarkers(
            $content,
            function (string $inner) use ($master): string {
                if ($this->isSealedPayload($inner)) {
                    return $inner;
                }

                return $this->encryptPayload($inner, $master);
            }
        );
    }

    public function revealFileContentForUi(string $vaultSlug, string $content): string
    {
        $master = $this->readMasterPassword();
        if ($master === null) {
            return $content;
        }

        return $this->transformShieldMarkers(
            $content,
            function (string $inner) use ($master): string {
                if (!$this->isSealedPayload($inner)) {
                    return $inner;
                }
                $plain = $this->decryptPayload($inner, $master);
                if ($plain === null) {
                    return $inner;
                }

                return $plain;
            }
        );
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

    private function isSealedPayload(string $inner): bool
    {
        return $this->sealedPayloadPrefixLength($inner) > 0;
    }

    private function sealedPayloadPrefixLength(string $inner): int
    {
        if (str_starts_with($inner, self::PAYLOAD_PREFIX)) {
            return strlen(self::PAYLOAD_PREFIX);
        }
        if (str_starts_with($inner, self::LEGACY_PAYLOAD_PREFIX)) {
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