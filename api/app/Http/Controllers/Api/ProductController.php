<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductIndexRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $productService,
    ) {}

    /**
     * 商品一覧 (カテゴリ絞り込み・商品名検索・ページネーション)
     */
    public function index(ProductIndexRequest $request): AnonymousResourceCollection
    {
        $products = $this->productService->paginate($request->validated());

        return ProductResource::collection($products);
    }

    /**
     * 商品詳細
     *
     * {product} はルートモデルバインディングにより自動で取得され、
     * 存在しない場合は 404 になる。
     */
    public function show(Product $product): ProductResource
    {
        return ProductResource::make($product->load('category'));
    }
}
