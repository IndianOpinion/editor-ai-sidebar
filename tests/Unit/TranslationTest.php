<?php

declare(strict_types=1);

namespace IndianOpinion\EditorAiSidebar\Tests\Unit;

use IndianOpinion\EditorAiSidebar\Assets;
use IndianOpinion\EditorAiSidebar\Plugin;
use IndianOpinion\EditorAiSidebar\Tests\Support\PotBuilder;
use IndianOpinion\EditorAiSidebar\Tests\Support\TestCase;

/**
 * The translation template ships and stays current.
 */
final class TranslationTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testTheCommittedTemplateIsCurrent(): void
    {
        $file = self::root() . '/languages/editor-ai-sidebar.pot';
        self::assertFileExists($file);
        self::assertSame(
            (new PotBuilder(self::root()))->build(),
            (string) file_get_contents($file),
            'languages/editor-ai-sidebar.pot is out of date. Run: composer pot'
        );
    }

    public function testTheTemplateHoldsPhpJavascriptAndHeaderStrings(): void
    {
        $pot = (string) file_get_contents(self::root() . '/languages/editor-ai-sidebar.pot');
        self::assertStringContainsString("\"X-Domain: editor-ai-sidebar\\n\"", $pot);
        self::assertStringContainsString("#. Plugin Name of the plugin\n", $pot);
        self::assertStringContainsString("#. translators: %s: action label\n#: src/AdminSettings.php\n", $pot);
        self::assertStringContainsString("#, php-format\nmsgid \"Switch off %s\"\n", $pot);
        self::assertStringContainsString("#: assets/js/view.js\nmsgid \"Approve\"\n", $pot);

        $ids = (new PotBuilder(self::root()))->msgids();
        self::assertSame(count($ids), count(array_unique($ids)));
        self::assertContains('AI actions', $ids);
    }

    public function testEveryTranslatedCallIsRead(): void
    {
        // A second, cruder count over the same files: every line that
        // opens a translation call. The tokenizer must find each one.
        $sites = 0;
        $files = array_merge(
            glob(self::root() . '/src/*.php') ?: [],
            glob(self::root() . '/src/*/*.php') ?: [],
            glob(self::root() . '/assets/js/*.js') ?: []
        );
        foreach ($files as $file) {
            $sites += preg_match_all('/\b(__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(/', (string) file_get_contents($file));
        }
        self::assertGreaterThan(50, $sites);
        self::assertSame($sites, (new PotBuilder(self::root()))->callSites());
    }

    public function testScriptTranslationsLoadFromThePluginLanguagesFolder(): void
    {
        $plugin = Plugin::reset($this->store);
        \WpStub::$screen = new \WP_Screen();
        \WpStub::$screen->base = 'post';
        \WpStub::$currentPostId = $this->post();
        (new Assets($plugin))->enqueue();
        foreach (['editor-ai-sidebar', 'editor-ai-sidebar-view'] as $handle) {
            self::assertSame('editor-ai-sidebar', \WpStub::$scriptTranslations[$handle][0] ?? null);
            self::assertStringEndsWith('/languages', \WpStub::$scriptTranslations[$handle][1] ?? '');
        }
    }
}
