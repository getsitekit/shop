<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Foundation\PathContract;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\Payment;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Service\PaymentService;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/**
 * 前台支付凭证上传（凭订单查询 token）。
 */
#[Route('/api/shop/payment', name: 'shop/api/payment-public')]
class PaymentSiteController
{
    /** 允许的凭证类型。 */
    private const array VOUCHER_TYPES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
    ];

    private const int VOUCHER_MAX_SIZE = 5 * 1024 * 1024;

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly PaymentService $payments,
        private readonly Request $request,
        private readonly PathContract $path,
        private readonly AbortContract $abort
    ) {
    }

    /**
     * 创建在线支付并返回收银台地址。
     *
     * @param string $token
     * @return array<string, mixed>
     */
    #[Route('/online/{token}', methods: 'POST')]
    public function onlineAction($token = '')
    {
        $order = $this->orders->findByQueryToken((string) $token);

        if (!$order) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        return $this->payments->startOnline($order);
    }

    /**
     * @param string $token
     * @return array<string, mixed>
     */
    #[Route('/voucher/{token}', methods: 'POST')]
    public function uploadAction($token = '')
    {
        $order = $this->orders->findByQueryToken((string) $token);

        if (!$order) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        if ($order->payment_method === Payment::METHOD_COD) {
            $this->abort->abort(400, __('sitekit-shop.lib.cod_no_voucher'));
        }

        if ($order->outstandingAmount() <= 0) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_already_paid'));
        }

        $file = $this->request->files->get('file');

        if (!$file instanceof UploadedFile) {
            $this->abort->abort(400, __('sitekit-shop.lib.voucher_required'));
        }

        $url = $this->store($file);
        $this->payments->attachVoucher($order, $url);

        return [
            'message' => 'success',
            'voucher' => $url,
        ];
    }

    /**
     * 校验并保存凭证到 public/media/shop-vouchers。
     */
    protected function store(UploadedFile $file): string
    {
        if (!$file->isValid() || $file->getSize() > self::VOUCHER_MAX_SIZE) {
            $this->abort->abort(400, __('sitekit-shop.lib.voucher_invalid'));
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $allowed = self::VOUCHER_TYPES[$extension] ?? null;

        if ($allowed === null) {
            $this->abort->abort(400, __('sitekit-shop.lib.voucher_invalid'));
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file->getPathname());

        if (!is_string($mime) || !in_array(strtolower($mime), $allowed, true)) {
            $this->abort->abort(400, __('sitekit-shop.lib.voucher_invalid'));
        }

        $relative = 'media/shop-vouchers/'.date('Y/m');
        $directory = rtrim($this->path->get('path.public'), '/\\').'/'.$relative;

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            $this->abort->abort(500, __('sitekit-shop.lib.voucher_upload_failed'));
        }

        $name = bin2hex(random_bytes(12)).'.'.$extension;
        $file->move($directory, $name);

        return '/'.$relative.'/'.$name;
    }
}
