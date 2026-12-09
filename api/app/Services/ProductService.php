<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ProductService
{
    /**
     * 商品一覧を取得する
     *
     * @param  array{category_id?: int|null, keyword?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return Product::query()
            // Eager Loading: カテゴリをまとめて取得し N+1 問題を防ぐ
            // (New Relic で N+1 を検証する際はこの行を外して比較する)
            ->with('category')
            ->when(
                $filters['category_id'] ?? null,
                fn ($query, $categoryId) => $query->where('category_id', $categoryId),
            )
            ->when(
                $filters['keyword'] ?? null,
                fn ($query, $keyword) => $query->where('name', 'like', '%'.$this->escapeLike($keyword).'%'),
            )
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();
    }

    /**
     * LIKE 検索で % や _ がワイルドカードとして解釈されないようにエスケープする
     */
    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
