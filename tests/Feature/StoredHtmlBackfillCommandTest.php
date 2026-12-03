<?php

namespace Tests\Feature;

use App\Models\ComposedBlock;
use App\Models\Page;
use App\Models\Post;
use App\Models\Project;
use App\Models\Revision;
use App\Models\Template;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoredHtmlBackfillCommandTest extends TestCase
{
    use RefreshDatabase;

    private const SENSITIVE_MARKER = 'DO_NOT_PRINT_LEGACY_PAYLOAD';

    public function test_dry_run_inventories_all_roots_and_revisions_without_mutation_or_content_output(): void
    {
        $records = $this->createLegacyRecordsForEveryRoot();
        $before = $this->rawContents($records);

        $exitCode = Artisan::call('stored-html:backfill', ['--batch-size' => 2]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertSame($before, $this->rawContents($records));
        $this->assertStringContainsString('mode=dry-run', $output);
        $this->assertStringContainsString('summary total scanned=10 changed=10 skipped=0 errors=0', $output);
        $this->assertStringContainsString('model=Page', $output);
        $this->assertStringContainsString('model=Post', $output);
        $this->assertStringContainsString('model=Project', $output);
        $this->assertStringContainsString('model=Template', $output);
        $this->assertStringContainsString('model=ComposedBlock', $output);
        $this->assertStringContainsString('model=Revision<Page>', $output);
        $this->assertStringContainsString('changed_paths=content.0.content.text', $output);
        $this->assertMatchesRegularExpression('/before_sha256=[a-f0-9]{64}/', $output);
        $this->assertMatchesRegularExpression('/after_sha256=[a-f0-9]{64}/', $output);
        $this->assertStringNotContainsString(self::SENSITIVE_MARKER, $output);
        $this->assertStringNotContainsString('<script', $output);
    }

    public function test_apply_requires_a_protected_backup_reference_and_acknowledgement(): void
    {
        $page = Page::factory()->create();
        $this->writeRawContent($page, $this->unsafeContent());
        $before = $this->rawContent($page);

        $exitCode = Artisan::call('stored-html:backfill', ['--apply' => true]);

        $this->assertSame(1, $exitCode);
        $this->assertSame($before, $this->rawContent($page));
        $this->assertStringContainsString(
            'Apply refused: provide a protected backup reference and explicit backup acknowledgement.',
            Artisan::output(),
        );
    }

    public function test_apply_normalizes_all_roots_and_revisions_in_bounded_batches_and_is_idempotent(): void
    {
        $records = $this->createLegacyRecordsForEveryRoot();

        $exitCode = Artisan::call('stored-html:backfill', [
            '--apply' => true,
            '--batch-size' => 2,
            '--backup-reference' => 'protected-backup-2026-07-30',
            '--acknowledge-protected-backup' => true,
        ]);
        $firstOutput = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('summary total scanned=10 changed=10 skipped=0 errors=0', $firstOutput);
        $this->assertStringNotContainsString('protected-backup-2026-07-30', $firstOutput);
        $this->assertStringContainsString('backup_reference_hash=', $firstOutput);

        foreach ($records as $record) {
            $content = json_decode($this->rawContent($record), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('<p>Allowed</p>', data_get($content, '0.content.text'));
            $this->assertSame('preserved-setting', data_get($content, '0.settings.keep'));
            $this->assertSame('<strong>Already safe</strong>', data_get($content, '1.content.text'));
        }

        $secondExitCode = Artisan::call('stored-html:backfill', [
            '--apply' => true,
            '--batch-size' => 3,
            '--backup-reference' => 'protected-backup-2026-07-30',
            '--acknowledge-protected-backup' => true,
        ]);
        $secondOutput = Artisan::output();

        $this->assertSame(0, $secondExitCode);
        $this->assertStringContainsString('summary total scanned=10 changed=0 skipped=10 errors=0', $secondOutput);
    }

    public function test_apply_rolls_back_a_failing_record_continues_safely_and_returns_failure(): void
    {
        $invalid = Page::factory()->create();
        $valid = Page::factory()->create();
        $invalidContent = [[
            'id' => 'invalid',
            'type' => 'custom_code',
            'content' => [
                'html' => '<p>Keep</p>',
                'js' => 'alert(1)',
            ],
        ]];

        $this->writeRawContent($invalid, $invalidContent);
        $this->writeRawContent($valid, $this->unsafeContent());
        $invalidBefore = $this->rawContent($invalid);

        $exitCode = Artisan::call('stored-html:backfill', [
            '--apply' => true,
            '--batch-size' => 1,
            '--backup-reference' => 'protected-backup-error-isolation',
            '--acknowledge-protected-backup' => true,
        ]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertSame($invalidBefore, $this->rawContent($invalid));
        $this->assertSame(
            '<p>Allowed</p>',
            data_get(json_decode($this->rawContent($valid), true, flags: JSON_THROW_ON_ERROR), '0.content.text'),
        );
        $this->assertStringContainsString('model=Page', $output);
        $this->assertStringContainsString('error=stored_html_executable_js_forbidden', $output);
        $this->assertStringContainsString('summary total scanned=2 changed=1 skipped=0 errors=1', $output);
        $this->assertStringNotContainsString('alert(1)', $output);
    }

    public function test_policy_mismatch_fails_closed_before_inventory_or_mutation(): void
    {
        $page = Page::factory()->create();
        $this->writeRawContent($page, $this->unsafeContent());
        $before = $this->rawContent($page);
        config()->set('stored_html.policy_version', 'stored-html-v2');

        $exitCode = Artisan::call('stored-html:backfill');

        $this->assertSame(1, $exitCode);
        $this->assertSame($before, $this->rawContent($page));
        $this->assertStringContainsString(
            'Preflight failed: configured stored HTML policy does not match stored-html-v1.',
            Artisan::output(),
        );
    }

    public function test_production_apply_requires_security_and_operations_approval_references(): void
    {
        $page = Page::factory()->create();
        $this->writeRawContent($page, $this->unsafeContent());
        $before = $this->rawContent($page);
        app()->instance('env', 'production');

        $exitCode = Artisan::call('stored-html:backfill', [
            '--apply' => true,
            '--backup-reference' => 'protected-production-backup',
            '--acknowledge-protected-backup' => true,
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertSame($before, $this->rawContent($page));
        $this->assertStringContainsString(
            'Production apply refused: Security and database/operations approval references are required.',
            Artisan::output(),
        );
    }

    /**
     * @return list<Model>
     */
    private function createLegacyRecordsForEveryRoot(): array
    {
        $roots = [
            Page::factory()->create(),
            Post::factory()->create(),
            Project::factory()->create(),
            Template::factory()->create(),
            ComposedBlock::query()->create([
                'title' => ['en' => 'Legacy composed block'],
                'slug' => 'legacy-composed-block',
                'content' => [],
                'settings' => [],
                'is_active' => true,
            ]),
        ];

        $records = [];
        foreach ($roots as $root) {
            $this->writeRawContent($root, $this->unsafeContent());
            $records[] = $root;
            $records[] = Revision::query()->create([
                'revisionable_type' => $root::class,
                'revisionable_id' => $root->getKey(),
                'content' => $this->unsafeContent(),
            ]);
        }

        return $records;
    }

    /**
     * @return array<int, mixed>
     */
    private function unsafeContent(): array
    {
        return [
            [
                'id' => 'unsafe',
                'type' => 'paragraph',
                'content' => [
                    'text' => '<p>Allowed</p><script>'.self::SENSITIVE_MARKER.'</script>',
                ],
                'settings' => [
                    'keep' => 'preserved-setting',
                ],
            ],
            [
                'id' => 'safe',
                'type' => 'heading',
                'content' => [
                    'text' => '<strong>Already safe</strong>',
                ],
            ],
        ];
    }

    /**
     * @param  list<Model>  $records
     * @return array<string, string>
     */
    private function rawContents(array $records): array
    {
        $contents = [];
        foreach ($records as $record) {
            $contents[$record::class.':'.$record->getKey()] = $this->rawContent($record);
        }

        return $contents;
    }

    private function rawContent(Model $record): string
    {
        return (string) DB::table($record->getTable())
            ->where($record->getKeyName(), $record->getKey())
            ->value('content');
    }

    /**
     * @param  array<mixed>  $content
     */
    private function writeRawContent(Model $record, array $content): void
    {
        DB::table($record->getTable())
            ->where($record->getKeyName(), $record->getKey())
            ->update([
                'content' => json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            ]);
    }
}
