<?php

namespace Tests\Feature\Database;

use Database\Seeders\TemplateSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class PostgreSqlConvergenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::getDriverName() !== 'pgsql'
            || getenv('FEATHERLY_POSTGRES_CONVERGENCE_TESTS') !== '1'
        ) {
            $this->markTestSkipped(
                'This convergence suite requires explicitly enabled isolated PostgreSQL.'
            );
        }

        if (! str_starts_with(DB::connection()->getDatabaseName(), 'featherly_test_')) {
            throw new RuntimeException(
                'Refusing to run destructive PostgreSQL fixtures outside a featherly_test_* database.'
            );
        }

        $this->dropFixtureTables();
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->dropFixtureTables();
        }

        parent::tearDown();
    }

    public function test_legacy_titles_convert_to_localized_json_and_roll_back_without_data_loss(): void
    {
        Schema::create('templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('forms', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
        });

        DB::table('templates')->insert(['name' => 'Legacy header']);
        DB::table('forms')->insert(['title' => 'Legacy contact form']);

        $migration = $this->migration('2026_03_12_125016_standardize_i18n_columns.php');
        $this->runMigration($migration, 'up');

        $this->assertSame('json', $this->columnType('templates', 'title'));
        $this->assertSame('json', $this->columnType('forms', 'title'));
        $this->assertSame(
            ['pl' => 'Legacy header'],
            json_decode((string) DB::table('templates')->value('title'), true, 512, JSON_THROW_ON_ERROR)
        );
        $this->assertSame(
            ['pl' => 'Legacy contact form'],
            json_decode((string) DB::table('forms')->value('title'), true, 512, JSON_THROW_ON_ERROR)
        );

        $this->runMigration($migration, 'down');

        $this->assertTrue(Schema::hasColumn('templates', 'name'));
        $this->assertFalse(Schema::hasColumn('templates', 'title'));
        $this->assertTrue(Schema::hasColumn('forms', 'title'));
        $this->assertFalse(Schema::hasColumn('forms', 'name'));
        $this->assertSame('Legacy header', DB::table('templates')->value('name'));
        $this->assertSame('Legacy contact form', DB::table('forms')->value('title'));
    }

    public function test_i18n_title_rollback_rejects_multilingual_values_before_schema_or_data_mutation(): void
    {
        Schema::create('templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('forms', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
        });

        DB::table('templates')->insert(['name' => 'Legacy header']);
        DB::table('forms')->insert(['title' => 'Legacy contact form']);

        $migration = $this->migration('2026_03_12_125016_standardize_i18n_columns.php');
        $this->runMigration($migration, 'up');

        $templateId = DB::table('templates')->insertGetId([
            'title' => json_encode(['pl' => 'Naglowek', 'en' => 'Header'], JSON_THROW_ON_ERROR),
        ]);
        $formId = DB::table('forms')->insertGetId([
            'title' => json_encode(['pl' => 'Kontakt', 'en' => 'Contact'], JSON_THROW_ON_ERROR),
        ]);

        try {
            $this->runMigration($migration, 'down');
            $this->fail('Rollback must reject title JSON that cannot fit the legacy single-locale column.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Cannot roll back i18n title migration', $exception->getMessage());
        }

        $this->assertSame('json', $this->columnType('templates', 'title'));
        $this->assertSame('json', $this->columnType('forms', 'title'));
        $this->assertFalse(Schema::hasColumn('templates', 'name'));
        $this->assertSame(
            ['pl' => 'Naglowek', 'en' => 'Header'],
            json_decode((string) DB::table('templates')->where('id', $templateId)->value('title'), true, 512, JSON_THROW_ON_ERROR)
        );
        $this->assertSame(
            ['pl' => 'Kontakt', 'en' => 'Contact'],
            json_decode((string) DB::table('forms')->where('id', $formId)->value('title'), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function test_project_slug_conversion_preserves_values_and_fails_closed_when_null_blocks_rollback(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
        });
        DB::table('projects')->insert(['slug' => 'legacy-project']);

        $migration = $this->migration('2026_03_12_125138_make_projects_slug_translatable.php');
        $this->runMigration($migration, 'up');

        $this->assertSame('json', $this->columnType('projects', 'slug'));
        $this->assertTrue($this->columnIsNullable('projects', 'slug'));
        $this->assertSame(
            ['pl' => 'legacy-project'],
            json_decode((string) DB::table('projects')->where('id', 1)->value('slug'), true, 512, JSON_THROW_ON_ERROR)
        );

        $nullableProjectId = DB::table('projects')->insertGetId(['slug' => null]);

        try {
            $this->runMigration($migration, 'down');
            $this->fail('Rollback must fail closed while a nullable project slug cannot fit the legacy schema.');
        } catch (QueryException) {
            $this->assertSame('json', $this->columnType('projects', 'slug'));
            $this->assertNull(DB::table('projects')->where('id', $nullableProjectId)->value('slug'));
            $this->assertSame(2, DB::table('projects')->count());
        }

        DB::table('projects')->where('id', $nullableProjectId)->delete();
        $this->runMigration($migration, 'down');

        $this->assertSame('character varying', $this->columnType('projects', 'slug'));
        $this->assertFalse($this->columnIsNullable('projects', 'slug'));
        $this->assertSame('legacy-project', DB::table('projects')->value('slug'));
        $this->assertTrue($this->constraintExists('projects', 'projects_slug_unique'));
    }

    public function test_template_constraint_removal_is_reversible_and_preserves_new_type_rows_on_failed_rollback(): void
    {
        Schema::create('templates', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
        });
        DB::statement(
            'ALTER TABLE "templates" ADD CONSTRAINT "templates_type_check" '
            .'CHECK ("type" IN (\'header\', \'footer\'))'
        );
        DB::table('templates')->insert(['type' => 'header']);

        $migration = $this->migration('2026_07_28_000000_remove_legacy_template_type_constraint.php');
        $this->runMigration($migration, 'up');

        $this->assertFalse($this->constraintExists('templates', 'templates_type_check'));
        $pageId = DB::table('templates')->insertGetId(['type' => 'page']);

        try {
            $this->runMigration($migration, 'down');
            $this->fail('Rollback must fail closed while non-legacy template types exist.');
        } catch (QueryException) {
            $this->assertFalse($this->constraintExists('templates', 'templates_type_check'));
            $this->assertSame('page', DB::table('templates')->where('id', $pageId)->value('type'));
        }

        DB::table('templates')->where('id', $pageId)->delete();
        $this->runMigration($migration, 'down');

        $this->assertTrue($this->constraintExists('templates', 'templates_type_check'));
    }

    public function test_template_seeder_is_idempotent_after_legacy_constraint_removal(): void
    {
        Schema::create('templates', function (Blueprint $table): void {
            $table->id();
            $table->json('title');
            $table->string('type');
            $table->boolean('is_active')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_system')->default(false);
            $table->json('content')->nullable();
            $table->timestamps();
        });
        DB::statement(
            'ALTER TABLE "templates" ADD CONSTRAINT "templates_type_check" '
            .'CHECK ("type" IN (\'header\', \'footer\'))'
        );

        $this->runMigration(
            $this->migration('2026_07_28_000000_remove_legacy_template_type_constraint.php'),
            'up'
        );

        $this->seed(TemplateSeeder::class);
        $firstRun = $this->seededTemplates();

        $this->seed(TemplateSeeder::class);
        $secondRun = $this->seededTemplates();

        $this->assertCount(3, $firstRun);
        $this->assertSame(['footer', 'header', 'page'], array_column($firstRun, 'type'));
        $this->assertSame($firstRun, $secondRun);
    }

    private function migration(string $filename): Migration
    {
        $migration = require database_path('migrations/'.$filename);

        $this->assertInstanceOf(Migration::class, $migration);

        return $migration;
    }

    /**
     * @param  'up'|'down'  $direction
     */
    private function runMigration(Migration $migration, string $direction): void
    {
        $callback = [$migration, $direction];

        $this->assertIsCallable($callback);
        call_user_func($callback);
    }

    private function columnType(string $table, string $column): string
    {
        return (string) DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('table_name', $table)
            ->where('column_name', $column)
            ->value('data_type');
    }

    private function columnIsNullable(string $table, string $column): bool
    {
        return DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('table_name', $table)
            ->where('column_name', $column)
            ->value('is_nullable') === 'YES';
    }

    private function constraintExists(string $table, string $constraint): bool
    {
        return DB::table('pg_constraint')
            ->join('pg_class', 'pg_class.oid', '=', 'pg_constraint.conrelid')
            ->where('pg_class.relname', $table)
            ->where('pg_constraint.conname', $constraint)
            ->exists();
    }

    /**
     * @return array<int, array{id: int, type: string, title: string, content: string}>
     */
    private function seededTemplates(): array
    {
        return DB::table('templates')
            ->orderBy('type')
            ->get(['id', 'type', 'title', 'content'])
            ->map(static fn (object $template): array => [
                'id' => (int) $template->id,
                'type' => (string) $template->type,
                'title' => (string) $template->title,
                'content' => (string) $template->content,
            ])
            ->all();
    }

    private function dropFixtureTables(): void
    {
        DB::statement('DROP TABLE IF EXISTS "forms" CASCADE');
        DB::statement('DROP TABLE IF EXISTS "projects" CASCADE');
        DB::statement('DROP TABLE IF EXISTS "templates" CASCADE');
    }
}
