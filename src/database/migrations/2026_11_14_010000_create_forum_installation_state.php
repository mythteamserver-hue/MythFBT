<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forum_installation_state', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->timestamp('completed_at')->nullable();
        });
        DB::table('forum_installation_state')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_installation_state');
    }
};
