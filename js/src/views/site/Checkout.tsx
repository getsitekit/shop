import { ready, mountComponent } from '@sitekit/core/runtime';
import { computed, defineComponent, getCurrentInstance, onMounted, reactive, ref } from 'vue';

type CheckoutItem = {
  product_id: number;
  title: string;
  slug: string;
  cover: string;
  url: string;
  sku_title: string;
  sku_code: string;
  unit: string;
  weight: number;
  quantity: number;
  price: number;
  amount: number;
  in_stock: boolean;
  available: number;
};

type CheckoutData = {
  items: CheckoutItem[];
  count: number;
  subtotal: number;
  quote: {
    currency: string;
    subtotal: number;
    shipping_fee: number;
    discount: number;
    adjustment: number;
    total: number;
  };
  empty: boolean;
  config: {
    currency: string;
    payment_methods: string[];
    delivery_methods: string[];
    requires_shipping: boolean;
    fulfillment_type: string;
    delivery_slots: boolean;
    weight_visible: boolean;
    require_login: boolean;
    is_authenticated: boolean;
  };
};

const Checkout = defineComponent({
  name: 'shop-checkout',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: CheckoutData = ((window as any).$checkout || {
      items: [],
      count: 0,
      subtotal: 0,
      quote: { currency: 'CNY', subtotal: 0, shipping_fee: 0, discount: 0, adjustment: 0, total: 0 },
      empty: true,
      config: {
        currency: 'CNY',
        payment_methods: ['bank_transfer'],
        delivery_methods: ['shipping'],
        requires_shipping: true,
        fulfillment_type: 'shipping',
        delivery_slots: false,
        weight_visible: true,
        require_login: false,
        is_authenticated: false,
      },
    }) as CheckoutData;

    const state = reactive<CheckoutData>(JSON.parse(JSON.stringify(data)));

    const form = reactive({
      contact_name: '',
      contact_phone: '',
      contact_email: '',
      shipping_region: '',
      shipping_detail: '',
      delivery_method: state.config.delivery_methods[0] || 'shipping',
      delivery_date: '',
      delivery_slot: '',
      payment_method: state.config.payment_methods[0] || 'bank_transfer',
      customer_note: '',
      invoice_type: 'personal',
      invoice_title: '',
      invoice_tax_no: '',
      invoice_email: '',
    });

    const submitting = ref(false);
    const error = ref('');
    const idempotencyKey = ref('');

    function t(key: string, params?: Record<string, any>): string {
      return self.$trans(key, params);
    }

    function money(cents: number): string {
      return '¥' + (Number(cents) / 100).toFixed(2);
    }

    function optionLabel(group: string, value: string): string {
      return t('sitekit-shop.lib.' + group + '.' + value);
    }

    const needAddress = computed<boolean>(() => state.config.requires_shipping !== false && form.delivery_method !== 'pickup');

    function todayString(): string {
      const now = new Date();

      return (
        now.getFullYear() +
        '-' +
        String(now.getMonth() + 1).padStart(2, '0') +
        '-' +
        String(now.getDate()).padStart(2, '0')
      );
    }

    function generateKey(): string {
      const cryptoObject = window.crypto as Crypto | undefined;

      if (cryptoObject && typeof cryptoObject.randomUUID === 'function') {
        return cryptoObject.randomUUID();
      }

      return 'idem-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    }

    function refreshQuote(): void {
      self.$http.get('api/shop/checkout', { params: { delivery_method: form.delivery_method } }).then(function (res: any) {
        const payload: CheckoutData = res.data;
        state.quote = payload.quote;
        state.items = payload.items;
        state.subtotal = payload.subtotal;
        state.count = payload.count;
      });
    }

    function submit(): void {
      if (submitting.value) {
        return;
      }

      error.value = '';

      if (!form.contact_name.trim()) {
        error.value = t('sitekit-shop.lib.contact_name_required');
        return;
      }

      if (!form.contact_phone.trim()) {
        error.value = t('sitekit-shop.lib.contact_phone_required');
        return;
      }

      if (needAddress.value && !form.shipping_region.trim()) {
        error.value = t('sitekit-shop.lib.shipping_region_required');
        return;
      }

      if (needAddress.value && !form.shipping_detail.trim()) {
        error.value = t('sitekit-shop.lib.shipping_detail_required');
        return;
      }

      submitting.value = true;

      const payload = {
        contact_name: form.contact_name,
        contact_phone: form.contact_phone,
        contact_email: form.contact_email,
        shipping_address: [form.shipping_region.trim(), form.shipping_detail.trim()].filter(Boolean).join(' '),
        delivery_method: form.delivery_method,
        delivery_date: form.delivery_date,
        delivery_slot: form.delivery_slot,
        payment_method: form.payment_method,
        customer_note: form.customer_note,
        invoice_type: form.invoice_type,
        invoice_title: form.invoice_title,
        invoice_tax_no: form.invoice_tax_no,
        invoice_email: form.invoice_email,
        idempotency_key: idempotencyKey.value,
      };

      self.$http.post('api/shop/checkout', { data: payload }).then(
        function (res: any) {
          submitting.value = false;

          if (res.data && res.data.query_url) {
            window.location.href = res.data.query_url;
          }
        },
        function (res: any) {
          submitting.value = false;
          error.value = typeof res.data === 'string' && res.data ? res.data : t('core.lib.request_failed');
        }
      );
    }

    onMounted(function () {
      idempotencyKey.value = generateKey();
    });

    return function render() {
      if (state.empty) {
        return (
          <div>
            <p class="text-muted">{t('sitekit-shop.lib.cart_empty')}</p>
            <a class="Button Button--primary" href={self.$url.route('shop')}>
              {t('sitekit-shop.lib.continue_shopping')}
            </a>
          </div>
        );
      }

      const companyInvoice = form.invoice_type === 'company';

      function field(label: string, control: any, required: boolean = false, hint: string = ''): any {
        return (
          <div class="Field">
            <label class="Field-label">
              {label}
              {required ? ' *' : ''}
            </label>
            <div class="Field-controls">
              {control}
              {hint && <p class="ShopCheckout-fieldHint">{hint}</p>}
            </div>
          </div>
        );
      }

      return (
        <div class="ShopCheckout">
          <ol class="ShopCheckout-steps">
            <li class="is-done">
              <span>1</span>
              {t('sitekit-shop.lib.checkout_step_cart')}
            </li>
            <li class="is-active">
              <span>2</span>
              {t('sitekit-shop.lib.checkout_step_info')}
            </li>
            <li>
              <span>3</span>
              {t('sitekit-shop.lib.checkout_step_payment')}
            </li>
          </ol>

          <form
            class="Form"
            onSubmit={(event: Event) => {
              event.preventDefault();
              submit();
            }}
          >
            {error.value && (
              <div class="ShopCheckout-alert" role="alert">
                {error.value}
              </div>
            )}

            <div class="ShopCheckout-layout">
              <div class="ShopCheckout-main">
                <section class="ShopCheckout-section">
                  <header class="ShopCheckout-head">
                    <h2>{t('sitekit-shop.lib.shipping_contact_info')}</h2>
                    <p>{t('sitekit-shop.lib.shipping_contact_hint')}</p>
                  </header>

                  <div class="ShopCheckout-grid2">
                    {field(
                      t('sitekit-shop.lib.contact_name'),
                      <input
                        class="Form-control"
                        type="text"
                        autocomplete="name"
                        value={form.contact_name}
                        onInput={(event: Event) => {
                          form.contact_name = (event.target as HTMLInputElement).value;
                        }}
                      />,
                      true
                    )}
                    {field(
                      t('sitekit-shop.lib.contact_phone'),
                      <input
                        class="Form-control"
                        type="tel"
                        autocomplete="tel"
                        value={form.contact_phone}
                        onInput={(event: Event) => {
                          form.contact_phone = (event.target as HTMLInputElement).value;
                        }}
                      />,
                      true
                    )}
                  </div>

                  {field(
                    t('sitekit-shop.lib.contact_email'),
                    <input
                      class="Form-control"
                      type="email"
                      autocomplete="email"
                      value={form.contact_email}
                      onInput={(event: Event) => {
                        form.contact_email = (event.target as HTMLInputElement).value;
                      }}
                    />,
                    false,
                    t('sitekit-shop.lib.contact_email_hint')
                  )}

                  {state.config.requires_shipping !== false && (
                    <div class="Field">
                      <label class="Field-label">{t('sitekit-shop.lib.delivery_method_label')}</label>
                      <div class="Field-controls">
                        <div class="ShopCheckout-options">
                          {state.config.delivery_methods.map(function (method) {
                            return (
                              <label
                                key={method}
                                class={
                                  'ShopCheckout-option' + (form.delivery_method === method ? ' is-selected' : '')
                                }
                              >
                                <input
                                  type="radio"
                                  name="delivery_method"
                                  value={method}
                                  checked={form.delivery_method === method}
                                  onChange={() => {
                                    form.delivery_method = method;
                                    refreshQuote();
                                  }}
                                />
                                <span class="ShopCheckout-optionTitle">{optionLabel('delivery_method', method)}</span>
                                <span class="ShopCheckout-optionHint">
                                  {t('sitekit-shop.lib.delivery_method_hint.' + method)}
                                </span>
                              </label>
                            );
                          })}
                        </div>
                      </div>
                    </div>
                  )}

                  {state.config.requires_shipping === false && (
                    <p class="text-muted">
                      {t('sitekit-shop.lib.fulfillment_note.' + state.config.fulfillment_type)}
                    </p>
                  )}

                  {needAddress.value && (
                    <div>
                      {field(
                        t('sitekit-shop.lib.shipping_region'),
                        <input
                          class="Form-control"
                          type="text"
                          autocomplete="address-level1"
                          placeholder={t('sitekit-shop.lib.shipping_region_placeholder')}
                          value={form.shipping_region}
                          onInput={(event: Event) => {
                            form.shipping_region = (event.target as HTMLInputElement).value;
                          }}
                        />,
                        true
                      )}
                      {field(
                        t('sitekit-shop.lib.shipping_detail'),
                        <textarea
                          class="Form-control"
                          rows="3"
                          autocomplete="street-address"
                          placeholder={t('sitekit-shop.lib.shipping_detail_placeholder')}
                          value={form.shipping_detail}
                          onInput={(event: Event) => {
                            form.shipping_detail = (event.target as HTMLTextAreaElement).value;
                          }}
                        ></textarea>,
                        true,
                        t('sitekit-shop.lib.shipping_detail_hint')
                      )}
                    </div>
                  )}

                  {state.config.delivery_slots && (
                    <div class="ShopCheckout-grid2">
                      {field(
                        t('sitekit-shop.lib.delivery_date'),
                        <input
                          class="Form-control"
                          type="date"
                          min={todayString()}
                          value={form.delivery_date}
                          onInput={(event: Event) => {
                            form.delivery_date = (event.target as HTMLInputElement).value;
                          }}
                        />
                      )}
                      {field(
                        t('sitekit-shop.lib.delivery_slot'),
                        <input
                          class="Form-control"
                          type="text"
                          placeholder="09:00-12:00"
                          value={form.delivery_slot}
                          onInput={(event: Event) => {
                            form.delivery_slot = (event.target as HTMLInputElement).value;
                          }}
                        />
                      )}
                    </div>
                  )}
                </section>

                <section class="ShopCheckout-section">
                  <header class="ShopCheckout-head">
                    <h2>{t('sitekit-shop.lib.payment_method_label')}</h2>
                    <p>{t('sitekit-shop.lib.payment_info_hint')}</p>
                  </header>

                  <div class="ShopCheckout-options">
                    {state.config.payment_methods.map(function (method) {
                      return (
                        <label
                          key={method}
                          class={'ShopCheckout-option' + (form.payment_method === method ? ' is-selected' : '')}
                        >
                          <input
                            type="radio"
                            name="payment_method"
                            value={method}
                            checked={form.payment_method === method}
                            onChange={() => {
                              form.payment_method = method;
                            }}
                          />
                          <span class="ShopCheckout-optionTitle">{optionLabel('payment_method', method)}</span>
                          <span class="ShopCheckout-optionHint">
                            {t('sitekit-shop.lib.payment_method_hint.' + method)}
                          </span>
                        </label>
                      );
                    })}
                  </div>
                </section>

                <section class="ShopCheckout-section">
                  <header class="ShopCheckout-head">
                    <h2>{t('sitekit-shop.lib.invoice_and_note')}</h2>
                  </header>

                  {field(
                    t('sitekit-shop.lib.invoice'),
                    <select
                      class="Form-control"
                      value={form.invoice_type}
                      onChange={(event: Event) => {
                        form.invoice_type = (event.target as HTMLSelectElement).value;
                      }}
                    >
                      <option value="personal">{t('sitekit-shop.lib.invoice_type.personal')}</option>
                      <option value="company">{t('sitekit-shop.lib.invoice_type.company')}</option>
                    </select>
                  )}

                  {companyInvoice && (
                    <div class="ShopCheckout-grid2">
                      {field(
                        t('sitekit-shop.lib.invoice_title'),
                        <input
                          class="Form-control"
                          type="text"
                          value={form.invoice_title}
                          onInput={(event: Event) => {
                            form.invoice_title = (event.target as HTMLInputElement).value;
                          }}
                        />
                      )}
                      {field(
                        t('sitekit-shop.lib.invoice_tax_no'),
                        <input
                          class="Form-control"
                          type="text"
                          value={form.invoice_tax_no}
                          onInput={(event: Event) => {
                            form.invoice_tax_no = (event.target as HTMLInputElement).value;
                          }}
                        />
                      )}
                    </div>
                  )}

                  {field(
                    t('sitekit-shop.lib.invoice_email'),
                    <input
                      class="Form-control"
                      type="email"
                      value={form.invoice_email}
                      onInput={(event: Event) => {
                        form.invoice_email = (event.target as HTMLInputElement).value;
                      }}
                    />
                  )}

                  {field(
                    t('sitekit-shop.lib.customer_note'),
                    <textarea
                      class="Form-control"
                      rows="3"
                      value={form.customer_note}
                      onInput={(event: Event) => {
                        form.customer_note = (event.target as HTMLTextAreaElement).value;
                      }}
                    ></textarea>
                  )}
                </section>
              </div>

              <aside class="ShopCheckout-aside">
                <div class="ShopCheckout-summary">
                  <div class="ShopCheckout-summaryHead">
                    <h2>{t('sitekit-shop.lib.order_summary')}</h2>
                    <span class="ShopCheckout-count">{t('sitekit-shop.lib.item_count', { count: state.count })}</span>
                  </div>

                  <ul class="ShopCheckout-items">
                    {state.items.map(function (item) {
                      return (
                        <li key={item.product_id + '-' + item.sku_code} class="ShopCheckout-item">
                          {item.cover ? (
                            <img class="ShopCheckout-thumb" src={item.cover} alt={item.title} />
                          ) : (
                            <span class="ShopCheckout-thumb"></span>
                          )}
                          <div>
                            <a class="ShopCheckout-itemTitle" href={item.url}>
                              {item.title}
                            </a>
                            <div class="ShopCheckout-itemMeta">
                              {item.sku_title || item.sku_code} · ×{item.quantity}
                              {state.config.weight_visible !== false && item.weight > 0 ? ' · ' + item.weight + 'g' : ''}
                            </div>
                          </div>
                          <div class="ShopCheckout-itemAmount">{money(item.amount)}</div>
                        </li>
                      );
                    })}
                  </ul>

                  <dl class="ShopCheckout-totals">
                    <div class="ShopCheckout-row">
                      <dt>{t('sitekit-shop.lib.subtotal')}</dt>
                      <dd>{money(state.quote.subtotal)}</dd>
                    </div>
                    <div class="ShopCheckout-row">
                      <dt>{t('sitekit-shop.lib.shipping_fee')}</dt>
                      <dd>{money(state.quote.shipping_fee)}</dd>
                    </div>
                    {state.quote.discount > 0 && (
                      <div class="ShopCheckout-row">
                        <dt>{t('sitekit-shop.lib.discount')}</dt>
                        <dd>-{money(state.quote.discount)}</dd>
                      </div>
                    )}
                    {state.quote.adjustment !== 0 && (
                      <div class="ShopCheckout-row">
                        <dt>{t('sitekit-shop.lib.adjustment')}</dt>
                        <dd>{money(state.quote.adjustment)}</dd>
                      </div>
                    )}
                    <div class="ShopCheckout-row ShopCheckout-row--total">
                      <dt>{t('sitekit-shop.lib.total')}</dt>
                      <dd>
                        <strong>{money(state.quote.total)}</strong>
                      </dd>
                    </div>
                  </dl>

                  <button
                    class="Button Button--primary Button--large ShopCheckout-submit"
                    type="submit"
                    disabled={submitting.value}
                  >
                    {t('sitekit-shop.lib.place_order')}
                  </button>
                  <p class="ShopCheckout-safe">{t('sitekit-shop.lib.checkout_secure_hint')}</p>
                </div>
              </aside>
            </div>
          </form>
        </div>
      );
    };
  },
});

ready(function () {
  mountComponent(Checkout, { el: '#shop-checkout' });
});

export default Checkout;
