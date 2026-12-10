<?php

namespace App\Twig;

use App\Service\AcmsManifestPropertyBridge;
use App\Service\TypeSchemaRegistry;
use App\Service\VaultCategoriesCsvReader;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class TypeSchemaExtension extends AbstractExtension
{
    private TypeSchemaRegistry $typeSchemaRegistry;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private VaultCategoriesCsvReader $vaultCategoriesCsvReader;

    public function __construct(
        TypeSchemaRegistry $typeSchemaRegistry,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        VaultCategoriesCsvReader $vaultCategoriesCsvReader
    ) {
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->vaultCategoriesCsvReader = $vaultCategoriesCsvReader;
    }

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('acms_status_sort_keys', [$this, 'listAcmsStatusSortKeys']),
        ];
    }

    /**
     * @return list<string>
     */
    public function listAcmsStatusSortKeys(string $vaultSlug = ''): array
    {
        $choices = $this->typeSchemaRegistry->listAcmsStatusChoices($vaultSlug);
        $keys = [];
        foreach ($choices as $choice) {
            if (!isset($choice['key']) || !is_string($choice['key'])) {
                continue;
            }
            $key = trim($choice['key']);
            if ($key === '') {
                continue;
            }
            $keys[] = $key;
        }

        return $keys;
    }

    /**
     * @return list<TwigFilter>
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter('acms_public_type_id', [$this, 'formatPublicTypeId']),
            new TwigFilter('acms_frontmatter_key', [$this, 'formatFrontmatterKey']),
            new TwigFilter('acms_status_label', [$this, 'formatAcmsStatusLabel']),
            new TwigFilter('acms_status_emoji', [$this, 'formatAcmsStatusEmoji']),
            new TwigFilter('acms_status_markers', [$this, 'formatAcmsStatusMarkers']),
            new TwigFilter('acms_category_markers', [$this, 'formatAcmsCategoryMarkers']),
            new TwigFilter('acms_id_padded', [$this, 'formatAcmsIdPadded']),
        ];
    }

    public function formatAcmsIdPadded(mixed $value, int $padWidth = 0, bool $missingAsZeroPad = false): string
    {
        $id = 0;
        if (is_int($value)) {
            $id = $value;
        } elseif (is_string($value)) {
            $id = (int) $value;
        }
        if ($id <= 0) {
            if ($missingAsZeroPad && $padWidth > 0) {
                return str_repeat('0', $padWidth);
            }

            return '';
        }
        if ($padWidth < 1) {
            return (string) $id;
        }

        return str_pad((string) $id, $padWidth, '0', STR_PAD_LEFT);
    }

    public function formatPublicTypeId(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }

        return $this->typeSchemaRegistry->publicTypeId($value);
    }

    public function formatFrontmatterKey(mixed $key): string
    {
        if (!is_string($key)) {
            return '';
        }

        return $this->acmsManifestPropertyBridge->acmsKeyFromAny($key);
    }

    public function formatAcmsStatusLabel(mixed $value, string $vaultSlug = ''): string
    {
        if (!is_string($value)) {
            $value = '';
        }

        return $this->typeSchemaRegistry->resolveAcmsStatusLabel($value, $vaultSlug);
    }

    public function formatAcmsStatusEmoji(mixed $value, string $vaultSlug = ''): string
    {
        if (!is_string($value)) {
            $value = '';
        }

        return $this->typeSchemaRegistry->resolveAcmsStatusEmoji($value, $vaultSlug);
    }

    /**
     * @return array{label: string, emoji: string}
     */
    public function formatAcmsStatusMarkers(mixed $value, string $vaultSlug = ''): array
    {
        if (!is_string($value)) {
            $value = '';
        }

        return $this->typeSchemaRegistry->resolveAcmsStatusMarkers($value, $vaultSlug);
    }

    /**
     * @return array{emoji: string, name: string}
     */
    public function formatAcmsCategoryMarkers(mixed $value, string $vaultSlug = ''): array
    {
        if (!is_string($value)) {
            $value = '';
        }

        $vaultSlug = trim($vaultSlug);

        return $this->vaultCategoriesCsvReader->resolveMarkers($vaultSlug, $value);
    }
}
