<?php

declare(strict_types=1);

namespace IndianOpinion\EditorAiSidebar;

/**
 * Inspect the sidebar from the command line. There is no command to run or
 * apply an action: an apply needs a human click.
 */
final class Cli
{
    private readonly CliRows $rows;

    /**
     * WP-CLI registers every public method of this class as a subcommand,
     * so the row builders live in CliRows.
     */
    public function __construct(Plugin $plugin)
    {
        $this->rows = new CliRows($plugin);
    }

    /**
     * Lists registered actions, their availability and rejections.
     *
     * ## OPTIONS
     *
     * [--post=<id>]
     * : Limit to actions for this post and show availability.
     *
     * [--user-id=<id>]
     * : Check availability as this user. The WP-CLI global --user also works.
     *
     * [--format=<format>]
     * : table or json. Default table.
     *
     * @param array<int, string> $args
     * @param array<string, string> $assoc
     */
    public function actions(array $args, array $assoc): void
    {
        unset($args);
        $rows = $this->rows->actionRows(
            isset($assoc['post']) ? (int) $assoc['post'] : null,
            isset($assoc['user-id']) ? (int) $assoc['user-id'] : null
        );
        \WP_CLI\Utils\format_items(
            self::format($assoc),
            $rows,
            ['id', 'label', 'group', 'mode', 'targets', 'status', 'available', 'reason']
        );
    }

    /**
     * Prints the event log, newest first.
     *
     * ## OPTIONS
     *
     * [--limit=<n>]
     * : How many events. Default 50.
     *
     * [--format=<format>]
     * : table or json. Default table.
     *
     * @param array<int, string> $args
     * @param array<string, string> $assoc
     */
    public function log(array $args, array $assoc): void
    {
        unset($args);
        $rows = $this->rows->logRows(isset($assoc['limit']) ? (int) $assoc['limit'] : 50);
        \WP_CLI\Utils\format_items(
            self::format($assoc),
            $rows,
            ['time', 'event', 'action_id', 'post_id', 'user_id', 'result_id', 'code', 'detail']
        );
    }

    /**
     * @param array<string, string> $assoc
     */
    private static function format(array $assoc): string
    {
        $format = $assoc['format'] ?? 'table';
        return in_array($format, ['table', 'json', 'csv', 'yaml'], true) ? $format : 'table';
    }
}
