import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, resolveComponent } from 'vue';
import { useIndexQuery } from '@sitekit/core/composables';
import { IndexState, IndexToolbar } from '@sitekit/core/components';
import { apiErrorMessage, formatDate } from '@sitekit/core/helpers';

/** 订单列表过滤条件（与 `OrderAdminApiController::indexAction` 对齐）。 */
type OrderFilter = {
  search: string;
  status: string;
  payment_method: string;
  date_from: string;
  date_to: string;
  delivery_date: string;
  [key: string]: unknown;
};

type OrderItem = {
  id: number | string;
  order_no?: string;
  contact_name?: string;
  contact_phone?: string;
  total?: number | string;
  paid_amount?: number | string;
  refunded_amount?: number | string;
  payment_method?: string;
  status?: string;
  delivery_date?: string;
  created?: string;
  [key: string]: unknown;
};

type OrderData = {
  config?: { filter?: Partial<OrderFilter> | null; page?: number | null };
  statuses?: Record<string, string>;
  paymentMethods?: Record<string, string>;
};

const OrderIndex = defineComponent({
  name: 'shop-order',
  setup(_props, { expose }) {
    const self = getCurrentInstance()!.proxy as any;
    const data: OrderData = ((window as any).$data || {}) as OrderData;

    const {
      config,
      items: orders,
      pages,
      count,
      loading,
      error,
      reload: load,
    } = useIndexQuery<OrderItem, OrderFilter>({
      name: 'shop_orders',
      defaults: {
        search: '',
        status: '',
        payment_method: '',
        date_from: '',
        date_to: '',
        delivery_date: '',
      },
      initial: data.config && data.config.filter ? data.config.filter : null,
      page: data.config ? data.config.page : null,
      session: self.$session,
      load: function (state) {
        return self.$resource('api/shop/admin/order').query({ filter: state.filter, page: state.page }).then(function (res: any) {
          return { items: res.data.orders, pages: res.data.pages, count: res.data.count };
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

    function methodLabel(method: string | undefined): string {
      return t('sitekit-shop.lib.payment_method.' + (method || ''));
    }

    function statusLabel(status: string | undefined): string {
      return t('sitekit-shop.lib.order_status.' + (status || ''));
    }

    function detailUrl(order: OrderItem): string {
      return self.$url.route('admin/shop/order/detail', { id: order.id });
    }

    function exportUrl(): string {
      const params = new URLSearchParams();

      Object.keys(config.filter).forEach(function (key: string) {
        const value = (config.filter as Record<string, unknown>)[key];

        if (value !== '' && value !== null && value !== undefined) {
          params.set(key, String(value));
        }
      });

      const base = self.$url.route('admin/shop/report/export');
      const query = params.toString();

      return query ? base + '?' + query : base;
    }

    function reset(): void {
      config.filter.search = '';
      config.filter.status = '';
      config.filter.payment_method = '';
      config.filter.date_from = '';
      config.filter.date_to = '';
      config.filter.delivery_date = '';
    }

    expose({ config });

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
      const paymentOptions = [
        {
          label: t('sitekit-shop.lib.payment_method_label'),
          options: Object.keys(data.paymentMethods || {}).map(function (method: string) {
            return { text: t((data.paymentMethods || {})[method]), value: method };
          }),
        },
      ];

      return (
        <div id="shop-order" class="Form">
          <IndexToolbar
            count={count.value}
            selected={0}
            countLabel={self.$transChoice('sitekit-shop.lib.list_count', count.value, { count: count.value })}
            selectedLabel=""
            search={config.filter.search}
            onUpdate:search={(value: string) => {
              config.filter.search = value;
            }}
          >
            {{
              filters: () => (
                <div class="Cluster Cluster--middle Cluster--wrap" style={{ gap: '8px' }}>
                  <span class="text-muted">{t('sitekit-shop.lib.export.created')}</span>
                  <input
                    type="date"
                    value={config.filter.date_from}
                    onInput={(event: Event) => {
                      config.filter.date_from = (event.target as HTMLInputElement).value;
                    }}
                  />
                  <span class="text-muted">—</span>
                  <input
                    type="date"
                    value={config.filter.date_to}
                    onInput={(event: Event) => {
                      config.filter.date_to = (event.target as HTMLInputElement).value;
                    }}
                  />
                  <span class="text-muted">{t('sitekit-shop.lib.delivery_date')}</span>
                  <input
                    type="date"
                    value={config.filter.delivery_date}
                    onInput={(event: Event) => {
                      config.filter.delivery_date = (event.target as HTMLInputElement).value;
                    }}
                  />
                  <button class="Button Button--small" type="button" onClick={reset}>
                    {t('sitekit-shop.lib.filter_reset')}
                  </button>
                </div>
              ),
              default: () => (
                <a class="Button" href={exportUrl()}>
                  {t('sitekit-shop.lib.export_orders')}
                </a>
              ),
            }}
          </IndexToolbar>

          <div class="scroll" v-show={orders.value.length > 0 || (!loading.value && !error.value)}>
            <table class="DataTable DataTable--hover DataTable--middle">
              <thead>
                <tr>
                  <th class="DataTable--min-width-150 nowrap">{t('sitekit-shop.lib.order_no')}</th>
                  <th class="DataTable--min-width-150">{t('sitekit-shop.lib.contact_name')}</th>
                  <th class="DataTable--width-100 text-right nowrap">{t('sitekit-shop.lib.total')}</th>
                  <th class="DataTable--width-100 text-right nowrap">{t('sitekit-shop.lib.paid_amount')}</th>
                  <th class="DataTable--width-100 text-right nowrap">{t('sitekit-shop.lib.refunded_amount')}</th>
                  <th class="DataTable--min-width-150 nowrap">
                    <InputFilter
                      title={t('sitekit-shop.lib.payment_method_label')}
                      value={config.filter.payment_method}
                      onUpdate:value={(value: string) => {
                        config.filter.payment_method = value;
                      }}
                      options={paymentOptions}
                    />
                  </th>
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
                  <th class="DataTable--min-width-150 nowrap">{t('sitekit-shop.lib.delivery_date')}</th>
                  <th class="DataTable--min-width-150 nowrap">{t('sitekit-shop.lib.export.created')}</th>
                </tr>
              </thead>
              <tbody>
                {(orders.value || []).map(function (order: OrderItem) {
                  return (
                    <tr key={order.id}>
                      <td>
                        <a href={detailUrl(order)}>{order.order_no}</a>
                      </td>
                      <td>
                        {order.contact_name}
                        <div class="text-muted">{order.contact_phone}</div>
                      </td>
                      <td class="text-right">{money(order.total)}</td>
                      <td class="text-right">{money(order.paid_amount)}</td>
                      <td class="text-right">{money(order.refunded_amount)}</td>
                      <td>{methodLabel(order.payment_method)}</td>
                      <td>{statusLabel(order.status)}</td>
                      <td>{order.delivery_date || '-'}</td>
                      <td>{formatDate(order.created)}</td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          <IndexState
            loading={loading.value}
            error={error.value || ''}
            empty={!loading.value && !error.value && orders.value.length === 0}
            emptyLabel={t('sitekit-shop.lib.no_orders_found')}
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
  mountComponent(OrderIndex, { el: '#shop-order' });
});

export default OrderIndex;
