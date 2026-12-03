<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forum_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('permissions');
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('forum_group_members', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained(config('forum.tables.members'))->cascadeOnDelete();
            $table->foreignId('forum_group_id')->constrained('forum_groups')->restrictOnDelete();
            $table->index('forum_group_id');
            $table->timestamps();
        });
        Schema::create('forum_board_permissions', function (Blueprint $table): void {
            $table->foreignId('forum_board_id')->constrained('forum_boards')->cascadeOnDelete();
            $table->foreignId('forum_group_id')->constrained('forum_groups')->restrictOnDelete();
            $table->json('permissions');
            $table->timestamps();
            $table->primary(['forum_board_id', 'forum_group_id'], 'forum_board_permissions_pk');
            $table->index('forum_group_id');
        });
        Schema::table('forum_boards', fn (Blueprint $table) => $table->unsignedInteger('permissions_revision')->default(0));
        Schema::create('forum_moderator_scopes', function (Blueprint $table): void {
            $table->foreignId('admin_id')->primary()->constrained(config('forum.tables.administrators'))->cascadeOnDelete();
            $table->boolean('all_boards')->default(true);
            $table->timestamps();
        });
        Schema::create('forum_board_moderators', function (Blueprint $table): void {
            $table->foreignId('admin_id')->constrained(config('forum.tables.administrators'))->cascadeOnDelete();
            $table->foreignId('forum_board_id')->constrained('forum_boards')->cascadeOnDelete();
            $table->primary(['admin_id', 'forum_board_id'], 'forum_board_moderators_pk');
            $table->index('forum_board_id');
        });
        $abilities = array_fill_keys(['view', 'create', 'reply', 'edit', 'react', 'subscribe', 'report'], true);
        foreach (['guest' => '訪客', 'member' => '一般會員'] as $slug => $name) {
            DB::table('forum_groups')->insert(['slug' => $slug, 'name' => $name, 'is_system' => true,
                'permissions' => json_encode($slug === 'guest' ? array_replace(array_fill_keys(array_keys($abilities), false), ['view' => true]) : $abilities),
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_board_moderators');
        Schema::dropIfExists('forum_moderator_scopes');
        Schema::dropIfExists('forum_board_permissions');
        Schema::dropIfExists('forum_group_members');
        Schema::dropIfExists('forum_groups');
        Schema::table('forum_boards', fn (Blueprint $table) => $table->dropColumn('permissions_revision'));
    }
};
