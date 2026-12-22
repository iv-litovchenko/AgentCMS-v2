<?php

namespace App\Service;

class VaultRootFileCreator
{
    private VaultService $vaultService;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private NodeDiskManifestRegistry $nodeDiskManifestRegistry;

    public function __construct(
        VaultService $vaultService,
        TypeSchemaRegistry $typeSchemaRegistry,
        NodeDiskManifestRegistry $nodeDiskManifestRegistry
    ) {
        $this->vaultService = $vaultService;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->nodeDiskManifestRegistry = $nodeDiskManifestRegistry;
    }

    /**
     * @return array{file: string, disk_path: string}
     */
    public function createRootFile(string $vaultSlug, string $filename): array
    {
        $filename = trim($filename);
        if ($filename === '' || str_contains($filename, '/') || str_contains($filename, '..')) {
            throw new \InvalidArgumentException('Недопустимое имя файла.');
        }

        $allowed = false;
        $presetId = '';
        foreach ($this->nodeDiskManifestRegistry->listRootCreatableFiles($vaultSlug) as $entry) {
            if ($entry['file'] === $filename) {
                $allowed = true;
                $presetId = $entry['preset'];
                break;
            }
        }
        if (!$allowed) {
            throw new \InvalidArgumentException('Этот тип файла нельзя создать в корне.');
        }

        $base = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($base === null) {
            throw new \RuntimeException('Vault не найден на диске.');
        }

        $path = $base . '/' . $filename;
        if (is_file($path) || VaultRootServiceFilename::resolveExistingFilePath($base, $filename) !== null) {
            throw new \InvalidArgumentException('Файл уже существует.');
        }

        $body = $this->resolvePresetBody($presetId, $filename);

        $this->vaultService->writeFileAtomicPublic($path, $body);

        return [
            'file' => $filename,
            'disk_path' => $filename,
        ];
    }

    private function resolvePresetBody(string $presetId, string $filename): string
    {
        if ($presetId !== '') {
            $preset = $this->typeSchemaRegistry->resolveType($presetId, '');
            if (is_array($preset) && isset($preset['body']) && is_string($preset['body']) && $preset['body'] !== '') {
                return $preset['body'];
            }
        }

        $title = preg_replace('/\.md$/', '', $filename);
        if (!is_string($title)) {
            $title = $filename;
        }

        return "# " . $title . "\n\n";
    }
}
