<?php

declare(strict_types=1);

namespace IndianOpinion\EditorAiSidebar\Tests\Support;

/**
 * Builds languages/editor-ai-sidebar.pot from the source, with no
 * WordPress or WP-CLI install: `composer pot` writes it, and a unit test
 * fails when the committed file is out of date.
 *
 * PHP: calls of __, _e, esc_html__, esc_html_e, esc_attr__ and esc_attr_e
 * whose text and domain are string literals, read with the PHP tokenizer.
 * JavaScript: `__('text', d)` calls in assets/js, where `d` holds the
 * text domain. The plugin header supplies the name, description and URIs,
 * as `wp i18n make-pot` does. References name the file without a line
 * number and there is no creation date, so the template only changes when
 * a string is added, removed or moved to another file.
 */
final class PotBuilder
{
    public const DOMAIN = 'editor-ai-sidebar';

    private const PHP_FUNCTIONS = ['__', '_e', 'esc_html__', 'esc_html_e', 'esc_attr__', 'esc_attr_e'];

    /** @var array<string, array{refs: array<int, string>, comments: array<int, string>}> */
    private array $entries = [];

    /** Translated call sites found in PHP and scripts, for tests. */
    private int $callSites = 0;

    public function __construct(private readonly string $root)
    {
    }

    public function build(): string
    {
        $this->entries = [];
        $this->callSites = 0;
        $header = $this->pluginHeader();
        foreach (['Plugin Name', 'Plugin URI', 'Description', 'Author', 'Author URI'] as $field) {
            if (($header[$field] ?? '') !== '') {
                $this->add($header[$field], 'editor-ai-sidebar.php', 0, $field . ' of the plugin');
            }
        }
        foreach ($this->files('php') as $file) {
            $this->scanPhp($file);
        }
        foreach ($this->files('js') as $file) {
            $this->scanJs($file);
        }

        $out = "# Copyright (c) 2026 Indian Opinion\n"
            . "# This file is distributed under the MIT licence.\n"
            . "msgid \"\"\n"
            . "msgstr \"\"\n"
            . '"Project-Id-Version: ' . ($header['Plugin Name'] ?? 'Editor AI Sidebar') . ' ' . ($header['Version'] ?? '') . "\\n\"\n"
            . "\"Report-Msgid-Bugs-To: https://github.com/IndianOpinion/editor-ai-sidebar/issues\\n\"\n"
            . "\"MIME-Version: 1.0\\n\"\n"
            . "\"Content-Type: text/plain; charset=UTF-8\\n\"\n"
            . "\"Content-Transfer-Encoding: 8bit\\n\"\n"
            . "\"X-Domain: " . self::DOMAIN . "\\n\"\n";
        foreach ($this->entries as $msgid => $entry) {
            $out .= "\n";
            foreach (array_unique($entry['comments']) as $comment) {
                $out .= '#. ' . $comment . "\n";
            }
            $out .= '#: ' . implode(' ', array_unique($entry['refs'])) . "\n";
            if (preg_match('/%(\d+\$)?[sdf]/', $msgid) === 1) {
                $out .= "#, php-format\n";
            }
            $out .= 'msgid ' . self::quote($msgid) . "\n" . "msgstr \"\"\n";
        }
        return $out;
    }

    public function callSites(): int
    {
        $this->build();
        return $this->callSites;
    }

    /**
     * @return array<int, string> Every msgid, for tests.
     */
    public function msgids(): array
    {
        $this->build();
        return array_map('strval', array_keys($this->entries));
    }

    /**
     * @return array<string, string>
     */
    private function pluginHeader(): array
    {
        $source = (string) file_get_contents($this->root . '/editor-ai-sidebar.php');
        $out = [];
        foreach (['Plugin Name', 'Plugin URI', 'Description', 'Version', 'Author', 'Author URI'] as $field) {
            if (preg_match('/^[ \t\/*#@]*' . preg_quote($field, '/') . ':(.*)$/mi', $source, $m) === 1) {
                $out[$field] = trim($m[1]);
            }
        }
        return $out;
    }

