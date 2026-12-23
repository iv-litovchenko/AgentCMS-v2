<?php

namespace App\Service;

use Symfony\Component\Yaml\Yaml;

class MdBlockPaletteService
{
    private TypeSchemaRegistry $typeSchemaRegistry;

    private string $groupsConfigPath;

    public function __construct(TypeSchemaRegistry $typeSchemaRegistry, string $platformTypesDir)
    {
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $platformTypesDir = rtrim($platformTypesDir, '/');
        $this->groupsConfigPath = $platformTypesDir . '/md-blocks/groups.yaml';
    }

    /**
     * @return array{groups: list<array{id: string, label: string, blocks: list<array{id: string, label: string, icon: string, template: string, insertMode: string}>}>}
     */
    public function buildPalette(string $vaultSlug): array
    {
        $meta = $this->loadGroupsMeta();
        $groupOrder = $meta['groupOrder'];
        $groupNames = $meta['groupNames'];

        /** @var array<string, list<array{id: string, label: string, icon: string, template: string, insertMode: string, sort: int}>> $bucket */
        $bucket = [];

        foreach ($this->typeSchemaRegistry->listResolvedTypeIds($vaultSlug) as $typeId) {
            if (!str_starts_with($typeId, 'md-blocks/')) {
                continue;
            }
            if ($this->shouldSkipPaletteTypeId($typeId)) {
                continue;
            }
            $def = $this->typeSchemaRegistry->resolveType($typeId, $vaultSlug);
            if (!is_array($def)) {
                continue;
            }
            if ($this->isHiddenStatus($def)) {
                continue;
            }
            $insertMode = $this->readInsertMode($def);
            $template = $this->readTemplate($def, $insertMode);
            if ($template === '' && $insertMode !== 'none') {
                continue;
            }

            $groupId = 'misc';
            if (isset($def['group']) && is_string($def['group'])) {
                $groupTrim = trim($def['group']);
                if ($groupTrim !== '') {
                    $groupId = $groupTrim;
                }
            }

            $sort = 500;
            if (isset($def['sort']) && is_numeric($def['sort'])) {
                $sort = (int) $def['sort'];
            }

            $label = $typeId;
            if (isset($def['name']) && is_string($def['name'])) {
                $nameTrim = trim($def['name']);
                if ($nameTrim !== '') {
                    $label = $nameTrim;
                }
            }

            $icon = '';
            if (isset($def['icon']) && is_string($def['icon'])) {
                $icon = trim($def['icon']);
            }

            if (!isset($bucket[$groupId])) {
                $bucket[$groupId] = [];
            }

            $bucket[$groupId][] = [
                'id' => $typeId,
                'label' => $label,
                'icon' => $icon,
                'template' => $template,
                'insertMode' => $insertMode,
                'sort' => $sort,
            ];
        }

        $orderedGroupIds = $this->orderGroupIds(array_keys($bucket), $groupOrder);
        $groups = [];
        foreach ($orderedGroupIds as $groupId) {
            if (!isset($bucket[$groupId])) {
                continue;
            }
            $blocks = $bucket[$groupId];
            usort($blocks, function (array $a, array $b): int {
                if ($a['sort'] === $b['sort']) {
                    return strcmp($a['label'], $b['label']);
                }
                if ($a['sort'] < $b['sort']) {
                    return -1;
                }

                return 1;
            });

            $publicBlocks = [];
            foreach ($blocks as $block) {
                $publicBlocks[] = [
                    'id' => $block['id'],
                    'label' => $block['label'],
                    'icon' => $block['icon'],
                    'template' => $block['template'],
                    'insertMode' => $block['insertMode'],
                ];
            }

            $groupLabel = $groupId;
            if (isset($groupNames[$groupId]) && is_string($groupNames[$groupId])) {
                $groupLabel = $groupNames[$groupId];
            }

            $groups[] = [
                'id' => $groupId,
                'label' => $groupLabel,
                'blocks' => $publicBlocks,
            ];
        }

        return ['groups' => $groups];
    }

