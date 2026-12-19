import { ready, mountComponent } from '@sitekit/core/runtime';
import { computed, defineComponent, getCurrentInstance, ref } from 'vue';
import { InputImage } from '@sitekit/core/components';
import { useTabs } from '@sitekit/core/composables';

type Sku = {
  id: number;
  sku_code: string;
  title: string;
  price: number;
  compare_price: number;
  cost_price: number;
  unit: string;
  weight: number;
  stock: number;
  daily_stock: number;
  daily_quota: number;
  status: number;
  priority: number;
  [key: string]: unknown;
};

type Product = {
  id?: number | null;
  title: string;
  slug: string;
  subtitle: string;
  summary: string;
  content: string;
  status: number;
  product_type: string;
  pricing_mode: string;
  stock_mode: string;
  fulfillment_type: string;
  seo_title: string;
  seo_description: string;
  priority: number;
  data?: { cover?: string; og_image?: string; gallery?: string[]; detail_images?: string[]; [key: string]: unknown };
  skus?: Sku[];
  [key: string]: unknown;
};

type Term = { id: number; title: string; parent_id?: number; [key: string]: unknown };

type ProductEditData = {
  product: Product;
  statuses?: Record<string, string>;
  productTypes?: Record<string, string>;
  pricingModes?: Record<string, string>;
  stockModes?: Record<string, string>;
  fulfillmentTypes?: Record<string, string>;
  units?: Record<string, string>;
  terms?: Term[];
  selection?: Record<string, number[]>;
};

