<?php

declare(strict_types=1);

namespace Sitekit\Shop\Payment;

use Sitekit\Contracts\Extension\ModuleConfigContract;
use Sitekit\Contracts\Http\UrlGeneratorContract;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Repository\PaymentRepository;

/**
 * 支付宝电脑网站支付（alipay.trade.page.pay）。
 *
 * 配置项位于商店设置的 payment.online.alipay：
 * app_id、private_key（应用私钥）、public_key（支付宝公钥）、gateway。
 */
final class AlipayProvider implements PaymentProviderContract
{
    public function __construct(
        private readonly PaymentRepository $payments,
        private readonly ModuleConfigContract $config,
        private readonly UrlGeneratorContract $url
    ) {
    }

    public function name(): string
    {
        return Payment::PROVIDER_ALIPAY;
    }

    public function supports(string $method): bool
    {
        return $method === Payment::METHOD_ONLINE;
    }

    public function create(Order $order): Payment
    {
        if ($payment = $this->payments->findPendingByOrder((int) $order->id)) {
            return $payment;
        }

        if ($payment = $this->payments->findConfirmedByOrder((int) $order->id)) {
            return $payment;
        }

        /** @var Payment $payment */
        $payment = $this->payments->create([
            'order_id' => (int) $order->id,
            'provider' => Payment::PROVIDER_ALIPAY,
            'method' => Payment::METHOD_ONLINE,
            'status' => Payment::STATUS_PENDING,
            'amount' => max(0, $order->outstandingAmount()),
            'transaction_no' => '',
            'voucher_id' => 0,
            'note' => '',
        ]);

        $this->payments->save($payment);

        return $payment;
    }

