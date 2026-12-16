<?php

namespace App\Service;

use Symfony\Component\Mime\MimeTypes;

/**
 * Шаблон просмотра файла: acms-type → content type file-view, иначе расширение / MIME.
 */
class ContentFileViewResolver
{
    public const MODE_MARKDOWN = 'markdown';

    public const MODE_MARKDOWN_PLAIN = 'markdown_plain';

    public const MODE_CODE = 'code';

    public const MODE_CSV = 'csv';

    public const MODE_IMAGE = 'image';

    public const MODE_BINARY = 'binary';

    public const MODE_AUDIO = 'audio';

    public const MODE_VIDEO = 'video';

    public const MODE_FOLDER = 'folder';

    private const PLAIN_DIRECTORY_MIME = 'inode/directory';

    private TypeSchemaRegistry $typeSchemaRegistry;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    public function __construct(
        TypeSchemaRegistry $typeSchemaRegistry,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge
    ) {
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array{
     *     template: string,
     *     mode: string,
     *     mime: string,
     *     content_type_id: string,
     *     show_frontmatter: bool,
     *     show_body: bool
     * }
     */
    public function resolve(string $vaultSlug, array $diskNode, string $absolutePath): array
    {
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = trim($diskNode['manifest_file']);
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $mime = $this->guessMime($absolutePath, $manifestFile);
        $extension = $this->fileExtension($manifestFile);

        $contentTypeRaw = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');
        $fromType = $this->resolveFromContentType($contentTypeRaw, $vaultSlug);
        if ($fromType !== null) {
            return $this->finalizeView($fromType, $mime, $contentTypeRaw, $properties);
        }

        $fromExtension = $this->resolveFromExtensionMap($extension, $vaultSlug);
        if ($fromExtension !== null) {
            return $this->finalizeView($fromExtension, $mime, $fromExtension['content_type_id'], $properties);
        }

        $fromMime = $this->resolveFromMimeMap($mime, $vaultSlug);
        if ($fromMime !== null) {
            return $this->finalizeView($fromMime, $mime, $fromMime['content_type_id'], $properties);
        }

        if ($this->mimeStartsWith($mime, 'image/')) {
            return $this->defaultImageView($mime);
        }
        if ($extension === '.csv') {
            return $this->defaultCsvView($mime);
        }
        if ($extension === '.md' || $extension === '.markdown') {
            return $this->defaultMarkdownView($mime);
        }
        if ($extension === '.yml' || $extension === '.yaml') {
            return $this->defaultCodeView($mime);
        }
        if ($extension === '.env' || $extension === '.ini' || $extension === '.json') {
            return $this->defaultCodeView($mime);
        }
        if ($this->mimeStartsWith($mime, 'text/')) {
            if ($extension === '.csv') {
                return $this->defaultCsvView($mime);
            }
            if ($extension === '.md' || $extension === '.markdown') {
                return $this->defaultMarkdownView($mime);
            }

            return $this->defaultCodeView($mime);
        }

        return $this->defaultBinaryView($mime);
    }

    public function resolveHighlightLanguage(string $filename, string $contentPreview = ''): string
    {
        $snippet = trim($contentPreview);
        if ($snippet !== '') {
            if (strlen($snippet) > 4096) {
                $snippet = substr($snippet, 0, 4096);
            }
            if (preg_match('/^\/\/@version=/', $snippet) === 1) {
                return 'javascript';
            }
        }

        $extension = $this->fileExtension($filename);
        if ($extension === '.js' || $extension === '.mjs' || $extension === '.cjs') {
            return 'javascript';
        }
        if ($extension === '.ts' || $extension === '.tsx') {
            return 'typescript';
        }
        if ($extension === '.py') {
            return 'python';
        }
        if ($extension === '.php') {
            return 'php';
        }
        if ($extension === '.json' || $extension === '.jsonl') {
            return 'json';
        }
        if ($extension === '.yaml' || $extension === '.yml') {
            return 'yaml';
        }
        if ($extension === '.sql') {
            return 'sql';
        }
        if ($extension === '.sh' || $extension === '.bash') {
            return 'bash';
        }
        if ($extension === '.css') {
            return 'css';
        }
        if ($extension === '.md' || $extension === '.markdown') {
            return 'markdown';
        }
        if ($extension === '.xml' || $extension === '.html' || $extension === '.htm' || $extension === '.twig' || $extension === '.svg') {
            return 'xml';
        }
        if ($extension === '.pine' || $extension === '.pinescript') {
            return 'javascript';
        }

        return 'plaintext';
    }

    /**
     * Папка без manifest (sec.md и др.) — тип content/mime-type-folder.
     *
     * @return array{
     *     template: string,
     *     mode: string,
     *     mime: string,
     *     content_type_id: string,
     *     show_frontmatter: bool,
     *     show_body: bool
     * }
     */
    public function resolvePlainDirectory(string $vaultSlug): array
    {
        $canonical = 'content/mime-type-folder';
        $publicId = $this->typeSchemaRegistry->publicTypeId($canonical);
        $fromType = $this->readFileViewFromType($canonical, $vaultSlug, $publicId);
        if ($fromType === null) {
            return $this->finalizeView(
                [
                    'mode' => self::MODE_FOLDER,
                    'template' => 'vault/disk_files/_folder.html.twig',
                    'show_frontmatter' => false,
                    'show_body' => false,
                    'content_type_id' => 'acms.content.mime-type-folder',
                ],
                self::PLAIN_DIRECTORY_MIME,
                'acms.content.mime-type-folder',
                []
            );
        }

        return $this->finalizeView($fromType, self::PLAIN_DIRECTORY_MIME, $publicId, []);
    }

    public function isBinaryBodyMode(string $mode): bool
    {
        if ($mode === self::MODE_IMAGE) {
            return true;
        }
        if ($mode === self::MODE_BINARY) {
            return true;
        }
        if ($mode === self::MODE_AUDIO) {
            return true;
        }
        if ($mode === self::MODE_VIDEO) {
            return true;
        }

        return false;
    }

  /**
     * @return array<string, mixed>|null
     */
    private function resolveFromContentType(string $publicOrRawTypeId, string $vaultSlug): ?array
    {
        $publicOrRawTypeId = trim($publicOrRawTypeId);
        if ($publicOrRawTypeId === '') {
            return null;
        }

        $canonical = $this->typeSchemaRegistry->normalizeTypeId($publicOrRawTypeId);
        if ($canonical === '') {
            $canonical = $this->typeSchemaRegistry->normalizeTypeId(
                $this->typeSchemaRegistry->publicTypeId($publicOrRawTypeId)
            );
        }
        if ($canonical === '' || !str_starts_with($canonical, 'content/')) {
            return null;
        }

        return $this->readFileViewFromType($canonical, $vaultSlug, $this->typeSchemaRegistry->publicTypeId($canonical));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveFromExtensionMap(string $extension, string $vaultSlug): ?array
    {
        if ($extension === '') {
            return null;
        }

        foreach ($this->typeSchemaRegistry->listResolvedTypeIds($vaultSlug) as $typeId) {
            if (!str_starts_with($typeId, 'content/')) {
                continue;
            }
            if (str_ends_with($typeId, '/_base')) {
                continue;
            }
            $def = $this->typeSchemaRegistry->resolveType($typeId, $vaultSlug);
            if (!is_array($def)) {
                continue;
            }
            $view = $this->extractFileView($def);
            if ($view === null) {
                continue;
            }
            if (!$this->extensionMatches($extension, $view)) {
                continue;
            }

            $view['content_type_id'] = $this->typeSchemaRegistry->publicTypeId($typeId);

            return $view;
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveFromMimeMap(string $mime, string $vaultSlug): ?array
    {
        if (trim($mime) === '') {
            return null;
        }

        $bestView = null;
        $bestPrefixLength = 0;

        foreach ($this->typeSchemaRegistry->listResolvedTypeIds($vaultSlug) as $typeId) {
            if (!str_starts_with($typeId, 'content/')) {
                continue;
            }
            if (str_ends_with($typeId, '/_base')) {
                continue;
            }
            $def = $this->typeSchemaRegistry->resolveType($typeId, $vaultSlug);
            if (!is_array($def)) {
                continue;
            }
            $view = $this->extractFileView($def);
            if ($view === null) {
                continue;
            }
            $prefixLength = $this->longestMatchingMimePrefixLength($mime, $view);
            if ($prefixLength === 0) {
                continue;
            }
            if ($prefixLength <= $bestPrefixLength) {
                continue;
            }

            $bestPrefixLength = $prefixLength;
            $view['content_type_id'] = $this->typeSchemaRegistry->publicTypeId($typeId);
            $bestView = $view;
        }

        if ($bestView === null) {
            return null;
        }

        return $bestView;
    }

    /**
     * @param array<string, mixed> $def
     *
     * @return array<string, mixed>|null
     */
    private function readFileViewFromType(string $canonicalTypeId, string $vaultSlug, string $publicTypeId): ?array
    {
        $def = $this->typeSchemaRegistry->resolveType($canonicalTypeId, $vaultSlug);
        if (!is_array($def)) {
            return null;
        }
        $view = $this->extractFileView($def);
        if ($view === null) {
            return null;
        }
        $view['content_type_id'] = $publicTypeId;

        return $view;
    }

    /**
     * @param array<string, mixed> $def
     *
     * @return array<string, mixed>|null
     */
    private function extractFileView(array $def): ?array
    {
        $fileView = $def['file-view'] ?? null;
        if (!is_array($fileView)) {
            return null;
        }

        $mode = self::MODE_BINARY;
        if (isset($fileView['mode']) && is_string($fileView['mode']) && $fileView['mode'] !== '') {
            $mode = trim($fileView['mode']);
        }

        $template = 'vault/disk_files/_binary.html.twig';
        if (isset($fileView['template']) && is_string($fileView['template']) && $fileView['template'] !== '') {
            $template = trim($fileView['template']);
        }

        $showFrontmatter = true;
        if (array_key_exists('show-frontmatter', $fileView)) {
            $showFrontmatter = (bool) $fileView['show-frontmatter'];
        }

        $showBody = true;
        if (array_key_exists('show-body', $fileView)) {
            $showBody = (bool) $fileView['show-body'];
        }

        $extensions = [];
        if (isset($fileView['extensions']) && is_array($fileView['extensions'])) {
            foreach ($fileView['extensions'] as $ext) {
                if (!is_string($ext)) {
                    continue;
                }
                $ext = strtolower(trim($ext));
                if ($ext === '') {
                    continue;
                }
                if (!str_starts_with($ext, '.')) {
                    $ext = '.' . $ext;
                }
                $extensions[] = $ext;
            }
        }

        $mimePrefixes = [];
        if (isset($fileView['mime-prefixes']) && is_array($fileView['mime-prefixes'])) {
            foreach ($fileView['mime-prefixes'] as $prefix) {
                if (!is_string($prefix)) {
                    continue;
                }
                $prefix = trim($prefix);
                if ($prefix !== '') {
                    $mimePrefixes[] = strtolower($prefix);
                }
            }
        }

        return [
            'mode' => $mode,
            'template' => $template,
            'show_frontmatter' => $showFrontmatter,
            'show_body' => $showBody,
            'extensions' => $extensions,
            'mime_prefixes' => $mimePrefixes,
            'content_type_id' => '',
        ];
    }

    /**
     * @param array<string, mixed> $view
     * @param array<string, mixed> $properties
     *
     * @return array{
     *     template: string,
     *     mode: string,
     *     mime: string,
     *     content_type_id: string,
     *     show_frontmatter: bool,
     *     show_body: bool
     * }
     */
    private function finalizeView(array $view, string $mime, string $contentTypeId, array $properties): array
    {
        $template = 'vault/disk_files/_binary.html.twig';
        if (isset($view['template']) && is_string($view['template'])) {
            $template = $view['template'];
        }

        $mode = self::MODE_BINARY;
        if (isset($view['mode']) && is_string($view['mode'])) {
            $mode = $view['mode'];
        }

        $showFrontmatter = true;
        if (isset($view['show_frontmatter'])) {
            $showFrontmatter = (bool) $view['show_frontmatter'];
        } elseif ($this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type') === '') {
            $showFrontmatter = false;
        }

        $showBody = true;
        if (isset($view['show_body'])) {
            $showBody = (bool) $view['show_body'];
        }
        if ($this->isBinaryBodyMode($mode)) {
            $showBody = false;
        }

        $publicType = $contentTypeId;
        if ($publicType !== '' && !str_starts_with($publicType, 'acms.')) {
            $publicType = $this->typeSchemaRegistry->publicTypeId($contentTypeId);
        }

        return [
            'template' => $template,
            'mode' => $mode,
            'mime' => $mime,
            'content_type_id' => $publicType,
            'show_frontmatter' => $showFrontmatter,
            'show_body' => $showBody,
        ];
    }

    /**
     * @param array<string, mixed> $view
     */
    private function extensionMatches(string $extension, array $view): bool
    {
        if (!isset($view['extensions']) || !is_array($view['extensions'])) {
            return false;
        }
        foreach ($view['extensions'] as $allowed) {
            if (!is_string($allowed)) {
                continue;
            }
            if (strtolower($allowed) === strtolower($extension)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $view
     */
    private function mimeMatchesPrefixes(string $mime, array $view): bool
    {
        return $this->longestMatchingMimePrefixLength($mime, $view) > 0;
    }

    /**
     * @param array<string, mixed> $view
     */
    private function longestMatchingMimePrefixLength(string $mime, array $view): int
    {
        if (!isset($view['mime_prefixes']) || !is_array($view['mime_prefixes'])) {
            return 0;
        }
        if ($view['mime_prefixes'] === []) {
            return 0;
        }

        $best = 0;
        foreach ($view['mime_prefixes'] as $prefix) {
            if (!is_string($prefix)) {
                continue;
            }
            $prefix = trim($prefix);
            if ($prefix === '') {
                continue;
            }
            if (!$this->mimeStartsWith($mime, $prefix)) {
                continue;
            }
            $length = strlen($prefix);
            if ($length > $best) {
                $best = $length;
            }
        }

        return $best;
    }

    /**
     * @return array{
     *     template: string,
     *     mode: string,
     *     mime: string,
     *     content_type_id: string,
     *     show_frontmatter: bool,
     *     show_body: bool
     * }
     */
    private function defaultImageView(string $mime): array
    {
        return [
            'template' => 'vault/disk_files/_image.html.twig',
            'mode' => self::MODE_IMAGE,
            'mime' => $mime,
            'content_type_id' => 'acms.content.mime-type-image',
            'show_frontmatter' => false,
            'show_body' => false,
        ];
    }

    /**
     * @return array{
     *     template: string,
     *     mode: string,
     *     mime: string,
     *     content_type_id: string,
     *     show_frontmatter: bool,
     *     show_body: bool
     * }
     */
    private function defaultCsvView(string $mime): array
    {
        return [
            'template' => 'vault/disk_files/_csv.html.twig',
            'mode' => self::MODE_CSV,
            'mime' => $mime,
            'content_type_id' => 'acms.content.document-csv',
            'show_frontmatter' => true,
            'show_body' => true,
        ];
    }

    /**
     * @return array{
     *     template: string,
     *     mode: string,
     *     mime: string,
     *     content_type_id: string,
     *     show_frontmatter: bool,
     *     show_body: bool
     * }
     */
    private function defaultMarkdownView(string $mime): array
    {
        return [
            'template' => 'vault/disk_files/_markdown.html.twig',
            'mode' => self::MODE_MARKDOWN,
            'mime' => $mime,
            'content_type_id' => 'acms.content.document-md',
            'show_frontmatter' => true,
            'show_body' => true,
        ];
    }

    /**
     * @return array{
     *     template: string,
     *     mode: string,
     *     mime: string,
     *     content_type_id: string,
     *     show_frontmatter: bool,
     *     show_body: bool
     * }
     */
    private function defaultCodeView(string $mime): array
    {
        return [
            'template' => 'vault/disk_files/_source_code.html.twig',
            'mode' => self::MODE_CODE,
            'mime' => $mime,
            'content_type_id' => 'acms.content.mime-type-text',
            'show_frontmatter' => false,
            'show_body' => true,
        ];
    }

    /**
     * @return array{
     *     template: string,
     *     mode: string,
     *     mime: string,
     *     content_type_id: string,
     *     show_frontmatter: bool,
     *     show_body: bool
     * }
     */
    private function defaultBinaryView(string $mime): array
    {
        return [
            'template' => 'vault/disk_files/_binary.html.twig',
            'mode' => self::MODE_BINARY,
            'mime' => $mime,
            'content_type_id' => 'acms.content.unknown',
            'show_frontmatter' => false,
            'show_body' => false,
        ];
    }

    private function guessMime(string $absolutePath, string $manifestFile): string
    {
        $mime = '';
        if (is_file($absolutePath)) {
            $guessed = MimeTypes::getDefault()->guessMimeType($absolutePath);
            if (is_string($guessed) && $guessed !== '') {
                $mime = $guessed;
            }
        }
        if ($mime === '' && $manifestFile !== '') {
            $guessed = MimeTypes::getDefault()->guessMimeType('file' . $this->fileExtension($manifestFile));
            if (is_string($guessed) && $guessed !== '') {
                $mime = $guessed;
            }
        }

        return $mime;
    }

    private function fileExtension(string $filename): string
    {
        $filename = trim($filename);
        if ($filename === '') {
            return '';
        }
        $pos = strrpos($filename, '.');
        if ($pos === false) {
            return '';
        }

        return strtolower(substr($filename, $pos));
    }

    private function mimeStartsWith(string $mime, string $prefix): bool
    {
        $mime = strtolower(trim($mime));
        $prefix = strtolower(trim($prefix));
        if ($mime === '' || $prefix === '') {
            return false;
        }

        return str_starts_with($mime, $prefix);
    }
}