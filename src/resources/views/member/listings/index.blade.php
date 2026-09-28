<!DOCTYPE html>
<html lang="zh-Hant">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>我的商品｜B2BMarket</title>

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
                1180px,
                calc(100% - 32px)
            );

            margin: 40px auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 18px;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }

        h1 {
            margin: 0;
        }

        .subtitle {
            color: #94a3b8;
            margin-top: 6px;
        }

        .button {
            display: inline-block;
            padding: 11px 18px;
            border-radius: 10px;

            background: #2563eb;
            color: #ffffff;

            text-decoration: none;
            font-weight: 600;
        }

        .secondary {
            background: #334155;
        }

        .success {
            background: #dcfce7;
            color: #166534;

            padding: 14px 16px;
            border-radius: 12px;

            margin-bottom: 20px;
        }

        .card {
            background: #ffffff;
            color: #111827;

            border-radius: 18px;
            overflow: hidden;
        }

        .empty {
            padding: 50px 24px;
            text-align: center;
            color: #64748b;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        th,
        td {
            padding: 14px 16px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            vertical-align: middle;
        }

        th {
            background: #f8fafc;
            color: #475569;
            font-size: 14px;
        }

        tbody tr:hover {
            background: #f8fafc;
        }

        .title {
            font-weight: 700;
        }

        .uuid {
            margin-top: 5px;
            color: #94a3b8;
            font-size: 12px;
            word-break: break-all;
        }

        .price {
            font-weight: 700;
        }

        .badge {
            display: inline-block;

            padding: 4px 8px;

            border-radius: 999px;

            background: #e2e8f0;
            color: #334155;

            font-size: 12px;
            font-weight: 700;
        }

        .status-draft {
            background: #fef3c7;
            color: #92400e;
        }

        .status-pending {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-published {
            background: #dcfce7;
            color: #166534;
        }

        .status-reserved {
            background: #ede9fe;
            color: #6d28d9;
        }

        .status-sold {
            background: #e0e7ff;
            color: #3730a3;
        }

        .status-hidden,
        .status-rejected,
        .status-archived {
            background: #fee2e2;
            color: #991b1b;
        }

        .toolbar {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .footer {
            margin-top: 20px;
        }

        @media (max-width: 700px) {

            .page {
                margin-top: 22px;
            }

            .header {
                align-items: stretch;
            }

            .toolbar {
                width: 100%;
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

    <div class="header">

        <div>

            <h1>我的商品</h1>

            <div class="subtitle">
                管理你的 B2BMarket Marketplace 刊登內容
            </div>

        </div>


        <div class="toolbar">

            <a
                href="{{ route('member.listings.create') }}"
                class="button"
            >
                ＋ 建立新商品
            </a>

            <a
                href="{{ route('member.dashboard') }}"
                class="button secondary"
            >
                返回會員中心
            </a>

        </div>

    </div>


    @if (session('success'))

        <div class="success">

            {{ session('success') }}

            @if (session('created_listing_uuid'))

                <br>

                草稿 UUID：
                {{ session('created_listing_uuid') }}

            @endif

        </div>

    @endif


    <div class="card">

        @if ($listings->count() === 0)

            <div class="empty">

                目前還沒有任何商品。

                <br><br>

                <a
                    href="{{ route('member.listings.create') }}"
                    class="button"
                >
                    建立第一筆商品
                </a>

            </div>

        @else

            <div class="table-wrap">

                <table>

                    <thead>

                    <tr>
                        <th>ID</th>
                        <th>商品</th>
                        <th>類型</th>
                        <th>狀況</th>
                        <th>價格</th>
                        <th>數量</th>
                        <th>地區</th>
                        <th>狀態</th>
                        <th>建立時間</th>
                    </tr>

                    </thead>


                    <tbody>

                    @foreach ($listings as $listing)

                        <tr>

                            <td>
                                {{ $listing->id }}
                            </td>


                            <td>

                                <div class="title">

                                    <a
                                        href="{{ route(
                                            'member.listings.show',
                                            ['uuid' => $listing->uuid]
                                        ) }}"
                                        style="
                                            color: inherit;
                                            text-decoration: none;
                                        "
                                    >
                                        {{ $listing->title }}
                                    </a>

                                </div>

                                <div class="uuid">
                                    {{ $listing->uuid }}
                                </div>

                            </td>


                            <td>
                                {{ __('listing.types.' . $listing->listing_type) }}
                            </td>


                            <td>
                                {{ $listing->item_condition ? __('listing.conditions.' . $listing->item_condition) : __('listing.not_applicable') }}
                            </td>


                            <td class="price">

                                {{ $listing->currency }}

                                {{ number_format(
                                    (float) $listing->price,
                                    2
                                ) }}

                            </td>


                            <td>
                                {{ number_format(
                                    $listing->quantity
                                ) }}
                            </td>


                            <td>

                                @if (
                                    $listing->city ||
                                    $listing->district
                                )

                                    {{ $listing->city }}

                                    {{ $listing->district }}

                                @else

                                    —

                                @endif

                            </td>


                            <td>

                                <span
                                    class="
                                        badge
                                        status-{{ __('listing.statuses.' . $listing->status) }}
                                    "
                                >
                                    {{ __('listing.statuses.' . $listing->status) }}
                                </span>

                            </td>


                            <td>

                                {{ optional(
                                    $listing->created_at
                                )->format('Y-m-d H:i') }}

                            </td>

                        </tr>

                    @endforeach

                    </tbody>

                </table>

            </div>

        @endif

    </div>


    @if ($listings->hasPages())

        <div class="footer">
            {{ $listings->links() }}
        </div>

    @endif

</div>

</body>
</html>
