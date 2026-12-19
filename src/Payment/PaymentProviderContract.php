<?php

declare(strict_types=1);

namespace Sitekit\Shop\Payment;

use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;

/**
 * 支付渠道契约。
 *
 * 首期只有线下人工确认；微信 / 支付宝等在线渠道按此接口独立实现。
 */
interface PaymentProviderContract
{
    /**
     * 渠道标识，对应 Order::$payment_provider。
     */
    public function name(): string;

    /**
     * 是否支持某支付方式（bank_transfer / wechat_transfer / cod 等）。
     */
    public function supports(string $method): bool;

    /**
     * 为订单创建或复用一条待支付记录。
     */
    public function create(Order $order): Payment;

    /**
     * 生成收银台跳转地址；线下渠道不支持。
     */
    public function paymentUrl(Order $order, Payment $payment): string;

    /**
     * 处理渠道异步回调；线下渠道不支持。
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function handleCallback(array $payload): array;

    /**
     * 发起退款；线下渠道由后台人工处理。
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function refund(Order $order, int $amount, array $options = []): array;

    /**
     * 查询支付状态。
     *
     * @return array<string, mixed>
     */
    public function query(Order $order): array;
}
