<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_images', function (Blueprint $table) {

            $table->id();

            $table->foreignId('listing_id')
                ->constrained('listings')
                ->cascadeOnDelete();


            $table->string('path');

            $table->string('alt_text', 255)
                ->nullable();


            $table->unsignedInteger('sort_order')
                ->default(0);

            $table->boolean('is_cover')
                ->default(false);


            $table->unsignedInteger('width')
                ->nullable();

            $table->unsignedInteger('height')
                ->nullable();


            $table->timestamps();


            $table->index([
                'listing_id',
                'sort_order',
            ]);

            $table->index([
                'listing_id',
                'is_cover',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_images');
    }
};
