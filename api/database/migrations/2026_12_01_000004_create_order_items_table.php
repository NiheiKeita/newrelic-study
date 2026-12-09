<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            // 注文を削除したら明細も削除する
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // 注文実績のある商品は削除できないようにする
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            // 注文時点の単価 (商品価格が後から変わっても注文金額が変わらないようにする)
            $table->unsignedInteger('unit_price');
            $table->timestamps();

            // 1つの注文に同じ商品の明細が重複しないようにする
            $table->unique(['order_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
