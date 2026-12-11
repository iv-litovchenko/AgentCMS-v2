<?php

namespace App\Service;

/**
 * Пути pasted / attachments / materials относительно каталога записи — для вставки в markdown.
 */
class VaultRecordBodyAssetPathLister
{
    private const SUBDIR_PASTED = 'pasted';

    private VaultService $vaultService;

    private VaultRecordMaterialsStorage $vaultRecordMaterialsStorage;

    public function __construct(
        VaultService $vaultService,
        VaultRecordMaterialsStorage $vaultRecordMaterialsStorage
    ) {
        $this->vaultService = $vaultService;
        $this->vaultRecordMaterialsStorage = $vaultRecordMaterialsStorage;
    }

    /**
     * @return array{pasted: list<string>, attachments: list<string>, materials: list<string>}
     */
    public function listForRecord(string $vaultSlug, string $nodeDiskPath, string $manifestFile): array
    {
        $empty = [
            'pasted' => [],
            'attachments' => [],
            'materials' => [],
        ];

        $manifestFile = trim(str_replace('\\', '/', $manifestFile));
        if ($manifestFile === '' || str_contains($manifestFile, '..')) {
            return $empty;
        }

        $vaultDir = $this->vaultService->getVaultDirectory($vaultSlug);
        if ($vaultDir === null) {
            return $empty;
        }

        $nodeDiskPath = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $ownerDiskPath = VaultRecordEnvelope::resolveOwnerNodeDiskPath($nodeDiskPath, $manifestFile);

        $nodeDirAbsolute = $vaultDir;
        if ($ownerDiskPath !== '') {
            $nodeDirAbsolute = $vaultDir . '/' . $ownerDiskPath;
        }

        $ownerAbsolutePrefix = $nodeDirAbsolute;

        $envelopeBase = VaultRecordEnvelope::resolveEnvelopeBaseDiskRelative(
            $nodeDiskPath,
            $nodeDirAbsolute,
            $manifestFile
        );
        if ($envelopeBase === '') {
            return $empty;
        }

        $pastedDir = $vaultDir . '/' . $envelopeBase . '/' . self::SUBDIR_PASTED;
        $attachmentsRelative = VaultRecordEnvelope::resolveEnvelopeSubdirDiskRelative(
            $nodeDiskPath,
            $nodeDirAbsolute,
            $manifestFile,
            VaultRecordEnvelope::SUBDIR_ATTACHMENTS
        );
        $attachmentsDir = '';
        if ($attachmentsRelative !== '') {
            $attachmentsDir = $vaultDir . '/' . $attachmentsRelative;
        }

        $pasted = $this->collectFilePathsRelativeToOwner($pastedDir, $ownerAbsolutePrefix);
        $attachments = $this->collectFilePathsRelativeToOwner($attachmentsDir, $ownerAbsolutePrefix);

        $materials = [];
        $materialsDiskPath = $this->vaultRecordMaterialsStorage->resolveMaterialsFolderDiskPath($vaultSlug, $nodeDiskPath);
        if ($materialsDiskPath !== '') {
            $materialsDir = $vaultDir . '/' . $materialsDiskPath;
            $materials = $this->collectFilePathsRelativeToOwner($materialsDir, $ownerAbsolutePrefix);
        }

        return [
            'pasted' => $pasted,
            'attachments' => $attachments,
            'materials' => $materials,
        ];
    }

    /**
     * @return list<string>
     */
    private function collectFilePathsRelativeToOwner(string $dirAbsolute, string $ownerAbsolutePrefix): array
    {
        if ($dirAbsolute === '' || !is_dir($dirAbsolute)) {
            return [];
        }

        $ownerAbsolutePrefix = rtrim(str_replace('\\', '/', $ownerAbsolutePrefix), '/');
        $paths = [];
        $this->walkFiles($dirAbsolute, function (string $fileAbsolute) use ($ownerAbsolutePrefix, &$paths): void {
            $fileAbsolute = str_replace('\\', '/', $fileAbsolute);
            if (!str_starts_with($fileAbsolute, $ownerAbsolutePrefix . '/')) {
                return;
            }
            $relative = substr($fileAbsolute, strlen($ownerAbsolutePrefix) + 1);
            $relative = trim($relative, '/');
            if ($relative === '') {
                return;
            }
            $paths[] = $relative;
        });

        sort($paths);

        return $paths;
    }

    private function walkFiles(string $dirAbsolute, callable $onFile): void
    {
        $entries = scandir($dirAbsolute);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if ($entry === '.DS_Store') {
                continue;
            }
            if (str_starts_with($entry, '.')) {
                continue;
            }

            $absolute = $dirAbsolute . '/' . $entry;
            if (is_dir($absolute)) {
                $this->walkFiles($absolute, $onFile);
                continue;
            }
            if (!is_file($absolute)) {
                continue;
            }

            $onFile($absolute);
        }
    }
}