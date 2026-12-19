<?php

declare(strict_types=1);

namespace Sitekit\Shop\UserCenter;

use Sitekit\Contracts\UserCenter\UserCenterSectionContract;

/**
 * 用户中心：我的订单。
 */
final class MyOrdersSection implements UserCenterSectionContract
{
    #[\Override]
    public function id(): string
    {
        return 'shop.orders';
    }

    #[\Override]
    public function label(): string
    {
        return 'sitekit-shop.user_center.my_orders';
    }

    #[\Override]
    public function path(): string
    {
        return '/user/orders';
    }

    #[\Override]
    public function icon(): ?string
    {
        return 'file-text';
    }

    #[\Override]
    public function priority(): int
    {
        return 60;
    }

    #[\Override]
    public function ability(): ?string
    {
        return null;
    }
}
