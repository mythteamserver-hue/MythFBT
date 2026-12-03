<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('forum_decorations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->enum('kind', ['title', 'badge']);
            $table->string('color', 7);
            $table->string('background', 7);
            $table->string('image_path')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('forum_member_decorations', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('decoration_id')->constrained('forum_decorations')->cascadeOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->primary(['user_id', 'decoration_id']);
            $table->index('decoration_id');
        });
        Schema::create('forum_member_stats', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('hp')->default(100);
            $table->unsignedInteger('hp_max')->default(100);
            $table->unsignedInteger('mp')->default(100);
            $table->unsignedInteger('mp_max')->default(100);
            $table->unsignedBigInteger('exp')->default(0);
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('forum_exp_events', function (Blueprint $table): void {
            $table->foreignId('post_id')->primary()->constrained('forum_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->date('award_date');
            $table->timestamp('created_at');
            $table->index(['user_id', 'award_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('forum_exp_events');
        Schema::dropIfExists('forum_member_stats');
        Schema::dropIfExists('forum_member_decorations');
        Schema::dropIfExists('forum_decorations');
    }
};
