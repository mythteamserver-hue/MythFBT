<!DOCTYPE html>
<html lang="zh-Hant">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>編輯商品｜B2BMarket</title>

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
                920px,
                calc(100% - 32px)
            );

            margin: 40px auto;
        }

        .card {
            background: white;
            color: #111827;

            border-radius: 18px;
            padding: 28px;
        }

        h1 {
            margin-top: 0;
        }

        .subtitle {
            color: #64748b;
            margin-bottom: 22px;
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
            min-height: 160px;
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

        .errors {
            background: #fee2e2;
            color: #991b1b;

            padding: 12px 18px;
            border-radius: 10px;

            margin-bottom: 18px;
        }

        .actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;

            margin-top: 24px;
        }

        button,
        .button {
            border: 0;
            border-radius: 10px;

            padding: 11px 18px;

            font: inherit;
            text-decoration: none;

            cursor: pointer;
        }

        button {
            background: #2563eb;
            color: white;
        }

        .button {
            background: #e2e8f0;
            color: #111827;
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

        <h1>
            編輯商品
        </h1>

        <div class="subtitle">

            UUID：
            {{ $listing->uuid }}

            <br>

            目前狀態：
            {{ __('listing.statuses.' . $listing->status) }}

        </div>


        @if ($errors->any())

            <div class="errors">

                <strong>
                    資料驗證失敗：
                </strong>

                <ul>

                    @foreach ($errors->all() as $error)

                        <li>
                            {{ $error }}
                        </li>

                    @endforeach

                </ul>

            </div>

        @endif


        <form
            method="POST"
            action="{{ route(
                'member.listings.update',
                [
                    'uuid' => $listing->uuid,
                ]
            ) }}"
        >

            @csrf
            @method('PATCH')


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

                        @foreach ($listingTypes as $type)

                            <option
                                value="{{ $type }}"
                                @selected(
                                    old(
                                        'listing_type',
                                        $listing->listing_type
                                    ) === $type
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
                            不適用
                        </option>

                        @foreach ($conditions as $condition)

                            <option
                                value="{{ $condition }}"
                                @selected(
                                    old(
                                        'item_condition',
                                        $listing->item_condition
                                    ) === $condition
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
                                    (string) old(
                                        'category_id',
                                        $listing->category_id
                                    )
                                    ===
                                    (string) $category->id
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
                        value="{{ old(
                            'title',
                            $listing->title
                        ) }}"
                    >

                </div>


                <div class="full">

                    <label for="description">
                        商品描述
                    </label>

                    <textarea
                        id="description"
                        name="description"
                    >{{ old(
                        'description',
                        $listing->description
                    ) }}</textarea>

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
                        value="{{ old(
                            'price',
                            $listing->price
                        ) }}"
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
                        max="999999"
                        required
                        value="{{ old(
                            'quantity',
                            $listing->quantity
                        ) }}"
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
                        value="{{ old(
                            'city',
                            $listing->city
                        ) }}"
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
                        value="{{ old(
                            'district',
                            $listing->district
                        ) }}"
                    >

                </div>


                <div class="full">

                    <label class="checkbox">

                        <input
                            type="checkbox"
                            name="is_negotiable"
                            value="1"
                            @checked(
                                old(
                                    'is_negotiable',
                                    $listing->is_negotiable
                                )
                            )
                        >

                        可議價

                    </label>

                </div>


            </div>


            <div class="actions">

                <button type="submit">
                    儲存修改
                </button>

                <a
                    href="{{ route(
                        'member.listings.show',
                        [
                            'uuid' =>
                                $listing->uuid,
                        ]
                    ) }}"
                    class="button"
                >
                    取消
                </a>

            </div>


        </form>

    </div>

</div>

</body>
</html>
