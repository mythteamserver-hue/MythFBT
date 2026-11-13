<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ForumFoundationSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['official', '官方資訊', [
                ['official', '官方公告', true],
                ['updates', '系統更新', true],
            ]],
            ['marketplace', 'Marketplace', [
                ['marketplace', '商城綜合討論', false],
                ['second-hand', '二手交易心得', false],
                ['proxy', '代購交流', false],
                ['services', '服務交易', false],
            ]],
            ['support', '技術支援', [
                ['issues', '問題回報', false],
                ['suggestions', '功能建議', false],
                ['guides', '使用教學', false],
            ]],
            ['community', '會員交流', [
                ['general', '一般交流', false],
            ]],
        ];

        DB::transaction(function () use ($categories): void {
            $timestamp = now();
            foreach ($categories as $categoryOrder => [$categorySlug, $categoryName, $boards]) {
                DB::table('forum_categories')->upsert([[
                    'uuid' => Str::uuid()->toString(), 'name' => $categoryName, 'slug' => $categorySlug,
                    'sort_order' => $categoryOrder, 'created_at' => $timestamp, 'updated_at' => $timestamp,
                ]], ['slug'], ['slug']);
                $categoryId = DB::table('forum_categories')->where('slug', $categorySlug)->value('id');

                $rows = [];
                foreach ($boards as $boardOrder => [$slug, $name, $readOnly]) {
                    $rows[] = [
                        'uuid' => Str::uuid()->toString(), 'forum_category_id' => $categoryId,
                        'name' => $name, 'slug' => $slug, 'sort_order' => $boardOrder,
                        'is_read_only' => $readOnly, 'created_at' => $timestamp, 'updated_at' => $timestamp,
                    ];
                }
                DB::table('forum_boards')->upsert($rows, ['slug'], ['slug']);
            }
        });
    }
}
