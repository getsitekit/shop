<?php

declare(strict_types=1);

namespace Sitekit\Shop\Controller;

use Sitekit\Contracts\Http\AbortContract;
use Sitekit\Contracts\Http\Attribute\Request;
use Sitekit\Contracts\Http\Attribute\Route;
use Sitekit\Contracts\User\AccessRule;
use Sitekit\Shop\Model\Invoice;
use Sitekit\Shop\Repository\InvoiceRepository;
use Sitekit\Shop\Service\InvoiceService;

/**
 * 后台发票接口：列表、开票与驳回。
 */
#[Route('/api/shop/admin/invoice', name: 'shop/api/admin/invoice')]
#[AccessRule('shop.invoices.manage')]
final class InvoiceAdminApiController
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly InvoiceService $service,
        private readonly AbortContract $abort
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
        $filter = array_merge(['search' => '', 'status' => '', 'type' => ''], $filter);
        $limit = 20;
        $count = $this->invoices->countFiltered($filter);
        $pages = (int) ceil($count / $limit);
        $page = max(0, min(max(0, $pages - 1), (int) $page));

        return [
            'invoices' => array_map(
                fn (Invoice $invoice): array => $this->service->present($invoice),
                $this->invoices->filtered($filter, $limit, $page * $limit)
            ),
            'pages' => $pages,
            'count' => $count,
        ];
    }

    /**
     * @param int $id
     * @param string $invoiceNo
     * @param string $note
     * @return array<string, mixed>
     */
    #[Route('/{id}/issue', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'invoice_no' => 'string', 'note' => 'string'])]
    public function issueAction($id, $invoiceNo = '', $note = '')
    {
        $this->service->issue($this->invoice((int) $id), (string) $invoiceNo, (string) $note);

        return ['message' => __('sitekit-shop.lib.invoice_issued')];
    }

    /**
     * @param int $id
     * @param string $note
     * @return array<string, mixed>
     */
    #[Route('/{id}/reject', methods: 'POST', requirements: ['id' => '\d+'])]
    #[Request(['id' => 'int', 'note' => 'string'])]
    public function rejectAction($id, $note = '')
    {
        $this->service->reject($this->invoice((int) $id), (string) $note);

        return ['message' => __('sitekit-shop.lib.invoice_rejected')];
    }

    private function invoice(int $id): Invoice
    {
        $invoice = $this->invoices->find($id);

        if (!$invoice instanceof Invoice) {
            $this->abort->abort(404, __('sitekit-shop.lib.invoice_not_found'));
        }

        return $invoice;
    }
}
