import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, onMounted, ref } from 'vue';

type CartItem = {
  id: number;
  sku_id: number;
  quantity: number;
  price: number;
  amount: number;
  in_stock: boolean;
  available: number;
  sku: { id: number; sku_code: string; title: string; unit: string; weight: number };
  product: { id: number; title: string; slug: string; cover: string; url: string };
};

type CartPayload = {
  items: CartItem[];
  count: number;
  subtotal: number;
  currency: string;
  weight_visible: boolean;
};

const Cart = defineComponent({
  name: 'shop-cart',
  setup() {
    const self = getCurrentInstance()!.proxy as any;

    const cart = ref<CartPayload>({ items: [], count: 0, subtotal: 0, currency: 'CNY', weight_visible: true });
    const loading = ref(true);
    const error = ref('');
    const busy = ref<number | null>(null);

    const shopUrl = self.$url.route('shop');

    function money(cents: number): string {
      return '¥' + (Number(cents) / 100).toFixed(2);
    }

    function apply(payload: CartPayload): void {
      cart.value = payload;
      document.dispatchEvent(new CustomEvent('sitekit:cart-changed', { detail: payload }));
    }

    function failure(res: any): void {
      error.value = typeof res.data === 'string' && res.data ? res.data : self.$trans('core.lib.request_failed');
    }

    function load(): void {
      loading.value = true;
      error.value = '';

      self.$http.get('api/shop/cart').then(
        function (res: any) {
          loading.value = false;
          apply(res.data);
        },
        function (res: any) {
          loading.value = false;
          failure(res);
        }
      );
    }

    function update(item: CartItem, value: number): void {
      if (busy.value !== null) {
        return;
      }

      busy.value = item.id;

      self.$http.post('api/shop/cart/update/' + item.id, { quantity: value }).then(
        function (res: any) {
          busy.value = null;
          apply(res.data);
        },
        function (res: any) {
          busy.value = null;
          failure(res);
          load();
        }
      );
    }

    function remove(item: CartItem): void {
      if (busy.value !== null) {
        return;
      }

      busy.value = item.id;

      self.$http.delete('api/shop/cart/item/' + item.id).then(
        function (res: any) {
          busy.value = null;
          apply(res.data);
        },
        function (res: any) {
          busy.value = null;
          failure(res);
        }
      );
    }

    function clear(): void {
      if (!window.confirm(self.$trans('sitekit-shop.lib.cart_clear_confirm'))) {
        return;
      }

      self.$http.delete('api/shop/cart').then(
        function (res: any) {
          apply(res.data);
        },
        failure
      );
    }

    onMounted(load);

    return function render() {
      return (
        <div>
          {loading.value && <p class="text-muted">{self.$trans('sitekit-shop.lib.cart_loading')}</p>}

          {error.value && (
            <p class="text-danger" role="alert">
              {error.value}
            </p>
          )}

          {!loading.value && cart.value.items.length === 0 && (
            <div>
              <p class="text-muted">{self.$trans('sitekit-shop.lib.cart_empty')}</p>
              <a class="Button Button--primary" href={shopUrl}>
                {self.$trans('sitekit-shop.lib.continue_shopping')}
              </a>
            </div>
          )}

          {cart.value.items.length > 0 && (
            <div>
              <div class="scroll">
                <table class="DataTable DataTable--middle">
                  <thead>
                    <tr>
                      <th>{self.$trans('sitekit-shop.lib.product')}</th>
                      <th class="DataTable--width-100">{self.$trans('sitekit-shop.lib.price')}</th>
                      <th class="DataTable--width-150">{self.$trans('sitekit-shop.lib.quantity')}</th>
                      <th class="DataTable--width-100">{self.$trans('sitekit-shop.lib.amount')}</th>
                      <th class="DataTable--width-minimum"></th>
                    </tr>
                  </thead>
                  <tbody>
                    {cart.value.items.map(function (item) {
                      return (
                        <tr key={item.id}>
                          <td>
                            <div class="ShopCart-product">
                              {item.product.cover && <img class="ShopCart-thumb" src={item.product.cover} alt={item.product.title} />}
                              <div>
                                <a href={item.product.url}>{item.product.title}</a>
                                <div class="text-muted">
                                  {item.sku.title || item.sku.sku_code}
                                  {cart.value.weight_visible !== false && item.sku.weight > 0 ? ' · ' + item.sku.weight + 'g' : ''}
                                </div>
                                {!item.in_stock && <div class="Tag Tag--danger">{self.$trans('sitekit-shop.lib.out_of_stock')}</div>}
                              </div>
                            </div>
                          </td>
                          <td>{money(item.price)}</td>
                          <td>
                            <div class="ShopBuy-quantity">
                              <button
                                class="Button"
                                type="button"
                                onClick={() => update(item, Math.max(1, item.quantity - 1))}
                              >
                                -
                              </button>
                              <input
                                class="Form-control ShopBuy-quantityInput"
                                type="number"
                                min="1"
                                value={String(item.quantity)}
                                onChange={(event: Event) => {
                                  const value = parseInt((event.target as HTMLInputElement).value || '1', 10);
                                  update(item, isNaN(value) ? 1 : Math.max(1, value));
                                }}
                              />
                              <button class="Button" type="button" onClick={() => update(item, item.quantity + 1)}>
                                +
                              </button>
                            </div>
                          </td>
                          <td>{money(item.amount)}</td>
                          <td>
                            <a
                              href="#"
                              onClick={(event: Event) => {
                                event.preventDefault();
                                remove(item);
                              }}
                            >
                              {self.$trans('core.lib.delete')}
                            </a>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              <div class="Cluster Cluster--between Cluster--middle Space">
                <div>
                  <strong>{self.$trans('sitekit-shop.lib.subtotal')}：{money(cart.value.subtotal)}</strong>
                  <div class="text-muted">{self.$trans('sitekit-shop.lib.shipping_at_checkout')}</div>
                </div>
                <div>
                  <a class="Button Button--primary Space--end-sm" href={self.$url.route('shop/checkout')}>
                    {self.$trans('sitekit-shop.lib.checkout')}
                  </a>
                  <a class="Button Space--end-sm" href={shopUrl}>
                    {self.$trans('sitekit-shop.lib.continue_shopping')}
                  </a>
                  <button class="Button" type="button" onClick={clear}>
                    {self.$trans('sitekit-shop.lib.cart_clear')}
                  </button>
                </div>
              </div>
            </div>
          )}
        </div>
      );
    };
  },
});

ready(function () {
  mountComponent(Cart, { el: '#shop-cart' });
});

export default Cart;
