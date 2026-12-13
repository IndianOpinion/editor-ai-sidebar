<?php

declare(strict_types=1);

namespace IndianOpinion\EditorAiSidebar;

/**
 * Builds the rows the WP-CLI commands print. Kept out of Cli because WP-CLI
 * turns every public method of a command class into a subcommand.
 *
 * @internal
 */
final class CliRows
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function actionRows(?int $postId, ?int $userId): array
    {
        if ($userId !== null) {
            wp_set_current_user($userId);
        }
        $registry = $this->plugin->registry();
        $rows = [];
        $definitions = $postId !== null ? $registry->enabledFor($postId) : $registry->all();
        $availability = [];
        if ($postId !== null) {
            try {
                foreach ($this->plugin->service()->listActions($postId, get_current_user_id()) as $descriptor) {
                    $availability[(string) $descriptor['id']] = $descriptor;
                }
            } catch (ApiError $e) {
                $availability = [];
            }
        }
        foreach ($definitions as $id => $definition) {
            $state = $availability[$id] ?? null;
            $rows[] = [
                'id' => $id,
                'label' => $definition->label(),
                'group' => $definition->group(),
                'mode' => $definition->isServerMode() ? 'server' : 'editor:' . (string) $definition->operation(),
                'targets' => implode(',', $definition->targets()),
                'status' => $registry->isEnabled($definition, $postId ?? 0) ? 'enabled' : 'disabled',
                'available' => $state === null ? '' : ($state['available'] ? 'yes' : 'no'),
                'reason' => $state === null ? '' : (string) $state['reason'],
            ];
        }
        foreach ($registry->rejections() as $rejection) {
            $rows[] = [
                'id' => $rejection['id'],
                'label' => '',
                'group' => '',
                'mode' => '',
                'targets' => '',
                'status' => 'rejected:' . $rejection['reason'],
                'available' => 'no',
                'reason' => $rejection['plugin'],
            ];
        }
        return $rows;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function logRows(int $limit): array
    {
        $rows = [];
        foreach ($this->plugin->log()->latest(max(1, $limit)) as $entry) {
            $rows[] = [
                'time' => gmdate('Y-m-d H:i:s', $entry['time']),
                'event' => $entry['event'],
                'action_id' => $entry['action_id'],
                'post_id' => (string) $entry['post_id'],
                'user_id' => (string) $entry['user_id'],
                'result_id' => $entry['result_id'],
                'code' => $entry['code'],
                'detail' => $entry['detail'],
            ];
        }
        return $rows;
    }
}
