<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            // 値は App\Enums\OrderStatus で管理する
            $table->string('status', 20)->index();
            // サーバー側で計算した合計金額 (日本円)
            $table->unsignedInteger('total_price');
            $table->timestamps();

            // 注文一覧を新しい順に並べるためのインデックス
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
