<?php

namespace App\Service;

class SlugGenerator
{
    /** Symfony route requirement: один сегмент slug (допускает ws--prefix). */
    public const ROUTE_SEGMENT_PATTERN = '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?';

    /** Symfony route requirement: путь из slug-сегментов через /. */
    public const ROUTE_PATH_PATTERN = '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:/[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*';

  /**
   * @var array<string, string>
   */
    private const CYRILLIC_MAP = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
        'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
    ];

    public function fromLabel(string $label, string $fallbackPrefix = 'item'): string
    {
        $label = trim($label);
        if ($label === '') {
            return $this->fallbackSlug($fallbackPrefix);
        }

        $slug = $this->slugify($label);
        if ($slug === '' || !$this->isValidSlug($slug)) {
            return $this->fallbackSlug($fallbackPrefix);
        }

        return $slug;
    }

    public function slugify(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $value = mb_strtolower($value, 'UTF-8');
        $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return '';
        }

        $out = '';
        $i = 0;
        $count = count($chars);
        for ($i = 0; $i < $count; $i = $i + 1) {
            $ch = $chars[$i];
            if (isset(self::CYRILLIC_MAP[$ch])) {
                $out = $out . self::CYRILLIC_MAP[$ch];
                continue;
            }

            if (preg_match('/[a-z0-9]/', $ch) === 1) {
                $out = $out . $ch;
                continue;
            }

            $out = $out . '-';
        }

        $out = preg_replace('/-+/', '-', $out);
        if (!is_string($out)) {
            return '';
        }

        return trim($out, '-');
    }

    public function isValidSlug(string $slug): bool
    {
        if ($slug === '') {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $slug);
    }

    public function resolveFromRequest(string $postedSlug, string $label, string $fallbackPrefix = 'item'): string
    {
        $postedSlug = trim($postedSlug);
        if ($postedSlug !== '' && $this->isValidSlug($postedSlug)) {
            return $postedSlug;
        }

        return $this->fromLabel($label, $fallbackPrefix);
    }

    private function fallbackSlug(string $prefix): string
    {
        $prefix = trim($prefix);
        if ($prefix === '') {
            $prefix = 'item';
        }

        $prefix = $this->slugify($prefix);
        if ($prefix === '') {
            $prefix = 'item';
        }

        return $prefix . '-' . (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Ymd-His');
    }
}