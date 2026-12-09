<?php

namespace App\Service;

class AcmsIdIncrementService
{
    public const FILENAME = 'acms-id.increment.json';

    private string $vaultsDir;

    public function __construct(string $vaultsDir)
    {
        $this->vaultsDir = rtrim($vaultsDir, '/');
    }

    public function getFilePath(): string
    {
        return $this->vaultsDir . '/' . self::FILENAME;
    }

    /**
     * @return array{next_id: int, use_count: int, updated_at: string}
     */
    public function readState(): array
    {
        $path = $this->getFilePath();
        if (!is_file($path)) {
            return $this->defaultState();
        }

        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return $this->defaultState();
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $this->defaultState();
        }

        return $this->normalizeState($decoded);
    }

    /**
     * Следующий числовой acms-id (после вызова счётчик увеличен).
     */
    public function allocateNextId(): int
    {
        $allocated = 0;
        $this->mutateState(function (array $state) use (&$allocated): array {
            $allocated = $state['next_id'];
            $state['next_id'] = $state['next_id'] + 1;
            $state['use_count'] = $state['use_count'] + 1;
            $state['updated_at'] = $this->nowIso();

            return $state;
        });

        return $allocated;
    }

    public function previewNextId(): int
    {
        return $this->readState()['next_id'];
    }

    /**
     * Для UI: последний выданный id и следующий по acms-id.increment.json.
     *
     * @return array{current: int, next: int}
     */
    public function displayCounterForSidebar(): array
    {
        $state = $this->readState();
        $next = $state['next_id'];
        $current = 0;
        if ($next > 1) {
            $current = $next - 1;
        }

        return [
            'current' => $current,
            'next' => $next,
        ];
    }

    /**
     * @return array{preview_acms_id: int, preview_acms_id_pending: bool}
     */
    public function formAcmsIdContext(int $existingAcmsId): array
    {
        if ($existingAcmsId > 0) {
            return [
                'preview_acms_id' => $existingAcmsId,
                'preview_acms_id_pending' => false,
            ];
        }

        return [
            'preview_acms_id' => $this->previewNextId(),
            'preview_acms_id_pending' => true,
        ];
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function ensureAssignedToProperties(array &$properties, AcmsManifestPropertyBridge $bridge): int
    {
        $existing = $bridge->intProperty($properties, 'acms-id');
        if ($existing > 0) {
            return $existing;
        }

        return $this->applyNextIdToProperties($properties);
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function applyNextIdToProperties(array &$properties): int
    {
        $id = $this->allocateNextId();
        $properties['acms-id'] = $id;

        return $id;
    }

    /**
     * @param callable(array{next_id: int, use_count: int, updated_at: string}): array{next_id: int, use_count: int, updated_at: string} $mutator
     */
    private function mutateState(callable $mutator): void
    {
        $this->ensureVaultsDirectory();

        $path = $this->getFilePath();
        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Не удалось открыть ' . self::FILENAME);
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Не удалось заблокировать ' . self::FILENAME);
            }

            $raw = stream_get_contents($handle);
            $state = $this->defaultState();
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $state = $this->normalizeState($decoded);
                }
            }

            $state = $mutator($state);
            $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if (!is_string($json)) {
                throw new \RuntimeException('Не удалось сериализовать ' . self::FILENAME);
            }
            $json = $json . "\n";

            rewind($handle);
            ftruncate($handle, 0);
            $written = fwrite($handle, $json);
            if ($written === false) {
                throw new \RuntimeException('Не удалось записать ' . self::FILENAME);
            }
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array{next_id: int, use_count: int, updated_at: string}
     */
    private function defaultState(): array
    {
        return [
            'next_id' => 1,
            'use_count' => 0,
            'updated_at' => '',
        ];
    }

    /**
     * @param array<string, mixed> $decoded
     *
     * @return array{next_id: int, use_count: int, updated_at: string}
     */
    private function normalizeState(array $decoded): array
    {
        $state = $this->defaultState();

        if (isset($decoded['next_id']) && is_int($decoded['next_id'])) {
            $state['next_id'] = $decoded['next_id'];
        } elseif (isset($decoded['next_id']) && is_numeric($decoded['next_id'])) {
            $state['next_id'] = (int) $decoded['next_id'];
        }
        if ($state['next_id'] < 1) {
            $state['next_id'] = 1;
        }

        if (isset($decoded['use_count']) && is_int($decoded['use_count'])) {
            $state['use_count'] = $decoded['use_count'];
        } elseif (isset($decoded['use_count']) && is_numeric($decoded['use_count'])) {
            $state['use_count'] = (int) $decoded['use_count'];
        }
        if ($state['use_count'] < 0) {
            $state['use_count'] = 0;
        }

        if (isset($decoded['updated_at']) && is_string($decoded['updated_at'])) {
            $state['updated_at'] = $decoded['updated_at'];
        }

        return $state;
    }

    private function ensureVaultsDirectory(): void
    {
        if (is_dir($this->vaultsDir)) {
            return;
        }
        if (!mkdir($this->vaultsDir, 0775, true) && !is_dir($this->vaultsDir)) {
            throw new \RuntimeException('Не удалось создать каталог vaults: ' . $this->vaultsDir);
        }
    }

    private function nowIso(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(\DateTimeInterface::ATOM);
    }
}