const ProductEdit = defineComponent({
  name: 'shop-product-edit',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: ProductEditData = ((window as any).$data || {}) as ProductEditData;

    const product = ref<Product>(data.product);
    const selection = ref<number[]>((data.selection && data.selection.product_category) || []);
    const saveError = ref('');
    const saving = ref(false);
    const tabEl = ref<HTMLElement | null>(null);
    const contentEl = ref<HTMLElement | null>(null);

    product.value.data = product.value.data || {};
    product.value.skus = product.value.skus || [];

    const terms = data.terms || [];
    const units = data.units || {};

    const options = {
      statuses: data.statuses || {},
      productTypes: data.productTypes || {},
      pricingModes: data.pricingModes || {},
      stockModes: data.stockModes || {},
      fulfillmentTypes: data.fulfillmentTypes || {},
    };

    const preview = computed<string>(function () {
      return product.value.data && product.value.data.cover ? product.value.data.cover : '';
    });

    const gallery = computed<string[]>(function () {
      const value = product.value.data ? product.value.data.gallery : [];

      return Array.isArray(value) ? value : [];
    });

    function updateGallery(index: number, value: string): void {
      product.value.data = product.value.data || {};
      const list = Array.isArray(product.value.data.gallery) ? product.value.data.gallery.slice() : [];

      if (value === '') {
        list.splice(index, 1);
      } else {
        list[index] = value;
      }

      product.value.data.gallery = list;
    }

    function addGallery(): void {
      product.value.data = product.value.data || {};
      const list = Array.isArray(product.value.data.gallery) ? product.value.data.gallery.slice() : [];
      list.push('');
      product.value.data.gallery = list;
    }

    function removeGallery(index: number): void {
      product.value.data = product.value.data || {};
      const list = Array.isArray(product.value.data.gallery) ? product.value.data.gallery.slice() : [];
      list.splice(index, 1);
      product.value.data.gallery = list;
    }

    const detailImages = computed<string[]>(function () {
      const value = product.value.data ? product.value.data.detail_images : [];

      return Array.isArray(value) ? value : [];
    });

    function updateDetailImage(index: number, value: string): void {
      product.value.data = product.value.data || {};
      const list = Array.isArray(product.value.data.detail_images) ? product.value.data.detail_images.slice() : [];

      if (value === '') {
        list.splice(index, 1);
      } else {
        list[index] = value;
      }

      product.value.data.detail_images = list;
    }

    function addDetailImage(): void {
      product.value.data = product.value.data || {};
      const list = Array.isArray(product.value.data.detail_images) ? product.value.data.detail_images.slice() : [];
      list.push('');
      product.value.data.detail_images = list;
    }

    function removeDetailImage(index: number): void {
      product.value.data = product.value.data || {};
      const list = Array.isArray(product.value.data.detail_images) ? product.value.data.detail_images.slice() : [];
      list.splice(index, 1);
      product.value.data.detail_images = list;
    }

    function t(key: string, params?: Record<string, any>): string {
      return self.$trans(key, params);
    }

    function optionList(map: Record<string, string>): Array<{ value: string; label: string }> {
      return Object.keys(map).map(function (value: string) {
        return { value: value, label: t(map[value]) };
      });
    }

    function hasTerm(id: number): boolean {
      return selection.value.indexOf(id) !== -1;
    }

    function toggleTerm(id: number): void {
      const index = selection.value.indexOf(id);

      if (index === -1) {
        selection.value.push(id);
      } else {
        selection.value.splice(index, 1);
      }
    }

    function yuan(value: any): string {
      const cents = Number(value) || 0;

      return (cents / 100).toFixed(2);
    }

    function setMoney(sku: Sku, key: 'price' | 'compare_price' | 'cost_price', event: Event): void {
      const value = parseFloat((event.target as HTMLInputElement).value || '0');
      sku[key] = isNaN(value) ? 0 : Math.round(value * 100);
    }

    function setInt(sku: Sku, key: 'weight' | 'stock' | 'daily_stock' | 'daily_quota' | 'priority', event: Event): void {
      const value = parseInt((event.target as HTMLInputElement).value || '0', 10);
      sku[key] = isNaN(value) ? 0 : Math.max(0, value);
    }

    function addSku(): void {
      (product.value.skus as Sku[]).push({
        id: 0,
        sku_code: '',
        title: '',
        price: 0,
        compare_price: 0,
        cost_price: 0,
        unit: 'piece',
        weight: 0,
        stock: 0,
        daily_stock: 0,
        daily_quota: 0,
        status: 1,
        priority: (product.value.skus || []).length,
      });
    }

    function removeSku(index: number): void {
      (product.value.skus as Sku[]).splice(index, 1);
    }

    function save(): void {
      if (saving.value) {
        return;
      }

      if (!product.value.title || !product.value.title.trim()) {
        saveError.value = t('sitekit-shop.lib.title_required');
        return;
      }

      saving.value = true;
      saveError.value = '';

      const payload = {
        post: product.value,
        terms: { product_category: selection.value },
      };

      self
        .$resource('api/shop/product{/id}')
        .save({ id: product.value.id || 0 }, payload)
        .then(
          function (res: any) {
            const result = res.data;
            saving.value = false;

            if (!product.value.id && result.product && result.product.id) {
              window.history.replaceState({}, '', self.$url.route('admin/shop/product/edit', { id: result.product.id }));
            }

            product.value = result.product;
            product.value.data = product.value.data || {};
            product.value.skus = product.value.skus || [];
            selection.value = (result.terms && result.terms.product_category) || [];

            self.$toast(t('sitekit-shop.lib.product_saved'));
          },
          function (res: any) {
            saving.value = false;
            saveError.value = typeof res.data === 'string' && res.data ? res.data : t('core.lib.request_failed');
            self.$toast(saveError.value, 'danger');
          }
        );
    }

    useTabs(tabEl, { panels: contentEl });

    return function render() {
      function field(label: string, control: any): any {
        return (
          <div class="Field">
            <label class="Field-label">{label}</label>
            <div class="Field-controls">{control}</div>
          </div>
        );
      }

      function input(value: string, onInput: (event: Event) => void, type: string = 'text'): any {
        return <input class="Form-control" type={type} value={value} onInput={onInput} />;
      }

      function select(value: any, onChange: (event: Event) => void, items: Array<{ value: string; label: string }>): any {
        return (
          <select class="Form-control" value={String(value)} onChange={onChange}>
            {items.map(function (item) {
              return (
                <option key={item.value} value={item.value}>
                  {item.label}
                </option>
              );
            })}
          </select>
        );
      }

      return (
        <form
          id="shop-product-edit"
          class="Form"
          onSubmit={(event: Event) => {
            event.preventDefault();
            save();
          }}
        >
          <div class="Space Cluster Cluster--between Cluster--wrap">
            <h2>{t(product.value.id ? 'sitekit-shop.lib.edit_product' : 'sitekit-shop.lib.add_product')}</h2>
            <div>
              <a class="Button Space--end-sm" href={self.$url.route('admin/shop/product')}>
                {t(product.value.id ? 'core.lib.close' : 'core.lib.cancel')}
              </a>
              <button class="Button Button--primary" type="submit" disabled={saving.value}>
                {t('core.lib.save')}
              </button>
            </div>
          </div>

          {saveError.value && (
            <p class="text-danger" role="alert">
              {saveError.value}
            </p>
          )}

          <div class="Grid Grid--large" data-grid-margin>
            <div class="Span--2-3">
              <ul class="TabBar" ref={tabEl}>
                <li>
                  <a>{t('sitekit-shop.lib.product_edit.basic')}</a>
                </li>
                <li>
                  <a>{t('sitekit-shop.lib.product_edit.skus')}</a>
                </li>
                <li>
                  <a>{t('sitekit-shop.lib.product_edit.images')}</a>
                </li>
              </ul>

              <div class="TabBar-panels" ref={contentEl}>
              <div>
              <div class="Surface">
                {field(
                  t('core.lib.title'),
                  input(product.value.title, (event: Event) => {
                    product.value.title = (event.target as HTMLInputElement).value;
                  })
                )}
                {field(
                  t('sitekit-shop.lib.product_edit.subtitle'),
                  input(product.value.subtitle || '', (event: Event) => {
                    product.value.subtitle = (event.target as HTMLInputElement).value;
                  })
                )}
                {field(
                  t('core.lib.slug'),
                  input(product.value.slug || '', (event: Event) => {
                    product.value.slug = (event.target as HTMLInputElement).value;
                  })
                )}
                {field(
                  t('sitekit-shop.lib.product_edit.summary'),
                  <textarea
                    class="Form-control"
                    rows="3"
                    value={product.value.summary || ''}
                    onInput={(event: Event) => {
                      product.value.summary = (event.target as HTMLTextAreaElement).value;
                    }}
                  ></textarea>
                )}
                {field(
                  t('sitekit-shop.lib.product_edit.content'),
                  <textarea
                    class="Form-control"
                    rows="10"
                    value={product.value.content || ''}
                    onInput={(event: Event) => {
                      product.value.content = (event.target as HTMLTextAreaElement).value;
                    }}
                  ></textarea>
                )}
              </div>
              </div>

              <div>
              <div class="Surface">
                {(product.value.skus || []).length === 0 && (
                  <p class="text-muted">{t('sitekit-shop.lib.product_edit.no_sku')}</p>
                )}

                {(product.value.skus || []).map(function (sku: Sku, index: number) {
                  return (
                    <div
                      key={index}
                      style={{
                        padding: '16px',
                        marginBottom: '14px',
                        border: '1px solid #e5e7eb',
                        borderRadius: '10px',
                        background: '#fbfcfd',
                      }}
                    >
                      <div class="Cluster Cluster--between Cluster--middle Space--bottom-sm">
                        <strong>
                          {t('sitekit-shop.lib.product_edit.skus')} #{index + 1}
                        </strong>
                        <button class="Button Button--small Button--danger" type="button" onClick={() => removeSku(index)}>
                          {t('sitekit-shop.lib.product_edit.remove_sku')}
                        </button>
                      </div>

                      <div class="Grid Grid--small">
                        <div class="Span--md-1-2">
                          {field(
                            t('sitekit-shop.lib.product_edit.sku_title'),
                            input(sku.title, (event: Event) => {
                              sku.title = (event.target as HTMLInputElement).value;
                            })
                          )}
                        </div>
                        <div class="Span--md-1-2">
                          {field(
                            t('sitekit-shop.lib.product_edit.sku_code'),
                            input(sku.sku_code, (event: Event) => {
                              sku.sku_code = (event.target as HTMLInputElement).value;
                            })
                          )}
                        </div>
                        <div class="Span--md-1-2">
                          {field(
                            t('sitekit-shop.lib.product_index.price'),
                            <input
                              class="Form-control"
                              type="number"
                              step="0.01"
                              value={yuan(sku.price)}
                              onInput={(event: Event) => setMoney(sku, 'price', event)}
                            />
                          )}
                        </div>
                        <div class="Span--md-1-2">
                          {field(
                            t('sitekit-shop.lib.product_edit.compare_price'),
                            <input
                              class="Form-control"
                              type="number"
                              step="0.01"
                              value={yuan(sku.compare_price)}
                              onInput={(event: Event) => setMoney(sku, 'compare_price', event)}
                            />
                          )}
                        </div>
                        <div class="Span--md-1-2">
                          {field(
                            t('sitekit-shop.lib.product_edit.cost_price'),
                            <input
                              class="Form-control"
                              type="number"
                              step="0.01"
                              value={yuan(sku.cost_price)}
                              onInput={(event: Event) => setMoney(sku, 'cost_price', event)}
                            />
                          )}
                        </div>
                        <div class="Span--md-1-2">
                          {field(
                            t('sitekit-shop.lib.product_edit.unit'),
                            select(
                              sku.unit,
                              (event: Event) => {
                                sku.unit = (event.target as HTMLSelectElement).value;
                              },
                              optionList(units)
                            )
                          )}
                        </div>
                        <div class="Span--md-1-2">
                          {field(
                            t('sitekit-shop.lib.product_edit.weight'),
                            <input
                              class="Form-control"
                              type="number"
                              value={String(sku.weight || 0)}
                              onInput={(event: Event) => setInt(sku, 'weight', event)}
                            />
                          )}
                        </div>
                        <div class="Span--md-1-2">
                          {field(
                            t('sitekit-shop.lib.product_index.stock'),
                            <input
                              class="Form-control"
                              type="number"
                              value={String(sku.stock || 0)}
                              onInput={(event: Event) => setInt(sku, 'stock', event)}
                            />
                          )}
                        </div>
                        <div class="Span--md-1-2">
                          {field(
                            t('sitekit-shop.lib.product_edit.daily_quota'),
                            <>
                              <input
                                class="Form-control"
                                type="number"
                                value={String(sku.daily_quota || 0)}
                                onInput={(event: Event) => setInt(sku, 'daily_quota', event)}
                              />
                              <p class="text-muted text-small">
                                {t('sitekit-shop.lib.product_edit.daily_remaining', { count: Number(sku.daily_stock || 0) })}
                              </p>
                            </>
                          )}
                        </div>
                        <div class="Span--md-1-2">
                          {field(
                            t('core.lib.status'),
                            <select
                              class="Form-control"
                              value={String(sku.status)}
                              onChange={(event: Event) => {
                                sku.status = Number((event.target as HTMLSelectElement).value);
                              }}
                            >
                              <option value="1">{t('core.lib.enabled')}</option>
                              <option value="0">{t('core.lib.disabled')}</option>
                            </select>
                          )}
                        </div>
                      </div>
                    </div>
                  );
                })}

                <p>
                  <button class="Button" type="button" onClick={addSku}>
                    {t('sitekit-shop.lib.product_edit.add_sku')}
                  </button>
                </p>
              </div>
              </div>

              <div>
              <div class="Surface">
                <div class="Field">
                  <label class="Field-label">{t('sitekit-shop.lib.product_edit.cover')}</label>
                  <div class="Field-controls">
                    <InputImage
                      source={preview.value}
                      {...{
                        'onUpdate:source': (value: string) => {
                          product.value.data = product.value.data || {};
                          product.value.data.cover = value;
                        },
                      }}
                    />
                  </div>
                </div>

                <div class="Field">
                  <label class="Field-label">{t('sitekit-shop.lib.product_edit.gallery')}</label>
                  <div class="Field-controls">
                    <p class="text-muted text-small">{t('sitekit-shop.lib.product_edit.gallery_hint')}</p>

                    {gallery.value.map(function (image, index) {
                      return (
                        <div key={index} class="Cluster Cluster--middle Space--bottom-sm" style={{ gap: '10px' }}>
                          <div class="Span--1-1">
                            <InputImage
                              source={image}
                              {...{
                                'onUpdate:source': (value: string) => {
                                  updateGallery(index, value);
                                },
                              }}
                            />
                          </div>
                          <button class="Button Button--small Button--danger" type="button" onClick={() => removeGallery(index)}>
                            {t('sitekit-shop.lib.product_edit.remove_image')}
                          </button>
                        </div>
                      );
                    })}

                    <button class="Button" type="button" onClick={addGallery}>
                      {t('sitekit-shop.lib.product_edit.add_gallery')}
                    </button>
                  </div>
                </div>

                <div class="Field">
                  <label class="Field-label">{t('sitekit-shop.lib.product_edit.detail_images')}</label>
                  <div class="Field-controls">
                    <p class="text-muted text-small">{t('sitekit-shop.lib.product_edit.detail_images_hint')}</p>

                    {detailImages.value.map(function (image, index) {
                      return (
                        <div key={index} class="Cluster Cluster--middle Space--bottom-sm" style={{ gap: '10px' }}>
                          <div class="Span--1-1">
                            <InputImage
                              source={image}
                              {...{
                                'onUpdate:source': (value: string) => {
                                  updateDetailImage(index, value);
                                },
                              }}
                            />
                          </div>
                          <button class="Button Button--small Button--danger" type="button" onClick={() => removeDetailImage(index)}>
                            {t('sitekit-shop.lib.product_edit.remove_image')}
                          </button>
                        </div>
                      );
                    })}

                    <button class="Button" type="button" onClick={addDetailImage}>
                      {t('sitekit-shop.lib.product_edit.add_detail_image')}
                    </button>
                  </div>
                </div>

                <div class="Field">
                  <label class="Field-label">{t('sitekit-shop.lib.product_edit.og_image')}</label>
                  <div class="Field-controls">
                    <InputImage
                      source={product.value.data && product.value.data.og_image ? product.value.data.og_image : ''}
                      {...{
                        'onUpdate:source': (value: string) => {
                          product.value.data = product.value.data || {};
                          product.value.data.og_image = value;
                        },
                      }}
                    />
                  </div>
                </div>
              </div>
              </div>
              </div>
            </div>

            <div class="Span--1-3">
              <div class="Surface">
                <h3 class="Surface-title">{t('sitekit-shop.lib.product_edit.publish_settings')}</h3>

                {field(
                  t('core.lib.status'),
                  select(
                    product.value.status,
                    (event: Event) => {
                      product.value.status = Number((event.target as HTMLSelectElement).value);
                    },
                    optionList(options.statuses)
                  )
                )}
                {field(
                  t('sitekit-shop.lib.product_type_label'),
                  select(
                    product.value.product_type,
                    (event: Event) => {
                      product.value.product_type = (event.target as HTMLSelectElement).value;
                    },
                    optionList(options.productTypes)
                  )
                )}
                {field(
                  t('sitekit-shop.lib.pricing_label'),
                  select(
                    product.value.pricing_mode,
                    (event: Event) => {
                      product.value.pricing_mode = (event.target as HTMLSelectElement).value;
                    },
                    optionList(options.pricingModes)
                  )
                )}
                {field(
                  t('sitekit-shop.lib.stock_label'),
                  select(
                    product.value.stock_mode,
                    (event: Event) => {
                      product.value.stock_mode = (event.target as HTMLSelectElement).value;
                    },
                    optionList(options.stockModes)
                  )
                )}
                {field(
                  t('sitekit-shop.lib.fulfillment_label'),
                  select(
                    product.value.fulfillment_type,
                    (event: Event) => {
                      product.value.fulfillment_type = (event.target as HTMLSelectElement).value;
                    },
                    optionList(options.fulfillmentTypes)
                  )
                )}
                {field(
                  t('sitekit-shop.lib.product_edit.priority'),
                  <input
                    class="Form-control"
                    type="number"
                    value={String(product.value.priority || 0)}
                    onInput={(event: Event) => {
                      product.value.priority = Number((event.target as HTMLInputElement).value) || 0;
                    }}
                  />
                )}
              </div>

              <div class="Surface">
                <h3 class="Surface-title">{t('sitekit-shop.lib.product_categories')}</h3>

                {terms.length === 0 && <p class="text-muted">{t('sitekit-shop.lib.category.no_categories')}</p>}

                {terms.map(function (term: Term) {
                  return (
                    <p key={term.id}>
                      <label>
                        <input
                          type="checkbox"
                          checked={hasTerm(term.id)}
                          onChange={() => {
                            toggleTerm(term.id);
                          }}
                        />{' '}
                        {term.title}
                      </label>
                    </p>
                  );
                })}
              </div>

              <div class="Surface">
                <h3 class="Surface-title">{t('sitekit-shop.lib.product_edit.seo')}</h3>

                {field(
                  t('core.lib.title'),
                  input(product.value.seo_title || '', (event: Event) => {
                    product.value.seo_title = (event.target as HTMLInputElement).value;
                  })
                )}
                {field(
                  t('core.lib.description'),
                  <textarea
                    class="Form-control"
                    rows="4"
                    value={product.value.seo_description || ''}
                    onInput={(event: Event) => {
                      product.value.seo_description = (event.target as HTMLTextAreaElement).value;
                    }}
                  ></textarea>
                )}
              </div>
            </div>
          </div>
        </form>
      );
    };
  },
});

ready(function () {
  mountComponent(ProductEdit, { el: '#shop-product-edit' });
});

export default ProductEdit;
