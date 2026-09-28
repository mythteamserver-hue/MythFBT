<!DOCTYPE html>
<html lang="zh-Hant">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>{{ $listing->title }}｜B2BMarket</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;

            font-family:
                system-ui,
                -apple-system,
                BlinkMacSystemFont,
                "Segoe UI",
                sans-serif;

            background: #0f172a;
            color: #e2e8f0;
        }

        .page {
            width: min(
                1000px,
                calc(100% - 32px)
            );

            margin: 40px auto;
        }

        .toolbar {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .button {
            display: inline-block;

            padding: 10px 16px;

            border-radius: 10px;

            background: #334155;
            color: white;

            text-decoration: none;
            font-weight: 600;
        }

        .primary {
            background: #2563eb;
        }

        .card {
            background: white;
            color: #111827;

            border-radius: 18px;
            padding: 28px;
        }

        h1 {
            margin-top: 0;
            margin-bottom: 8px;
        }

        .uuid {
            color: #94a3b8;
            font-size: 13px;
            word-break: break-all;
            margin-bottom: 24px;
        }

        .badge {
            display: inline-block;

            padding: 5px 10px;

            border-radius: 999px;

            background: #fef3c7;
            color: #92400e;

            font-weight: 700;
            font-size: 13px;
        }

        .grid {
            display: grid;

            grid-template-columns:
                repeat(2, minmax(0, 1fr));

            gap: 18px;

            margin-top: 26px;
        }

        .item {
            padding: 14px;

            background: #f8fafc;

            border-radius: 12px;
        }

        .label {
            color: #64748b;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .value {
            font-weight: 600;
            word-break: break-word;
        }

        .description {
            margin-top: 22px;

            padding: 18px;

            background: #f8fafc;

            border-radius: 12px;

            white-space: pre-wrap;
            line-height: 1.7;
        }

        .images {
            margin-top: 22px;

            padding: 18px;

            background: #f8fafc;

            border-radius: 12px;
        }

        @media (max-width: 700px) {

            .page {
                margin-top: 22px;
            }

            .card {
                padding: 20px;
            }

            .grid {
                grid-template-columns: 1fr;
            }

            .toolbar .button {
                flex: 1;
                text-align: center;
            }
        }

    </style>

</head>

<body>

<div class="page">


    <div class="toolbar">

        <a
            href="{{ route('member.listings.index') }}"
            class="button"
        >
            ← 我的商品
        </a>

        <a
            href="{{ route('member.listings.create') }}"
            class="button primary"
        >
            ＋ 建立新商品
        </a>


        @if (
            in_array(
                $listing->status,
                \App\Models\Listing::EDITABLE_STATUSES,
                true
            )
        )

            <a
                href="{{ route(
                    'member.listings.edit',
                    [
                        'uuid' => $listing->uuid,
                    ]
                ) }}"
                class="button primary"
            >
                編輯商品
            </a>

        @endif

    </div>


    <div class="card">

        <span class="badge">
            {{ __('listing.statuses.' . $listing->status) }}
        </span>

        <h1>
            {{ $listing->title }}
        </h1>

        <div class="uuid">
            UUID：{{ $listing->uuid }}
        </div>


        <div class="grid">


            <div class="item">

                <div class="label">
                    商品 ID
                </div>

                <div class="value">
                    {{ $listing->id }}
                </div>

            </div>


            <div class="item">

                <div class="label">
                    商品類型
                </div>

                <div class="value">
                    {{ __('listing.types.' . $listing->listing_type) }}
                </div>

            </div>


            <div class="item">

                <div class="label">
                    商品狀況
                </div>

                <div class="value">
                    {{ $listing->item_condition ? __('listing.conditions.' . $listing->item_condition) : __('listing.not_applicable') }}
                </div>

            </div>


            <div class="item">

                <div class="label">
                    商品分類
                </div>

                <div class="value">
                    {{ $listing->category?->name ?? '尚未分類' }}
                </div>

            </div>


            <div class="item">

                <div class="label">
                    售價
                </div>

                <div class="value">

                    {{ $listing->currency }}

                    {{ number_format(
                        (float) $listing->price,
                        2
                    ) }}

                </div>

            </div>


            <div class="item">

                <div class="label">
                    數量
                </div>

                <div class="value">
                    {{ number_format($listing->quantity) }}
                </div>

            </div>


            <div class="item">

                <div class="label">
                    可議價
                </div>

                <div class="value">
                    {{ $listing->is_negotiable ? '是' : '否' }}
                </div>

            </div>


            <div class="item">

                <div class="label">
                    所在地
                </div>

                <div class="value">

                    @if (
                        $listing->city ||
                        $listing->district
                    )

                        {{ $listing->city }}
                        {{ $listing->district }}

                    @else

                        未設定

                    @endif

                </div>

            </div>


            <div class="item">

                <div class="label">
                    瀏覽次數
                </div>

                <div class="value">
                    {{ number_format($listing->views_count) }}
                </div>

            </div>


            <div class="item">

                <div class="label">
                    建立時間
                </div>

                <div class="value">

                    {{ optional(
                        $listing->created_at
                    )->format('Y-m-d H:i:s') }}

                </div>

            </div>


            <div class="item">

                <div class="label">
                    上架時間
                </div>

                <div class="value">

                    {{ optional(
                        $listing->published_at
                    )->format('Y-m-d H:i:s') ?? '尚未上架' }}

                </div>

            </div>


            <div class="item">

                <div class="label">
                    售出時間
                </div>

                <div class="value">

                    {{ optional(
                        $listing->sold_at
                    )->format('Y-m-d H:i:s') ?? '尚未售出' }}

                </div>

            </div>


        </div>


        <div class="description">

            <strong>商品描述</strong>

            <br><br>

            {{ $listing->description ?: '尚未填寫商品描述。' }}

        </div>


        <div class="images">

            <strong>商品圖片</strong>

            <br><br>

            目前圖片數量：
            {{ $listing->images->count() }}

            @if ($listing->images->isEmpty())

                <br>
                尚未上傳商品圖片。

            @endif

        </div>


    </div>

</div>

</body>
</html>
