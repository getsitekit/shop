<?php

declare(strict_types=1);

namespace Sitekit\Shop\Model;

/**
 * 常用物流公司字典：后台发货时下拉选择并校验，避免手工输入笔误。
 */
final class Courier
{
    /** @var list<string> */
    public const array COMPANIES = [
        '顺丰速运',
        '京东物流',
        '圆通速递',
        '中通快递',
        '申通快递',
        '韵达快递',
        '极兔速递',
        '德邦快递',
        '邮政快递包裹',
        'EMS',
    ];

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return self::COMPANIES;
    }

    public static function isValid(string $name): bool
    {
        return in_array($name, self::COMPANIES, true);
    }
}
