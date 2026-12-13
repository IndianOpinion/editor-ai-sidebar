<?php

declare(strict_types=1);

namespace IndianOpinion\EditorAiSidebar\Tests\Unit;

use IndianOpinion\EditorAiSidebar\EventLog;
use IndianOpinion\EditorAiSidebar\Privacy;
use IndianOpinion\EditorAiSidebar\Store\RecordStore;
use IndianOpinion\EditorAiSidebar\Tests\Support\TestCase;

final class PrivacyTest extends TestCase
{
    private const SUBJECT = 5;
    private const BYSTANDER = 6;

    protected function setUp(): void
    {
        parent::setUp();
        \WpStub::$emails = ['subject@example.test' => self::SUBJECT, 'bystander@example.test' => self::BYSTANDER];
        $this->plugin->hooks();
    }

    private function seed(int $subjectRows = 2): void
    {
        for ($i = 0; $i < $subjectRows; $i++) {
            $this->store->insert(sprintf('s-%03d', $i), RecordStore::RESULT, self::SUBJECT, 10, 'test/headline', ['items' => []], '', 1_800_000_000 + $i, 1_800_001_800);
        }
        $this->store->insert('b-000', RecordStore::JOB, self::BYSTANDER, 11, 'test/headline', [], '', 1_800_000_000, 1_800_001_800);
        $this->store->incrementCounter('cap-test', 'test/headline', 10, 1_800_000_000, 1_800_086_400);
        $this->plugin->log()->add('run_failed', ['action_id' => 'test/headline', 'post_id' => 10, 'user_id' => self::SUBJECT, 'code' => 'x', 'detail' => 'CANARY']);
        $this->plugin->log()->add('applied', ['action_id' => 'test/headline', 'post_id' => 11, 'user_id' => self::BYSTANDER, 'code' => 'editor', 'detail' => 'kept']);
        set_transient('editor_ai_sidebar_rl_' . self::SUBJECT, ['start' => 1, 'count' => 3], 600);
    }

    public function testExporterAndEraserAreRegistered(): void
    {
        $exporters = apply_filters('wp_privacy_personal_data_exporters', []);
        $erasers = apply_filters('wp_privacy_personal_data_erasers', []);
        self::assertSame([Privacy::class, 'export'], $exporters[Privacy::ID]['callback']);
        self::assertSame([Privacy::class, 'erase'], $erasers[Privacy::ID]['callback']);
    }

    public function testExportHoldsTheUsersRecordsAndLogEntriesOnly(): void
    {
        $this->seed();
        $export = Privacy::export('subject@example.test', 1);
        self::assertTrue($export['done']);
        $groups = array_count_values(array_column($export['data'], 'group_id'));
        self::assertSame(['editor-ai-sidebar-records' => 2, 'editor-ai-sidebar-log' => 1], $groups);
        $flat = (string) json_encode($export['data']);
        self::assertStringContainsString('CANARY', $flat);
        self::assertStringNotContainsString('kept', $flat);
        self::assertStringNotContainsString('b-000', $flat);
        self::assertSame(['data' => [], 'done' => true], Privacy::export('nobody@example.test', 1));
    }

    public function testExportPagesThroughManyRecords(): void
    {
        $this->seed(150);
        $first = Privacy::export('subject@example.test', 1);
        self::assertFalse($first['done']);
        self::assertCount(101, $first['data'], '100 records and the one log entry');
        $second = Privacy::export('subject@example.test', 2);
        self::assertTrue($second['done']);
        self::assertCount(50, $second['data'], 'the log is exported once');
    }

    public function testEraseRemovesTheUsersRecordsAndDetachesTheLog(): void
    {
        $this->seed();
        $result = Privacy::erase('subject@example.test', 1);
        self::assertTrue($result['items_removed']);
        self::assertFalse($result['items_retained']);
        self::assertTrue($result['done']);

        self::assertSame([], $this->store->forUser(self::SUBJECT, 100, 0));
        self::assertCount(1, $this->store->forUser(self::BYSTANDER, 100, 0));
        self::assertSame(1, $this->store->counter('cap-test'), 'the shared daily counter stays');
        self::assertFalse(get_transient('editor_ai_sidebar_rl_' . self::SUBJECT));

        self::assertSame([], $this->plugin->log()->forUser(self::SUBJECT));
        $all = (new EventLog())->all();
        self::assertSame(0, $all[0]['user_id']);
        self::assertSame('', $all[0]['detail']);
        self::assertSame('run_failed', $all[0]['event'], 'the event itself is kept for the counts');
        self::assertSame('kept', $all[1]['detail']);
        self::assertSame(['test/headline' => ['applied' => 1, 'failed' => 1]], $this->plugin->log()->countsByAction());

        self::assertFalse(Privacy::erase('subject@example.test', 1)['items_removed'], 'nothing left the second time');
        self::assertFalse(Privacy::erase('nobody@example.test', 1)['items_removed']);
    }

    public function testDeletingAUserForgetsThem(): void
    {
        $this->seed();
        do_action('deleted_user', self::SUBJECT, null);
        self::assertSame([], $this->store->forUser(self::SUBJECT, 100, 0));
        self::assertSame([], $this->plugin->log()->forUser(self::SUBJECT));
        self::assertCount(1, $this->store->forUser(self::BYSTANDER, 100, 0));
    }
}
