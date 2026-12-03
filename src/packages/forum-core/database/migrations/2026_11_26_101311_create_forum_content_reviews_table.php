<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forum_boards', fn (Blueprint $table) => $table->boolean('requires_review')->default(false));
        Schema::create('forum_content_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->unique()->constrained('forum_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained(config('forum.tables.members'))->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('status', 12)->default('pending');
            $table->string('title', 180)->nullable();
            $table->text('content');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('reviewed_by')->nullable()->constrained(config('forum.tables.administrators'))->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_content_reviews');
        Schema::table('forum_boards', fn (Blueprint $table) => $table->dropColumn('requires_review'));
    }
};
