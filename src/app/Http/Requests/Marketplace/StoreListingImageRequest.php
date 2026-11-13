<?php

namespace App\Http\Requests\Marketplace;

use Illuminate\Foundation\Http\FormRequest;

class StoreListingImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web') !== null;
    }

    public function rules(): array
    {
        return [
            'image' => [
                'bail',
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:10240',
                'dimensions:min_width=1,min_height=1,max_width=8000,max_height=8000',
            ],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required' => '請選擇要上傳的商品圖片。',
            'image.file' => '上傳失敗，請選擇有效的圖片檔案。',
            'image.image' => '上傳檔案必須是有效圖片。',
            'image.mimes' => '圖片格式僅支援 JPG、PNG、WebP。',
            'image.mimetypes' => '圖片格式僅支援 JPG、PNG、WebP。',
            'image.max' => '單張圖片不可超過 10 MB。',
            'image.dimensions' => '圖片尺寸不可超過 8000 × 8000 像素。',
            'image.uploaded' => '圖片上傳失敗。請確認單張圖片未超過 10 MB。',
            'alt_text.max' => '圖片說明不可超過 255 個字元。',
        ];
    }
}
