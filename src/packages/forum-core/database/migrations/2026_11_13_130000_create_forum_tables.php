<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $members = config('forum.tables.members');
        $admins = config('forum.tables.administrators');
        $listings = config('forum.tables.listings');

        Schema::create('forum_categories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'sort_order', 'id'], 'forum_categories_public_order');
        });

        Schema::create('forum_boards', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('forum_category_id')->constrained('forum_categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_read_only')->default(false);
            $table->enum('minimum_role', ['guest', 'member', 'moderator', 'admin', 'super_admin'])->default('guest');
            $table->timestamps();
            $table->index(['forum_category_id', 'is_active', 'minimum_role', 'sort_order', 'id'], 'forum_boards_public_order');
        });

        Schema::create('forum_threads', function (Blueprint $table) use ($members, $admins, $listings): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('forum_board_id')->constrained('forum_boards')->restrictOnDelete();
            $this->authorColumns($table, $members, $admins);
            $table->foreignId('listing_id')->nullable()->index();
            if ($listings !== null) {
                $table->foreign('listing_id')->references('id')->on($listings)->nullOnDelete();
            }
            $table->enum('thread_type', [
                'DISCUSSION', 'ANNOUNCEMENT', 'UPDATE', 'GUIDE', 'QUESTION', 'REPORT', 'FEATURE_REQUEST',
            ])->default('DISCUSSION');
            $table->string('title', 180);
            $table->string('slug', 200);
            $table->enum('status', ['draft', 'published', 'hidden', 'locked', 'archived'])->default('draft');
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->unsignedBigInteger('views_count')->default(0);
            $table->unsignedBigInteger('posts_count')->default(0);
            $table->foreignId('last_post_id')->nullable();
            $table->timestamp('last_post_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['forum_board_id', 'deleted_at', 'status', 'is_pinned', 'last_post_at', 'id'], 'forum_threads_board_order');
            $table->index(['thread_type', 'status', 'published_at', 'id'], 'forum_threads_publication_order');
        });

        Schema::create('forum_posts', function (Blueprint $table) use ($members, $admins): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('thread_id')->constrained('forum_threads')->restrictOnDelete();
            $this->authorColumns($table, $members, $admins);
            $table->foreignId('parent_id')->nullable();
            $table->text('content');
            $table->enum('status', ['published', 'hidden', 'deleted', 'moderated'])->default('published');
            $table->boolean('is_solution')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['thread_id', 'id'], 'forum_posts_thread_id_unique');
            $table->foreign(['thread_id', 'parent_id'], 'forum_posts_parent_in_thread')
                ->references(['thread_id', 'id'])->on('forum_posts')->restrictOnDelete();
            $table->index(['thread_id', 'parent_id'], 'forum_posts_parent_lookup');
            $table->index(['thread_id', 'deleted_at', 'status', 'id'], 'forum_posts_public_order');
        });

        Schema::table('forum_threads', function (Blueprint $table): void {
            $table->foreign(['id', 'last_post_id'], 'forum_threads_last_post_in_thread')
                ->references(['thread_id', 'id'])->on('forum_posts')->restrictOnDelete();
        });

        foreach (['forum_threads', 'forum_posts'] as $table) {
            $this->enforceSingleAuthor($table);
        }

        Schema::create('forum_thread_subscriptions', function (Blueprint $table) use ($members): void {
            $table->foreignId('user_id')->constrained($members)->cascadeOnDelete();
            $table->foreignId('thread_id')->constrained('forum_threads')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'thread_id'], 'forum_subscriptions_primary');
            $table->index('thread_id');
        });

        Schema::create('forum_reactions', function (Blueprint $table) use ($members): void {
            $table->id();
            $table->foreignId('user_id')->constrained($members)->cascadeOnDelete();
            $table->enum('reactable_type', ['thread', 'post']);
            $table->unsignedBigInteger('reactable_id');
            $table->enum('reaction_type', ['LIKE', 'HELPFUL', 'THANKS']);
            $table->timestamps();
            $table->unique(['user_id', 'reactable_type', 'reactable_id', 'reaction_type'], 'forum_reactions_unique');
            $table->index(['reactable_type', 'reactable_id', 'reaction_type'], 'forum_reactions_target');
        });

        Schema::create('forum_reports', function (Blueprint $table) use ($members, $admins): void {
            $table->id();
            $table->foreignId('user_id')->constrained($members)->restrictOnDelete();
            $table->string('reportable_type', 40);
            $table->unsignedBigInteger('reportable_id');
            $table->text('reason');
            $table->enum('status', ['open', 'resolved', 'dismissed'])->default('open');
            $table->foreignId('resolved_by_admin_id')->nullable()->constrained($admins)->restrictOnDelete();
            $table->index('resolved_by_admin_id');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['reportable_type', 'reportable_id'], 'forum_reports_target');
            $table->index(['status', 'created_at'], 'forum_reports_queue');
        });

        Schema::create('forum_moderation_logs', function (Blueprint $table) use ($admins): void {
            $table->id();
            $table->foreignId('admin_id')->constrained($admins)->restrictOnDelete();
            $table->index('admin_id');
            $table->string('action', 60);
            $table->string('target_type', 40);
            $table->unsignedBigInteger('target_id');
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->ipAddress('ip')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['target_type', 'target_id', 'created_at'], 'forum_moderation_target');
        });
    }

    public function down(): void
    {
        Schema::table('forum_threads', function (Blueprint $table): void {
            $table->dropForeign(DB::getDriverName() === 'sqlite' ? ['id', 'last_post_id'] : 'forum_threads_last_post_in_thread');
        });

        Schema::dropIfExists('forum_moderation_logs');
        Schema::dropIfExists('forum_reports');
        Schema::dropIfExists('forum_reactions');
        Schema::dropIfExists('forum_thread_subscriptions');
        Schema::dropIfExists('forum_posts');
        Schema::dropIfExists('forum_threads');
        Schema::dropIfExists('forum_boards');
        Schema::dropIfExists('forum_categories');
    }

    private function authorColumns(Blueprint $table, string $members, string $admins): void
    {
        $table->foreignId('user_id')->nullable()->constrained($members)->restrictOnDelete();
        $table->foreignId('admin_id')->nullable()->constrained($admins)->restrictOnDelete();
        $table->index('user_id');
        $table->index('admin_id');
    }

    private function enforceSingleAuthor(string $table): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $operation) {
                DB::statement("CREATE TRIGGER {$table}_author_{$operation} BEFORE {$operation} ON {$table}
                    WHEN (NEW.user_id IS NULL) = (NEW.admin_id IS NULL)
                    BEGIN SELECT RAISE(ABORT, 'Forum content requires exactly one author'); END");
            }

            return;
        }

        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_one_author
            CHECK ((user_id IS NULL) <> (admin_id IS NULL))");
    }
};
