import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, resolveComponent } from 'vue';
import { useIndexQuery } from '@sitekit/core/composables';
import { IndexState, IndexToolbar } from '@sitekit/core/components';
import { apiErrorMessage, formatDate } from '@sitekit/core/helpers';

/** 库存流水过滤条件（与 `InventoryAdminApiController::indexAction` 对齐）。 */
type InventoryFilter = { search: string; type: string; date_from: string; date_to: string; [key: string]: unknown };

type InventoryItem = {
  id: number | string;
  sku_id?: number | string;
  sku_code?: string;
  sku_title?: string;
  order_id?: number | string;
  type?: string;
  type_label?: string;
  quantity?: number | string;
  stock_before?: number | string;
  stock_after?: number | string;
  note?: string;
  created?: string;
  [key: string]: unknown;
};

type InventoryData = {
  config?: { filter?: Partial<InventoryFilter> | null; page?: number | null };
  types?: Record<string, string>;
};

const InventoryIndex = defineComponent({
  name: 'shop-inventory',
  setup(_props, { expose }) {
    const self = getCurrentInstance()!.proxy as any;
    const data: InventoryData = ((window as any).$data || {}) as InventoryData;

    const {
      config,
      items: logs,
      pages,
      count,
      loading,
      error,
      reload: load,
    } = useIndexQuery<InventoryItem, InventoryFilter>({
      name: 'shop_inventory',
      defaults: { search: '', type: '', date_from: '', date_to: '' },
      initial: data.config && data.config.filter ? data.config.filter : null,
      page: data.config ? data.config.page : null,
      session: self.$session,
      load: function (state) {
        return self.$resource('api/shop/admin/inventory').query({ filter: state.filter, page: state.page }).then(function (res: any) {
          return { items: res.data.logs, pages: res.data.pages, count: res.data.count };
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

    function orderUrl(log: InventoryItem): string {
      return self.$url.route('admin/shop/order/detail', { id: log.order_id });
    }

    function quantity(log: InventoryItem): string {
      const value = Number(log.quantity || 0);

      return (value > 0 ? '+' : '') + value;
    }

    function reset(): void {
      config.filter.search = '';
      config.filter.type = '';
      config.filter.date_from = '';
      config.filter.date_to = '';
    }

    expose({ config });

    return function render() {
      const InputFilter = resolveComponent('input-filter') as any;
      const Pager = resolveComponent('v-pager') as any;
      const typeOptions = [
        {
          label: t('sitekit-shop.lib.inventory_type_label'),
          options: Object.keys(data.types || {}).map(function (type: string) {
            return { text: t((data.types || {})[type]), value: type };
          }),
        },
      ];

      return (
        <div id="shop-inventory" class="Form">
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
                  <span class="text-muted">{t('sitekit-shop.lib.created_at')}</span>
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
                  <button class="Button Button--small" type="button" onClick={reset}>
                    {t('sitekit-shop.lib.filter_reset')}
                  </button>
                </div>
              ),
            }}
          </IndexToolbar>

          <div class="scroll" v-show={logs.value.length > 0 || (!loading.value && !error.value)}>
            <table class="DataTable DataTable--hover DataTable--middle">
              <thead>
                <tr>
                  <th class="DataTable--min-width-150 nowrap">{t('sitekit-shop.lib.created_at')}</th>
                  <th class="DataTable--min-width-180">{t('sitekit-shop.lib.inventory_sku')}</th>
                  <th class="DataTable--min-width-120 nowrap">
                    <InputFilter
                      title={t('sitekit-shop.lib.inventory_type_label')}
                      value={config.filter.type}
                      onUpdate:value={(value: string) => {
                        config.filter.type = value;
                      }}
                      options={typeOptions}
                    />
                  </th>
                  <th class="DataTable--min-width-100 text-right nowrap">{t('sitekit-shop.lib.inventory_change')}</th>
                  <th class="DataTable--min-width-140 text-right nowrap">{t('sitekit-shop.lib.inventory_stock_before')}</th>
                  <th class="DataTable--min-width-140 text-right nowrap">{t('sitekit-shop.lib.inventory_stock_after')}</th>
                  <th class="DataTable--min-width-120 nowrap">{t('sitekit-shop.lib.inventory_order')}</th>
                  <th class="DataTable--min-width-180">{t('sitekit-shop.lib.inventory_note')}</th>
                </tr>
              </thead>
              <tbody>
                {(logs.value || []).map(function (log: InventoryItem) {
                  return (
                    <tr key={log.id}>
                      <td>{formatDate(log.created)}</td>
                      <td>
                        <div>{log.sku_code || '-'}</div>
                        <div class="text-muted text-small">{log.sku_title || ''}</div>
                      </td>
                      <td>{log.type_label}</td>
                      <td class="text-right">{quantity(log)}</td>
                      <td class="text-right">{Number(log.stock_before || 0)}</td>
                      <td class="text-right">{Number(log.stock_after || 0)}</td>
                      <td>
                        {Number(log.order_id || 0) > 0 ? <a href={orderUrl(log)}>#{log.order_id}</a> : '-'}
                      </td>
                      <td>{log.note || '-'}</td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          <IndexState
            loading={loading.value}
            error={error.value || ''}
            empty={!loading.value && !error.value && logs.value.length === 0}
            emptyLabel={t('sitekit-shop.lib.no_inventory_logs')}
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
  mountComponent(InventoryIndex, { el: '#shop-inventory' });
});

export default InventoryIndex;
