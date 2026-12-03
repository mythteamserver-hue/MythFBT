<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forum_boards', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->constrained('forum_boards')->restrictOnDelete();
            $table->boolean('independent_permissions')->default(false);
            $table->boolean('show_on_index')->default(true);
            $table->unsignedTinyInteger('index_depth')->default(3);
            $table->string('children_layout', 12)->default('list');
            $table->index(['parent_id', 'sort_order', 'id'], 'forum_boards_parent_order');
        });
        Schema::table('forum_moderator_scopes', fn (Blueprint $table) => $table->boolean('include_descendants')->default(false));
    }

    public function down(): void
    {
        Schema::table('forum_moderator_scopes', fn (Blueprint $table) => $table->dropColumn('include_descendants'));
        Schema::table('forum_boards', function (Blueprint $table): void {
            $table->dropForeign(['parent_id']);
            $table->dropIndex('forum_boards_parent_order');
            $table->dropColumn(['parent_id', 'independent_permissions', 'show_on_index', 'index_depth', 'children_layout']);
        });
    }
};
