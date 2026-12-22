<?php

namespace App\Service;

class VaultsCatalogProtocolFile
{
    public const PROTOCOL_RELATIVE_PATH = 'protocol.md';

    private string $vaultsDir;

    public function __construct(string $vaultsDir)
    {
        $this->vaultsDir = rtrim($vaultsDir, '/');
    }

    public function protocolExists(): bool
    {
        $absolute = $this->resolveProtocolAbsolutePath();
        if ($absolute === null) {
            return false;
        }

        return is_file($absolute);
    }

    public function readProtocolBody(): string
    {
        $absolute = $this->resolveProtocolAbsolutePath();
        if ($absolute === null || !is_file($absolute)) {
            return '';
        }

        $content = file_get_contents($absolute);
        if (!is_string($content)) {
            return '';
        }

        return $content;
    }

    public function resolveProtocolAbsolutePath(): ?string
    {
        if ($this->vaultsDir === '') {
            return null;
        }

        $resolved = VaultRootServiceFilename::resolveExistingFilePath($this->vaultsDir, self::PROTOCOL_RELATIVE_PATH);
        if ($resolved !== null) {
            return $resolved;
        }

        return $this->vaultsDir . '/' . self::PROTOCOL_RELATIVE_PATH;
    }
}