    /**
     * @return array<int, string> Paths relative to the root, sorted.
     */
    private function files(string $extension): array
    {
        $dirs = $extension === 'php' ? ['src', 'mu-plugin'] : ['assets/js'];
        $files = $extension === 'php' ? ['editor-ai-sidebar.php', 'uninstall.php'] : [];
        foreach ($dirs as $dir) {
            if (!is_dir($this->root . '/' . $dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === $extension) {
                    $files[] = substr($file->getPathname(), strlen($this->root) + 1);
                }
            }
        }
        $files = array_values(array_unique(str_replace('\\', '/', $files)));
        sort($files);
        return $files;
    }

    private function scanPhp(string $relative): void
    {
        $tokens = token_get_all((string) file_get_contents($this->root . '/' . $relative));
        $count = count($tokens);
        $translators = null;
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                if (preg_match('/translators:.*?(?=\*\/|$)/s', $token[1], $m) === 1) {
                    $translators = [trim($m[0]), $token[2]];
                }
                continue;
            }
            if (!is_array($token) || $token[0] !== T_STRING || !in_array($token[1], self::PHP_FUNCTIONS, true)) {
                continue;
            }
            $args = $this->literalArgs($tokens, $i + 1);
            if (count($args) < 2 || $args[1] !== self::DOMAIN) {
                continue;
            }
            $comment = $translators !== null && $token[2] - $translators[1] <= 2 ? $translators[0] : null;
            $this->add($args[0], $relative, $token[2], $comment);
            $translators = null;
        }
    }

    /**
     * The first two arguments of the call that starts at $i, when both are
     * single string literals; otherwise fewer.
     *
     * @param array<int, mixed> $tokens
     * @return array<int, string>
     */
    private function literalArgs(array $tokens, int $i): array
    {
        $i = $this->skipSpace($tokens, $i);
        if (($tokens[$i] ?? null) !== '(') {
            return [];
        }
        $args = [];
        for ($n = 0; $n < 2; $n++) {
            $i = $this->skipSpace($tokens, $i + 1);
            $token = $tokens[$i] ?? null;
            if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                return $args;
            }
            $args[] = self::unquotePhp($token[1]);
            $i = $this->skipSpace($tokens, $i + 1);
            if (!in_array($tokens[$i] ?? null, [',', ')'], true)) {
                return $args;
            }
        }
        return $args;
    }

    /**
     * @param array<int, mixed> $tokens
     */
    private function skipSpace(array $tokens, int $i): int
    {
        while (isset($tokens[$i]) && is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            $i++;
        }
        return $i;
    }

    private function scanJs(string $relative): void
    {
        $lines = file($this->root . '/' . $relative) ?: [];
        foreach ($lines as $index => $line) {
            if (preg_match_all('/\b__\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")\s*,\s*(d|\'editor-ai-sidebar\'|"editor-ai-sidebar")\s*\)/', $line, $matches) < 1) {
                continue;
            }
            foreach ($matches[1] as $literal) {
                $this->add(stripcslashes(substr($literal, 1, -1)), $relative, $index + 1, null);
            }
        }
    }

    private function add(string $msgid, string $file, int $line, ?string $comment): void
    {
        if ($line > 0) {
            $this->callSites++;
        }
        $this->entries[$msgid] ??= ['refs' => [], 'comments' => []];
        $this->entries[$msgid]['refs'][] = $file;
        if ($comment !== null) {
            $this->entries[$msgid]['comments'][] = $comment;
        }
    }

    private static function unquotePhp(string $literal): string
    {
        $quote = $literal[0];
        $body = substr($literal, 1, -1);
        if ($quote === "'") {
            return str_replace(["\\'", '\\\\'], ["'", '\\'], $body);
        }
        return stripcslashes($body);
    }

    private static function quote(string $text): string
    {
        return '"' . addcslashes($text, "\"\\\n\t") . '"';
    }
}
