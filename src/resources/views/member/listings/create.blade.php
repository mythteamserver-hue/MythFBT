<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>建立商品草稿｜B2BMarket</title>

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
            width: min(920px, calc(100% - 32px));
            margin: 40px auto;
        }

        .card {
            background: #ffffff;
            color: #111827;
            border-radius: 18px;
            padding: 28px;
        }

        h1 {
            margin-top: 0;
        }

        .subtitle {
            color: #64748b;
            margin-bottom: 24px;
        }

        .grid {
            display: grid;
            grid-template-columns:
                repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .full {
            grid-column: 1 / -1;
        }

        label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font: inherit;
        }

        textarea {
            min-height: 150px;
            resize: vertical;
        }

        .checkbox {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .checkbox input {
            width: auto;
        }

        .actions {
            margin-top: 24px;
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        button,
        .button-link {
            border: 0;
            border-radius: 10px;
            padding: 11px 18px;
            font: inherit;
            cursor: pointer;
            text-decoration: none;
        }

        button {
            background: #2563eb;
            color: white;
        }

        .button-link {
            background: #e2e8f0;
            color: #111827;
        }

        .success {
            background: #dcfce7;
            color: #166534;
            padding: 12px 14px;
            border-radius: 10px;
            margin-bottom: 18px;
        }

        .errors {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px 18px;
            border-radius: 10px;
            margin-bottom: 18px;
        }

        @media (max-width: 700px) {
            .grid {
                grid-template-columns: 1fr;
            }

            .full {
                grid-column: auto;
            }

            .card {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<div class="page">

    <div class="card">

        <h1>建立商品草稿</h1>

        <div class="subtitle">
            B2BMarket Marketplace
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


        @if ($errors->any())

            <div class="errors">

                <strong>資料驗證失敗：</strong>

                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>

            </div>

        @endif


        <form
            method="POST"
            action="{{ route('member.listings.store') }}"
        >

            @csrf


            <div class="grid">


                <div>

                    <label for="listing_type">
                        商品類型
                    </label>

                    <select
                        id="listing_type"
                        name="listing_type"
                        required
                    >

                        <option value="">
                            請選擇
                        </option>

                        @foreach ($listingTypes as $type)

                            <option
                                value="{{ $type }}"
                                @selected(
                                    old('listing_type')
                                    === $type
                                )
                            >
                                {{ __('listing.types.' . $type) }}
                            </option>

                        @endforeach

                    </select>

                </div>


                <div>

                    <label for="item_condition">
                        商品狀況
                    </label>

                    <select
                        id="item_condition"
                        name="item_condition"
                    >

                        <option value="">
                            不適用 / 請選擇
                        </option>

                        @foreach ($conditions as $condition)

                            <option
                                value="{{ $condition }}"
                                @selected(
                                    old('item_condition')
                                    === $condition
                                )
                            >
                                {{ __('listing.conditions.' . $condition) }}
                            </option>

                        @endforeach

                    </select>

                </div>


                <div class="full">

                    <label for="category_id">
                        商品分類
                    </label>

                    <select
                        id="category_id"
                        name="category_id"
                    >

                        <option value="">
                            尚未分類
                        </option>

                        @foreach ($categories as $category)

                            <option
                                value="{{ $category->id }}"
                                @selected(
                                    (string) old('category_id')
                                    === (string) $category->id
                                )
                            >
                                {{ $category->name }}
                            </option>

                        @endforeach

                    </select>

                </div>


                <div class="full">

                    <label for="title">
                        商品標題
                    </label>

                    <input
                        id="title"
                        name="title"
                        type="text"
                        maxlength="150"
                        required
                        value="{{ old('title') }}"
                    >

                </div>


                <div class="full">

                    <label for="description">
                        商品描述
                    </label>

                    <textarea
                        id="description"
                        name="description"
                    >{{ old('description') }}</textarea>

                </div>


                <div>

                    <label for="price">
                        售價
                    </label>

                    <input
                        id="price"
                        name="price"
                        type="number"
                        min="0"
                        step="0.01"
                        required
                        value="{{ old('price', 0) }}"
                    >

                </div>


                <div>

                    <label for="quantity">
                        數量
                    </label>

                    <input
                        id="quantity"
                        name="quantity"
                        type="number"
                        min="1"
                        required
                        value="{{ old('quantity', 1) }}"
                    >

                </div>


                <div>

                    <label for="city">
                        城市
                    </label>

                    <input
                        id="city"
                        name="city"
                        type="text"
                        maxlength="100"
                        value="{{ old('city') }}"
                    >

                </div>


                <div>

                    <label for="district">
                        區域
                    </label>

                    <input
                        id="district"
                        name="district"
                        type="text"
                        maxlength="100"
                        value="{{ old('district') }}"
                    >

                </div>


                <div class="full">

                    <label class="checkbox">

                        <input
                            type="checkbox"
                            name="is_negotiable"
                            value="1"
                            @checked(old('is_negotiable'))
                        >

                        可議價

                    </label>

                </div>


            </div>


            <div class="actions">

                <button type="submit">
                    儲存草稿
                </button>

                <a
                    href="{{ route('member.dashboard') }}"
                    class="button-link"
                >
                    返回會員中心
                </a>

            </div>


        </form>

    </div>

</div>

</body>
</html>
