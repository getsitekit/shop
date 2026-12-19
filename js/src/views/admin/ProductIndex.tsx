import { ready, mountComponent } from '@sitekit/core/runtime';
import { computed, defineComponent, getCurrentInstance, resolveComponent, resolveDirective, withDirectives } from 'vue';
import { useIndexQuery } from '@sitekit/core/composables';
import { Icon, IndexCheckAll, IndexState, IndexToolbar } from '@sitekit/core/components';
import { apiErrorMessage, formatDate } from '@sitekit/core/helpers';

/** 商品列表过滤条件（与 `ProductApiController::indexAction` 对齐）。 */
type ProductFilter = { search: string; status: string; order: string; [key: string]: unknown };

type SkuItem = { price?: number | string; stock?: number | string; status?: number | string; [key: string]: unknown };

type ProductItem = {
  id: number | string;
  title?: string;
  slug?: string;
  status?: number | string;
  modified?: string;
  skus?: SkuItem[];
  data?: { cover?: string; [key: string]: unknown };
  [key: string]: unknown;
};

type ProductData = {
  config?: { filter?: Partial<ProductFilter> | null; page?: number | null };
  statuses?: Record<string, string>;
};

const ProductIndex = defineComponent({
  name: 'shop-product',
  setup(_props, { expose }) {
    const self = getCurrentInstance()!.proxy as any;
    const data: ProductData = ((window as any).$data || {}) as ProductData;

    const {
      config,
      selected,
      items: products,
      pages,
      count,
      loading,
      error,
      reload: load,
      getSelected,
    } = useIndexQuery<ProductItem, ProductFilter>({
      name: 'shop_products',
      defaults: { search: '', status: '', order: 'id desc' },
      initial: data.config && data.config.filter ? data.config.filter : null,
      page: data.config ? data.config.page : null,
      session: self.$session,
      load: function (state) {
        return self.$resource('api/shop/product{/id}').query({ filter: state.filter, page: state.page }).then(function (res: any) {
          return { items: res.data.products, pages: res.data.pages, count: res.data.count };
        });
      },
      errorMessage: function (e: any) {
        return apiErrorMessage(e, self.$trans('core.lib.request_failed'), function (key: string) {
          return self.$trans(key);
        });
      },
    });

    const statusOptions = computed<any[]>(function () {
      const statuses = data.statuses || {};
      const options = Object.keys(statuses).map(function (id: string) {
        return { text: self.$trans(statuses[id]), value: id };
      });

      return [{ label: self.$trans('core.lib.status'), options: options }];
    });

    function active(product: ProductItem): boolean {
      return selected.value.indexOf(product.id) != -1;
    }

    function status(value: number): void {
      const list = getSelected();

      if (!list.length) {
        return;
      }

      self.$resource('api/shop/product{/id}').save({ id: 'bulk' }, { ids: selected.value, status: value }).then(function () {
        load();
        self.$toast(self.$trans('sitekit-shop.lib.products_saved'));
      });
    }

    function toggleStatus(product: ProductItem): void {
      product.status = product.status == 1 ? 2 : 1;
      self.$resource('api/shop/product{/id}').save({ id: product.id }, { post: product }).then(function () {
        load();
      });
    }

    function remove(): void {
      self.$resource('api/shop/product{/id}').delete({ id: 'bulk' }, { ids: selected.value }).then(function () {
        load();
        self.$toast(self.$trans('sitekit-shop.lib.products_deleted'));
      });
    }

    function statusText(product: ProductItem): string {
      return self.$trans((data.statuses || {})[String(product.status)] || '');
    }

    function price(product: ProductItem): string {
      const prices = (product.skus || [])
        .filter(function (sku) {
          return Number(sku.status) === 1;
        })
        .map(function (sku) {
          return Number(sku.price) || 0;
        });

      if (!prices.length) {
        return '-';
      }

      const min = Math.min.apply(null, prices);

      return '¥' + (min / 100).toFixed(2);
    }

    function stock(product: ProductItem): number {
      return (product.skus || []).reduce(function (total: number, sku) {
        return total + (Number(sku.stock) || 0);
      }, 0);
    }

    expose({ config, selected });

    return function render() {
      const confirmDir = resolveDirective('confirm')!;
      const InputFilter = resolveComponent('input-filter') as any;
      const Pager = resolveComponent('v-pager') as any;

      function t(key: string, params?: Record<string, any>): string {
        return self.$trans(key, params);
      }

      return (
        <div id="shop-product" class="Form">
          <IndexToolbar
            count={count.value}
            selected={selected.value.length}
            countLabel={self.$transChoice('sitekit-shop.lib.list_count', count.value, { count: count.value })}
            selectedLabel={self.$transChoice('sitekit-shop.lib.list_selected', selected.value.length, { count: selected.value.length })}
            search={config.filter.search}
            onUpdate:search={(value: string) => {
              config.filter.search = value;
            }}
          >
            {{
              actions: () => [
                <li key="publish">
                  <a class="icon-faded" title={t('sitekit-shop.lib.status.published')} data-hint="" onClick={() => status(1)}>
                    <Icon name={'check'} size={'20'} />
                  </a>
                </li>,
                <li key="archive">
                  <a class="icon-faded" title={t('sitekit-shop.lib.status.archived')} data-hint="" onClick={() => status(2)}>
                    <Icon name={'block'} size={'20'} />
                  </a>
                </li>,
                <li key="delete">
                  {withDirectives(
                    <a class="icon-faded" title={t('core.lib.delete')} data-hint="" onClick={() => remove()}>
                      <Icon name={'delete'} size={'20'} />
                    </a>,
                    [[confirmDir, t('sitekit-shop.lib.delete_products')]]
                  )}
                </li>,
              ],
              default: () => (
                <a class="Button Button--primary" href={self.$url.route('admin/shop/product/edit')}>
                  {t('sitekit-shop.lib.add_product')}
                </a>
              ),
            }}
          </IndexToolbar>

          <div class="scroll" v-show={products.value.length > 0 || (!loading.value && !error.value)}>
            <table class="DataTable DataTable--hover DataTable--middle">
              <thead>
                <tr>
                  <th class="DataTable--width-minimum">
                    <IndexCheckAll />
                  </th>
                  <th class="DataTable--min-width-200">{t('core.lib.title')}</th>
                  <th class="DataTable--width-100 text-center">
                    <InputFilter
                      title={t('core.lib.status')}
                      {...{
                        value: config.filter.status,
                        'onUpdate:value': (value: any) => {
                          config.filter.status = value;
                        },
                      }}
                      options={statusOptions.value}
                    />
                  </th>
                  <th class="DataTable--width-100 text-center">{t('sitekit-shop.lib.product_index.price')}</th>
                  <th class="DataTable--width-100 text-center">{t('sitekit-shop.lib.product_index.sku_count')}</th>
                  <th class="DataTable--width-100 text-center">{t('sitekit-shop.lib.product_index.stock')}</th>
                  <th class="DataTable--width-150">{t('sitekit-shop.lib.product_index.updated')}</th>
                </tr>
              </thead>
              <tbody>
                {(products.value || []).map(function (product: ProductItem) {
                  return (
                    <tr class={active(product) ? 'check-item active' : 'check-item'} key={product.id}>
                      <td>
                        <input type="checkbox" name="id" value={product.id} />
                      </td>
                      <td>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '10px' }}>
                          {product.data && product.data.cover ? (
                            <img
                              src={product.data.cover}
                              alt=""
                              loading="lazy"
                              style={{
                                width: '44px',
                                height: '44px',
                                flex: 'none',
                                objectFit: 'cover',
                                borderRadius: '8px',
                                background: '#f3f4f6',
                              }}
                            />
                          ) : (
                            <span
                              style={{
                                width: '44px',
                                height: '44px',
                                flex: 'none',
                                borderRadius: '8px',
                                background: '#f3f4f6',
                              }}
                            />
                          )}
                          <a href={self.$url.route('admin/shop/product/edit', { id: product.id })}>{product.title}</a>
                        </div>
                      </td>
                      <td class="text-center">
                        <a
                          title={statusText(product)}
                          class={[
                            'icon-circle',
                            product.status == 0 ? 'icon-circle-warning' : '',
                            product.status == 1 ? 'icon-circle-success' : '',
                            product.status == 2 ? 'icon-circle-danger' : '',
                          ]
                            .filter(Boolean)
                            .join(' ')}
                          onClick={() => toggleStatus(product)}
                        >
                          <Icon name={''} size={'20'} />
                        </a>
                      </td>
                      <td class="text-center">{price(product)}</td>
                      <td class="text-center">{(product.skus || []).length}</td>
                      <td class="text-center">{stock(product)}</td>
                      <td>{formatDate(product.modified)}</td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          <IndexState
            loading={loading.value}
            error={error.value || ''}
            empty={!loading.value && !error.value && products.value.length === 0}
            emptyLabel={t('sitekit-shop.lib.product_index.no_products_found')}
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
  mountComponent(ProductIndex, { el: '#shop-product' });
});

export default ProductIndex;
