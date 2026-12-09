<?php

/*
| バリデーションメッセージ (日本語)
|
| このアプリで使用しているルールのみ定義している。
| 定義が無いルールは fallback_locale (en) のメッセージが使われる。
*/

return [
    'array' => ':attributeは配列で指定してください。',
    'distinct' => ':attributeに重複した値があります。',
    'exists' => '指定された:attributeは存在しません。',
    'integer' => ':attributeは整数で指定してください。',
    'max' => [
        'array' => ':attributeは:max件以下で指定してください。',
        'numeric' => ':attributeは:max以下で指定してください。',
        'string' => ':attributeは:max文字以下で指定してください。',
    ],
    'min' => [
        'array' => ':attributeは:min件以上指定してください。',
        'numeric' => ':attributeは:min以上で指定してください。',
        'string' => ':attributeは:min文字以上で指定してください。',
    ],
    'required' => ':attributeは必須です。',
    'string' => ':attributeは文字列で指定してください。',

    'attributes' => [],
];
