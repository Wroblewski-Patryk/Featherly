<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::transaction(function (): void {
                DB::statement('ALTER TABLE "templates" RENAME COLUMN "name" TO "title"');
                DB::statement('ALTER TABLE "templates" ALTER COLUMN "title" TYPE JSON USING json_build_object(\'pl\', "title")');
                DB::statement('ALTER TABLE "forms" ALTER COLUMN "title" TYPE JSON USING json_build_object(\'pl\', "title")');
            });
        } else {
            Schema::table('templates', function (Blueprint $table) {
                $table->renameColumn('name', 'title');
            });

            Schema::table('templates', function (Blueprint $table) {
                $table->json('title')->change();
            });

            Schema::table('forms', function (Blueprint $table) {
                $table->json('title')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::transaction(function (): void {
                $this->ensureTitlesCanBeReducedToLegacyColumns();

                DB::statement('ALTER TABLE "forms" ALTER COLUMN "title" TYPE VARCHAR(255) USING COALESCE("title"->>\'pl\', "title"::text)');
                DB::statement('ALTER TABLE "templates" ALTER COLUMN "title" TYPE VARCHAR(255) USING COALESCE("title"->>\'pl\', "title"::text)');
                DB::statement('ALTER TABLE "templates" RENAME COLUMN "title" TO "name"');
            });
        } else {
            Schema::table('forms', function (Blueprint $table) {
                $table->string('title')->change();
            });

            Schema::table('templates', function (Blueprint $table) {
                $table->string('title')->change();
                $table->renameColumn('title', 'name');
            });
        }
    }

    /**
     * A legacy title column can hold exactly one Polish string up to 255 chars.
     * Reject every other JSON shape before the first DDL statement so a rollback
     * cannot silently discard translations or partially alter the schema.
     */
    private function ensureTitlesCanBeReducedToLegacyColumns(): void
    {
        foreach (['forms', 'templates'] as $table) {
            $hasUnsafeTitle = DB::table($table)
                ->where(function ($query): void {
                    $query
                        ->whereNull('title')
                        ->orWhereRaw("jsonb_typeof(\"title\"::jsonb) <> 'object'")
                        ->orWhereRaw("NOT jsonb_exists(\"title\"::jsonb, 'pl')")
                        ->orWhereRaw("(CASE WHEN jsonb_typeof(\"title\"::jsonb) = 'object' THEN (SELECT count(*) FROM jsonb_object_keys(\"title\"::jsonb)) ELSE 0 END) <> 1")
                        ->orWhereRaw("jsonb_typeof(\"title\"::jsonb -> 'pl') <> 'string'")
                        ->orWhereRaw("char_length(\"title\"::jsonb ->> 'pl') > 255");
                })
                ->exists();

            if ($hasUnsafeTitle) {
                throw new \RuntimeException(
                    "Cannot roll back i18n title migration: {$table}.title contains values that cannot be losslessly represented by the legacy VARCHAR(255) column. Preserve the localized schema or remove the non-legacy translations before retrying."
                );
            }
        }
    }
};
