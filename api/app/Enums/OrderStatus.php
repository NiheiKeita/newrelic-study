<?php

namespace App\Enums;

/**
 * 注文ステータス
 *
 * 決済・配送機能は今回のスコープ外のため、注文登録時は常に Pending (受付済み) になる。
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '受付済み',
            self::Shipped => '発送済み',
            self::Cancelled => 'キャンセル',
        };
    }
}
