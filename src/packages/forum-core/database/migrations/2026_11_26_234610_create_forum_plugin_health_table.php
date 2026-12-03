<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forum_plugin_health', function (Blueprint $table): void {
            $table->string('plugin_id', 120)->primary();
            $table->foreign('plugin_id')->references('id')->on('forum_plugins')->cascadeOnDelete();
            $table->char('fingerprint', 64);
            $table->enum('status', ['pass', 'degraded', 'fail', 'unknown']);
            $table->string('detail', 160);
            $table->timestamp('checked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_plugin_health');
    }
};
