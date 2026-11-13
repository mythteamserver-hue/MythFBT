<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forum_boards', function (Blueprint $table): void {
            $table->enum('age_requirement', ['none', 'declared', 'verified'])->default('none');
        });
    }

    public function down(): void
    {
        Schema::table('forum_boards', function (Blueprint $table): void {
            $table->dropColumn('age_requirement');
        });
    }
};
