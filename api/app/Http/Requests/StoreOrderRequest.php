<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 金額 (price / total_price) はクライアントから受け取らない。
     * ここで定義していない項目は validated() に含まれないため、送られてきても無視される。
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*' => ['required', 'array:product_id,quantity'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'items' => '注文商品',
            'items.*' => '注文商品',
            'items.*.product_id' => '商品ID',
            'items.*.quantity' => '数量',
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.product_id.distinct' => '同じ商品が重複しています。数量でまとめて指定してください。',
        ];
    }
}
