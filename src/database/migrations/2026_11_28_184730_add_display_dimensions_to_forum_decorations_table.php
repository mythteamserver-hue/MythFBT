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
        Schema::table('forum_decorations', function (Blueprint $table) {
            $table->unsignedSmallInteger('display_width')->default(120);
            $table->unsignedSmallInteger('display_height')->default(60);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('forum_decorations', function (Blueprint $table) {
            $table->dropColumn(['display_width', 'display_height']);
        });
    }
};
