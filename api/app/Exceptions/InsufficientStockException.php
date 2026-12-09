<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * 在庫不足で注文できない場合の例外
 *
 * render() を定義しているため、Controller で catch しなくても
 * 409 Conflict の JSON レスポンスに変換される。
 */
class InsufficientStockException extends RuntimeException
{
    /**
     * @param  list<array{product_id: int, requested: int, available: int}>  $shortages
     */
    public function __construct(public readonly array $shortages)
    {
        parent::__construct('在庫が不足している商品があります。');
    }

    /**
     * 想定内のエラーなので、Laravel の例外ログ (report) には出さない
     * (在庫不足のログは OrderService で warning として出力している)
     */
    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => [
                'items' => collect($this->shortages)->map(fn (array $shortage) => sprintf(
                    '商品ID %d の在庫が不足しています (注文数: %d, 在庫数: %d)',
                    $shortage['product_id'],
                    $shortage['requested'],
                    $shortage['available'],
                ))->all(),
            ],
            'shortages' => $this->shortages,
        ], JsonResponse::HTTP_CONFLICT);
    }
}
