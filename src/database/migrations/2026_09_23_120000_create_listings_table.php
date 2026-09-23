<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table) {

            $table->id();

            $table->uuid('uuid')
                ->unique();

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('category_id')
                ->nullable()
                ->constrained('categories')
                ->nullOnDelete();


            // SECOND_HAND / NEW / PROXY / SERVICE
            $table->string('listing_type', 30)
                ->index();


            // NEW / LIKE_NEW / GOOD / NORMAL / POOR
            // SERVICE / PROXY 類型可以為 NULL
            $table->string('item_condition', 30)
                ->nullable()
                ->index();


            $table->string('title', 150);

            $table->string('slug', 180)
                ->index();

            $table->longText('description')
                ->nullable();


            // TWD 為目前預設幣別
            $table->decimal('price', 12, 2)
                ->default(0);

            $table->char('currency', 3)
                ->default('TWD');


            $table->unsignedInteger('quantity')
                ->default(1);

            $table->boolean('is_negotiable')
                ->default(false);


            // 交易所在地
            $table->string('city', 100)
                ->nullable();

            $table->string('district', 100)
                ->nullable();


            // draft / pending / published / reserved
            // sold / hidden / rejected / archived
            $table->string('status', 30)
                ->default('draft')
                ->index();


            $table->unsignedBigInteger('views_count')
                ->default(0);


            $table->timestamp('published_at')
                ->nullable();

            $table->timestamp('sold_at')
                ->nullable();


            $table->timestamps();

            $table->softDeletes();


            // 常用 Marketplace 查詢索引
            $table->index([
                'user_id',
                'status',
            ]);

            $table->index([
                'category_id',
                'status',
            ]);

            $table->index([
                'listing_type',
                'status',
            ]);

            $table->index([
                'status',
                'published_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
