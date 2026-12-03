<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forum_plugins', fn (Blueprint $table) => $table->unsignedInteger('permissions_revision')->default(0));
        Schema::create('forum_plugin_group_permissions', function (Blueprint $table): void {
            $table->string('plugin_id', 120);
            $table->foreign('plugin_id')->references('id')->on('forum_plugins')->cascadeOnDelete();
            $table->foreignId('forum_group_id')->constrained('forum_groups')->cascadeOnDelete();
            $table->string('permission', 80);
            $table->boolean('allowed')->default(false);
            $table->timestamps();
            $table->primary(['plugin_id', 'forum_group_id', 'permission'], 'forum_plugin_group_permissions_pk');
            $table->index('forum_group_id');
        });
        Schema::create('forum_plugin_role_permissions', function (Blueprint $table): void {
            $table->string('plugin_id', 120);
            $table->foreign('plugin_id')->references('id')->on('forum_plugins')->cascadeOnDelete();
            $table->enum('admin_role', ['moderator', 'admin']);
            $table->string('permission', 80);
            $table->boolean('allowed')->default(false);
            $table->timestamps();
            $table->primary(['plugin_id', 'admin_role', 'permission'], 'forum_plugin_role_permissions_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_plugin_role_permissions');
        Schema::dropIfExists('forum_plugin_group_permissions');
        Schema::table('forum_plugins', fn (Blueprint $table) => $table->dropColumn('permissions_revision'));
    }
};
