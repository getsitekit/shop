<?php

declare(strict_types=1);

namespace Sitekit\Shop\UserCenter;

use Sitekit\Contracts\UserCenter\UserCenterSectionContract;

/**
 * 用户中心：我的售后。
 */
final class MyAfterSalesSection implements UserCenterSectionContract
{
    #[\Override]
    public function id(): string
    {
        return 'shop.after-sales';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.user_center.after_sales';
    }

    #[\Override]
    public function path(): string
    {
        return '/user/after-sales';
    }

    #[\Override]
    public function icon(): ?string
    {
        return 'message-square';
    }

    #[\Override]
    public function priority(): int
    {
        return 61;
    }

    #[\Override]
    public function ability(): ?string
    {
        return null;
    }
}
