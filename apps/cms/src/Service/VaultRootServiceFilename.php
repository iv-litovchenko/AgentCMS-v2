<?php

namespace App\Service;

class VaultRootServiceFilename
{
    /** @var array<string, string> */
    private const LEGACY_TO_CANONICAL = [
        'INDEX.md' => 'index.md',
        'TODO.md' => 'todo.md',
        'BUFFER.md' => 'buffer.md',
        'CATEGORIES.csv' => 'categories.csv',
        'INSTRUCTION.md' => 'instruction.md',
        'PROTOCOLS.md' => 'protocols.md',
        'BOOTSTRAP.md' => 'bootstrap.md',
        'agents.md' => 'AGENTS.md',
        'auth.md' => 'AUTH.md',
        'skill.md' => 'SKILL.md',
        'focus.md' => 'FOCUS.md',
        'README.md' => 'readme.md',
        'NOTE.md' => 'note.md',
        'PROTOCOL.md' => 'protocol.md',
    ];

    public static function canonicalize(string $basename): string
    {
        $basename = trim(str_replace('\\', '/', $basename), '/');
        if ($basename === '' || str_contains($basename, '/')) {
            return $basename;
        }

        if (isset(self::LEGACY_TO_CANONICAL[$basename])) {
            return self::LEGACY_TO_CANONICAL[$basename];
        }

        return $basename;
    }

    public static function legacyBasename(string $canonicalBasename): ?string
    {
        $canonicalBasename = trim(str_replace('\\', '/', $canonicalBasename), '/');
        if ($canonicalBasename === '') {
            return null;
        }

        foreach (self::LEGACY_TO_CANONICAL as $legacy => $canonical) {
            if ($canonical === $canonicalBasename) {
                return $legacy;
            }
        }

        return null;
    }

    public static function resolveExistingFilePath(string $baseDir, string $canonicalBasename): ?string
    {
        $baseDir = rtrim(str_replace('\\', '/', $baseDir), '/');
        $canonicalBasename = trim(str_replace('\\', '/', $canonicalBasename), '/');
        if ($baseDir === '' || $canonicalBasename === '' || str_contains($canonicalBasename, '/')) {
            return null;
        }

        $canonicalPath = $baseDir . '/' . $canonicalBasename;
        if (is_file($canonicalPath)) {
            return $canonicalPath;
        }

        $legacy = self::legacyBasename($canonicalBasename);
        if ($legacy === null) {
            return null;
        }

        $legacyPath = $baseDir . '/' . $legacy;
        if (is_file($legacyPath)) {
            return $legacyPath;
        }

        return null;
    }
}