    private function shouldSkipPaletteTypeId(string $typeId): bool
    {
        if ($typeId === 'md-blocks/_base') {
            return true;
        }
        if ($typeId === 'md-blocks/groups') {
            return true;
        }
        if (str_ends_with($typeId, '/_base')) {
            return true;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $def
     */
    private function isHiddenStatus(array $def): bool
    {
        if (!isset($def['status']) || !is_string($def['status'])) {
            return false;
        }
        $status = $def['status'];
        if ($status === 'draft') {
            return true;
        }
        if ($status === 'inactive') {
            return true;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $def
     */
    private function readTemplate(array $def, string $insertMode): string
    {
        if ($insertMode === 'none') {
            return '';
        }
        if (!isset($def['template']) || !is_string($def['template'])) {
            return '';
        }
        $template = $def['template'];
        if ($template === '') {
            return '';
        }

        $trimmed = rtrim($template, "\n");
        if ($insertMode === 'wrap' || $insertMode === 'inline') {
            return $trimmed;
        }

        return $trimmed . "\n";
    }

    /**
     * @param array<string, mixed> $def
     */
    private function readInsertMode(array $def): string
    {
        $fallback = 'block';
        if (!isset($def['insertMode']) || !is_string($def['insertMode'])) {
            return $fallback;
        }
        $mode = trim($def['insertMode']);
        if ($mode === 'inline') {
            return 'inline';
        }
        if ($mode === 'wrap') {
            return 'wrap';
        }
        if ($mode === 'block') {
            return 'block';
        }
        if ($mode === 'none') {
            return 'none';
        }

        return $fallback;
    }

    /**
     * @return array{groupOrder: list<string>, groupNames: array<string, string>}
     */
    private function loadGroupsMeta(): array
    {
        $fallbackOrder = [
            'headings',
            'format',
            'lists',
            'proto-links',
            'images',
            'warnings',
            'markers',
            'code',
            'tables',
            'mermaid',
            'maps',
            'graphics',
            'dql',
            'misc',
        ];
        $fallbackNames = [
            'headings' => 'Заголовки',
            'format' => 'Формат',
            'lists' => 'Списки',
            'proto-links' => 'Ссылки',
            'images' => 'Картинки',
            'warnings' => 'Предупреждения',
            'markers' => 'Пометки',
            'code' => 'Код',
            'tables' => 'Таблицы',
            'mermaid' => 'Mermaid',
            'maps' => 'Карты',
            'graphics' => 'Графика',
            'dql' => 'DQL',
            'misc' => 'Прочее',
        ];

        if (!is_file($this->groupsConfigPath)) {
            return [
                'groupOrder' => $fallbackOrder,
                'groupNames' => $fallbackNames,
            ];
        }

        $parsed = Yaml::parseFile($this->groupsConfigPath);
        if (!is_array($parsed)) {
            return [
                'groupOrder' => $fallbackOrder,
                'groupNames' => $fallbackNames,
            ];
        }

        $groupOrder = $fallbackOrder;
        if (isset($parsed['groupOrder']) && is_array($parsed['groupOrder'])) {
            $order = [];
            foreach ($parsed['groupOrder'] as $rawId) {
                if (!is_string($rawId)) {
                    continue;
                }
                $id = trim($rawId);
                if ($id === '') {
                    continue;
                }
                $order[] = $id;
            }
            if (count($order) > 0) {
                $groupOrder = $order;
            }
        }

        $groupNames = $fallbackNames;
        if (isset($parsed['groupNames']) && is_array($parsed['groupNames'])) {
            foreach ($parsed['groupNames'] as $key => $rawLabel) {
                if (!is_string($key) || !is_string($rawLabel)) {
                    continue;
                }
                $id = trim($key);
                $label = trim($rawLabel);
                if ($id === '' || $label === '') {
                    continue;
                }
                $groupNames[$id] = $label;
            }
        }

        return [
            'groupOrder' => $groupOrder,
            'groupNames' => $groupNames,
        ];
    }

    /**
     * @param list<string> $groupIds
     * @param list<string> $preferredOrder
     *
     * @return list<string>
     */
    private function orderGroupIds(array $groupIds, array $preferredOrder): array
    {
        $seen = [];
        $ordered = [];

        foreach ($preferredOrder as $groupId) {
            if (!in_array($groupId, $groupIds, true)) {
                continue;
            }
            if (isset($seen[$groupId])) {
                continue;
            }
            $seen[$groupId] = true;
            $ordered[] = $groupId;
        }

        $rest = $groupIds;
        sort($rest);
        foreach ($rest as $groupId) {
            if (isset($seen[$groupId])) {
                continue;
            }
            $seen[$groupId] = true;
            $ordered[] = $groupId;
        }

        return $ordered;
    }
}