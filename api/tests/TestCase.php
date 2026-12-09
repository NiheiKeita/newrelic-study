<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * RefreshDatabase などのトレイトが実行される直前に、接続先 DB を確認する
     *
     * 設定ミスで開発用 DB に対してテストが実行され、データが消えてしまうことを防ぐ。
     */
    protected function setUpTraits()
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (! str_ends_with($database, '_testing')) {
            throw new RuntimeException("テスト用ではない DB ({$database}) に接続しようとしたため中断しました。");
        }

        return parent::setUpTraits();
    }
}
