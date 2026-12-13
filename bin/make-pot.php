<?php

/**
 * Writes languages/editor-ai-sidebar.pot from the source.
 *
 * Usage: composer pot (or php bin/make-pot.php). Needs the dev
 * dependencies installed. With --check, writes nothing and exits 1 when
 * the committed file is out of date.
 */

declare(strict_types=1);

use IndianOpinion\EditorAiSidebar\Tests\Support\PotBuilder;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$pot = (new PotBuilder($root))->build();
$target = $root . '/languages/' . PotBuilder::DOMAIN . '.pot';

if (in_array('--check', $argv, true)) {
    $current = is_file($target) ? (string) file_get_contents($target) : '';
    if ($current !== $pot) {
        fwrite(STDERR, "languages/" . PotBuilder::DOMAIN . ".pot is out of date. Run: composer pot\n");
        exit(1);
    }
    fwrite(STDOUT, "languages/" . PotBuilder::DOMAIN . ".pot is current.\n");
    exit(0);
}

if (file_put_contents($target, $pot) === false) {
    fwrite(STDERR, "Could not write $target\n");
    exit(1);
}
fwrite(STDOUT, "Wrote $target\n");
