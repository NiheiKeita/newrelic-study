<?php

namespace App\Listeners;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * /up (ヘルスチェック) 実行時に MySQL と Redis への接続を確認する
 *
 * 例外が発生すると /up は 500 を返すため、
 * 依存サービスに接続できない状態を検知できる。
 */
class CheckDependenciesHealth
{
    public function handle(DiagnosingHealth $event): void
    {
        DB::connection()->select('select 1');
        Redis::connection()->ping();
    }
}
