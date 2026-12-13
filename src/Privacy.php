<?php

declare(strict_types=1);

namespace IndianOpinion\EditorAiSidebar;

/**
 * Suggested privacy policy text (PRD section 8), and the personal data
 * exporter and eraser for what the plugin keeps about a user: their rows
 * in the records table and their entries in the event log.
 */
final class Privacy
{
    public const ID = 'editor-ai-sidebar';
    public const PAGE_SIZE = 100;
    public static function register(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        wp_add_privacy_policy_content(
            __('Editor AI Sidebar', 'editor-ai-sidebar'),
            wp_kses_post(self::text())
        );
    }

    public static function text(): string
    {
        return '<p>' . esc_html__(
            'The AI actions installed on this site may send the content of a post that is being edited to the services their providers use. Editor AI Sidebar itself sends nothing anywhere: it shows the buttons and keeps short-lived records of each suggestion so an editor can approve it.',
            'editor-ai-sidebar'
        ) . '</p>';
    }

    /**
     * @param mixed $exporters
     * @return mixed
     */
    public static function exporters(mixed $exporters): mixed
    {
        if (!is_array($exporters)) {
            return $exporters;
        }
        $exporters[self::ID] = [
            'exporter_friendly_name' => __('Editor AI Sidebar', 'editor-ai-sidebar'),
            'callback' => [self::class, 'export'],
        ];
        return $exporters;
    }

    /**
     * @param mixed $erasers
     * @return mixed
     */
    public static function erasers(mixed $erasers): mixed
    {
        if (!is_array($erasers)) {
            return $erasers;
        }
        $erasers[self::ID] = [
            'eraser_friendly_name' => __('Editor AI Sidebar', 'editor-ai-sidebar'),
            'callback' => [self::class, 'erase'],
        ];
        return $erasers;
    }

    /**
     * The user's records (ids, kinds, post, action, times; not the
     * suggested text, which is the provider's output, not data about the
     * user) and, on the first page, their event log entries.
     *
     * @return array{data: array<int, array{group_id: string, group_label: string, item_id: string, data: array<int, array{name: string, value: string}>}>, done: bool}
     */
    public static function export(string $email, int $page = 1): array
    {
        $userId = self::userId($email);
        if ($userId === 0) {
            return ['data' => [], 'done' => true];
        }
        $page = max(1, $page);
        $plugin = Plugin::instance();
        $items = [];
        $records = $plugin->store()->forUser($userId, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE);
        foreach ($records as $record) {
            $items[] = [
                'group_id' => 'editor-ai-sidebar-records',
                'group_label' => __('Editor AI Sidebar records', 'editor-ai-sidebar'),
                'item_id' => 'editor-ai-sidebar-record-' . $record['id'],
                'data' => [
                    ['name' => __('Kind', 'editor-ai-sidebar'), 'value' => $record['kind']],
                    ['name' => __('Post ID', 'editor-ai-sidebar'), 'value' => (string) $record['post_id']],
                    ['name' => __('Action', 'editor-ai-sidebar'), 'value' => $record['action_id']],
                    ['name' => __('Created', 'editor-ai-sidebar'), 'value' => gmdate('Y-m-d H:i:s', $record['created_at'])],
                    ['name' => __('Expires', 'editor-ai-sidebar'), 'value' => gmdate('Y-m-d H:i:s', $record['expires_at'])],
                    ['name' => __('Used', 'editor-ai-sidebar'), 'value' => $record['used'] ? 'yes' : 'no'],
                ],
            ];
        }
        if ($page === 1) {
            foreach ($plugin->log()->forUser($userId) as $n => $entry) {
                $items[] = [
                    'group_id' => 'editor-ai-sidebar-log',
                    'group_label' => __('Editor AI Sidebar event log', 'editor-ai-sidebar'),
                    'item_id' => 'editor-ai-sidebar-log-' . $entry['time'] . '-' . $n,
                    'data' => [
                        ['name' => __('Time', 'editor-ai-sidebar'), 'value' => gmdate('Y-m-d H:i:s', $entry['time'])],
                        ['name' => __('Event', 'editor-ai-sidebar'), 'value' => $entry['event']],
                        ['name' => __('Action', 'editor-ai-sidebar'), 'value' => $entry['action_id']],
                        ['name' => __('Post ID', 'editor-ai-sidebar'), 'value' => (string) $entry['post_id']],
                        ['name' => __('Code', 'editor-ai-sidebar'), 'value' => $entry['code']],
                        ['name' => __('Detail', 'editor-ai-sidebar'), 'value' => $entry['detail']],
                    ],
                ];
            }
        }
        return ['data' => $items, 'done' => count($records) < self::PAGE_SIZE];
    }

    /**
     * Deletes the user's records and rate-limit state, and detaches them
     * from the event log, in one pass.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
     */
    public static function erase(string $email, int $page = 1): array
    {
        unset($page);
        $userId = self::userId($email);
        if ($userId === 0) {
            return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        }
        return ['items_removed' => self::forgetUser($userId) > 0, 'items_retained' => false, 'messages' => [], 'done' => true];
    }

    /**
     * Also runs on `deleted_user`. Returns the number of rows and log
     * entries changed.
     */
    public static function forgetUser(int $userId): int
    {
        if ($userId < 1) {
            return 0;
        }
        $plugin = Plugin::instance();
        $changed = $plugin->store()->deleteForUser($userId) + $plugin->log()->anonymiseUser($userId);
        delete_transient('editor_ai_sidebar_rl_' . $userId);
        return $changed;
    }

    private static function userId(string $email): int
    {
        $user = get_user_by('email', $email);
        return $user instanceof \WP_User ? (int) $user->ID : 0;
    }
}
