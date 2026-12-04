<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_view_totals', function (Blueprint $table) {
            $table->date('day');
            $table->string('locale', 12);
            $table->string('path_digest', 64);
            $table->string('path', 512);
            $table->string('source', 12);
            $table->unsignedBigInteger('view_count')->default(0);
            $table->primary(['day', 'locale', 'path_digest', 'source']);
            $table->index(['locale', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_view_totals');
    }
};
