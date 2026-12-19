<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Foundation\PathContract;

/**
 * 商店设置：读取当前配置快照，并把后台表单白名单写入站点 config.php。
 *
 * 扩展默认值仍在 extend.php；站点级覆盖写入 config.php 的 `shop` 键，
 * 由 ConfigModuleLoader 在启动时合并，所有服务无需改动即可生效。
 */
final class ShopSettingsService
{
    /** 可选支付方式。 */
    public const array PAYMENT_METHODS = ['online', 'bank_transfer', 'wechat_transfer', 'cod'];

    /** 可选配送方式。 */
    public const array DELIVERY_METHODS = ['shipping', 'local_delivery'];

    /** 可在后台开关的通知项。 */
    public const array NOTIFICATIONS = [
        'admin_new_order',
        'customer_paid',
        'customer_shipped',
        'customer_refunded',
        'admin_new_review',
        'customer_review_moderated',
        'customer_review_replied',
        'admin_new_invoice',
        'customer_invoice_issued',
        'customer_invoice_rejected',
        'admin_new_after_sale',
        'customer_after_sale_replied',
        'admin_after_sale_replied',
        'customer_after_sale_updated',
    ];

    public function __construct(
        private readonly ModuleConfigContract $config,
        private readonly PathContract $path
    ) {
    }

