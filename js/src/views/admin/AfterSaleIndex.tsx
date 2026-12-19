import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, resolveComponent } from 'vue';
import { useIndexQuery } from '@sitekit/core/composables';
import { IndexState, IndexToolbar } from '@sitekit/core/components';
import { apiErrorMessage, formatDate } from '@sitekit/core/helpers';

/** 售后列表过滤条件（与 `AfterSaleAdminApiController::indexAction` 对齐）。 */
type AfterSaleFilter = { search: string; status: string; type: string; [key: string]: unknown };

type AfterSaleItem = {
  id: number | string;
  ticket_no?: string;
  order_no?: string;
  type?: string;
  type_label?: string;
  reason?: string;
  status?: string;
  status_label?: string;
  created?: string;
  [key: string]: unknown;
};

type AfterSaleData = {
  config?: { filter?: Partial<AfterSaleFilter> | null; page?: number | null };
  statuses?: Record<string, string>;
  types?: Record<string, string>;
};

const AfterSaleIndex = defineComponent({
  name: 'shop-after-sale',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: AfterSaleData = ((window as any).$data || {}) as AfterSaleData;

    const {
      config,
      selected,
      items: tickets,
      pages,
      count,
      loading,
      error,
      reload: load,
    } = useIndexQuery<AfterSaleItem, AfterSaleFilter>({
      name: 'shop_after_sales',
      defaults: { search: '', status: '', type: '' },
      initial: data.config && data.config.filter ? data.config.filter : null,
      page: data.config ? data.config.page : null,
      session: self.$session,
      load: function (state) {
        return self.$resource('api/shop/admin/after-sale').query({ filter: state.filter, page: state.page }).then(function (res: any) {
          return { items: res.data.tickets, pages: res.data.pages, count: res.data.count };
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

    function detailUrl(ticket: AfterSaleItem): string {
      return self.$url.route('admin/shop/after-sale/detail', { id: ticket.id });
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
          label: t('sitekit-shop.lib.after_sale_type_label'),
          options: Object.keys(data.types || {}).map(function (type: string) {
            return { text: t((data.types || {})[type]), value: type };
          }),
        },
      ];

      return (
        <div id="shop-after-sale" class="Form">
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

          <div class="scroll" v-show={tickets.value.length > 0 || (!loading.value && !error.value)}>
            <table class="DataTable DataTable--hover DataTable--middle">
              <thead>
                <tr>
                  <th class="DataTable--min-width-150 nowrap">{t('sitekit-shop.lib.after_sale_ticket_no')}</th>
                  <th class="DataTable--min-width-150 nowrap">{t('sitekit-shop.lib.order_no')}</th>
                  <th class="DataTable--min-width-150 nowrap">
                    <InputFilter
                      title={t('sitekit-shop.lib.after_sale_type_label')}
                      value={config.filter.type}
                      onUpdate:value={(value: string) => {
                        config.filter.type = value;
                      }}
                      options={typeOptions}
                    />
                  </th>
                  <th class="DataTable--min-width-200">{t('sitekit-shop.lib.after_sale_reason')}</th>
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
                  <th class="DataTable--min-width-150 nowrap">{t('sitekit-shop.lib.created_at')}</th>
                  <th class="DataTable--min-width-100">{t('sitekit-shop.lib.actions')}</th>
                </tr>
              </thead>
              <tbody>
                {(tickets.value || []).map(function (ticket: AfterSaleItem) {
                  return (
                    <tr key={ticket.id}>
                      <td>{ticket.ticket_no}</td>
                      <td>{ticket.order_no || '-'}</td>
                      <td>{ticket.type_label}</td>
                      <td>{ticket.reason}</td>
                      <td>{ticket.status_label}</td>
                      <td>{ticket.created ? formatDate(ticket.created) : '-'}</td>
                      <td>
                        <a class="Button Button--small" href={detailUrl(ticket)}>
                          {t('sitekit-shop.user_center.view')}
                        </a>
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
            empty={!loading.value && !error.value && tickets.value.length === 0}
            emptyLabel={t('sitekit-shop.lib.no_after_sales')}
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
  mountComponent(AfterSaleIndex, { el: '#shop-after-sale' });
});

export default AfterSaleIndex;
