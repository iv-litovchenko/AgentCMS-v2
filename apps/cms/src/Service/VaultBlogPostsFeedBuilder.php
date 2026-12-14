<?php

namespace App\Service;

class VaultBlogPostsFeedBuilder
{
    private VaultNodeScanner $vaultNodeScanner;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private VaultRecordPreviewStorage $vaultRecordPreviewStorage;

    private VaultRecordMaterialsStorage $vaultRecordMaterialsStorage;

    private VaultRecordAttachmentStorage $vaultRecordAttachmentStorage;

    public function __construct(
        VaultNodeScanner $vaultNodeScanner,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        VaultRecordPreviewStorage $vaultRecordPreviewStorage,
        VaultRecordMaterialsStorage $vaultRecordMaterialsStorage,
        VaultRecordAttachmentStorage $vaultRecordAttachmentStorage
    ) {
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->vaultRecordPreviewStorage = $vaultRecordPreviewStorage;
        $this->vaultRecordMaterialsStorage = $vaultRecordMaterialsStorage;
        $this->vaultRecordAttachmentStorage = $vaultRecordAttachmentStorage;
    }

    /**
     * @param list<array<string, mixed>> $entries
     *
     * @return list<array<string, mixed>>
     */
    public function build(string $vaultSlug, array $entries): array
    {
        $vaultSlug = trim($vaultSlug);
        if ($vaultSlug === '') {
            return [];
        }

        $posts = [];
        $this->collectPostsFromEntries($vaultSlug, $entries, $posts);

        usort($posts, function (array $a, array $b): int {
            if ($a['sort_ts'] === $b['sort_ts']) {
                return strcmp($a['title'], $b['title']);
            }
            if ($a['sort_ts'] > $b['sort_ts']) {
                return -1;
            }

            return 1;
        });

        return $posts;
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @param list<array{title: string, excerpt: string, date_label: string, sort_ts: int, disk_path: string, acms_status: string, acms_category: string, preview: string, initials: string, use_file_media_preview: bool}> $posts
     */
    private function collectPostsFromEntries(string $vaultSlug, array $entries, array &$posts): void
    {
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $isDir = false;
            if (isset($entry['is_dir']) && $entry['is_dir'] === true) {
                $isDir = true;
            }

            if ($isDir) {
                $children = [];
                if (isset($entry['children']) && is_array($entry['children'])) {
                    $children = $entry['children'];
                }
                if (count($children) > 0) {
                    $this->collectPostsFromEntries($vaultSlug, $children, $posts);
                }
                continue;
            }

            $extension = '';
            if (isset($entry['file_extension']) && is_string($entry['file_extension'])) {
                $extension = strtolower(trim($entry['file_extension']));
            }
            if ($extension !== 'md') {
                continue;
            }

            $diskPath = '';
            if (isset($entry['disk_path']) && is_string($entry['disk_path'])) {
                $diskPath = trim($entry['disk_path']);
            }
            if ($diskPath === '') {
                continue;
            }

            $title = $diskPath;
            if (isset($entry['label']) && is_string($entry['label']) && trim($entry['label']) !== '') {
                $title = trim($entry['label']);
            }

            $filename = $diskPath;
            if (isset($entry['name']) && is_string($entry['name']) && $entry['name'] !== '') {
                $filename = $entry['name'];
            }

            $status = '';
            if (isset($entry['acms_status']) && is_string($entry['acms_status'])) {
                $status = trim($entry['acms_status']);
            }

            $category = '';
            if (isset($entry['acms_category']) && is_string($entry['acms_category'])) {
                $category = trim($entry['acms_category']);
            }

            $acmsId = 0;
            if (isset($entry['acms_id']) && is_int($entry['acms_id'])) {
                $acmsId = $entry['acms_id'];
            } elseif (isset($entry['acms_id'])) {
                $acmsId = (int) $entry['acms_id'];
            }

            $excerpt = '';
            $body = '';
            $sortTs = 0;
            $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $diskPath);
            if (is_array($diskNode)) {
                $properties = [];
                if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
                    $properties = $diskNode['properties'];
                }
                $description = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-description');
                if ($description !== '') {
                    $excerpt = $description;
                }
                $updated = $this->acmsManifestPropertyBridge->timestampProperty($properties, 'acms-update');
                if ($updated > 0) {
                    $sortTs = $updated;
                }
                if (isset($diskNode['body']) && is_string($diskNode['body'])) {
                    $body = $this->truncateBodyBeforeHorizontalRule(trim($diskNode['body']));
                }
                if ($excerpt === '' && $body !== '') {
                    $excerpt = $this->excerptFromMarkdownBody($body);
                }
                if ($acmsId <= 0) {
                    $acmsId = $this->acmsManifestPropertyBridge->intProperty($properties, 'acms-id');
                }
            }

