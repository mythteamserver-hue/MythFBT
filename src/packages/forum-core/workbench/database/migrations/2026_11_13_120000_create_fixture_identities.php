<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'admins'] as $identityTable) {
            Schema::create($identityTable, function (Blueprint $table): void {
                $table->id();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admins');
        Schema::dropIfExists('users');
    }
};
