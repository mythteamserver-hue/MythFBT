<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forum_plugins', function (Blueprint $table): void {
            $table->string('id', 120)->primary();
            $table->string('version', 80);
            $table->boolean('enabled')->default(false);
            $table->json('settings');
            $table->timestamps();
        });
        Schema::create('forum_plugin_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('plugin_id', 120);
            $table->foreignId('admin_id')->constrained(config('forum.tables.administrators'))->restrictOnDelete();
            $table->string('action', 20);
            $table->string('version', 80);
            $table->timestamp('created_at');
            $table->index(['plugin_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_plugin_logs');
        Schema::dropIfExists('forum_plugins');
    }
};
