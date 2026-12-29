<?php

namespace App\Service;

use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

class TypeSchemaRegistry
{
    private const ACMS_STATUS_CATALOG_TYPE_ID = 'statuses/catalog';

    private const ACMS_STATUS_CACHE_KEY = 'platform';

    private string $platformTypesDir;

    private string $vaultsDir;

    private string $projectRoot;

    private string $bootstrapTypesDir;

    private string $aliasesFile;

    /** @var array<string, string> */
    private array $idAliases = [];

    /** @var array<string, list<string>> */
    private array $pathToAliases = [];

    private bool $aliasesBootstrapped = false;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $mergedPlatformCache = null;

    /** @var array<string, array<string, array<string, mixed>>> */
    private array $mergedVaultCache = [];

    /** @var array<string, list<array{key: string, name: string}>> */
    private array $acmsStatusChoicesCache = [];

    /** @var array<string, string>|null */
    private ?array $acmsStatusLabelMapCache = null;

    /** @var array<string, string>|null */
    private ?array $acmsStatusEmojiMapCache = null;

    private VaultRecordCreateExtensionCatalog $recordCreateExtensionCatalog;

    public function __construct(
        string $platformTypesDir,
        string $vaultsDir,
        string $projectRoot,
        string $bootstrapTypesDir,
        string $aliasesFile,
        VaultRecordCreateExtensionCatalog $recordCreateExtensionCatalog
    ) {
        $this->platformTypesDir = $platformTypesDir;
        $this->vaultsDir = $vaultsDir;
        $this->projectRoot = rtrim($projectRoot, '/');
        $this->bootstrapTypesDir = rtrim($bootstrapTypesDir, '/');
        $this->aliasesFile = $aliasesFile;
        $this->recordCreateExtensionCatalog = $recordCreateExtensionCatalog;
    }

    public function normalizeTypeId(string $rawId): string
    {
        $rawId = trim($rawId);
        if ($rawId === '') {
            return '';
        }

        $this->ensureAliasesLoaded();
        if (isset($this->idAliases[$rawId])) {
            return $this->idAliases[$rawId];
        }

        if (str_starts_with($rawId, 'acms.')) {
            $fromAcms = $this->canonicalPathFromAcmsPublicId($rawId);
            if ($fromAcms !== '') {
                return $fromAcms;
            }
        }

        if (str_contains($rawId, '/')) {
            return $rawId;
        }

        return $rawId;
    }

