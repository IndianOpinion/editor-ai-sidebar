<?php

/**
 * The one WP-CLI helper the commands call. Records what would be printed.
 */

declare(strict_types=1);

namespace WP_CLI\Utils;

if (!function_exists('WP_CLI\\Utils\\format_items')) {
    /**
     * @param array<int, array<string, string>> $items
     * @param array<int, string> $fields
     */
    function format_items(string $format, array $items, array $fields): void
    {
        $GLOBALS['wp_cli_printed'][] = ['format' => $format, 'items' => $items, 'fields' => $fields];
    }
}
