import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, reactive, ref, resolveComponent } from 'vue';
import { useIndexQuery } from '@sitekit/core/composables';
import { IndexState, IndexToolbar } from '@sitekit/core/components';
import { apiErrorMessage, formatDate } from '@sitekit/core/helpers';

/** 发票列表过滤条件（与 `InvoiceAdminApiController::indexAction` 对齐）。 */
type InvoiceFilter = { search: string; status: string; type: string; [key: string]: unknown };

type InvoiceItem = {
  id: number | string;
  order_id?: number | string;
  order_no?: string;
  type?: string;
  type_label?: string;
  title?: string;
  tax_no?: string;
  email?: string;
  amount?: number | string;
  status?: string;
  status_label?: string;
  invoice_no?: string;
  note?: string;
  issued_at?: string | null;
  created?: string;
  [key: string]: unknown;
};

type InvoiceData = {
  config?: { filter?: Partial<InvoiceFilter> | null; page?: number | null };
  statuses?: Record<string, string>;
  types?: Record<string, string>;
};

type Draft = { invoice_no: string; note: string };

const InvoiceIndex = defineComponent({
  name: 'shop-invoice',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: InvoiceData = ((window as any).$data || {}) as InvoiceData;
    const drafts = reactive<Record<string, Draft>>({});
    const editing = ref<string | null>(null);

    const {
      config,
      selected,
      items: invoices,
      pages,
      count,
      loading,
      error,
      reload: load,
    } = useIndexQuery<InvoiceItem, InvoiceFilter>({
      name: 'shop_invoices',
      defaults: { search: '', status: '', type: '' },
      initial: data.config && data.config.filter ? data.config.filter : null,
      page: data.config ? data.config.page : null,
      session: self.$session,
      load: function (state) {
        return self.$resource('api/shop/admin/invoice').query({ filter: state.filter, page: state.page }).then(function (res: any) {
          return { items: res.data.invoices, pages: res.data.pages, count: res.data.count };
        });
      },
      errorMessage: function (e: any) {
        return apiErrorMessage(e, self.$trans('core.lib.request_failed'), function (key: string) {
          return self.$trans(key);
        });
      },
    });

    function t(key: string, params?: Record<string, any>): string {
      return self.$trans(key, params);
    }

    function money(cents: number | string | undefined): string {
      return '¥' + (Number(cents || 0) / 100).toFixed(2);
    }

    function orderUrl(invoice: InvoiceItem): string {
      return self.$url.route('admin/shop/order/detail', { id: invoice.order_id });
    }

    function draft(invoice: InvoiceItem): Draft {
      const key = String(invoice.id);

      if (!drafts[key]) {
        drafts[key] = { invoice_no: '', note: '' };
      }

      return drafts[key];
    }

    function startProcess(invoice: InvoiceItem): void {
      draft(invoice);
      editing.value = String(invoice.id);
    }

    function cancelProcess(): void {
      editing.value = null;
    }

    function failed(res: any): void {
      self.$toast(apiErrorMessage(res, t('core.lib.request_failed'), (key: string) => self.$trans(key)), 'danger');
    }

    function issue(invoice: InvoiceItem): void {
      const form = draft(invoice);

      self.$resource('api/shop/admin/invoice{/id}/issue').save({ id: invoice.id }, { invoice_no: form.invoice_no, note: form.note }).then(
        function (res: any) {
          editing.value = null;
          self.$toast(res.data.message || t('sitekit-shop.lib.invoice_issued'));
          load();
        },
        failed
      );
    }

    function reject(invoice: InvoiceItem): void {
      const form = draft(invoice);

      self.$resource('api/shop/admin/invoice{/id}/reject').save({ id: invoice.id }, { note: form.note }).then(
        function (res: any) {
          editing.value = null;
          self.$toast(res.data.message || t('sitekit-shop.lib.invoice_rejected'));
          load();
        },
        failed
      );
    }

    function statusTone(status: string | undefined): string {
      switch (status) {
        case 'issued':
          return 'Tag Tag--success';
        case 'rejected':
          return 'Tag Tag--danger';
        default:
          return 'Tag Tag--warning';
      }
    }

    return function render() {
      const InputFilter = resolveComponent('input-filter') as any;
      const Pager = resolveComponent('v-pager') as any;
      const statusOptions = [
        {
          label: t('core.lib.status'),
          options: Object.keys(data.statuses || {}).map(function (status: string) {
            return { text: t((data.statuses || {})[status]), value: status };
          }),
        },
      ];
      const typeOptions = [
        {
          label: t('sitekit-shop.lib.invoice_type_label'),
          options: Object.keys(data.types || {}).map(function (type: string) {
            return { text: t((data.types || {})[type]), value: type };
          }),
        },
      ];

      return (
        <div id="shop-invoice" class="Form">
          <IndexToolbar
            count={count.value}
            selected={selected.value.length}
            countLabel={self.$transChoice('sitekit-shop.lib.list_count', count.value, { count: count.value })}
            selectedLabel=""
            search={config.filter.search}
            onUpdate:search={(value: string) => {
              config.filter.search = value;
            }}
          />

          <div class="scroll" v-show={invoices.value.length > 0 || (!loading.value && !error.value)}>
            <table class="DataTable DataTable--hover DataTable--large">
              <thead>
                <tr>
                  <th class="ShopAdmin-minw-120 nowrap">{t('sitekit-shop.lib.order_no')}</th>
                  <th class="ShopAdmin-minw-110 nowrap">
                    <InputFilter
                      title={t('sitekit-shop.lib.invoice_type_label')}
                      value={config.filter.type}
                      onUpdate:value={(value: string) => {
                        config.filter.type = value;
                      }}
                      options={typeOptions}
                    />
                  </th>
                  <th class="ShopAdmin-minw-240">{t('sitekit-shop.lib.invoice_info')}</th>
                  <th class="ShopAdmin-minw-90 text-right nowrap">{t('sitekit-shop.lib.amount')}</th>
                  <th class="DataTable--min-width-150 nowrap">
                    <InputFilter
                      title={t('core.lib.status')}
                      value={config.filter.status}
                      onUpdate:value={(value: string) => {
                        config.filter.status = value;
                      }}
                      options={statusOptions}
                    />
                  </th>
                  <th class="ShopAdmin-minw-220">{t('sitekit-shop.lib.actions')}</th>
                </tr>
              </thead>
              <tbody>
                {(invoices.value || []).map(function (invoice: InvoiceItem) {
                  const form = draft(invoice);
                  const processing = editing.value === String(invoice.id);

                  return (
                    <tr key={invoice.id}>
                      <td class="ShopAdmin-num">
                        {invoice.order_no ? <a href={orderUrl(invoice)}>{invoice.order_no}</a> : '-'}
                      </td>
                      <td>
                        <span class="ShopAdmin-chip">{invoice.type_label}</span>
                      </td>
                      <td>
                        <div>
                          <strong>{invoice.title}</strong>
                        </div>
                        {invoice.tax_no ? (
                          <div class="text-muted text-small">
                            {t('sitekit-shop.lib.invoice_tax_no')}：{invoice.tax_no}
                          </div>
                        ) : null}
                        {invoice.email ? <div class="text-muted text-small">{invoice.email}</div> : null}
                      </td>
                      <td class="text-right ShopAdmin-amount">{money(invoice.amount)}</td>
                      <td>
                        <span class={statusTone(invoice.status)}>{invoice.status_label}</span>
                        {invoice.invoice_no ? (
                          <div class="text-muted text-small ShopAdmin-num">{invoice.invoice_no}</div>
                        ) : null}
                        {invoice.status === 'issued' && invoice.issued_at ? (
                          <div class="text-muted text-small">{formatDate(invoice.issued_at)}</div>
                        ) : null}
                        {invoice.note ? <div class="text-muted text-small">{invoice.note}</div> : null}
                      </td>
                      <td>
                        {invoice.status === 'issued' ? (
                          <span class="text-muted text-small">{t('sitekit-shop.lib.invoice_done')}</span>
                        ) : processing ? (
                          <div class="ShopAdmin-inlineForm">
                            <input
                              class="Form-control Span--1-1"
                              type="text"
                              placeholder={t('sitekit-shop.lib.invoice_no')}
                              value={form.invoice_no}
                              onInput={(event: Event) => {
                                form.invoice_no = (event.target as HTMLInputElement).value;
                              }}
                            />
                            <input
                              class="Form-control Span--1-1"
                              type="text"
                              placeholder={t('sitekit-shop.lib.note')}
                              value={form.note}
                              onInput={(event: Event) => {
                                form.note = (event.target as HTMLInputElement).value;
                              }}
                            />
                            <div class="ShopAdmin-inlineActions">
                              <button class="Button Button--small Button--primary" type="button" onClick={() => issue(invoice)}>
                                {t('sitekit-shop.lib.invoice_issue')}
                              </button>
                              {invoice.status === 'pending' && (
                                <button class="Button Button--small Button--danger" type="button" onClick={() => reject(invoice)}>
                                  {t('sitekit-shop.lib.invoice_reject')}
                                </button>
                              )}
                              <button class="Button Button--small" type="button" onClick={cancelProcess}>
                                {t('core.lib.cancel')}
                              </button>
                            </div>
                          </div>
                        ) : (
                          <button class="Button Button--small" type="button" onClick={() => startProcess(invoice)}>
                            {t('sitekit-shop.lib.invoice_process')}
                          </button>
                        )}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          <IndexState
            loading={loading.value}
            error={error.value || ''}
            empty={!loading.value && !error.value && invoices.value.length === 0}
            emptyLabel={t('sitekit-shop.lib.no_invoices')}
            retryLabel={t('core.lib.retry')}
            onRetry={load}
          />

          <Pager
            v-show={pages.value > 1 || config.page > 0}
            {...{
              page: config.page,
              'onUpdate:page': (value: any) => {
                config.page = value;
              },
            }}
            pages={pages.value}
          />
        </div>
      );
    };
  },
});

ready(function () {
  mountComponent(InvoiceIndex, { el: '#shop-invoice' });
});

export default InvoiceIndex;