    public function paymentUrl(Order $order, Payment $payment): string
    {
        $settings = $this->settings();
        $appId = trim((string) ($settings['app_id'] ?? ''));
        $privateKey = trim((string) ($settings['private_key'] ?? ''));

        if ($appId === '' || $privateKey === '') {
            throw new \RuntimeException(__('sitekit-shop.lib.alipay_not_configured'));
        }

        $params = [
            'app_id' => $appId,
            'method' => 'alipay.trade.page.pay',
            'format' => 'JSON',
            'charset' => 'utf-8',
            'sign_type' => 'RSA2',
            'timestamp' => (new \DateTime('now', new \DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s'),
            'version' => '1.0',
            'notify_url' => $this->notifyUrl($settings),
            'return_url' => $this->returnUrl($order, $settings),
            'biz_content' => json_encode([
                'out_trade_no' => (string) $order->order_no,
                'product_code' => 'FAST_INSTANT_TRADE_PAY',
                'total_amount' => number_format(max(0, $order->outstandingAmount()) / 100, 2, '.', ''),
                'subject' => mb_substr((string) $order->order_no, 0, 120),
                'timeout_express' => (string) ($settings['timeout_express'] ?? '30m'),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];

        $params['sign'] = $this->sign($this->signContent($params), $privateKey);

        $gateway = rtrim((string) ($settings['gateway'] ?? 'https://openapi.alipay.com/gateway.do'), '?');

        return $gateway.'?'.http_build_query($params);
    }

    public function handleCallback(array $payload): array
    {
        $settings = $this->settings();
        $publicKey = trim((string) ($settings['public_key'] ?? ''));

        if ($publicKey === '') {
            throw new \RuntimeException(__('sitekit-shop.lib.alipay_not_configured'));
        }

        $sign = (string) ($payload['sign'] ?? '');

        if ($sign === '' || !$this->verify($this->signContent($payload), $sign, $publicKey)) {
            throw new \RuntimeException(__('sitekit-shop.lib.alipay_invalid_signature'));
        }

        $appId = trim((string) ($settings['app_id'] ?? ''));

        if ($appId !== '' && (string) ($payload['app_id'] ?? '') !== $appId) {
            throw new \RuntimeException(__('sitekit-shop.lib.alipay_app_mismatch'));
        }

        $orderNo = trim((string) ($payload['out_trade_no'] ?? ''));
        $status = (string) ($payload['trade_status'] ?? '');

        if (!in_array($status, ['TRADE_SUCCESS', 'TRADE_FINISHED'], true)) {
            return [
                'paid' => false,
                'order_no' => $orderNo,
                'transaction_no' => (string) ($payload['trade_no'] ?? ''),
                'amount' => 0,
                'paid_at' => '',
            ];
        }

        return [
            'paid' => true,
            'order_no' => $orderNo,
            'transaction_no' => (string) ($payload['trade_no'] ?? ''),
            'amount' => (int) round(((float) ($payload['total_amount'] ?? 0)) * 100),
            'paid_at' => (string) ($payload['gmt_payment'] ?? ''),
        ];
    }

    public function refund(Order $order, int $amount, array $options = []): array
    {
        $settings = $this->settings();
        $appId = trim((string) ($settings['app_id'] ?? ''));
        $privateKey = trim((string) ($settings['private_key'] ?? ''));

        if ($appId === '' || $privateKey === '') {
            throw new \RuntimeException(__('sitekit-shop.lib.alipay_not_configured'));
        }

        $params = [
            'app_id' => $appId,
            'method' => 'alipay.trade.refund',
            'format' => 'JSON',
            'charset' => 'utf-8',
            'sign_type' => 'RSA2',
            'timestamp' => (new \DateTime('now', new \DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s'),
            'version' => '1.0',
            'biz_content' => json_encode([
                'out_trade_no' => (string) $order->order_no,
                'refund_amount' => number_format(max(0, $amount) / 100, 2, '.', ''),
                'out_request_no' => (string) ($options['refund_no'] ?? ''),
                'refund_reason' => mb_substr((string) ($options['reason'] ?? ''), 0, 120),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];

        $params['sign'] = $this->sign($this->signContent($params), $privateKey);

        $gateway = rtrim((string) ($settings['gateway'] ?? 'https://openapi.alipay.com/gateway.do'), '?');
        $payload = $this->post($gateway, $params);
        $response = $payload['alipay_trade_refund_response'] ?? null;

        if (!is_array($response) || (string) ($response['code'] ?? '') !== '10000') {
            $message = is_array($response)
                ? (string) ($response['sub_msg'] ?? $response['msg'] ?? '')
                : '';

            throw new \RuntimeException(__('sitekit-shop.lib.refund_via_alipay_failed', [
                '%message%' => $message !== '' ? $message : __('sitekit-shop.lib.alipay_refund_request_failed'),
            ]));
        }

        return [
            'status' => 'completed',
            'provider' => Payment::PROVIDER_ALIPAY,
            'amount' => $amount,
            'transaction_no' => (string) ($response['trade_no'] ?? ''),
            'refund_fee' => (string) ($response['refund_fee'] ?? ''),
        ];
    }

    public function query(Order $order): array
    {
        $payment = $this->payments->findLatestByOrder((int) $order->id);

        return [
            'provider' => Payment::PROVIDER_ALIPAY,
            'status' => $payment?->status ?? 'none',
            'payment_id' => (int) ($payment?->id ?? 0),
            'amount' => (int) ($payment?->amount ?? 0),
            'paid_amount' => (int) $order->paid_amount,
        ];
    }

    /**
     * 向支付宝网关提交表单请求并解析 JSON 响应。
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function post(string $gateway, array $params): array
    {
        $body = http_build_query($params);
        $raw = false;
        $error = '';

        if (function_exists('curl_init')) {
            $handle = curl_init($gateway);

            if ($handle !== false) {
                curl_setopt_array($handle, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT => 20,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
                ]);

                $raw = curl_exec($handle);
                $error = (string) curl_error($handle);
                $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
                curl_close($handle);

                if ($raw !== false && ($status < 200 || $status >= 300)) {
                    $raw = false;
                }
            }
        }

        if ($raw === false) {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                    'content' => $body,
                    'timeout' => 20,
                    'ignore_errors' => true,
                ],
            ]);

            $raw = @file_get_contents($gateway, false, $context);
        }

        if (!is_string($raw) || $raw === '') {
            throw new \RuntimeException(__('sitekit-shop.lib.refund_via_alipay_failed', [
                '%message%' => $error !== '' ? $error : __('sitekit-shop.lib.alipay_refund_request_failed'),
            ]));
        }

        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            throw new \RuntimeException(__('sitekit-shop.lib.refund_via_alipay_failed', [
                '%message%' => __('sitekit-shop.lib.alipay_refund_request_failed'),
            ]));
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return (array) $this->config->for('shop')->get('payment.online.alipay', []);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function signContent(array $params): string
    {
        unset($params['sign'], $params['sign_type']);
        ksort($params);

        $pairs = [];

        foreach ($params as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $pairs[] = $key.'='.$value;
        }

        return implode('&', $pairs);
    }

    private function sign(string $content, string $privateKey): string
    {
        $key = $this->normalizeKey($privateKey, 'PRIVATE KEY');
        $signature = '';

        if (!openssl_sign($content, $signature, $key, OPENSSL_ALGO_SHA256)) {
            // 部分工具导出的是 PKCS#1 私钥。
            $key = $this->normalizeKey($privateKey, 'RSA PRIVATE KEY');

            if (!openssl_sign($content, $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new \RuntimeException(__('sitekit-shop.lib.alipay_sign_failed'));
            }
        }

        return base64_encode($signature);
    }

    private function verify(string $content, string $signature, string $publicKey): bool
    {
        $decoded = base64_decode($signature, true);

        if ($decoded === false) {
            return false;
        }

        return openssl_verify($content, $decoded, $this->normalizeKey($publicKey, 'PUBLIC KEY'), OPENSSL_ALGO_SHA256) === 1;
    }

    private function normalizeKey(string $key, string $type): string
    {
        $key = trim($key);

        if (str_contains($key, 'BEGIN')) {
            return $key;
        }

        $body = chunk_split((string) preg_replace('/\s+/', '', $key), 64, "\n");

        return "-----BEGIN {$type}-----\n{$body}-----END {$type}-----";
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function notifyUrl(array $settings): string
    {
        $configured = trim((string) ($settings['notify_url'] ?? ''));

        if ($configured !== '') {
            return $configured;
        }

        return $this->url->route('shop/api/webhook', ['provider' => Payment::PROVIDER_ALIPAY], 0);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function returnUrl(Order $order, array $settings): string
    {
        $configured = trim((string) ($settings['return_url'] ?? ''));

        if ($configured !== '') {
            return $configured;
        }

        return $this->url->route('shop/order', ['token' => (string) $order->query_token], 0);
    }
}
