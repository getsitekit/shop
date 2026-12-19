<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Foundation\PathContract;
use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Contracts\User\CurrentUserContract;
use Sitekit\SDK\Persistence\DatabaseConnection;
use Sitekit\Shop\Model\Courier;
use Sitekit\Shop\Model\Order;
use Sitekit\Shop\Model\ProductSku;
use Sitekit\Shop\Notification\ShopNotifier;
use Sitekit\Shop\Repository\OrderItemRepository;
use Sitekit\Shop\Repository\OrderRepository;
use Sitekit\Shop\Repository\SkuRepository;
use Sitekit\Shop\Service\CheckoutService;
use Sitekit\Shop\Service\OrderStateMachine;
use Sitekit\Shop\Service\RefundService;
use Sitekit\Shop\Service\StockService;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request as HttpRequest;

/**
 * 后台订单接口：列表、发货、取消与退款。
 */
#[Route('/api/shop/admin/order', name: 'shop/api/admin/order')]
#[AccessRule('shop.orders.manage')]
class OrderAdminApiController
{
    /** 允许的退款凭证类型。 */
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
        private readonly OrderItemRepository $items,
        private readonly SkuRepository $skus,
        private readonly StockService $stock,
        private readonly OrderStateMachine $state,
        private readonly RefundService $refunds,
        private readonly CheckoutService $checkout,
        private readonly CurrentUserContract $user,
        private readonly DatabaseConnection $db,
        private readonly HttpRequest $request,
        private readonly PathContract $path,
        private readonly AbortContract $abort,
        private readonly ShopNotifier $notifier
    ) {
    }

    /**
     * @param array<string, mixed> $filter
     * @param int $page
     * @return array<string, mixed>
     */
    #[Route('/', methods: 'GET')]
    #[Request(['filter' => 'array', 'page' => 'int'])]
    public function indexAction($filter = [], $page = 0)
    {
        $filter = array_merge(['search' => '', 'status' => '', 'payment_method' => '', 'date_from' => '', 'date_to' => '', 'delivery_date' => ''], $filter);
        $limit = 20;
        $count = $this->orders->countFiltered($filter);
        $pages = (int) ceil($count / $limit);
        $page = max(0, min(max(0, $pages - 1), (int) $page));

        return [
            'orders' => $this->orders->filtered($filter, $limit, $page * $limit),
            'pages' => $pages,
            'count' => $count,
        ];
    }

    /**
     * @param int $id
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    #[Route('/{id}/ship', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'data' => 'array'])]
    public function shipAction($id, $data = [])
    {
        $order = $this->order((int) $id);
        $company = trim((string) ($data['tracking_company'] ?? ''));
        $trackingNo = trim((string) ($data['tracking_no'] ?? ''));

        if ($company === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.tracking_company_required'));
        }

        if (!Courier::isValid($company)) {
            $this->abort->abort(400, __('sitekit-shop.lib.tracking_company_invalid'));
        }

        if ($trackingNo === '') {
            $this->abort->abort(400, __('sitekit-shop.lib.tracking_no_required'));
        }

        if (!in_array((string) $order->status, [Order::STATUS_PAID, Order::STATUS_PROCESSING], true)) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_not_shippable'));
        }

        $actor = (int) $this->user->getId();

        if ((string) $order->status === Order::STATUS_PAID) {
            $this->state->transition($order, Order::STATUS_PROCESSING, $actor);
        }

        $order->tracking_company = $company;
        $order->tracking_no = $trackingNo;

        $this->state->transition(
            $order,
            Order::STATUS_SHIPPED,
            $actor,
            __('sitekit-shop.lib.shipped_message', ['%company%' => $company, '%no%' => $trackingNo])
        );

        $this->notifier->orderShipped($order);

        return ['order' => $this->checkout->snapshot($order)];
    }

    /**
     * 标记订单完成（客户收货后）。
     *
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/{id}/complete', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int'])]
    public function completeAction($id)
    {
        $order = $this->order((int) $id);

        if ((string) $order->status !== Order::STATUS_SHIPPED) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_not_completable'));
        }

        $this->state->transition(
            $order,
            Order::STATUS_COMPLETED,
            (int) $this->user->getId(),
            __('sitekit-shop.lib.completed_success')
        );

        return ['order' => $this->checkout->snapshot($order)];
    }

    /**
     * @param int $id
     * @param string $reason
     * @return array<string, mixed>
     */
    #[Route('/{id}/cancel', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'reason' => 'string'])]
    public function cancelAction($id, $reason = '')
    {
        $order = $this->order((int) $id);
        $status = (string) $order->status;

        if (!in_array($status, [Order::STATUS_PENDING_PAYMENT, Order::STATUS_PROCESSING], true) || (int) $order->paid_amount > 0) {
            $this->abort->abort(400, __('sitekit-shop.lib.order_cannot_cancel'));
        }

        $this->db->beginTransaction();

        try {
            foreach ($this->items->findByOrder((int) $order->id) as $item) {
                /** @var ProductSku|null $sku */
                $sku = $this->skus->query()->where(['id' => (int) $item->sku_id])->related('product')->first();

                if ($sku instanceof ProductSku) {
                    $this->stock->restore(
                        $sku,
                        (int) $item->quantity,
                        (int) $order->id,
                        __('sitekit-shop.lib.inventory_note_order_cancelled')
                    );
                }
            }

            $this->state->transition(
                $order,
                Order::STATUS_CANCELLED,
                (int) $this->user->getId(),
                trim((string) $reason) !== '' ? trim((string) $reason) : __('sitekit-shop.lib.order_cancelled')
            );

            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            throw $error;
        }

        return ['order' => $this->checkout->snapshot($order)];
    }

    /**
     * @param int $id
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    #[Route('/{id}/refund', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'data' => 'array'])]
    public function refundAction($id, $data = [])
    {
        return $this->refunds->create($this->order((int) $id), (array) $data, (int) $this->user->getId());
    }

    /**
     * 驳回客户的退款申请。
     *
     * @param int $id
     * @param int $refundId
     * @param string $reason
     * @return array<string, mixed>
     */
    #[Route('/{id}/refund/reject', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'refund_id' => 'int', 'reason' => 'string'])]
    public function rejectRefundAction($id, $refundId = 0, $reason = '')
    {
        return $this->refunds->reject(
            $this->order((int) $id),
            (int) $refundId,
            (string) $reason,
            (int) $this->user->getId()
        );
    }

    /**
     * 退款凭证上传（可选）。
     *
     * @param int $id
     * @return array<string, mixed>
     */
    #[Route('/{id}/refund-voucher', methods: 'POST', requirements: ['id' => '\d+'])]
    public function voucherAction($id = 0)
    {
        $this->order((int) $id);
        $file = $this->request->files->get('file');

        if (!$file instanceof UploadedFile) {
            $this->abort->abort(400, __('sitekit-shop.lib.voucher_required'));
        }

        return [
            'message' => 'success',
            'voucher' => $this->store($file),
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

    protected function order(int $id): Order
    {
        if (!$order = $this->orders->find($id)) {
            $this->abort->abort(404, __('sitekit-shop.lib.order_not_found'));
        }

        return $order;
    }
}
