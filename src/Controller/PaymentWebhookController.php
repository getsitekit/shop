<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Psr\Log\LoggerInterface;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Shop\Service\PaymentService;
use Symfony\Component\HttpFoundation\Request as HttpRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * 在线支付异步回调入口。
 *
 * 支付宝要求成功时返回纯文本 success；失败返回 fail 以便渠道重试。
 */
#[Route('/api/shop/webhook', name: 'shop/api')]
class PaymentWebhookController
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly HttpRequest $request,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param string $provider
     */
    #[Route('/{provider}', name: 'webhook', methods: 'POST')]
    #[Request(['csrf' => false])]
    public function handleAction($provider = '')
    {
        $payload = $this->request->request->all();

        if ($payload === []) {
            $decoded = json_decode($this->request->getContent(), true);

            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        try {
            $result = $this->payments->handleCallback((string) $provider, $payload);

            $this->logger->info('shop.payment.webhook', [
                'provider' => (string) $provider,
                'handled' => (bool) ($result['handled'] ?? false),
                'reason' => (string) ($result['reason'] ?? ''),
            ]);

            return new Response('success', 200);
        } catch (\Throwable $error) {
            $this->logger->warning('shop.payment.webhook_failed', [
                'provider' => (string) $provider,
                'error' => $error->getMessage(),
            ]);

            return new Response('fail', 400);
        }
    }
}
