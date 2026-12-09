<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            // 商品が登録されているカテゴリは削除できないようにする
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('description');
            // 金額は日本円 (整数) で管理する
            $table->unsignedInteger('price');
            // 在庫数はマイナスにならないよう UNSIGNED にする
            $table->unsignedInteger('stock')->default(0);
            $table->timestamps();

            // 商品名検索用 (前方一致検索で利用される。部分一致では使われない点は docs/database.md 参照)
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
