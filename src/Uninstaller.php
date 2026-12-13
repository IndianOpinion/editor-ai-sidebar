<?php

declare(strict_types=1);

namespace IndianOpinion\EditorAiSidebar;

use IndianOpinion\EditorAiSidebar\Store\Schema;

/**
 * Clean-up on uninstall (PRD section 6).
 */
final class Uninstaller
{
    public static function run(): void
    {
        if (is_multisite()) {
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
                switch_to_blog((int) $siteId);
                self::cleanSite();
                restore_current_blog();
            }
            self::dropOrphanTables();
            return;
        }
        self::cleanSite();
    }

    /**
     * Records tables of sites that were deleted while the plugin was not
     * loaded: get_sites() no longer lists them, so the loop above misses
     * them. Only names of the exact form <base prefix><site id>_<table>
     * are dropped.
     */
    public static function dropOrphanTables(): void
    {
        global $wpdb;
        $pattern = $wpdb->esc_like($wpdb->base_prefix) . '%' . $wpdb->esc_like('_' . Schema::TABLE);
        $exact = '/^' . preg_quote($wpdb->base_prefix, '/') . '[0-9]+_' . preg_quote(Schema::TABLE, '/') . '$/';
        foreach ($wpdb->get_col((string) $wpdb->prepare('SHOW TABLES LIKE %s', $pattern)) as $table) {
            if (is_string($table) && preg_match($exact, $table) === 1) {
                $wpdb->query((string) $wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
            }
        }
    }

    public static function cleanSite(): void
    {
        global $wpdb;
        delete_option(Settings::OPTION);
        delete_option(EventLog::OPTION);
        wp_clear_scheduled_hook(Plugin::PURGE_HOOK);
        foreach (['_transient_editor_ai_sidebar_', '_transient_timeout_editor_ai_sidebar_'] as $prefix) {
            $wpdb->query(
                (string) $wpdb->prepare(
                    'DELETE FROM %i WHERE option_name LIKE %s',
                    $wpdb->options,
                    $wpdb->esc_like($prefix) . '%'
                )
            );
        }
        Schema::drop($wpdb);
    }
}
