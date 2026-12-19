import { ready, mountComponent } from '@sitekit/core/runtime';
import { computed, defineComponent, getCurrentInstance, ref } from 'vue';

type Sku = {
  id: number;
  title: string;
  sku_code: string;
  price: number;
  compare_price: number;
  unit: string;
  unit_label: string;
  weight: number;
  available: number;
  in_stock: boolean;
  unlimited: boolean;
};

type ShopProductData = {
  product: { id: number; title: string; slug: string; cover: string; summary: string };
  skus: Sku[];
  currency: string;
  weight_visible: boolean;
  max_quantity: number;
  cart_url: string;
};

const ProductBuy = defineComponent({
  name: 'shop-product-buy',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: ShopProductData = (((window as any).$shopProduct || (window as any).shopProduct) || {
      product: {},
      skus: [],
    }) as ShopProductData;

    const defaultSku = data.skus.find((sku) => sku.in_stock) || data.skus[0] || null;
    const skuId = ref<number>(defaultSku ? Number(defaultSku.id) : 0);
    const quantity = ref<number>(1);
    const adding = ref(false);
    const message = ref('');
    const failed = ref(false);

    const sku = computed<Sku | null>(() => {
      return data.skus.find((item) => Number(item.id) === Number(skuId.value)) || null;
    });

    const maxQuantity = computed<number>(() => {
      const current = sku.value;

      if (!current || current.unlimited || current.available <= 0) {
        return data.max_quantity || 99;
      }

      return Math.max(1, Math.min(data.max_quantity || 99, current.available));
    });

    const price = computed<string>(() => {
      const current = sku.value;

      return current ? '¥' + (Number(current.price) / 100).toFixed(2) : '';
    });

    const comparePrice = computed<string>(() => {
      const current = sku.value;

      return current && Number(current.compare_price) > Number(current.price)
        ? '¥' + (Number(current.compare_price) / 100).toFixed(2)
        : '';
    });

    const stockLabel = computed<string>(() => {
      const current = sku.value;

      if (!current || !current.in_stock) {
        return self.$trans('sitekit-shop.lib.out_of_stock');
      }

      if (current.unlimited) {
        return self.$trans('sitekit-shop.lib.in_stock');
      }

      return self.$trans('sitekit-shop.lib.stock_left', { count: current.available });
    });

    function decrease(): void {
      quantity.value = Math.max(1, quantity.value - 1);
    }

    function increase(): void {
      quantity.value = Math.min(maxQuantity.value, quantity.value + 1);
    }

    function setQuantity(event: Event): void {
      const value = parseInt((event.target as HTMLInputElement).value || '1', 10);
      quantity.value = Math.max(1, Math.min(maxQuantity.value, isNaN(value) ? 1 : value));
    }

    function add(buyNow: boolean): void {
      if (adding.value) {
        return;
      }

      const current = sku.value;

      if (!current) {
        return;
      }

      if (!current.in_stock) {
        message.value = self.$trans('sitekit-shop.lib.out_of_stock');
        failed.value = true;

        return;
      }

      adding.value = true;
      message.value = '';
      failed.value = false;

      self.$http
        .post('api/shop/cart/add', { skuId: current.id, quantity: quantity.value })
        .then(
          function (res: any) {
            adding.value = false;
            message.value = self.$trans('sitekit-shop.lib.added_to_cart');
            failed.value = false;

            document.dispatchEvent(new CustomEvent('sitekit:cart-changed', { detail: res.data }));

            if (buyNow) {
              window.location.href = data.cart_url;
            }
          },
          function (res: any) {
            adding.value = false;
            failed.value = true;
            message.value = typeof res.data === 'string' && res.data ? res.data : self.$trans('core.lib.request_failed');
          }
        );
    }

    return function render() {
      const current = sku.value;

      return (
        <div class="ShopBuy">
          {data.skus.length > 1 && (
            <p class="Field">
              <label class="Field-label">{self.$trans('sitekit-shop.lib.choose_sku')}</label>
              <select
                class="Form-control"
                value={String(skuId.value)}
                onChange={(event: Event) => {
                  skuId.value = Number((event.target as HTMLSelectElement).value);
                  quantity.value = 1;
                  message.value = '';
                }}
              >
                {data.skus.map(function (item) {
                  return (
                    <option key={item.id} value={String(item.id)} disabled={!item.in_stock}>
                      {item.title || item.sku_code}
                    </option>
                  );
                })}
              </select>
            </p>
          )}

          {current && (
            <p class="ShopBuy-price">
              <strong>{price.value}</strong>
              {comparePrice.value && <del class="text-muted Space--start-sm">{comparePrice.value}</del>}
              <span class="text-muted Space--start-sm">
                {current.unit_label}
                {data.weight_visible !== false && current.weight > 0 ? ' / ' + current.weight + 'g' : ''}
              </span>
            </p>
          )}

          <p class={current && current.in_stock ? 'text-muted' : 'Tag Tag--danger'}>{stockLabel.value}</p>

          {current && current.in_stock && (
            <div class="Space">
              <div class="ShopBuy-quantity">
                <button class="Button" type="button" onClick={decrease} aria-label="-">
                  -
                </button>
                <input
                  class="Form-control ShopBuy-quantityInput"
                  type="number"
                  min="1"
                  max={String(maxQuantity.value)}
                  value={String(quantity.value)}
                  onInput={setQuantity}
                />
                <button class="Button" type="button" onClick={increase} aria-label="+">
                  +
                </button>
              </div>
            </div>
          )}

          <p class="Space">
            <button
              class="Button Button--primary Space--end-sm"
              type="button"
              disabled={adding.value || !current || !current.in_stock}
              onClick={() => add(false)}
            >
              {self.$trans('sitekit-shop.lib.add_to_cart')}
            </button>
            <button
              class="Button"
              type="button"
              disabled={adding.value || !current || !current.in_stock}
              onClick={() => add(true)}
            >
              {self.$trans('sitekit-shop.lib.buy_now')}
            </button>
          </p>

          {message.value && (
            <p class={failed.value ? 'text-danger' : 'text-success'} role="status">
              {message.value}
            </p>
          )}
        </div>
      );
    };
  },
});

ready(function () {
  mountComponent(ProductBuy, { el: '#shop-product-buy' });
});

export default ProductBuy;
