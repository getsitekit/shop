<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\Contracts\Extension\ModuleConfigContract;

/**
 * 价格服务：小计、运费、优惠与应付总额一律服务端计算，金额单位分。
 */
class PricingService
{
    public function __construct(private readonly ModuleConfigContract $config)
    {
    }

    /**
     * @return array<string, int|string>
     */
    public function quote(int $subtotal, string $deliveryMethod = 'shipping', int $discount = 0, int $adjustment = 0): array
    {
        $config = $this->config->for('shop');
        $shippingFee = max(0, (int) $config->get('checkout.shipping_fee', 0));
        $threshold = max(0, (int) $config->get('checkout.free_shipping_threshold', 0));

        // 自提、数字发货、服务履约均无物流，不计运费。
        if (!in_array($deliveryMethod, ['shipping', 'local_delivery'], true) || ($threshold > 0 && $subtotal >= $threshold)) {
            $shippingFee = 0;
        }

        $discount = max(0, $discount);
        $adjustment = $adjustment;
        $total = max(0, $subtotal + $shippingFee - $discount + $adjustment);

        return [
            'currency' => (string) $config->get('currency', 'CNY'),
            'subtotal' => $subtotal,
            'shipping_fee' => $shippingFee,
            'discount' => $discount,
            'adjustment' => $adjustment,
            'total' => $total,
            'free_shipping_threshold' => $threshold,
        ];
    }
}