    /**
     * Публичный dot-id (acms.*) для manifest и UI; внутренний путь — slash.
     */
    public function publicTypeId(string $rawId): string
    {
        $rawId = trim($rawId);
        if ($rawId === '') {
            return '';
        }

        if (str_starts_with($rawId, 'acms.')) {
            return $rawId;
        }

        $this->ensureAliasesLoaded();
        $canonical = $this->normalizeTypeId($rawId);
        if ($canonical === '') {
            return $rawId;
        }

        if (isset($this->pathToAliases[$canonical]) && is_array($this->pathToAliases[$canonical])) {
            foreach ($this->pathToAliases[$canonical] as $alias) {
                if (str_starts_with($alias, 'acms.')) {
                    return $alias;
                }
            }
        }

        return $this->deriveAcmsPublicId($canonical);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPlatformType(string $typeId): ?array
    {
        return $this->resolveType($typeId, '');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getTypeForVault(string $vaultSlug, string $typeId): ?array
    {
        return $this->resolveType($typeId, $vaultSlug);
    }

    public function resolveFolderSlugPrefix(string $typeId, string $vaultSlug = ''): string
    {
        $def = $this->resolveType($typeId, $vaultSlug);
        if ($def === null) {
            return '';
        }
        if (!isset($def['folder-slug-prefix']) || !is_string($def['folder-slug-prefix'])) {
            return '';
        }

        return trim($def['folder-slug-prefix']);
    }

    public function applyFolderSlugPrefix(string $typeId, string $slug, string $vaultSlug = ''): string
    {
        $slug = trim($slug);
        if ($slug === '') {
            return '';
        }

        $prefix = $this->resolveFolderSlugPrefix($typeId, $vaultSlug);
        if ($prefix === '') {
            return $slug;
        }
        if (str_starts_with($slug, $prefix)) {
            return $slug;
        }

        return $prefix . $slug;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolveType(string $typeId, string $vaultSlug): ?array
    {
        $canonicalId = $this->normalizeTypeId($typeId);
        if ($canonicalId === '') {
            return null;
        }

        $index = $this->loadMergedIndex($vaultSlug);
        if (!isset($index[$canonicalId])) {
            return null;
        }

        $resolved = $this->resolveExtendsChain($index, $canonicalId, []);
        if ($resolved === null) {
            return null;
        }

        $resolved['id'] = $canonicalId;
        $resolved = $this->enrichDerivedFromPath($resolved, $canonicalId);

        return $resolved;
    }

    /**
     * @return list<string>
     */
    public function listResolvedTypeIds(string $vaultSlug = ''): array
    {
        $index = $this->loadMergedIndex($vaultSlug);
        $ids = array_keys($index);
        sort($ids);

        return $ids;
    }

    /**
     * @return list<array{family: string, label: string, folder: string, tree_sort: int, tree_icon: string, tree_icon_class: string, items: list<array<string, mixed>>, type_items: list<array{id: string, hub_path: string, name: string}>}>
     */
    public function listHubTreeGroups(string $vaultSlug = ''): array
    {
        $ids = $this->listResolvedTypeIds($vaultSlug);
        /** @var array<string, array{family: string, label: string, items: list<array{id: string, hub_path: string, name: string}>}> $groups */
        $groups = [];

        foreach ($ids as $id) {
            if (!str_starts_with($id, 'hubs/')) {
                continue;
            }
            if ($id === 'hubs/_base') {
                continue;
            }
            $parts = explode('/', $id);
            if (count($parts) !== 2) {
                continue;
            }

            $family = $parts[1];
            $hubDef = $this->resolveType($id, $vaultSlug);
            if (!is_array($hubDef)) {
                continue;
            }
            if ($this->isHiddenTypeYamlStatus($hubDef)) {
                continue;
            }
            $groups[$family] = $this->buildHubTreeGroupShell($family, $hubDef);
        }

        foreach ($ids as $id) {
            if (!str_starts_with($id, 'sections/')) {
                continue;
            }
            if ($id === 'sections/_base' || str_ends_with($id, '/_base')) {
                continue;
            }

            $parts = explode('/', $id);
            if (count($parts) < 2) {
                continue;
            }

            $def = $this->resolveType($id, $vaultSlug);
            if ($this->isHiddenTypeYamlStatus(is_array($def) ? $def : null)) {
                continue;
            }

            $hubFamilies = $this->sectionHubFamilies(is_array($def) ? $def : null);
            if (count($hubFamilies) === 0) {
                continue;
            }

            $nodePath = implode('/', array_slice($parts, 1));
            $name = $nodePath;
            if (is_array($def)) {
                if (isset($def['name']) && is_string($def['name']) && $def['name'] !== '') {
                    $name = $def['name'];
                } elseif (isset($def['label']) && is_string($def['label']) && $def['label'] !== '') {
                    $name = $def['label'];
                }
            }

            $sort = $this->hubDiskItemDisplayRank($id, $vaultSlug);

            foreach ($hubFamilies as $hubKey) {
                if ($hubKey === '') {
                    continue;
                }

                if (!isset($groups[$hubKey])) {
                    $hubZoneId = 'hubs/' . $hubKey;
                    $hubDef = $this->resolveType($hubZoneId, $vaultSlug);
                    if (!is_array($hubDef)) {
                        continue;
                    }
                    if ($this->isHiddenTypeYamlStatus($hubDef)) {
                        continue;
                    }
                    $groups[$hubKey] = $this->buildHubTreeGroupShell($hubKey, $hubDef);
                }

                if (!isset($groups[$hubKey]['type_items'])) {
                    $groups[$hubKey]['type_items'] = [];
                }

                $groups[$hubKey]['type_items'][] = [
                    'id' => $id,
                    'hub_path' => $nodePath,
                    'name' => $name,
                    'sort' => $sort,
                ];
            }
        }

        $result = array_values($groups);
        foreach ($result as $index => $group) {
            usort($group['items'], function (array $a, array $b): int {
                return strcmp($a['hub_path'], $b['hub_path']);
            });
            $result[$index]['items'] = $group['items'];
            if (isset($group['type_items']) && is_array($group['type_items'])) {
                $typeItems = $group['type_items'];
                usort($typeItems, function (array $a, array $b) use ($vaultSlug): int {
                    return $this->compareHubTreeCatalogTypeItems($a, $b, $vaultSlug);
                });
                $result[$index]['type_items'] = $typeItems;
            }
        }

        usort($result, function (array $a, array $b): int {
            $orderA = $a['tree_sort'] ?? 100;
            $orderB = $b['tree_sort'] ?? 100;
            if ($orderA === $orderB) {
                return strcmp($a['family'], $b['family']);
            }
            if ($orderA < $orderB) {
                return -1;
            }

            return 1;
        });

        return $result;
    }

    /**
     * Служебные .md в корне хранилища (AGENTS.md и т.д.) — типы sections/root/* с manifest-pattern.
     *
     * @return list<array{file: string, preset: string, label: string, type_id: string, sort: int, description: string}>
     */
    public function listRootDiskManifestTypes(string $vaultSlug = ''): array
    {
        $result = [];
        foreach ($this->listResolvedTypeIds($vaultSlug) as $id) {
            if (!str_starts_with($id, 'sections/root/')) {
                continue;
            }
            if ($id === 'sections/root/_file' || $id === 'sections/root/vault' || $id === 'sections/root/root') {
                continue;
            }

            $def = $this->resolveType($id, $vaultSlug);
            if (!is_array($def)) {
                continue;
            }
            if ($this->isHiddenTypeYamlStatus($def)) {
                continue;
            }

            $pattern = '';
            if (isset($def['manifest-pattern']) && is_string($def['manifest-pattern'])) {
                $pattern = trim($def['manifest-pattern']);
            }
            if ($pattern === ''
                || $pattern === 'manifest.section.md'
                || $pattern === 'manifest.sect.md'
                || $pattern === 'manifest.sec.md'
                || str_contains($pattern, '/')) {
                continue;
            }

            $preset = '';
            if (isset($def['create-preset']) && is_string($def['create-preset'])) {
                $preset = trim($def['create-preset']);
            }

            $label = $pattern;
            if (isset($def['name']) && is_string($def['name']) && $def['name'] !== '') {
                $label = $def['name'];
            }

            $sort = 100;
            if (isset($def['sort'])) {
                $sort = (int) $def['sort'];
            }

            $description = '';
            if (isset($def['description']) && is_string($def['description'])) {
                $description = trim($def['description']);
            }

            $result[] = [
                'file' => $pattern,
                'preset' => $preset,
                'label' => $label,
                'type_id' => $id,
                'sort' => $sort,
                'description' => $description,
            ];
        }

        usort($result, function (array $a, array $b): int {
            if ($a['sort'] === $b['sort']) {
                return strcmp($a['file'], $b['file']);
            }
            if ($a['sort'] < $b['sort']) {
                return -1;
            }

            return 1;
        });

        return $result;
    }

    /**
     * @return list<array{key: string, name: string}>
     */
    public function listAcmsStatusChoices(string $vaultSlug = ''): array
    {
        if (isset($this->acmsStatusChoicesCache[self::ACMS_STATUS_CACHE_KEY])) {
            return $this->acmsStatusChoicesCache[self::ACMS_STATUS_CACHE_KEY];
        }

        $def = $this->resolveType(self::ACMS_STATUS_CATALOG_TYPE_ID, '');
        if (!is_array($def)) {
            return [];
        }

        $enum = [];
        if (isset($def['enum']) && is_array($def['enum'])) {
            $enum = $def['enum'];
        }

        $result = $this->buildAcmsStatusChoicesFromEnum($enum);
        $this->acmsStatusChoicesCache[self::ACMS_STATUS_CACHE_KEY] = $result;

        return $result;
    }

    public function defaultAcmsStatus(string $vaultSlug = ''): string
    {
        $def = $this->resolveType(self::ACMS_STATUS_CATALOG_TYPE_ID, '');
        if (!is_array($def)) {
            return 'open';
        }

        if (isset($def['default']) && is_string($def['default'])) {
            $default = trim($def['default']);
            if ($default !== '') {
                return $default;
            }
        }

        return 'open';
    }

    /**
     * @return array{label: string, emoji: string}
     */
    public function resolveAcmsStatusMarkers(string $statusKey, string $vaultSlug = ''): array
    {
        $statusKey = trim($statusKey);
        if ($statusKey === '') {
            $statusKey = 'none';
        }

        $this->ensureAcmsStatusMaps();
        $labelMap = $this->acmsStatusLabelMapCache;
        $emojiMap = $this->acmsStatusEmojiMapCache;
        if ($labelMap === null || $emojiMap === null) {
            return [
                'label' => $statusKey === 'none' ? '⚪ Без статуса' : $statusKey,
                'emoji' => $statusKey === 'none' ? '⚪' : '',
            ];
        }

        $label = $statusKey;
        if (isset($labelMap[$statusKey])) {
            $label = $labelMap[$statusKey];
        } elseif ($statusKey === 'none') {
            $label = '⚪ Без статуса';
        }

        $emoji = '';
        if (isset($emojiMap[$statusKey])) {
            $emoji = $emojiMap[$statusKey];
        } elseif ($statusKey === 'none') {
            $emoji = '⚪';
        }

        return [
            'label' => $label,
            'emoji' => $emoji,
        ];
    }

    public function resolveAcmsStatusLabel(string $statusKey, string $vaultSlug = ''): string
    {
        $markers = $this->resolveAcmsStatusMarkers($statusKey, $vaultSlug);

        return $markers['label'];
    }

    public function resolveAcmsStatusEmoji(string $statusKey, string $vaultSlug = ''): string
    {
        $markers = $this->resolveAcmsStatusMarkers($statusKey, $vaultSlug);

        return $markers['emoji'];
    }

    private function ensureAcmsStatusMaps(): void
    {
        if ($this->acmsStatusLabelMapCache !== null && $this->acmsStatusEmojiMapCache !== null) {
            return;
        }

        $labelMap = [
            'none' => '⚪ Без статуса',
        ];
        $emojiMap = [
            'none' => '⚪',
        ];
        foreach ($this->listAcmsStatusChoices('') as $row) {
            if (!isset($row['key']) || !is_string($row['key'])) {
                continue;
            }
            $key = trim($row['key']);
            if ($key === '') {
                continue;
            }
            $label = $key;
            if (isset($row['name']) && is_string($row['name']) && trim($row['name']) !== '') {
                $label = trim($row['name']);
            }
            $labelMap[$key] = $label;
            $emojiMap[$key] = $this->extractLeadingStatusEmoji($label);
        }

        $this->acmsStatusLabelMapCache = $labelMap;
        $this->acmsStatusEmojiMapCache = $emojiMap;
    }

    /**
     * @param list<mixed> $enum
     *
     * @return list<array{key: string, name: string}>
     */
    private function buildAcmsStatusChoicesFromEnum(array $enum): array
    {
        $result = [];
        foreach ($enum as $item) {
            if (!is_array($item)) {
                continue;
            }
            $key = '';
            $name = '';
            if (isset($item['key']) && is_string($item['key'])) {
                $key = trim($item['key']);
            }
            if (isset($item['name']) && is_string($item['name'])) {
                $name = trim($item['name']);
            }
            if ($key === '') {
                continue;
            }
            if ($name === '') {
                $name = $key;
            }
            $result[] = [
                'key' => $key,
                'name' => $name,
            ];
        }

        return $result;
    }

    private function extractLeadingStatusEmoji(string $label): string
    {
        $label = trim($label);
        if ($label === '') {
            return '';
        }

        $spacePos = mb_strpos($label, ' ');
        if ($spacePos !== false && $spacePos > 0) {
            return mb_substr($label, 0, $spacePos);
        }

        return $label;
    }

    /**
     * @return array{family: string, label: string, folder: string, tree_sort: int, tree_icon: string, tree_icon_class: string, items: list<array{id: string, hub_path: string, name: string}>}|null
     */
    public function resolveDefaultNodeTypeIdForHub(string $hubFamily, string $vaultSlug = ''): string
    {
        $hubFamily = trim($hubFamily);
        $fallback = '';
        $ids = $this->listResolvedTypeIds($vaultSlug);
        foreach ($ids as $id) {
            if (!str_starts_with($id, 'sections/')) {
                continue;
            }
            if ($id === 'sections/_base' || str_ends_with($id, '/_base')) {
                continue;
            }

            $def = $this->resolveType($id, $vaultSlug);
            if (!is_array($def)) {
                continue;
            }

            if ($this->isHiddenTypeYamlStatus($def)) {
                continue;
            }

            $hubFamilies = $this->sectionHubFamilies($def);
            if (!in_array($hubFamily, $hubFamilies, true)) {
                continue;
            }

            if ($fallback === '') {
                $fallback = $id;
            }

            if (isset($def['default']) && $def['default'] === true) {
                return $id;
            }
        }

        return $fallback;
    }

    public function findHubTreeGroupByFamily(string $family, string $vaultSlug = ''): ?array
    {
        $family = trim($family);
        if ($family === '') {
            return null;
        }

        foreach ($this->listHubTreeGroups($vaultSlug) as $group) {
            if ($group['family'] === $family) {
                return $group;
            }
        }

        $hubZoneId = 'hubs/' . $family;
        $hubZone = $this->resolveType($hubZoneId, $vaultSlug);
        if ($hubZone === null) {
            return null;
        }

        return $this->buildHubTreeGroupShell($family, $hubZone);
    }

    /**
     * @param array<string, mixed> $familyBase
     *
     * @return array{family: string, label: string, folder: string, tree_sort: int, tree_icon: string, tree_icon_class: string, items: list<array{id: string, hub_path: string, name: string}>}
     */
    private function buildHubTreeGroupShell(string $family, array $familyBase): array
    {
        $folder = '';
        if (isset($familyBase['folder']) && is_string($familyBase['folder'])) {
            $folder = $familyBase['folder'];
        }

        $treeUi = $this->resolveHubTreeUi($familyBase);

        $groupLabel = $treeUi['label'];
        if ($groupLabel === '') {
            $groupLabel = $family;
        }

        $urlSegment = $family;
        if ($folder !== '' && $folder !== '.' && !str_contains($folder, '/')) {
            $urlSegment = $folder;
        }

        return [
            'family' => $family,
            'label' => $groupLabel,
            'folder' => $folder,
            'url_segment' => $urlSegment,
            'tree_sort' => $treeUi['sort'],
            'tree_icon' => $treeUi['icon'],
            'tree_icon_class' => $treeUi['icon_class'],
            'tree_section_children' => $treeUi['section_children'],
            'zone_folder_only' => !$treeUi['section_children'],
            'items' => [],
            'type_items' => [],
        ];
    }

    public function hubUrlSegmentForFamily(string $family, string $vaultSlug = ''): string
    {
        $family = trim($family);
        if ($family === '') {
            return '';
        }

        $group = $this->findHubTreeGroupByFamily($family, $vaultSlug);
        if ($group !== null && isset($group['url_segment']) && is_string($group['url_segment']) && $group['url_segment'] !== '') {
            return $group['url_segment'];
        }

        $hubZone = $this->resolveType('hubs/' . $family, $vaultSlug);
        if (!is_array($hubZone)) {
            return $family;
        }

        $folder = '';
        if (isset($hubZone['folder']) && is_string($hubZone['folder'])) {
            $folder = trim($hubZone['folder']);
        }
        if ($folder !== '' && $folder !== '.' && !str_contains($folder, '/')) {
            return $folder;
        }

        return $family;
    }

    public function resolveManifestBodyLabel(string $typeId, string $vaultSlug = ''): string
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return '';
        }

        $canonicalId = $this->normalizeTypeId($typeId);
        if ($canonicalId === '') {
            return '';
        }

        $def = $this->resolveType($canonicalId, $vaultSlug);
        if ($def === null) {
            return '';
        }

        if (array_key_exists('manifest-body-label', $def) && is_string($def['manifest-body-label'])) {
            return trim($def['manifest-body-label']);
        }

        if ($this->isRootDiskMarkdownManifestType($canonicalId)) {
            return '';
        }

        return 'Бриф, контекст, инструкция и договоренности с агентом';
    }

    /**
     * Служебные .md в корне хранилища (AGENTS.md и т.д.) — без подписи «бриф» у тела.
     */
    public function isRootDiskMarkdownManifestType(string $typeId): bool
    {
        return $this->isVaultRootDiskLeafFileType($typeId);
    }

    /**
     * Листовые файлы в корне vault (AGENTS.md, CATEGORIES.csv, .gitignore) — не manifest.root и не hub root.
     */
    public function isVaultRootDiskLeafFileType(string $typeId): bool
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return false;
        }

        $canonicalId = $this->normalizeTypeId($typeId);
        if ($canonicalId === '') {
            return false;
        }