    /**
     * 当前设置快照（金额单位分）。
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $config = $this->config->for('shop');

        $notifications = [];

        foreach (self::NOTIFICATIONS as $key) {
            $notifications[$key] = (bool) $config->get('notifications.'.$key, true);
        }

        return [
            'store' => [
                'name' => (string) $config->get('store.name', ''),
                'phone' => (string) $config->get('store.phone', ''),
                'email' => (string) $config->get('store.email', ''),
            ],
            'currency' => (string) $config->get('currency', 'CNY'),
            'checkout' => [
                'require_login' => (bool) $config->get('checkout.require_login', true),
                'shipping_fee' => (int) $config->get('checkout.shipping_fee', 0),
                'free_shipping_threshold' => (int) $config->get('checkout.free_shipping_threshold', 0),
                'payment_timeout' => (int) $config->get('checkout.payment_timeout', 30),
                'payment_methods' => array_values(array_filter((array) $config->get('checkout.payment_methods', self::PAYMENT_METHODS))),
                'delivery_methods' => array_values(array_filter((array) $config->get('checkout.delivery_methods', self::DELIVERY_METHODS))),
            ],
            'payment' => [
                'online' => [
                    'enabled' => (bool) $config->get('payment.online.enabled', true),
                    'provider' => (string) $config->get('payment.online.provider', 'alipay'),
                    'alipay' => [
                        'app_id' => (string) $config->get('payment.online.alipay.app_id', ''),
                        'private_key' => (string) $config->get('payment.online.alipay.private_key', ''),
                        'public_key' => (string) $config->get('payment.online.alipay.public_key', ''),
                        'gateway' => (string) $config->get('payment.online.alipay.gateway', 'https://openapi.alipay.com/gateway.do'),
                        'notify_url' => (string) $config->get('payment.online.alipay.notify_url', ''),
                        'return_url' => (string) $config->get('payment.online.alipay.return_url', ''),
                        'timeout_express' => (string) $config->get('payment.online.alipay.timeout_express', '30m'),
                    ],
                    'test' => [
                        'enabled' => (bool) $config->get('payment.online.test.enabled', false),
                    ],
                ],
            ],
            'notifications' => $notifications,
            'review' => [
                'pending' => (bool) $config->get('review.pending', true),
            ],
            'after_sale' => [
                'apply_days' => (int) $config->get('after_sale.apply_days', 30),
            ],
            'profile' => [
                'weight_pricing' => (bool) $config->get('profile.weight_pricing', true),
                'daily_stock' => (bool) $config->get('profile.daily_stock', true),
                'delivery_slots' => (bool) $config->get('profile.delivery_slots', true),
                'weight_adjustment' => (bool) $config->get('profile.weight_adjustment', true),
                'cold_chain_note' => (bool) $config->get('profile.cold_chain_note', true),
            ],
        ];
    }

    /**
     * 白名单保存：只接受已知字段，避免表单写入任意配置。
     *
     * @param array<string, mixed> $input
     */
    public function save(array $input): void
    {
        $data = $this->normalize($input);

        if ($data === []) {
            return;
        }

        $file = (string) $this->path->get('config.file');

        if ($file === '' || !is_file($file)) {
            throw new \RuntimeException(__('sitekit-shop.lib.settings_file_missing'));
        }

        $config = (array) include $file;
        $config['shop'] = array_replace_recursive((array) ($config['shop'] ?? []), $data);

        if (file_put_contents($file, '<?php return '.var_export($config, true).';') === false) {
            throw new \RuntimeException(__('sitekit-shop.lib.settings_save_failed'));
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function normalize(array $input): array
    {
        $data = [];

        if (isset($input['store']) && is_array($input['store'])) {
            $data['store'] = [
                'name' => trim((string) ($input['store']['name'] ?? '')),
                'phone' => trim((string) ($input['store']['phone'] ?? '')),
                'email' => trim((string) ($input['store']['email'] ?? '')),
            ];
        }

        if (array_key_exists('currency', $input)) {
            $currency = strtoupper(trim((string) $input['currency']));
            $data['currency'] = $currency !== '' ? $currency : 'CNY';
        }

        if (isset($input['checkout']) && is_array($input['checkout'])) {
            $checkout = $input['checkout'];
            $paymentMethods = $this->allowedList((array) ($checkout['payment_methods'] ?? []), self::PAYMENT_METHODS);
            $deliveryMethods = $this->allowedList((array) ($checkout['delivery_methods'] ?? []), self::DELIVERY_METHODS);

            $data['checkout'] = [
                'require_login' => (bool) ($checkout['require_login'] ?? true),
                'shipping_fee' => $this->money($checkout['shipping_fee'] ?? 0),
                'free_shipping_threshold' => $this->money($checkout['free_shipping_threshold'] ?? 0),
                'payment_timeout' => max(1, (int) ($checkout['payment_timeout'] ?? 30)),
                'payment_methods' => $paymentMethods !== [] ? $paymentMethods : self::PAYMENT_METHODS,
                'delivery_methods' => $deliveryMethods !== [] ? $deliveryMethods : self::DELIVERY_METHODS,
            ];
        }

        if (isset($input['payment']['online']) && is_array($input['payment']['online'])) {
            $online = $input['payment']['online'];
            $alipay = is_array($online['alipay'] ?? null) ? $online['alipay'] : [];
            $provider = (string) ($online['provider'] ?? 'alipay');

            $data['payment'] = [
                'online' => [
                    'enabled' => (bool) ($online['enabled'] ?? true),
                    'provider' => in_array($provider, ['alipay', 'test'], true) ? $provider : 'alipay',
                    'alipay' => [
                        'app_id' => trim((string) ($alipay['app_id'] ?? '')),
                        'private_key' => trim((string) ($alipay['private_key'] ?? '')),
                        'public_key' => trim((string) ($alipay['public_key'] ?? '')),
                        'gateway' => trim((string) ($alipay['gateway'] ?? '')) ?: 'https://openapi.alipay.com/gateway.do',
                        'notify_url' => trim((string) ($alipay['notify_url'] ?? '')),
                        'return_url' => trim((string) ($alipay['return_url'] ?? '')),
                        'timeout_express' => trim((string) ($alipay['timeout_express'] ?? '')) ?: '30m',
                    ],
                    'test' => [
                        'enabled' => (bool) ($online['test']['enabled'] ?? false),
                    ],
                ],
            ];
        }

        if (isset($input['notifications']) && is_array($input['notifications'])) {
            $notifications = [];

            foreach (self::NOTIFICATIONS as $key) {
                $notifications[$key] = (bool) ($input['notifications'][$key] ?? false);
            }

            $data['notifications'] = $notifications;
        }

        if (isset($input['review']) && is_array($input['review'])) {
            $data['review'] = ['pending' => (bool) ($input['review']['pending'] ?? true)];
        }

        if (isset($input['after_sale']) && is_array($input['after_sale'])) {
            $data['after_sale'] = ['apply_days' => max(0, (int) ($input['after_sale']['apply_days'] ?? 30))];
        }

        if (isset($input['profile']) && is_array($input['profile'])) {
            $data['profile'] = [
                'weight_pricing' => (bool) ($input['profile']['weight_pricing'] ?? false),
                'daily_stock' => (bool) ($input['profile']['daily_stock'] ?? false),
                'delivery_slots' => (bool) ($input['profile']['delivery_slots'] ?? false),
                'weight_adjustment' => (bool) ($input['profile']['weight_adjustment'] ?? false),
                'cold_chain_note' => (bool) ($input['profile']['cold_chain_note'] ?? false),
            ];
        }

        return $data;
    }

    /**
     * 元转分。
     */
    private function money(mixed $value): int
    {
        return max(0, (int) round(((float) $value) * 100));
    }

    /**
     * @param array<int, mixed> $values
     * @param array<int, string> $allowed
     * @return array<int, string>
     */
    private function allowedList(array $values, array $allowed): array
    {
        return array_values(array_intersect($allowed, array_map('strval', $values)));
    }
}
