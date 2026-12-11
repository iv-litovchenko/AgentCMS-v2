<?php

namespace App\Service;

use Symfony\Component\Yaml\Yaml;

class ProseMirrorToolbarRegistry
{
    private string $configPath;

    /** @var array<string, mixed>|null */
    private ?array $configCache = null;

    public function __construct(string $configPath)
    {
        $this->configPath = $configPath;
    }

    /**
     * @return array{label: string, items: list<array<string, string>>}
     */
    public function getProfile(string $profileId): array
    {
        if (!$this->isValidId($profileId)) {
            throw new \InvalidArgumentException('Invalid ProseMirror toolbar profile id.');
        }

        $config = $this->loadConfig();
        $profiles = $config['profiles'] ?? [];
        if (!is_array($profiles)) {
            throw new \InvalidArgumentException('Unknown ProseMirror toolbar profile.');
        }

        if (!isset($profiles[$profileId]) || !is_array($profiles[$profileId])) {
            throw new \InvalidArgumentException('Unknown ProseMirror toolbar profile.');
        }

        $raw = $profiles[$profileId];
        $label = $profileId;
        if (isset($raw['label']) && is_string($raw['label'])) {
            $label = $raw['label'];
        }

        $items = [];
        if (isset($raw['items']) && is_array($raw['items'])) {
            foreach ($raw['items'] as $rawItem) {
                if (!is_array($rawItem)) {
                    continue;
                }
                $type = 'button';
                if (isset($rawItem['type']) && is_string($rawItem['type'])) {
                    $type = trim($rawItem['type']);
                }
                if ($type === 'separator') {
                    $items[] = ['type' => 'separator'];

                    continue;
                }

                $action = '';
                if (isset($rawItem['action']) && is_string($rawItem['action'])) {
                    $action = trim($rawItem['action']);
                }
                if ($action === '' || !$this->isValidAction($action)) {
                    continue;
                }

                $buttonLabel = $action;
                if (isset($rawItem['label']) && is_string($rawItem['label'])) {
                    $buttonLabel = $rawItem['label'];
                }

                $title = $buttonLabel;
                if (isset($rawItem['title']) && is_string($rawItem['title'])) {
                    $title = $rawItem['title'];
                }

                $class = '';
                if (isset($rawItem['class']) && is_string($rawItem['class'])) {
                    $class = trim($rawItem['class']);
                }

                $items[] = [
                    'type' => 'button',
                    'action' => $action,
                    'label' => $buttonLabel,
                    'title' => $title,
                    'class' => $class,
                ];
            }
        }

        return [
            'label' => $label,
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        if ($this->configCache !== null) {
            return $this->configCache;
        }

        if (!is_file($this->configPath)) {
            $this->configCache = [];

            return $this->configCache;
        }

        $parsed = Yaml::parseFile($this->configPath);
        if (!is_array($parsed)) {
            $this->configCache = [];

            return $this->configCache;
        }

        $this->configCache = $parsed;

        return $this->configCache;
    }

    private function isValidId(string $id): bool
    {
        if ($id === '') {
            return false;
        }

        return preg_match('/^[a-z0-9_-]+$/', $id) === 1;
    }

    private function isValidAction(string $action): bool
    {
        if ($action === '') {
            return false;
        }

        return preg_match('/^[a-z0-9_]+$/', $action) === 1;
    }
}