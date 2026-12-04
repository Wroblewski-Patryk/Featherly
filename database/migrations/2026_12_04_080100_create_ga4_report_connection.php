<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ga4_report_connection', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('property_id', 20);
            $table->text('encrypted_credentials');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ga4_report_connection');
    }
};