            $filenameSortTs = $this->sortTimestampFromFilename($filename);
            if ($filenameSortTs > 0) {
                if ($sortTs === 0 || $filenameSortTs > $sortTs) {
                    $sortTs = $filenameSortTs;
                }
            }
            if ($sortTs === 0) {
                $sortTs = time();
            }

            $dateLabel = $this->formatDateLabel($sortTs);

            $preview = '';
            if (isset($entry['preview']) && is_string($entry['preview'])) {
                $preview = trim($entry['preview']);
            }
            $initials = '?';
            if (isset($entry['initials']) && is_string($entry['initials']) && trim($entry['initials']) !== '') {
                $initials = trim($entry['initials']);
            }
            $useFileMediaPreview = false;
            if (isset($entry['use_file_media_preview']) && $entry['use_file_media_preview'] === true) {
                $useFileMediaPreview = true;
            }
            if ($preview === '' && is_array($diskNode)) {
                $preview = $this->resolvePostPreviewBasename($vaultSlug, $diskPath, $diskNode);
            }

            $envelope = $this->resolvePostEnvelopeIndicators($vaultSlug, $diskPath, $entry, $diskNode);

            $posts[] = [
                'title' => $title,
                'excerpt' => $excerpt,
                'body' => $body,
                'date_label' => $dateLabel,
                'sort_ts' => $sortTs,
                'disk_path' => $diskPath,
                'acms_status' => $status,
                'acms_category' => $category,
                'acms_id' => $acmsId,
                'preview' => $preview,
                'initials' => $initials,
                'use_file_media_preview' => $useFileMediaPreview,
                'envelope_attachments_flag' => $envelope['envelope_attachments_flag'],
                'envelope_materials_flag' => $envelope['envelope_materials_flag'],
                'envelope_comments_flag' => $envelope['envelope_comments_flag'],
                'acms_web_url' => $envelope['acms_web_url'],
            ];
        }
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, mixed>|null $diskNode
     *
     * @return array{
     *     envelope_attachments_flag: bool,
     *     envelope_materials_flag: bool,
     *     envelope_comments_flag: bool,
     *     acms_web_url: string
     * }
     */
    private function resolvePostEnvelopeIndicators(
        string $vaultSlug,
        string $diskPath,
        array $entry,
        ?array $diskNode
    ): array {
        $attachmentsFlag = false;
        if (isset($entry['envelope_attachments_flag']) && $entry['envelope_attachments_flag'] === true) {
            $attachmentsFlag = true;
        }
        $materialsFlag = false;
        if (isset($entry['envelope_materials_flag']) && $entry['envelope_materials_flag'] === true) {
            $materialsFlag = true;
        }
        $commentsFlag = false;
        if (isset($entry['envelope_comments_flag']) && $entry['envelope_comments_flag'] === true) {
            $commentsFlag = true;
        }
        $webUrl = '';
        if (isset($entry['acms_web_url']) && is_string($entry['acms_web_url'])) {
            $webUrl = trim($entry['acms_web_url']);
        }

        $manifestFile = basename($diskPath);
        if (is_array($diskNode) && isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $fromNode = trim($diskNode['manifest_file']);
            if ($fromNode !== '') {
                $manifestFile = $fromNode;
            }
        }

        if (!$materialsFlag) {
            if ($this->vaultRecordMaterialsStorage->materialsFolderExists($vaultSlug, $diskPath)) {
                $materialsFlag = true;
            }
        }
        if (!$attachmentsFlag) {
            $attachmentItems = $this->vaultRecordAttachmentStorage->listItems($vaultSlug, $diskPath, $manifestFile);
            if (count($attachmentItems) > 0) {
                $attachmentsFlag = true;
            }
        }

        if ($webUrl === '' && is_array($diskNode)) {
            $properties = [];
            if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
                $properties = $diskNode['properties'];
            }
            $fromProps = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-web-url');
            if ($fromProps !== '') {
                $webUrl = $fromProps;
            }
            if (!$attachmentsFlag) {
                $attachmentsFlag = $this->acmsManifestPropertyBridge->boolProperty(
                    $properties,
                    AcmsManifestPropertyBridge::PROP_ATTACHMENTS_FLAG
                );
            }
            if (!$materialsFlag) {
                $materialsFlag = $this->acmsManifestPropertyBridge->boolProperty(
                    $properties,
                    AcmsManifestPropertyBridge::PROP_MATERIALS_FLAG
                );
            }
            if (!$commentsFlag) {
                $commentsFlag = $this->acmsManifestPropertyBridge->boolProperty(
                    $properties,
                    AcmsManifestPropertyBridge::PROP_COMMENTS_FLAG
                );
            }
        }

        return [
            'envelope_attachments_flag' => $attachmentsFlag,
            'envelope_materials_flag' => $materialsFlag,
            'envelope_comments_flag' => $commentsFlag,
            'acms_web_url' => $webUrl,
        ];
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function resolvePostPreviewBasename(string $vaultSlug, string $diskPath, array $diskNode): string
    {
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $fromManifest = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-preview');
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = trim($diskNode['manifest_file']);
        }
        if ($manifestFile === '') {
            $manifestFile = basename($diskPath);
        }

        $preview = '';
        if ($manifestFile !== '') {
            $preview = $this->vaultRecordPreviewStorage->resolveListingPreviewBasename(
                $vaultSlug,
                $diskPath,
                $manifestFile,
                $fromManifest
            );
        }
        if ($preview === '') {
            $preview = $this->vaultRecordPreviewStorage->findSingleImageInDiskPreviewSubdir($vaultSlug, $diskPath);
        }

        return $preview;
    }

    private function truncateBodyBeforeHorizontalRule(string $body): string
    {
        $body = trim($body);
        if ($body === '') {
            return '';
        }

        $lines = preg_split('/\r\n|\r|\n/', $body);
        if (!is_array($lines)) {
            return $body;
        }

        $parts = [];
        $i = 0;
        for ($i = 0; $i < count($lines); $i = $i + 1) {
            if (trim($lines[$i]) === '---') {
                break;
            }
            $parts[] = $lines[$i];
        }

        return trim(implode("\n", $parts));
    }

    private function excerptFromMarkdownBody(string $body): string
    {
        $body = trim($body);
        if ($body === '') {
            return '';
        }

        $lines = preg_split('/\r\n|\r|\n/', $body);
        if (!is_array($lines)) {
            return '';
        }

        $parts = [];
        $i = 0;
        for ($i = 0; $i < count($lines); $i = $i + 1) {
            $line = trim($lines[$i]);
            if ($line === '') {
                continue;
            }
            if ($line === '---') {
                break;
            }
            if (str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'Краткий лид')) {
                continue;
            }
            if (str_starts_with($line, '## Итог')) {
                break;
            }
            $parts[] = $line;
            if (count($parts) >= 3) {
                break;
            }
        }

        $text = trim(implode(' ', $parts));
        $text = preg_replace('/\s+/u', ' ', $text);
        if (!is_string($text)) {
            return '';
        }
        if (mb_strlen($text) > 220) {
            $text = mb_substr($text, 0, 217) . '…';
        }

        return $text;
    }

    private function sortTimestampFromFilename(string $filename): int
    {
        $filename = basename($filename);
        $matched = preg_match('/^(\d{4})-(\d{2})-(\d{2})-/', $filename, $parts);
        if ($matched !== 1) {
            return 0;
        }
        if (count($parts) < 4) {
            return 0;
        }

        $year = (int) $parts[1];
        $month = (int) $parts[2];
        $day = (int) $parts[3];
        if ($year < 1970 || $month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return 0;
        }

        $ts = mktime(12, 0, 0, $month, $day, $year);
        if ($ts === false) {
            return 0;
        }

        return $ts;
    }

    private function formatDateLabel(int $timestamp): string
    {
        if ($timestamp <= 0) {
            return '';
        }

        $monthNames = [
            1 => 'янв',
            2 => 'фев',
            3 => 'мар',
            4 => 'апр',
            5 => 'мая',
            6 => 'июн',
            7 => 'июл',
            8 => 'авг',
            9 => 'сен',
            10 => 'окт',
            11 => 'ноя',
            12 => 'дек',
        ];

        $month = (int) date('n', $timestamp);
        $monthLabel = '???';
        if (isset($monthNames[$month])) {
            $monthLabel = $monthNames[$month];
        }

        return date('j', $timestamp) . ' ' . $monthLabel . ' ' . date('Y', $timestamp);
    }
}