        if (!str_starts_with($canonicalId, 'sections/root/')) {
            return false;
        }

        if ($canonicalId === 'sections/root/vault' || $canonicalId === 'sections/root/root') {
            return false;
        }

        return true;
    }

    /**
     * Поле acms-category на форме редактирования — секции (не root/*.md) и контент.
     */
    public function supportsAcmsCategoryProperty(string $typeId): bool
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return false;
        }

        $canonicalId = $this->normalizeTypeId($typeId);
        if ($canonicalId === '') {
            return false;
        }

        if (str_starts_with($canonicalId, 'content/')) {
            return true;
        }

        if (!str_starts_with($canonicalId, 'sections/')) {
            return false;
        }

        if ($canonicalId === 'sections/_base' || str_ends_with($canonicalId, '/_base')) {
            return false;
        }

        if (str_starts_with($canonicalId, 'sections/root/')) {
            return false;
        }

        return true;
    }

    /**
     * Варианты acms-type внутри одной семьи секции (sections/topic/* и т.п.) для формы редактирования.
     *
     * @return list<array{canonical_id: string, public_id: string, name: string, sort: int}>
     */
    public function listEditableSectionTypeChoices(string $typeId, string $vaultSlug = ''): array
    {
        $canonicalId = $this->normalizeTypeId($typeId);
        if ($canonicalId === '') {
            return [];
        }
        if (!str_starts_with($canonicalId, 'sections/')) {
            return [];
        }
        if ($canonicalId === 'sections/_base' || str_ends_with($canonicalId, '/_base')) {
            return [];
        }
        if (str_starts_with($canonicalId, 'sections/root/')) {
            return [];
        }

        $parts = explode('/', $canonicalId);
        if (count($parts) < 3) {
            return [];
        }

        $familyPrefix = $parts[0] . '/' . $parts[1] . '/';
        $choices = [];

        foreach ($this->listResolvedTypeIds($vaultSlug) as $candidateId) {
            if (!str_starts_with($candidateId, $familyPrefix)) {
                continue;
            }
            if (str_ends_with($candidateId, '/_base')) {
                continue;
            }

            $def = $this->resolveType($candidateId, $vaultSlug);
            if ($this->isHiddenTypeYamlStatus(is_array($def) ? $def : null)) {
                continue;
            }

            $name = $candidateId;
            if (is_array($def)) {
                if (isset($def['name']) && is_string($def['name'])) {
                    $nameCandidate = trim($def['name']);
                    if ($nameCandidate !== '') {
                        $name = $nameCandidate;
                    }
                } elseif (isset($def['label']) && is_string($def['label'])) {
                    $labelCandidate = trim($def['label']);
                    if ($labelCandidate !== '') {
                        $name = $labelCandidate;
                    }
                }
            }

            $sort = 100;
            if (is_array($def) && isset($def['sort'])) {
                $sort = (int) $def['sort'];
            }

            $choices[] = [
                'canonical_id' => $candidateId,
                'public_id' => $this->publicTypeId($candidateId),
                'name' => $name,
                'sort' => $sort,
            ];
        }

        usort($choices, function (array $a, array $b): int {
            if ($a['sort'] !== $b['sort']) {
                if ($a['sort'] < $b['sort']) {
                    return -1;
                }

                return 1;
            }

            return strcmp($a['name'], $b['name']);
        });

        return $choices;
    }

    /**
     * Секция vault (manifest.sec.md и т.п.), не root/*.md — тип можно менять в форме.
     */
    public function isVaultSectionManifestType(string $typeId): bool
    {
        $canonicalId = $this->normalizeTypeId($typeId);
        if ($canonicalId === '') {
            return false;
        }
        if (!str_starts_with($canonicalId, 'sections/')) {
            return false;
        }
        if ($canonicalId === 'sections/_base' || str_ends_with($canonicalId, '/_base')) {
            return false;
        }
        if (str_starts_with($canonicalId, 'sections/root/')) {
            return false;
        }

        return true;
    }

    /**
     * Публичные acms-type из мастера «Создать» (все секции).
     *
     * @return list<string>
     */
    public function listCreateWizardSectionPublicTypeIds(string $vaultSlug = ''): array
    {
        $result = [];
        foreach ($this->listCreateWizardTypeGroups($vaultSlug) as $group) {
            if (!isset($group['types']) || !is_array($group['types'])) {
                continue;
            }
            foreach ($group['types'] as $typeRow) {
                if (!isset($typeRow['id']) || !is_string($typeRow['id'])) {
                    continue;
                }
                $canonical = trim($typeRow['id']);
                if ($canonical === '') {
                    continue;
                }
                $public = $this->publicTypeId($canonical);
                if ($public === '') {
                    continue;
                }
                $result[] = $public;
            }
        }

        return $result;
    }

    /**
     * Сортировка как в мастере «Создать»: контейнеры → sort типа → tie-break.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    public function compareHubTreeCatalogTypeItems(array $a, array $b, string $vaultSlug = ''): int
    {
        $idA = '';
        $idB = '';
        if (isset($a['id']) && is_string($a['id'])) {
            $idA = $a['id'];
        }
        if (isset($b['id']) && is_string($b['id'])) {
            $idB = $b['id'];
        }

        $containerA = $this->sectionAllowsSectionChildren($idA, $vaultSlug);
        $containerB = $this->sectionAllowsSectionChildren($idB, $vaultSlug);

        $sortA = 100;
        if (isset($a['sort']) && is_int($a['sort'])) {
            $sortA = $a['sort'];
        } elseif (isset($a['sort'])) {
            $sortA = (int) $a['sort'];
        }
        $sortB = 100;
        if (isset($b['sort']) && is_int($b['sort'])) {
            $sortB = $b['sort'];
        } elseif (isset($b['sort'])) {
            $sortB = (int) $b['sort'];
        }

        $pathA = '';
        $pathB = '';
        if (isset($a['hub_path']) && is_string($a['hub_path'])) {
            $pathA = $a['hub_path'];
        }
        if (isset($b['hub_path']) && is_string($b['hub_path'])) {
            $pathB = $b['hub_path'];
        }

        return $this->compareHubTreeSiblingOrder($containerA, $containerB, $sortA, $sortB, $pathA, $pathB);
    }

    public function compareHubTreeSiblingOrder(
        bool $containerA,
        bool $containerB,
        int $sortA,
        int $sortB,
        string $tieBreakA,
        string $tieBreakB
    ): int {
        if ($containerA !== $containerB) {
            if ($containerA) {
                return -1;
            }

            return 1;
        }

        if ($sortA !== $sortB) {
            if ($sortA < $sortB) {
                return -1;
            }

            return 1;
        }

        return strcasecmp($tieBreakA, $tieBreakB);
    }

    /**
     * Порядок узла в дереве: поле sort в YAML типа, иначе ранг по kind (область → категория → …).
     */
    public function hubDiskItemDisplayRank(string $typeId, string $vaultSlug = ''): int
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return 100;
        }

        $def = $this->resolveType($typeId, $vaultSlug);
        if (is_array($def) && isset($def['sort'])) {
            return (int) $def['sort'];
        }

        $kindFor = '';
        if (is_array($def)) {
            $kindFor = $this->typeKindUiFor($def);
        }

        if ($kindFor === 'area') {
            return 10;
        }
        if ($kindFor === 'category') {
            return 20;
        }
        if ($kindFor === 'materials') {
            return 22;
        }
        if ($kindFor === 'slot') {
            return 21;
        }
        if ($kindFor === 'group') {
            return 30;
        }
        if ($kindFor === 'separator') {
            return 25;
        }

        if (str_ends_with($typeId, '/area')) {
            return 10;
        }
        if (str_ends_with($typeId, '/category')) {
            return 20;
        }
        if (str_ends_with($typeId, '/materials')) {
            return 22;
        }
        if (str_ends_with($typeId, '/slot')) {
            return 21;
        }
        if (str_ends_with($typeId, '/group')) {
            return 30;
        }
        if (str_ends_with($typeId, '/separator')) {
            return 25;
        }

        $canonicalRank = $this->normalizeTypeId($typeId);
        if ($canonicalRank === 'content/folder/category' || $canonicalRank === 'content/category') {
            return 20;
        }
        if ($canonicalRank === 'content/folder/materials' || $canonicalRank === 'content/materials') {
            return 22;
        }
        if ($canonicalRank === 'content/folder/slot') {
            return 21;
        }

        if ($this->sectionAllowsSectionChildren($typeId, $vaultSlug)) {
            return 35;
        }

        return 100;
    }

    public function typeAllowsCreateWizard(string $typeId, string $vaultSlug = ''): bool
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return true;
        }

        $def = $this->resolveType($typeId, $vaultSlug);
        if ($def === null) {
            return true;
        }

        if (!isset($def['create-wizard'])) {
            return true;
        }

        $raw = $def['create-wizard'];
        if ($raw === false) {
            return false;
        }
        if ($raw === 0) {
            return false;
        }
        if (is_string($raw)) {
            if ($raw === 'false' || $raw === '0') {
                return false;
            }
        }

        return true;
    }

    public function resolveCreateWizardDefaultSlot(string $typeId, string $vaultSlug = ''): string
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return 'main';
        }

        $def = $this->resolveType($typeId, $vaultSlug);
        if ($def === null) {
            return 'main';
        }

        if (isset($def['create-wizard-default-slot']) && is_string($def['create-wizard-default-slot'])) {
            $slot = trim($def['create-wizard-default-slot']);
            if ($slot !== '') {
                return $slot;
            }
        }

        $slots = $def['storage-slots'] ?? null;
        if (is_array($slots) && count($slots) > 0) {
            $first = $slots[0];
            if (is_string($first)) {
                $first = trim($first);
                if ($first !== '') {
                    return $first;
                }
            }
        }

        return 'main';
    }

    public function sectionAllowsSectionChildren(string $typeId, string $vaultSlug = ''): bool
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return false;
        }

        $def = $this->resolveType($typeId, $vaultSlug);
        if ($def === null) {
            return false;
        }

        if (isset($def['allows-section-children'])) {
            $raw = $def['allows-section-children'];
            if ($raw === true) {
                return true;
            }
            if ($raw === false) {
                return false;
            }
        }

        $kindFor = $this->typeKindUiFor($def);
        if ($kindFor === 'group' || $kindFor === 'materials' || $kindFor === 'area') {
            return true;
        }

        return false;
    }

    /**
     * @param array<string, mixed>|null $def
     *
     * @return list<string>
     */
    private function sectionHubFamilies(?array $def): array
    {
        if ($def === null) {
            return [];
        }

        if (isset($def['hub-families']) && is_array($def['hub-families'])) {
            $families = [];
            foreach ($def['hub-families'] as $hubKey) {
                if (!is_string($hubKey)) {
                    continue;
                }
                $hubKey = trim($hubKey);
                if ($hubKey === '') {
                    continue;
                }
                if (!in_array($hubKey, $families, true)) {
                    $families[] = $hubKey;
                }
            }
            if (count($families) > 0) {
                return $families;
            }
        }

        if (isset($def['hub']) && is_string($def['hub'])) {
            $hub = trim($def['hub']);
            if ($hub !== '') {
                return [$hub];
            }
        }

        return [];
    }

    /**
     * @return list<string>
     */
    public function sectionTypeHubFamilies(string $typeId, string $vaultSlug = ''): array
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return [];
        }

        $def = $this->resolveType($typeId, $vaultSlug);
        if ($def === null) {
            return [];
        }

        return $this->sectionHubFamilies($def);
    }

    public function resolvePrimaryHubFamilyForSectionType(string $typeId, string $vaultSlug = ''): string
    {
        $families = $this->sectionTypeHubFamilies($typeId, $vaultSlug);
        if (count($families) === 0) {
            return '';
        }

        return $families[0];
    }

    public function hubZoneTreeSortForSectionType(string $typeId, string $vaultSlug = ''): int
    {
        $family = $this->resolvePrimaryHubFamilyForSectionType($typeId, $vaultSlug);
        if ($family === '') {
            return 100;
        }

        $group = $this->findHubTreeGroupByFamily($family, $vaultSlug);
        if ($group === null) {
            return 100;
        }
        if (isset($group['tree_sort']) && is_int($group['tree_sort'])) {
            return $group['tree_sort'];
        }
        if (isset($group['tree_sort'])) {
            return (int) $group['tree_sort'];
        }

        return 100;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    public function compareHubTreeDiskInstanceItems(array $a, array $b): int
    {
        $zoneA = 100;
        if (isset($a['hub_zone_tree_sort']) && is_int($a['hub_zone_tree_sort'])) {
            $zoneA = $a['hub_zone_tree_sort'];
        } elseif (isset($a['hub_zone_tree_sort'])) {
            $zoneA = (int) $a['hub_zone_tree_sort'];
        }
        $zoneB = 100;
        if (isset($b['hub_zone_tree_sort']) && is_int($b['hub_zone_tree_sort'])) {
            $zoneB = $b['hub_zone_tree_sort'];
        } elseif (isset($b['hub_zone_tree_sort'])) {
            $zoneB = (int) $b['hub_zone_tree_sort'];
        }
        if ($zoneA !== $zoneB) {
            if ($zoneA < $zoneB) {
                return -1;
            }

            return 1;
        }

        $containerA = false;
        if (isset($a['allows_section_children']) && $a['allows_section_children'] === true) {
            $containerA = true;
        }
        $containerB = false;
        if (isset($b['allows_section_children']) && $b['allows_section_children'] === true) {
            $containerB = true;
        }

        $sortA = 100;
        if (isset($a['hub_display_rank']) && is_int($a['hub_display_rank'])) {
            $sortA = $a['hub_display_rank'];
        } elseif (isset($a['hub_display_rank'])) {
            $sortA = (int) $a['hub_display_rank'];
        }
        $sortB = 100;
        if (isset($b['hub_display_rank']) && is_int($b['hub_display_rank'])) {
            $sortB = $b['hub_display_rank'];
        } elseif (isset($b['hub_display_rank'])) {
            $sortB = (int) $b['hub_display_rank'];
        }

        $nameA = '';
        $nameB = '';
        if (isset($a['name']) && is_string($a['name'])) {
            $nameA = $a['name'];
        }
        if (isset($b['name']) && is_string($b['name'])) {
            $nameB = $b['name'];
        }

        return $this->compareHubTreeSiblingOrder($containerA, $containerB, $sortA, $sortB, $nameA, $nameB);
    }

    /**
     * Типы секций для мастера «Создать» — по семьям hub (как в дереве типов).
     *
     * @return list<array{family: string, label: string, folder: string, tree_icon: string, tree_icon_class: string, types: list<array{id: string, name: string, folder_slug_prefix: string}>}>
     */
    public function listCreateWizardTypeGroups(string $vaultSlug = ''): array
    {
        $result = [];

        foreach ($this->listHubTreeGroups($vaultSlug) as $group) {
            $family = '';
            if (isset($group['family']) && is_string($group['family'])) {
                $family = trim($group['family']);
            }
            if ($family === '' || $family === 'root') {
                continue;
            }
            if (!$this->hubAllowsSectionChildren($family, $vaultSlug)) {
                continue;
            }

            $typeItems = [];
            if (isset($group['type_items']) && is_array($group['type_items'])) {
                $typeItems = $group['type_items'];
            }
            if (count($typeItems) === 0) {
                continue;
            }

            $label = $family;
            if (isset($group['label']) && is_string($group['label']) && $group['label'] !== '') {
                $label = $group['label'];
            }

            $folder = '';
            if (isset($group['folder']) && is_string($group['folder'])) {
                $folder = trim($group['folder']);
            }

            $treeIcon = 'folder';
            if (isset($group['tree_icon']) && is_string($group['tree_icon']) && $group['tree_icon'] !== '') {
                $treeIcon = $group['tree_icon'];
            }
            $treeIconClass = 'text-amber-500';
            if (isset($group['tree_icon_class']) && is_string($group['tree_icon_class']) && $group['tree_icon_class'] !== '') {
                $treeIconClass = $group['tree_icon_class'];
            }

            $types = [];
            foreach ($typeItems as $typeItem) {
                $typeId = '';
                if (isset($typeItem['id']) && is_string($typeItem['id'])) {
                    $typeId = trim($typeItem['id']);
                }
                if ($typeId === '') {
                    continue;
                }

                if (!$this->typeAllowsCreateWizard($typeId, $vaultSlug)) {
                    continue;
                }

                $name = $typeId;
                if (isset($typeItem['name']) && is_string($typeItem['name']) && $typeItem['name'] !== '') {
                    $name = $typeItem['name'];
                }

                $typeTreeUi = $this->resolveTreeUiForTypeId($typeId, $vaultSlug);
                $types[] = [
                    'id' => $typeId,
                    'name' => $name,
                    'folder_slug_prefix' => $this->resolveFolderSlugPrefix($typeId, $vaultSlug),
                    'tree_icon' => $typeTreeUi['icon'],
                    'tree_icon_class' => $typeTreeUi['icon_class'],
                ];
            }

            if (count($types) === 0) {
                continue;
            }

            $result[] = [
                'family' => $family,
                'label' => $label,
                'folder' => $folder,
                'tree_icon' => $treeIcon,
                'tree_icon_class' => $treeIconClass,
                'types' => $types,
            ];
        }

        return $result;
    }

    public function hubAllowsSectionChildren(string $family, string $vaultSlug = ''): bool
    {
        $family = trim($family);
        if ($family === '') {
            return true;
        }

        $hubZone = $this->resolveType('hubs/' . $family, $vaultSlug);
        if (!is_array($hubZone)) {
            return true;
        }

        $treeUi = $this->resolveHubTreeUi($hubZone);

        return $treeUi['section_children'];
    }

    public function hubFamilyForUrlSegment(string $segment, string $vaultSlug = ''): ?string
    {
        $segment = trim($segment);
        if ($segment === '') {
            return null;
        }

        foreach ($this->listHubTreeGroups($vaultSlug) as $group) {
            if (!isset($group['family']) || !is_string($group['family'])) {
                continue;
            }
            $urlSegment = $group['family'];
            if (isset($group['url_segment']) && is_string($group['url_segment']) && $group['url_segment'] !== '') {
                $urlSegment = $group['url_segment'];
            }
            if ($urlSegment === $segment) {
                return $group['family'];
            }
            if ($group['family'] === $segment) {
                return $group['family'];
            }
        }

        return null;
    }

    /**
     * @return array{icon: string, icon_class: string}
     */
    public function resolveTreeUiForTypeId(string $typeId, string $vaultSlug = ''): array
    {
        $canonicalId = '';
        if ($typeId !== '') {
            $canonicalId = $this->normalizeTypeId($typeId);
        }

        $def = null;
        if ($canonicalId !== '') {
            $def = $this->resolveType($canonicalId, $vaultSlug);
        }
        if ($def === null && $typeId !== '' && $typeId !== $canonicalId) {
            $def = $this->resolveType($typeId, $vaultSlug);
        }
        if ($def === null) {
            return [
                'icon' => 'folder',
                'icon_class' => 'text-zinc-400',
            ];
        }

        $ui = $this->resolveHubTreeUi($def);
        $icon = 'folder';
        if (isset($ui['icon']) && is_string($ui['icon']) && $ui['icon'] !== '') {
            $icon = $ui['icon'];
        }
        $iconClass = 'text-zinc-400';
        if (isset($ui['icon_class']) && is_string($ui['icon_class']) && $ui['icon_class'] !== '') {
            $iconClass = $ui['icon_class'];
        }

        $kindFor = $this->typeKindUiFor($def);
        if ($kindFor === 'group') {
            if ($icon === 'folder' || $icon === '') {
                $icon = 'group';
            }
        }
        if ($kindFor === 'area') {
            if ($icon === 'folder' || $icon === '') {
                $icon = 'area';
            }
            if ($iconClass === 'text-zinc-400' || $iconClass === '') {
                $iconClass = 'text-amber-500';
            }
        }
        if ($kindFor === 'group' && ($iconClass === 'text-zinc-400' || $iconClass === '')) {
            $iconClass = 'text-blue-600';
        }
        if ($kindFor === 'materials') {
            if ($icon === 'folder' || $icon === '') {
                $icon = 'materials';
            }
        }

        return [
            'icon' => $icon,
            'icon_class' => $iconClass,
        ];
    }

    /**
     * Папки multi-file слотов (ключ storage-slots), чей листинг показывать на странице секции.
     *
     * @return list<string>
     */
    public function listDiskDefaultOpenSlotListings(string $typeId, string $vaultSlug = ''): array
    {
        if (trim($typeId) === '') {
            return [];
        }

        $nodeType = $this->getTypeForVault($vaultSlug, $typeId);
        if ($nodeType === null) {
            return [];
        }

        $raw = null;
        if (isset($nodeType['disk-default-open-slot-listings'])) {
            $raw = $nodeType['disk-default-open-slot-listings'];
        }
        if (!is_array($raw)) {
            return [];
        }

        $result = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                continue;
            }
            $folder = trim(str_replace('\\', '/', $item), '/');
            if ($folder === '' || str_contains($folder, '..')) {
                continue;
            }
            $result[] = $folder;
        }

        return $result;
    }

    /**
     * Каталоги 0--storage/ по storage-slots в YAML типа (создаются вручную в UI).
     *
     * @return list<array{folder: string, name: string, category: string, icon: string, icon_class: string, single_file: bool, relative_path: string, display_path: string, accept_files: list<string>, accept_files_label: string}>
     */
    public function listStorageSlotsForNodeType(string $typeId, string $vaultSlug = ''): array
    {
        if (trim($typeId) === '') {
            return [];
        }

        $nodeType = $this->getTypeForVault($vaultSlug, $typeId);
        if ($nodeType === null) {
            return [];
        }

        $slots = $nodeType['storage-slots'] ?? null;
        if (!is_array($slots) || count($slots) === 0) {
            return [];
        }

        $items = [];
        foreach ($slots as $slot) {
            if (!is_string($slot)) {
                continue;
            }
            $folder = trim(str_replace('\\', '/', $slot), '/');
            if ($folder === '' || str_contains($folder, '..')) {
                continue;
            }

            $slotDef = $this->resolveStorageSlotTypeDefinition($folder, $vaultSlug);
            $name = $folder;
            $category = '';
            if ($slotDef !== null) {
                if (isset($slotDef['name']) && is_string($slotDef['name']) && $slotDef['name'] !== '') {
                    $name = $slotDef['name'];
                }
                if (isset($slotDef['slot-category']) && is_string($slotDef['slot-category'])) {
                    $category = $slotDef['slot-category'];
                }
            }

            $treeUi = $this->resolveStorageSlotTreeUi($folder, $slotDef);
            $diskPath = $this->resolveStorageSlotDiskPath($folder, $slotDef);
            $acceptFiles = $this->resolveSlotAcceptFiles($slotDef);
            $allowedContent = $this->resolveSlotAllowedContent($slotDef);
            $acceptRulesLabel = $this->formatStorageAcceptRulesLabel($acceptFiles, $allowedContent, $vaultSlug);

            $items[] = [
                'folder' => $folder,
                'name' => $name,
                'category' => $category,
                'icon' => $treeUi['icon'],
                'icon_class' => $treeUi['icon_class'],
                'single_file' => $diskPath['single_file'],
                'relative_path' => $diskPath['relative_path'],
                'display_path' => $diskPath['display_path'],
                'disk_listing_max_depth' => $this->resolveDiskListingMaxDepthFromSlotDefinition($slotDef),
                'accept_files' => $acceptFiles,
                'accept_files_label' => $this->formatSlotAcceptFilesLabel($acceptFiles),
                'allowed_content' => $allowedContent,
                'allowed_content_label' => $this->formatAllowedContentLabel($allowedContent, $vaultSlug),
                'accept_rules_label' => $acceptRulesLabel,
            ];
        }

        return $items;
    }

    /**
     * Уникальные allowed-content со всех слотов типа узла.
     *
     * @return list<array{type_id: string, name: string}>
     */
    public function listAllowedContentTypesForNodeType(string $typeId, string $vaultSlug = ''): array
    {
        if (trim($typeId) === '') {
            return [];
        }

        $slots = $this->listStorageSlotsForNodeType($typeId, $vaultSlug);
        $seen = [];
        $items = [];

        foreach ($slots as $slot) {
            $folder = '';
            if (isset($slot['folder']) && is_string($slot['folder'])) {
                $folder = trim($slot['folder']);
            }
            if ($folder === '') {
                continue;
            }

            $slotDef = $this->resolveStorageSlotTypeDefinition($folder, $vaultSlug);
            if ($slotDef === null) {
                continue;
            }

            $raw = $slotDef['allowed-content'] ?? null;
            if (!is_array($raw)) {
                continue;
            }

            foreach ($raw as $contentTypeId) {
                if (!is_string($contentTypeId)) {
                    continue;
                }
                $contentTypeId = trim($contentTypeId);
                if ($contentTypeId === '') {
                    continue;
                }
                if (isset($seen[$contentTypeId])) {
                    continue;
                }
                $seen[$contentTypeId] = true;

                $name = $contentTypeId;
                $def = $this->resolveType($contentTypeId, $vaultSlug);
                if (is_array($def) && isset($def['name']) && is_string($def['name'])) {
                    $trimmedName = trim($def['name']);
                    if ($trimmedName !== '') {
                        $name = $trimmedName;
                    }
                }

                $items[] = [
                    'type_id' => $this->publicTypeId($contentTypeId),
                    'name' => $name,
                ];
            }
        }

        usort($items, function (array $a, array $b): int {
            return strcmp($a['type_id'], $b['type_id']);
        });

        return $items;
    }

    /**
     * Глубина дерева листинга для multi-file слота (0 — только прямые дети папки).
     *
     * @param array<string, mixed>|null $slotDef
     */
    public function resolveDiskListingMaxDepthFromSlotDefinition(?array $slotDef): int
    {
        if ($slotDef === null) {
            return VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
        }

        if (!isset($slotDef['disk-listing-max-depth'])) {
            return VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
        }

        $raw = $slotDef['disk-listing-max-depth'];
        $depth = 0;
        if (is_int($raw)) {
            $depth = $raw;
        } elseif (is_string($raw) && trim($raw) !== '' && is_numeric(trim($raw))) {
            $depth = (int) trim($raw);
        } else {
            return VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
        }

        if ($depth < 0) {
            $depth = 0;
        }
        if ($depth > VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT) {
            $depth = VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
        }

        return $depth;
    }

    /**
     * По суффиксу папки относительно узла (slot--code/…) — лимит листинга из типа слота.
     */
    public function resolveDiskListingMaxDepthForFolderSuffix(
        string $typeId,
        string $vaultSlug,
        string $folderSuffix
    ): int {
        $folderSuffix = trim(str_replace('\\', '/', $folderSuffix), '/');
        if ($folderSuffix === '' || trim($typeId) === '') {
            return VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
        }

        $slots = $this->listStorageSlotsForNodeType($typeId, $vaultSlug);
        $matchedDepth = null;
        $matchedPrefixLen = -1;

        foreach ($slots as $slot) {
            $isSingle = false;
            if (isset($slot['single_file']) && $slot['single_file'] === true) {
                $isSingle = true;
            }
            if ($isSingle) {
                continue;
            }

            $relative = '';
            if (isset($slot['relative_path']) && is_string($slot['relative_path'])) {
                $relative = trim(str_replace('\\', '/', $slot['relative_path']), '/');
            }
            if ($relative === '') {
                continue;
            }

            $matches = false;
            if ($folderSuffix === $relative) {
                $matches = true;
            } elseif (str_starts_with($folderSuffix . '/', $relative . '/')) {
                $matches = true;
            }
            if (!$matches) {
                continue;
            }

            $prefixLen = strlen($relative);
            if ($prefixLen <= $matchedPrefixLen) {
                continue;
            }

            $matchedPrefixLen = $prefixLen;
            $matchedDepth = VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
            if (isset($slot['disk_listing_max_depth']) && is_int($slot['disk_listing_max_depth'])) {
                $matchedDepth = $slot['disk_listing_max_depth'];
            }
        }

        if ($matchedDepth === null) {
            return VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
        }

        return $matchedDepth;
    }

    /**
     * @param array<string, mixed>|null $slotDef
     *
     * @return list<string>
     */
    private function resolveSlotAcceptFiles(?array $slotDef): array
    {
        if ($slotDef === null) {
            return [];
        }

        $raw = $slotDef['accept-files'] ?? null;
        if (!is_array($raw)) {
            return [];
        }

        $acceptFiles = [];
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $acceptFiles[] = trim($item);
            }
        }

        return $acceptFiles;
    }

    /**
     * @param list<string> $acceptFiles
     */
    private function formatSlotAcceptFilesLabel(array $acceptFiles): string
    {
        if (count($acceptFiles) === 0) {
            return '';
        }

        foreach ($acceptFiles as $item) {
            if ($item === '*') {
                return 'Любые расширения';
            }
        }

        return implode(', ', $acceptFiles);
    }

    /**
     * @param array<string, mixed>|null $slotDef
     *
     * @return list<string>
     */
    private function resolveSlotAllowedContent(?array $slotDef): array
    {
        if ($slotDef === null) {
            return [];
        }

        $raw = $slotDef['allowed-content'] ?? null;
        if (!is_array($raw)) {
            return [];
        }

        $allowed = [];
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $allowed[] = trim($item);
            }
        }

        return $allowed;
    }

    /**
     * @param list<string> $contentTypeIds
     */
    public function formatAllowedContentLabel(array $contentTypeIds, string $vaultSlug = ''): string
    {
        if (count($contentTypeIds) === 0) {
            return '';
        }

        $names = [];
        foreach ($contentTypeIds as $contentTypeId) {
            if (!is_string($contentTypeId)) {
                continue;
            }
            $contentTypeId = trim($contentTypeId);
            if ($contentTypeId === '') {
                continue;
            }

            $label = $contentTypeId;
            $def = $this->resolveType($contentTypeId, $vaultSlug);
            if (is_array($def) && isset($def['name']) && is_string($def['name'])) {
                $trimmed = trim($def['name']);
                if ($trimmed !== '') {
                    $label = $trimmed;
                }
            }
            $names[] = $label;
        }

        if (count($names) === 0) {
            return '';
        }

        return implode(', ', $names);
    }

    /**
     * @param list<string> $acceptFiles
     * @param list<string> $contentTypeIds
     */
    public function formatStorageAcceptRulesLabel(array $acceptFiles, array $contentTypeIds, string $vaultSlug = ''): string
    {
        $parts = [];

        $filesLabel = $this->formatSlotAcceptFilesLabel($acceptFiles);
        if ($filesLabel !== '') {
            $parts[] = $filesLabel;
        }

        $typesLabel = $this->formatAllowedContentLabel($contentTypeIds, $vaultSlug);
        if ($typesLabel !== '') {
            $parts[] = 'типы: ' . $typesLabel;
        }

        if (count($parts) === 0) {
            return '';
        }

        return implode('; ', $parts);
    }

    /**
     * Правила для подпапки конверта записи (comments, preview, …) из mixins/record-envelope.
     *
     * @return array{accept_files: list<string>, allowed_content: list<string>, accept_rules_label: string}
     */
    public function typeSupportsRecordHistory(string $typeId, string $vaultSlug = ''): bool
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return false;
        }

        $def = $this->resolveType($typeId, $vaultSlug);
        if (!is_array($def)) {
            return false;
        }

        if (isset($def['record-history']) && $def['record-history'] === true) {
            return true;
        }

        return false;
    }

    public function typeSupportsRecordMaterials(string $typeId, string $vaultSlug = ''): bool
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return false;
        }

        if (!$this->typeHasMixin($typeId, 'mixins/record-envelope', $vaultSlug)) {
            return false;
        }

        $def = $this->resolveType($typeId, $vaultSlug);
        if (!is_array($def)) {
            return false;
        }

        if (isset($def['record-materials']) && $def['record-materials'] === true) {
            return true;
        }

        return false;
    }

    public function typeSupportsRecordSidecar(string $typeId, string $vaultSlug = ''): bool
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return false;
        }

        $canonical = $this->normalizeTypeId($typeId);
        if ($canonical === 'content/sidecar') {
            return false;
        }

        $def = $this->resolveType($typeId, $vaultSlug);
        if (!is_array($def)) {
            return false;
        }

        if (isset($def['record-sidecar']) && $def['record-sidecar'] === true) {
            return true;
        }

        return false;
    }

    public function typeHasMixin(string $typeId, string $mixinId, string $vaultSlug = ''): bool
    {
        $typeId = trim($typeId);
        $mixinId = trim($mixinId);
        if ($typeId === '' || $mixinId === '') {
            return false;
        }

        $canonicalType = $this->normalizeTypeId($typeId);
        if ($canonicalType === '') {
            $canonicalType = $this->normalizeTypeId($this->publicTypeId($typeId));
        }
        if ($canonicalType === '') {
            return false;
        }

        $canonicalMixin = $this->normalizeTypeId($mixinId);
        if ($canonicalMixin === '') {
            return false;
        }

        $def = $this->resolveType($canonicalType, $vaultSlug);
        if (!is_array($def)) {
            return false;
        }

        $mixins = $def['mixins'] ?? null;
        if (!is_array($mixins)) {
            return false;
        }

        foreach ($mixins as $item) {
            if (!is_string($item)) {
                continue;
            }
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            $itemCanonical = $this->normalizeTypeId($item);
            if ($itemCanonical === $canonicalMixin) {
                return true;
            }
        }

        return false;
    }

    public function resolveRecordEnvelopeSubdirRules(string $subdirKey, string $vaultSlug = ''): array
    {
        $subdirKey = trim($subdirKey);
        if ($subdirKey === '') {
            return [
                'accept_files' => [],
                'allowed_content' => [],
                'accept_files_label' => '',
                'accept_rules_label' => '',
            ];
        }

        $def = $this->resolveType('mixins/record-envelope', $vaultSlug);
        if (!is_array($def)) {
            return [
                'accept_files' => [],
                'allowed_content' => [],
                'accept_files_label' => '',
                'accept_rules_label' => '',
            ];
        }

        $subdirs = $def['envelope-subdirs'] ?? null;
        if (!is_array($subdirs)) {
            return [
                'accept_files' => [],
                'allowed_content' => [],
                'accept_files_label' => '',
                'accept_rules_label' => '',
            ];
        }

        $subdirDef = $subdirs[$subdirKey] ?? null;
        if (!is_array($subdirDef)) {
            return [
                'accept_files' => [],
                'allowed_content' => [],
                'accept_files_label' => '',
                'accept_rules_label' => '',
            ];
        }

        $acceptFiles = $this->resolveSlotAcceptFiles($subdirDef);
        $allowedContent = $this->resolveSlotAllowedContent($subdirDef);

        return [
            'accept_files' => $acceptFiles,
            'allowed_content' => $allowedContent,
            'accept_files_label' => $this->formatSlotAcceptFilesLabel($acceptFiles),
            'accept_rules_label' => $this->formatStorageAcceptRulesLabel($acceptFiles, $allowedContent, $vaultSlug),
        ];
    }

    /**
     * Слот (multi-file), внутри которого лежит путь folder_suffix (0--storage/...).
     *
     * @return array<string, mixed>|null
     */
    public function resolveMultiFileSlotContainingFolderSuffix(string $vaultSlug, string $typeId, string $folderSuffix): ?array
    {
        $folderSuffix = trim(str_replace('\\', '/', $folderSuffix), '/');
        if ($folderSuffix === '' || trim($typeId) === '') {
            return null;
        }

        $slots = $this->listStorageSlotsForNodeType($typeId, $vaultSlug);
        $best = null;
        $bestLen = -1;

        foreach ($slots as $slot) {
            $isSingle = false;
            if (isset($slot['single_file']) && $slot['single_file'] === true) {
                $isSingle = true;
            }
            if ($isSingle) {
                continue;
            }

            $relative = '';
            if (isset($slot['relative_path']) && is_string($slot['relative_path'])) {
                $relative = trim($slot['relative_path'], '/');
            }
            if ($relative === '') {
                continue;
            }

            $matches = false;
            if ($folderSuffix === $relative) {
                $matches = true;
            } elseif (str_starts_with($folderSuffix, $relative . '/')) {
                $tail = substr($folderSuffix, strlen($relative) + 1);
                if ($tail !== '' && self::folderSuffixTailIsRecordMaterialsPath($tail)) {
                    $matches = false;
                } else {
                    $matches = true;
                }
            }

            if (!$matches) {
                continue;
            }

            $len = strlen($relative);
            if ($len > $bestLen) {
                $best = $slot;
                $bestLen = $len;
            }
        }

        return $best;
    }

    private static function folderSuffixTailIsRecordMaterialsPath(string $tail): bool
    {
        $tail = trim(str_replace('\\', '/', $tail), '/');
        if ($tail === '') {
            return false;
        }

        $segments = explode('/', $tail);
        if (count($segments) === 0) {
            return false;
        }

        return VaultRecordMaterialsStorage::diskPathSuffixIsRecordMaterialsLocation($tail);
    }

    public function resolveStorageSlotCreatePreset(string $slotFolderKey, string $vaultSlug = ''): string
    {
        $slotFolderKey = trim(str_replace('\\', '/', $slotFolderKey), '/');
        if ($slotFolderKey === '') {
            return '';
        }

        $def = $this->resolveStorageSlotTypeDefinition($slotFolderKey, $vaultSlug);
        if ($def === null) {
            return '';
        }
        if (!isset($def['create-preset']) || !is_string($def['create-preset'])) {
            return '';
        }

        return trim($def['create-preset']);
    }

    public function resolveStorageSlotListingHint(string $slotFolderKey, string $vaultSlug = ''): string
    {
        $slotFolderKey = trim(str_replace('\\', '/', $slotFolderKey), '/');
        if ($slotFolderKey === '') {
            return '';
        }

        $def = $this->resolveStorageSlotTypeDefinition($slotFolderKey, $vaultSlug);
        if ($def === null) {
            return '';
        }
        if (!isset($def['listing-hint']) || !is_string($def['listing-hint'])) {
            return '';
        }

        return trim($def['listing-hint']);
    }

    public function storageSlotListingShowPrefixIdea(string $slotFolderKey, string $vaultSlug = ''): bool
    {
        $slotFolderKey = trim(str_replace('\\', '/', $slotFolderKey), '/');
        if ($slotFolderKey === '') {
            return true;
        }

        $def = $this->resolveStorageSlotTypeDefinition($slotFolderKey, $vaultSlug);
        if ($def === null) {
            return true;
        }
        if (!isset($def['disk-listing-show-prefix-idea'])) {
            return true;
        }

        return (bool) $def['disk-listing-show-prefix-idea'];
    }

    public function resolveStorageSlotListingView(string $slotFolderKey, string $vaultSlug = ''): string
    {
        $slotFolderKey = trim(str_replace('\\', '/', $slotFolderKey), '/');
        if ($slotFolderKey === '') {
            return '';
        }

        $def = $this->resolveStorageSlotTypeDefinition($slotFolderKey, $vaultSlug);
        if ($def === null) {
            return '';
        }
        if (!isset($def['listing-view']) || !is_string($def['listing-view'])) {
            return '';
        }

        return trim($def['listing-view']);
    }

    public function resolveStorageSlotRecordCreateTitle(string $slotFolderKey, string $vaultSlug = ''): string
    {
        $slotFolderKey = trim(str_replace('\\', '/', $slotFolderKey), '/');
        if ($slotFolderKey === '') {
            return '';
        }

        $def = $this->resolveStorageSlotTypeDefinition($slotFolderKey, $vaultSlug);
        if ($def === null) {
            return '';
        }
        if (!isset($def['record-create-title']) || !is_string($def['record-create-title'])) {
            return '';
        }

        return trim($def['record-create-title']);
    }

    public function resolvePresetBodyText(string $presetId, string $vaultSlug = ''): string
    {
        $presetId = trim($presetId);
        if ($presetId === '') {
            return '';
        }

        $preset = $this->resolveType($presetId, $vaultSlug);
        if (!is_array($preset)) {
            return '';
        }
        if (!isset($preset['body']) || !is_string($preset['body'])) {
            return '';
        }

        return $preset['body'];
    }

    /**
     * Расширения для «Создать запись» по accept-files слота.
     *
     * @param list<string> $acceptFiles
     *
     * @return list<string> без точки, lowercase
     */
    public function listRecordCreateExtensions(array $acceptFiles): array
    {
        return $this->recordCreateExtensionCatalog->extensionsForAcceptFiles($acceptFiles);
    }

    /**
     * @param list<string> $acceptFiles
     *
     * @return list<array{label: string, items: list<array{ext: string, title: string, hint: string, option_label: string}>}>
     */
    public function listRecordCreateExtensionGroups(array $acceptFiles): array
    {
        return $this->recordCreateExtensionCatalog->groupsForAcceptFiles($acceptFiles);
    }

    /**
     * @param list<string> $acceptFiles
     */
    public function isRecordCreateExtensionAllowed(string $extension, array $acceptFiles): bool
    {
        $extension = strtolower(trim($extension));
        if ($extension === '' || !preg_match('/^[a-z0-9]{1,16}$/', $extension)) {
            return false;
        }

        if ($this->recordCreateExtensionCatalog->allowsArbitraryRecordExtension($acceptFiles)) {
            return true;
        }

        if (!$this->recordCreateExtensionCatalog->isKnownExtension($extension)) {
            return false;
        }

        $allowed = $this->listRecordCreateExtensions($acceptFiles);

        return in_array($extension, $allowed, true);
    }

    /**
     * @param list<string> $acceptFiles
     */
    public function allowsArbitraryRecordCreateExtension(array $acceptFiles): bool
    {
        return $this->recordCreateExtensionCatalog->allowsArbitraryRecordExtension($acceptFiles);
    }

    public function resolveRecordContentTypeIdForExtension(string $extension): string
    {
        $extension = strtolower(trim($extension));
        if ($extension === 'csv') {
            return 'content/document-csv';
        }

        return 'content/document-md';
    }

    private function normalizeMultiFileSlotRelativePath(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '' || str_contains($path, '..')) {
            return '';
        }

        if ($path === '.' || $path === './') {
            return VaultNodeStorage::FLEX_DIR_NAME;
        }

        $path = trim($path, '/');
        if ($path === '') {
            return VaultNodeStorage::FLEX_DIR_NAME;
        }

        $first = $path;
        if (str_contains($path, '/')) {
            $parts = explode('/', $path);
            $first = $parts[0];
        }

        if (VaultNodeStorage::isStorageContainerDirName($first)
            || VaultNodeStorage::isNodeMountDirName($first)
            || VaultNodeStorage::isFlatSlotStorageDirName($first)) {
            return $path;
        }

        return $path;
    }

    /**
     * @param array<string, mixed>|null $slotDef
     *
     * @return array{single_file: bool, relative_path: string, display_path: string}
     */
    private function resolveStorageSlotDiskPath(string $folder, ?array $slotDef): array
    {
        $singleFile = false;
        $relativePath = '';
        $displayPath = '';

        if ($slotDef !== null) {
            $category = '';
            if (isset($slotDef['slot-category']) && is_string($slotDef['slot-category'])) {
                $category = $slotDef['slot-category'];
            }
            if ($category === 'single-file') {
                $singleFile = true;
            }

            $driver = '';
            if (isset($slotDef['storage-driver']) && is_string($slotDef['storage-driver'])) {
                $driver = $slotDef['storage-driver'];
            }
            if ($driver === 'internal' || $driver === 'tabular') {
                $singleFile = true;
            }
            if ($driver === 'external') {
                $singleFile = false;
            }

            if (isset($slotDef['path']) && is_string($slotDef['path'])) {
                $path = $slotDef['path'];
                if ($singleFile) {
                    $relativePath = ltrim(trim(str_replace('\\', '/', $path)), '/');
                    $displayPath = $relativePath;
                } else {
                    $normalized = $this->normalizeMultiFileSlotRelativePath($path);
                    if ($normalized !== '') {
                        $relativePath = $normalized;
                        $displayPath = $normalized . '/';
                    }
                }
            }
        }

        if (!$singleFile) {
            if ($displayPath === '') {
                $relativePath = $folder;
                if ($folder === 'flexible') {
                    $relativePath = VaultNodeStorage::FLEX_DIR_NAME;
                }
                $displayPath = $relativePath . '/';
            }
            if ($relativePath === '') {
                $relativePath = trim($displayPath, '/');
            }
        } elseif ($relativePath === '') {
            $relativePath = $folder;
            $displayPath = $relativePath;
        }

        return [
            'single_file' => $singleFile,
            'relative_path' => $relativePath,
            'display_path' => $displayPath,
        ];
    }

    /**
     * @param array<string, mixed>|null $slotDef
     *
     * @return array{icon: string, icon_class: string}
     */
    private function resolveStorageSlotTreeUi(string $folder, ?array $slotDef): array
    {
        $icon = 'folder';
        $iconClass = 'text-zinc-500';

        if ($slotDef !== null) {
            $treeUi = $slotDef['tree-ui'] ?? null;
            if (is_array($treeUi)) {
                if (isset($treeUi['icon']) && is_string($treeUi['icon']) && $treeUi['icon'] !== '') {
                    $icon = $treeUi['icon'];
                }
                if (isset($treeUi['icon-class']) && is_string($treeUi['icon-class']) && $treeUi['icon-class'] !== '') {
                    $iconClass = $treeUi['icon-class'];
                }
                if ($icon !== 'folder' || $iconClass !== 'text-zinc-500') {
                    return [
                        'icon' => $icon,
                        'icon_class' => $iconClass,
                    ];
                }
            }
        }

        if ($folder === 'main' || $folder === 'main-md' || $folder === 'main-single' || $folder === 'main-env') {
            $icon = 'file';
            $iconClass = 'text-emerald-600';
        } elseif ($folder === 'main-csv' || $folder === 'main-single-csv') {
            $icon = 'table';
            $iconClass = 'text-emerald-600';
        } elseif ($folder === 'inbox') {
            $icon = 'inbox';
            $iconClass = 'text-emerald-600';
        } elseif ($folder === 'outbox') {
            $icon = 'outbox';
            $iconClass = 'text-indigo-600';
        } elseif ($folder === 'task-queue') {
            $icon = 'queue';
            $iconClass = 'text-violet-600';
        } elseif ($folder === 'notes' || $folder === 'note') {
            $icon = 'file';
            $iconClass = 'text-zinc-500';
        } elseif ($folder === 'references') {
            $icon = 'bookmark';
            $iconClass = 'text-amber-600';
        } elseif ($folder === 'artefacts') {
            $icon = 'archive';
            $iconClass = 'text-orange-600';
        } elseif ($folder === 'media') {
            $icon = 'image';
            $iconClass = 'text-sky-500';
        } elseif ($folder === 'code' || $folder === 'source') {
            $icon = 'code';
            $iconClass = 'text-zinc-600';
        } elseif ($folder === 'repository') {
            $icon = 'code';
            $iconClass = 'text-orange-600';
        } elseif ($folder === 'scripts') {
            $icon = 'code';
            $iconClass = 'text-zinc-600';
        } elseif ($folder === 'templates') {
            $icon = 'template';
            $iconClass = 'text-fuchsia-600';
        } elseif ($folder === 'base') {
            $icon = 'database';
            $iconClass = 'text-teal-600';
        } elseif ($folder === 'notebooklm') {
            $icon = 'book';
            $iconClass = 'text-rose-600';
        } elseif ($folder === 'todo' || $folder === 'todo-single') {
            $icon = 'check';
            $iconClass = 'text-lime-600';
        } elseif ($folder === 'state') {
            $icon = 'queue';
            $iconClass = 'text-sky-600';
        } elseif ($folder === 'archive') {
            $icon = 'archive';
            $iconClass = 'text-zinc-500';
        } elseif ($folder === 'files') {
            $icon = 'folder';
            $iconClass = 'text-amber-500';
        } elseif ($folder === 'data-md') {
            $icon = 'database';
            $iconClass = 'text-violet-600';
        } elseif ($folder === 'data-csv') {
            $icon = 'table';
            $iconClass = 'text-emerald-600';
        } elseif ($folder === 'data-json') {
            $icon = 'queue';
            $iconClass = 'text-sky-600';
        } elseif ($folder === 'data-xml') {
            $icon = 'queue';
            $iconClass = 'text-orange-600';
        } elseif ($folder === 'data-yaml') {
            $icon = 'queue';
            $iconClass = 'text-violet-600';
        } elseif ($folder === 'data-yml') {
            $icon = 'queue';
            $iconClass = 'text-fuchsia-600';
        } elseif ($folder === 'data-jsonl') {
            $icon = 'queue';
            $iconClass = 'text-cyan-600';
        } elseif ($folder === 'data-log') {
            $icon = 'queue';
            $iconClass = 'text-zinc-600';
        } elseif ($folder === 'flexible') {
            $icon = 'section';
            $iconClass = 'text-zinc-400';
        }

        return [
            'icon' => $icon,
            'icon_class' => $iconClass,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveStorageSlotTypeDefinition(string $folder, string $vaultSlug): ?array
    {
        $singleMainKeys = ['main-md', 'main-single'];
        if (in_array($folder, $singleMainKeys, true)) {
            $singleMain = $this->resolveType('slots/single-file/main', $vaultSlug);
            if ($singleMain !== null) {
                return $singleMain;
            }
        }

        $folderKeys = [$folder];
        if ($folder === 'notes') {
            $folderKeys[] = 'note';
        }
        if ($folder === 'source') {
            $folderKeys[] = 'code';
        }
        if ($folder === 'code') {
            $folderKeys[] = 'source';
        }

        foreach ($folderKeys as $key) {
            $candidates = [
                'awn.slot.' . $key,
                'slots/multi-file/' . $key,
                'slots/single-file/' . $key,
                'slots/multi-file/system/' . $key,
            ];
            foreach ($candidates as $candidate) {
                $def = $this->resolveType($candidate, $vaultSlug);
                if ($def !== null) {
                    return $def;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $typeDef
     */
    private function typeKindUiFor(array $typeDef): string
    {
        $kindUi = $typeDef['kind-ui'] ?? null;
        if (!is_array($kindUi)) {
            return '';
        }
        if (!isset($kindUi['for']) || !is_string($kindUi['for'])) {
            return '';
        }

        return trim($kindUi['for']);
    }

    /**
     * @param array<string, mixed>|null $familyBase
     *
     * @return array{label: string, sort: int, icon: string, icon_class: string, section_children: bool}
     */
    private function resolveHubTreeUi(?array $familyBase): array
    {
        $label = '';
        $sort = 100;
        $icon = 'folder';
        $iconClass = 'text-amber-500';
        $sectionChildren = true;

        if ($familyBase === null) {
            return [
                'label' => $label,
                'sort' => $sort,
                'icon' => $icon,
                'icon_class' => $iconClass,
                'section_children' => $sectionChildren,
            ];
        }

        if (isset($familyBase['section-children'])) {
            $raw = $familyBase['section-children'];
            if ($raw === false) {
                $sectionChildren = false;
            } elseif ($raw === 0) {
                $sectionChildren = false;
            } elseif (is_string($raw) && ($raw === 'false' || $raw === '0')) {
                $sectionChildren = false;
            }
        }

        $treeUi = $familyBase['tree-ui'] ?? null;
        if (is_array($treeUi)) {
            if (isset($treeUi['label']) && is_string($treeUi['label']) && $treeUi['label'] !== '') {
                $label = $treeUi['label'];
            }
            if (isset($treeUi['sort']) && is_int($treeUi['sort'])) {
                $sort = $treeUi['sort'];
            } elseif (isset($treeUi['sort']) && is_string($treeUi['sort']) && $treeUi['sort'] !== '' && ctype_digit($treeUi['sort'])) {
                $sort = (int) $treeUi['sort'];
            }
            if (isset($treeUi['icon']) && is_string($treeUi['icon']) && $treeUi['icon'] !== '') {
                $icon = $treeUi['icon'];
            }
            if (isset($treeUi['icon-class']) && is_string($treeUi['icon-class']) && $treeUi['icon-class'] !== '') {
                $iconClass = $treeUi['icon-class'];
            }
        }

        if ($label === '' && isset($familyBase['name']) && is_string($familyBase['name'])) {
            $label = $familyBase['name'];
        }

        return [
            'label' => $label,
            'sort' => $sort,
            'icon' => $icon,
            'icon_class' => $iconClass,
            'section_children' => $sectionChildren,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function listPlatformTypeIds(): array
    {
        return $this->loadMergedIndex('');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadMergedIndex(string $vaultSlug): array
    {
        if ($vaultSlug !== '') {
            if (isset($this->mergedVaultCache[$vaultSlug])) {
                return $this->mergedVaultCache[$vaultSlug];
            }
        } elseif ($this->mergedPlatformCache !== null) {
            return $this->mergedPlatformCache;
        }

        $merged = [];
        $layerDirs = $this->buildLayerDirectories($vaultSlug);
        foreach ($layerDirs as $dir) {
            if ($dir === '' || !is_dir($dir)) {
                continue;
            }
            $scanned = $this->scanTypesDirectory($dir);
            foreach ($scanned as $typeId => $definition) {
                if (isset($merged[$typeId])) {
                    $merged[$typeId] = $this->mergeTypeDefinitions($merged[$typeId], $definition);
                } else {
                    $merged[$typeId] = $definition;
                }
            }
        }

        if ($vaultSlug !== '') {
            $this->mergedVaultCache[$vaultSlug] = $merged;
        } else {
            $this->mergedPlatformCache = $merged;
        }

        return $merged;
    }

    /**
     * @return list<string>
     */
    private function buildLayerDirectories(string $vaultSlug): array
    {
        $dirs = [];

        if ($this->bootstrapTypesDir !== '' && is_dir($this->bootstrapTypesDir)) {
            $dirs[] = $this->bootstrapTypesDir;
        }

        $packagePattern = $this->projectRoot . '/packages/*/resources/cms/types';
        $packageDirs = glob($packagePattern);
        if (is_array($packageDirs)) {
            sort($packageDirs);
            foreach ($packageDirs as $packageDir) {
                if (is_string($packageDir) && is_dir($packageDir)) {
                    $dirs[] = $packageDir;
                }
            }
        }

        $dirs[] = $this->platformTypesDir;

        if ($vaultSlug !== '') {
            $vaultTypes = rtrim($this->vaultsDir, '/') . '/' . $vaultSlug . '/types';
            $dirs[] = $vaultTypes;
        }

        return $dirs;
    }

    /**
     * @param array<string, array<string, mixed>> $index
     * @param list<string> $stack
     *
     * @return array<string, mixed>|null
     */
    private function resolveExtendsChain(array $index, string $typeId, array $stack): ?array
    {
        if (in_array($typeId, $stack, true)) {
            return null;
        }

        if (!isset($index[$typeId])) {
            return null;
        }

        $definition = $index[$typeId];
        $extends = null;
        if (isset($definition['extends']) && is_string($definition['extends'])) {
            $extends = $this->normalizeTypeId($definition['extends']);
        }

        if ($extends === null || $extends === '') {
            return $definition;
        }

        $parent = $this->resolveExtendsChain($index, $extends, array_merge($stack, [$typeId]));
        if ($parent === null) {
            return $definition;
        }

        unset($definition['extends']);

        return $this->mergeTypeDefinitions($parent, $definition);
    }

    private function ensureAliasesLoaded(): void
    {
        if ($this->aliasesBootstrapped) {
            return;
        }

        $this->aliasesBootstrapped = true;

        if (!is_file($this->aliasesFile)) {
            return;
        }

        $parsed = Yaml::parseFile($this->aliasesFile);
        if (!is_array($parsed)) {
            return;
        }

        foreach ($parsed as $legacy => $path) {
            if (!is_string($legacy) || !is_string($path)) {
                continue;
            }
            $legacy = trim($legacy);
            $path = trim($path);
            if ($legacy === '' || $path === '') {
                continue;
            }
            $this->idAliases[$legacy] = $path;
            if (!isset($this->pathToAliases[$path])) {
                $this->pathToAliases[$path] = [];
            }
            $this->pathToAliases[$path][] = $legacy;
        }
    }

    private function deriveAcmsPublicId(string $canonicalId): string
    {
        $canonicalId = trim($canonicalId);
        if ($canonicalId === '') {
            return '';
        }

        if (str_starts_with($canonicalId, 'sections/root/')) {
            $leaf = substr($canonicalId, strlen('sections/root/'));

            return 'acms.root.' . $leaf;
        }

        if (str_starts_with($canonicalId, 'sections/')) {
            $rest = substr($canonicalId, strlen('sections/'));
            $parts = explode('/', $rest);
            if (count($parts) >= 2 && $parts[count($parts) - 1] === $parts[count($parts) - 2]) {
                array_pop($parts);
            }

            return 'acms.section.' . implode('.', $parts);
        }

        if (str_starts_with($canonicalId, 'hubs/')) {
            $rest = substr($canonicalId, strlen('hubs/'));

            return 'acms.hub.' . str_replace('/', '.', $rest);
        }

        return 'acms.' . str_replace('/', '.', $canonicalId);
    }

    private function canonicalPathFromAcmsPublicId(string $publicId): string
    {
        $publicId = trim($publicId);
        if ($publicId === '' || !str_starts_with($publicId, 'acms.')) {
            return '';
        }

        if (str_starts_with($publicId, 'acms.root.')) {
            $leaf = substr($publicId, strlen('acms.root.'));
            if ($leaf === '') {
                return '';
            }

            return 'sections/root/' . $leaf;
        }

        if (str_starts_with($publicId, 'acms.hub.')) {
            $rest = substr($publicId, strlen('acms.hub.'));
            if ($rest === '') {
                return '';
            }

            return 'hubs/' . str_replace('.', '/', $rest);
        }

        if (str_starts_with($publicId, 'acms.section.')) {
            $sectionRest = substr($publicId, strlen('acms.section.'));
            if ($sectionRest === '') {
                return '';
            }
            $parts = explode('.', $sectionRest);
            if (count($parts) === 1) {
                return 'sections/' . $parts[0] . '/' . $parts[0];
            }

            return 'sections/' . implode('/', $parts);
        }

        $stripped = substr($publicId, strlen('acms.'));
        if ($stripped === '') {
            return '';
        }

        return str_replace('.', '/', $stripped);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function scanTypesDirectory(string $rootDir): array
    {
        $types = [];
        if (!is_dir($rootDir)) {
            return $types;
        }

        $finder = new Finder();
        $finder->files()->in($rootDir)->ignoreDotFiles(true)->name('/\.(ya?ml)$/');

        foreach ($finder as $file) {
            $basename = $file->getFilename();
            if ($basename === 'aliases.yaml' || $basename === 'aliases.yml') {
                continue;
            }

            $relativePath = $file->getRelativePathname();
            $typeId = $this->typeIdFromRelativePath($relativePath);
            try {
                $parsed = Yaml::parseFile($file->getRealPath());
            } catch (ParseException $exception) {
                continue;
            }
            if (!is_array($parsed)) {
                continue;
            }

            unset($parsed['id']);

            $types[$typeId] = $parsed;
        }

        ksort($types);

        return $types;
    }

    private function typeIdFromRelativePath(string $relativePath): string
    {
        $normalized = str_replace('\\', '/', $relativePath);
        if (preg_match('/\.(yaml|yml)$/i', $normalized)) {
            $normalized = preg_replace('/\.(yaml|yml)$/i', '', $normalized);
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed>|null $def
     */
    private function isHiddenTypeYamlStatus(?array $def): bool
    {
        if (!is_array($def)) {
            return false;
        }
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
     * @param array<string, mixed> $base
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function mergeTypeDefinitions(array $base, array $override): array
    {
        $merged = $base;
        foreach ($override as $key => $value) {
            if ($key === 'extends') {
                continue;
            }
            if ($key === 'properties' && is_array($value) && isset($merged['properties']) && is_array($merged['properties'])) {
                $merged['properties'] = $this->mergePropertyLists($merged['properties'], $value);
                continue;
            }
            if ($key === 'fields' && is_array($value) && isset($merged['fields']) && is_array($merged['fields'])) {
                $merged['fields'] = array_merge($merged['fields'], $value);
                continue;
            }
            if ($key === 'mixins' && is_array($value) && isset($merged['mixins']) && is_array($merged['mixins'])) {
                $merged['mixins'] = array_values(array_unique(array_merge($merged['mixins'], $value)));
                continue;
            }
            $merged[$key] = $value;
        }

        return $merged;
    }

    /**
     * @param list<array<string, mixed>> $base
     * @param list<array<string, mixed>> $override
     *
     * @return list<array<string, mixed>>
     */
    private function mergePropertyLists(array $base, array $override): array
    {
        $byKey = [];
        foreach ($base as $item) {
            if (!is_array($item)) {
                continue;
            }
            $propKey = $item['key'] ?? null;
            if (is_string($propKey) && $propKey !== '') {
                $byKey[$propKey] = $item;
            }
        }
        foreach ($override as $item) {
            if (!is_array($item)) {
                continue;
            }
            $propKey = $item['key'] ?? null;
            if (is_string($propKey) && $propKey !== '') {
                if (isset($byKey[$propKey]) && is_array($byKey[$propKey])) {
                    $byKey[$propKey] = array_merge($byKey[$propKey], $item);
                } else {
                    $byKey[$propKey] = $item;
                }
            }
        }

        return array_values($byKey);
    }

    /**
     * @param array<string, mixed> $resolved
     *
     * @return array<string, mixed>
     */
    private function enrichDerivedFromPath(array $resolved, string $typeId): array
    {
        if (!isset($resolved['kind']) || !is_string($resolved['kind']) || $resolved['kind'] === '') {
            $kind = $this->deriveKindFromTypeId($typeId);
            if ($kind !== '') {
                $resolved['kind'] = $kind;
            }
        }

        return $resolved;
    }

    private function deriveKindFromTypeId(string $typeId): string
    {
        if (str_ends_with($typeId, '/_base')) {
            return 'base';
        }

        $parts = explode('/', $typeId);
        if (count($parts) === 0) {
            return '';
        }

        $root = $parts[0];
        if ($root === 'hubs') {
            return 'hub';
        }
        if ($root === 'sections') {
            return 'section';
        }
        if ($root === 'slots') {
            return 'slot';
        }
        if ($root === 'fields') {
            return 'field';
        }
        if ($root === 'content') {
            return 'record';
        }
        if ($root === 'presets') {
            return 'preset';
        }
        if ($root === 'md-blocks') {
            return 'block';
        }
        if ($root === 'mixins') {
            return 'mixin';
        }
        if ($root === 'settings') {
            return 'settings';
        }
        if ($root === 'modules') {
            return 'module';
        }
        if ($root === 'viz') {
            return 'viz';
        }
        if ($root === 'base') {
            return 'base';
        }

        return '';
    }
}
