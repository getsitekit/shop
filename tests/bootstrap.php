<?php

// 扩展仓库自测：SITEKIT_ROOT 指向内核 checkout；在 extensions/ 内运行时回退到仓库根。
$root = getenv('SITEKIT_ROOT');

if ($root === false || $root === '') {
    $root = dirname(__DIR__, 3);
}

require $root.'/vendor/autoload.php';

// 单元测试不启动内核翻译器：提供最小可用的全局 __()，返回带参数替换的原文。
if (!function_exists('__')) {
    function __($id, array $parameters = [], $domain = null, $locale = null): string
    {
        foreach ($parameters as $key => $value) {
            $id = str_replace((string) $key, (string) $value, (string) $id);
        }

        return (string) $id;
    }
}