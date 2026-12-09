<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/*
| MySQL と Redis への接続を確認する (make check / make init から実行)
*/
Artisan::command('app:check-connections', function () {
    $mysqlVersion = DB::scalar('select version()');
    $this->info(sprintf('MySQL : OK (version %s, database %s)', $mysqlVersion, DB::getDatabaseName()));

    $redis = Redis::connection();
    $redis->set('connection-check', now()->toIso8601String(), 'EX', 60);
    $redisVersion = $redis->info('server')['redis_version'] ?? 'unknown';
    $this->info(sprintf('Redis : OK (version %s, connection-check=%s)', $redisVersion, $redis->get('connection-check')));
})->purpose('MySQL と Redis への接続を確認する');
