<?php

declare(strict_types=1);

namespace Sitekit\Shop\Service;

use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Repository\OrderRepository;

/**
 * 订单导出：按筛选条件输出 UTF-8 BOM CSV。
 */
class ExportService
{
    public function __construct(private readonly OrderRepository $orders)
    {
    }

    /**
     * 生成 CSV 内容（含 UTF-8 BOM，Excel 直接打开不乱码）。
     *
     * @param array<string, mixed> $filter
     */
    public function csv(array $filter): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            __('sitekit-shop.lib.export.order_no'),
            __('sitekit-shop.lib.export.status'),
            __('sitekit-shop.lib.export.payment_method'),
            __('sitekit-shop.lib.export.created'),
            __('sitekit-shop.lib.export.contact_name'),
            __('sitekit-shop.lib.export.contact_phone'),
            __('sitekit-shop.lib.export.contact_email'),
            __('sitekit-shop.lib.export.shipping_address'),
            __('sitekit-shop.lib.export.delivery_method'),
            __('sitekit-shop.lib.export.delivery_date'),
            __('sitekit-shop.lib.export.delivery_slot'),
            __('sitekit-shop.lib.export.subtotal'),
            __('sitekit-shop.lib.export.shipping_fee'),
            __('sitekit-shop.lib.export.discount'),
            __('sitekit-shop.lib.export.adjustment'),
            __('sitekit-shop.lib.export.total'),
            __('sitekit-shop.lib.export.paid_amount'),
            __('sitekit-shop.lib.export.refunded_amount'),
            __('sitekit-shop.lib.export.tracking_company'),
            __('sitekit-shop.lib.export.tracking_no'),
            __('sitekit-shop.lib.export.shipped_at'),
            __('sitekit-shop.lib.export.customer_note'),
        ], ',', '"', '\\');

        foreach ($this->orders->filtered($filter, 10000) as $order) {
            fputcsv($handle, $this->row($order), ',', '"', '\\');
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return is_string($content) ? $content : '';
    }

    /**
     * @return array<int, string>
     */
    protected function row(Order $order): array
    {
        return [
            (string) $order->order_no,
            __('sitekit-shop.lib.order_status.'.(string) $order->status),
            __('sitekit-shop.lib.payment_method.'.(string) $order->payment_method),
            $order->created?->format('Y-m-d H:i:s') ?? '',
            (string) $order->contact_name,
            (string) $order->contact_phone,
            (string) $order->contact_email,
            str_replace(["\r\n", "\r"], "\n", (string) $order->shipping_address),
            __('sitekit-shop.lib.delivery_method.'.(string) $order->delivery_method),
            (string) $order->delivery_date,
            (string) $order->delivery_slot,
            $this->money((int) $order->subtotal),
            $this->money((int) $order->shipping_fee),
            $this->money((int) $order->discount),
            $this->money((int) $order->adjustment),
            $this->money((int) $order->total),
            $this->money((int) $order->paid_amount),
            $this->money((int) $order->refunded_amount),
            (string) $order->tracking_company,
            (string) $order->tracking_no,
            $order->shipped_at?->format('Y-m-d H:i:s') ?? '',
            str_replace(["\r\n", "\r"], "\n", (string) $order->customer_note),
        ];
    }

    protected function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
