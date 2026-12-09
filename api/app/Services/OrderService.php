<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class OrderService
{
    /**
     * 注文一覧を取得する (新しい順)
     *
     * @return LengthAwarePaginator<int, Order>
     */
    public function paginate(int $perPage = 20): LengthAwarePaginator
    {
        return Order::query()
            ->withCount('items')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * 注文詳細用に明細と商品を読み込む
     */
    public function loadDetail(Order $order): Order
    {
        return $order->load('items.product.category');
    }

    /**
     * 注文を登録する
     *
     * 1. 商品を取得 (行ロック)
     * 2. 在庫数を確認
     * 3. 注文・注文明細を作成
     * 4. 在庫数を更新
     * 5. 合計金額を計算
     *
     * すべてを 1 つのトランザクションで実行し、途中で失敗した場合はすべてロールバックする。
     *
     * @param  list<array{product_id: int, quantity: int}>  $items
     *
     * @throws InsufficientStockException 在庫が不足している場合
     */
    public function create(array $items): Order
    {
        // [product_id => quantity] の形に変換 (同じ商品の重複指定は FormRequest で弾いている)
        $quantities = collect($items)
            ->mapWithKeys(fn (array $item) => [(int) $item['product_id'] => (int) $item['quantity']])
            ->sortKeys();

        $context = [
            'product_ids' => $quantities->keys()->all(),
            'item_count' => $quantities->count(),
            'total_quantity' => $quantities->sum(),
        ];

        Log::info('注文処理を開始しました', $context);

        try {
            $order = DB::transaction(function () use ($quantities) {
                // 排他制御: SELECT ... FOR UPDATE で対象商品の行をロックする。
                // 同時に同じ商品の注文が来ても、先にロックを取った処理が終わるまで待たされるため
                // 在庫数の確認と更新の間に他の処理が割り込めず、在庫がマイナスにならない。
                // ID 順にロックを取ることでデッドロックを起こしにくくしている。
                $products = Product::query()
                    ->whereIn('id', $quantities->keys())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                // バリデーション後に商品が削除された場合に備えて確認する
                if ($products->count() !== $quantities->count()) {
                    throw ValidationException::withMessages([
                        'items' => '存在しない商品が含まれています。',
                    ]);
                }

                $this->ensureStockIsAvailable($products, $quantities);

                // 合計金額はクライアントから受け取らず、サーバー側の商品価格から計算する
                $totalPrice = $quantities->sum(
                    fn (int $quantity, int $productId) => $products[$productId]->price * $quantity,
                );

                $order = Order::create([
                    'status' => OrderStatus::Pending,
                    'total_price' => $totalPrice,
                ]);

                foreach ($quantities as $productId => $quantity) {
                    $product = $products[$productId];

                    $order->items()->create([
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        // 注文時点の価格を保存しておく
                        'unit_price' => $product->price,
                    ]);

                    $product->decrement('stock', $quantity);
                }

                return $order;
            });
        } catch (InsufficientStockException|ValidationException $e) {
            // 想定内のエラーはそのまま返す (在庫不足のログは ensureStockIsAvailable 内で出力済み)
            throw $e;
        } catch (Throwable $e) {
            Log::error('注文処理に失敗しました', [
                ...$context,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        Log::info('注文処理が完了しました', [
            ...$context,
            'order_id' => $order->id,
            'total_price' => $order->total_price,
        ]);

        return $this->loadDetail($order);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, int>  $quantities
     *
     * @throws InsufficientStockException
     */
    private function ensureStockIsAvailable(Collection $products, Collection $quantities): void
    {
        $shortages = $quantities
            ->filter(fn (int $quantity, int $productId) => $products[$productId]->stock < $quantity)
            ->map(fn (int $quantity, int $productId) => [
                'product_id' => $productId,
                'requested' => $quantity,
                'available' => $products[$productId]->stock,
            ])
            ->values()
            ->all();

        if ($shortages === []) {
            return;
        }

        Log::warning('在庫不足のため注文できませんでした', ['shortages' => $shortages]);

        throw new InsufficientStockException($shortages);
    }
}
