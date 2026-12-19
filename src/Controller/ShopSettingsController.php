<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Service\ShopSettingsService;

/**
 * 商店设置页：店铺信息、交易、支付、通知、评价售后与生鲜档案。
 */
#[Route('/shop/settings', name: 'shop/admin')]
#[AccessRule(admin: true)]
final class ShopSettingsController
{
    public function __construct(
        private readonly ShopSettingsService $settings,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[Route('', name: 'settings', methods: 'GET')]
    #[AccessRule('shop.products.manage')]
    public function indexAction()
    {
        return [
            '$view' => [
                'title' => __('sitekit-shop.lib.settings'),
                'name' => 'shop/admin/settings.php',
            ],
            '$data' => [
                'settings' => $this->settings->snapshot(),
                'paymentMethods' => ShopSettingsService::PAYMENT_METHODS,
                'deliveryMethods' => ShopSettingsService::DELIVERY_METHODS,
                'notificationKeys' => ShopSettingsService::NOTIFICATIONS,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, string>
     */
    #[Route('', name: 'settings/save', methods: 'POST')]
    #[AccessRule('shop.products.manage')]
    #[Request(['settings' => 'array'])]
    public function saveAction($settings = [])
    {
        try {
            $this->settings->save((array) $settings);
        } catch (\RuntimeException $error) {
            $this->abort->abort(400, $error->getMessage());
        }

        return ['message' => 'success'];
    }
}
