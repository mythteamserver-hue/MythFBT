<?php

namespace App\Http\Requests\Marketplace;

use App\Models\Listing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateListingDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web') !== null;
    }

    public function rules(): array
    {
        return [
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('is_active', true),
            ],

            'listing_type' => [
                'required',
                'string',
                Rule::in(Listing::TYPES),
            ],

            'item_condition' => [
                Rule::requiredIf(
                    in_array(
                        $this->input('listing_type'),
                        [
                            Listing::TYPE_SECOND_HAND,
                            Listing::TYPE_NEW,
                        ],
                        true
                    )
                ),
                'nullable',
                'string',
                Rule::in(Listing::CONDITIONS),
            ],

            'title' => [
                'required',
                'string',
                'max:150',
            ],

            'description' => [
                'nullable',
                'string',
                'max:50000',
            ],

            'price' => [
                'required',
                'numeric',
                'min:0',
                'max:9999999999.99',
            ],

            'currency' => [
                'nullable',
                'string',
                Rule::in([
                    'TWD',
                ]),
            ],

            'quantity' => [
                'required',
                'integer',
                'min:1',
                'max:999999',
            ],

            'is_negotiable' => [
                'nullable',
                'boolean',
            ],

            'city' => [
                'nullable',
                'string',
                'max:100',
            ],

            'district' => [
                'nullable',
                'string',
                'max:100',
            ],
        ];
    }
}
