import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, reactive, ref, watch } from 'vue';
import { useTabs } from '@sitekit/core/composables';
import { Icon } from '@sitekit/core/components';

type Settings = {
  store: { name: string; phone: string; email: string };
  currency: string;
  checkout: {
    require_login: boolean;
    shipping_fee: number;
    free_shipping_threshold: number;
    payment_timeout: number;
    payment_methods: string[];
    delivery_methods: string[];
  };
  payment: {
    online: {
      enabled: boolean;
      provider: string;
      alipay: {
        app_id: string;
        private_key: string;
        public_key: string;
        gateway: string;
        notify_url: string;
        return_url: string;
        timeout_express: string;
      };
      test: { enabled: boolean };
    };
  };
  notifications: Record<string, boolean>;
  review: { pending: boolean };
  after_sale: { apply_days: number };
  profile: Record<string, boolean>;
};

type SettingsData = {
  settings: Settings;
  paymentMethods: string[];
  deliveryMethods: string[];
  notificationKeys: string[];
};

const SettingsPage = defineComponent({
  name: 'shop-settings',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data = ((window as any).$data || {}) as SettingsData;
    const source = data.settings;
    const tabEl = ref<HTMLElement | null>(null);
    const contentEl = ref<HTMLElement | null>(null);
    const saving = ref(false);
    const error = ref('');
    const dirty = ref(false);

    const form = reactive({
      store: { ...source.store },
      currency: source.currency || 'CNY',
      checkout: {
        require_login: !!source.checkout.require_login,
        shipping_fee: (Number(source.checkout.shipping_fee || 0) / 100).toFixed(2),
        free_shipping_threshold: (Number(source.checkout.free_shipping_threshold || 0) / 100).toFixed(2),
        payment_timeout: Number(source.checkout.payment_timeout || 30),
        payment_methods: [...(source.checkout.payment_methods || [])],
        delivery_methods: [...(source.checkout.delivery_methods || [])],
      },
      payment: {
        online: {
          enabled: !!source.payment.online.enabled,
          provider: source.payment.online.provider || 'alipay',
          alipay: { ...source.payment.online.alipay },
          test: { enabled: !!source.payment.online.test.enabled },
        },
      },
      notifications: { ...source.notifications },
      review: { pending: !!source.review.pending },
      after_sale: { apply_days: Number(source.after_sale.apply_days || 30) },
      profile: { ...source.profile },
    });

    const paymentMethods: string[] = data.paymentMethods || [];
    const deliveryMethods: string[] = data.deliveryMethods || [];
    const notificationKeys: string[] = data.notificationKeys || [];

    watch(
      form,
      function () {
        dirty.value = true;
      },
      { deep: true }
    );

    function t(key: string, params?: Record<string, any>): string {
      return self.$trans(key, params);
    }

    function toggle(list: string[], value: string): void {
      const index = list.indexOf(value);

      if (index === -1) {
        list.push(value);
      } else {
        list.splice(index, 1);
      }
    }

    function save(): void {
      if (saving.value) {
        return;
      }

      saving.value = true;
      error.value = '';

      self.$http.post('admin/shop/settings', { settings: JSON.parse(JSON.stringify(form)) }).then(
        function () {
          saving.value = false;
          dirty.value = false;
          self.$toast(t('sitekit-shop.lib.settings_saved'));
        },
        function (res: any) {
          saving.value = false;
          error.value = typeof res.data === 'string' && res.data ? res.data : t('core.lib.request_failed');
          self.$toast(error.value, 'danger');
        }
      );
    }

    useTabs(tabEl, { panels: contentEl });

    return function render() {
      const alipayActive = form.payment.online.enabled && form.payment.online.provider === 'alipay';
      const testActive = form.payment.online.enabled && form.payment.online.provider === 'test';

      function field(label: string, control: any, hint: string = ''): any {
        return (
          <div class="Field">
            <label class="Field-label">{label}</label>
            <div class="Field-controls">
              {control}
              {hint && <p class="text-muted Space--top-sm">{hint}</p>}
            </div>
          </div>
        );
      }

      function input(value: string, onInput: (event: Event) => void, type: string = 'text', disabled: boolean = false): any {
        return (
          <input
            class="Form-control Span--1-1"
            type={type}
            value={value}
            disabled={disabled}
            onInput={onInput}
          />
        );
      }

      function number(value: number | string, onInput: (event: Event) => void, min: number = 0, disabled: boolean = false): any {
        return (
          <input
            class="Form-control Span--1-1"
            type="number"
            min={String(min)}
            step="1"
            value={String(value)}
            disabled={disabled}
            onInput={onInput}
          />
        );
      }

      function money(value: string, onInput: (event: Event) => void): any {
        return <input class="Form-control Span--1-1" type="number" min="0" step="0.01" value={value} onInput={onInput} />;
      }

      function narrow(control: any, width: string = '220px'): any {
        return <div style={{ maxWidth: width }}>{control}</div>;
      }

      function checkbox(checked: boolean, onChange: (event: Event) => void, label: string = '', disabled: boolean = false): any {
        return (
          <label class="block Space--bottom-sm" style={{ opacity: disabled ? 0.55 : 1 }}>
            <input type="checkbox" checked={checked} disabled={disabled} onChange={onChange} /> {label}
          </label>
        );
      }

      function checkboxGrid(items: Array<{ checked: boolean; label: string; onChange: (event: Event) => void }>): any {
        return (
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '4px 24px' }}>
            {items.map(function (item, index) {
              return (
                <label key={index} class="block">
                  <input type="checkbox" checked={item.checked} onChange={item.onChange} /> {item.label}
                </label>
              );
            })}
          </div>
        );
      }

      return (
        <form
          id="shop-settings"
          class="Form Form--horizontal"
          onSubmit={(event: Event) => {
            event.preventDefault();
            save();
          }}
        >
          <div class="Space Cluster Cluster--between Cluster--wrap Cluster--middle">
            <h2>{t('sitekit-shop.lib.settings')}</h2>
            <div class="Cluster Cluster--middle" style={{ gap: '12px' }}>
              {dirty.value && <span class="text-muted">{t('sitekit-shop.lib.unsaved_changes')}</span>}
              <button class="Button Button--primary" type="submit" disabled={saving.value}>
                {t('core.lib.save')}
              </button>
            </div>
          </div>

          {error.value && (
            <p class="text-danger" role="alert">
              {error.value}
            </p>
          )}

          <div class="Grid Grid--large" data-grid-margin>
            <div class="Sidebar-aside">
              <div class="Surface">
                <ul class="Menu Menu--side Menu--large" ref={tabEl}>
                  <li>
                    <a>
                      <i class="Space--end">
                        <Icon name={'home'} size={'25'} />
                      </i>{' '}
                      {t('sitekit-shop.lib.settings_sections.store')}
                    </a>
                  </li>
                  <li>
                    <a>
                      <i class="Space--end">
                        <Icon name={'table'} size={'25'} />
                      </i>{' '}
                      {t('sitekit-shop.lib.settings_sections.checkout')}
                    </a>
                  </li>
                  <li>
                    <a>
                      <i class="Space--end">
                        <Icon name={'lock'} size={'25'} />
                      </i>{' '}
                      {t('sitekit-shop.lib.settings_sections.payment')}
                    </a>
                  </li>
                  <li>
                    <a>
                      <i class="Space--end">
                        <Icon name={'bell'} size={'25'} />
                      </i>{' '}
                      {t('sitekit-shop.lib.settings_sections.notifications')}
                    </a>
                  </li>
                  <li>
                    <a>
                      <i class="Space--end">
                        <Icon name={'star'} size={'25'} />
                      </i>{' '}
                      {t('sitekit-shop.lib.settings_sections.review')}
                    </a>
                  </li>
                  <li>
                    <a>
                      <i class="Space--end">
                        <Icon name={'bookmark'} size={'25'} />
                      </i>{' '}
                      {t('sitekit-shop.lib.settings_sections.profile')}
                    </a>
                  </li>
                </ul>
              </div>
            </div>

            <div class="Sidebar-main">
              <ul class="TabBar-panels Space" ref={contentEl}>
                <li>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.settings_sections.store')}</h2>
                  {field(
                    t('sitekit-shop.lib.store_name'),
                    input(form.store.name, (event: Event) => {
                      form.store.name = (event.target as HTMLInputElement).value;
                    })
                  )}
                  {field(
                    t('sitekit-shop.lib.store_phone'),
                    input(form.store.phone, (event: Event) => {
                      form.store.phone = (event.target as HTMLInputElement).value;
                    })
                  )}
                  {field(
                    t('sitekit-shop.lib.store_email'),
                    input(form.store.email, (event: Event) => {
                      form.store.email = (event.target as HTMLInputElement).value;
                    }),
                    t('sitekit-shop.lib.store_email_hint')
                  )}
                </div>
              </li>

              <li>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.settings_currency_shipping')}</h2>
                  {field(
                    t('sitekit-shop.lib.currency'),
                    narrow(
                      input(form.currency, (event: Event) => {
                        form.currency = (event.target as HTMLInputElement).value;
                      })
                    )
                  )}
                  {field(
                    t('sitekit-shop.lib.shipping_fee'),
                    narrow(
                      money(form.checkout.shipping_fee, (event: Event) => {
                        form.checkout.shipping_fee = (event.target as HTMLInputElement).value;
                      })
                    ),
                    t('sitekit-shop.lib.yuan_hint')
                  )}
                  {field(
                    t('sitekit-shop.lib.free_shipping_threshold'),
                    narrow(
                      money(form.checkout.free_shipping_threshold, (event: Event) => {
                        form.checkout.free_shipping_threshold = (event.target as HTMLInputElement).value;
                      })
                    ),
                    t('sitekit-shop.lib.free_shipping_hint')
                  )}
                </div>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.settings_checkout_rules')}</h2>
                  {field(
                    t('sitekit-shop.lib.payment_timeout'),
                    narrow(
                      number(
                        form.checkout.payment_timeout,
                        (event: Event) => {
                          form.checkout.payment_timeout = Number((event.target as HTMLInputElement).value);
                        },
                        1
                      )
                    ),
                    t('sitekit-shop.lib.payment_timeout_hint')
                  )}
                  {field(
                    t('sitekit-shop.lib.require_login'),
                    checkbox(
                      form.checkout.require_login,
                      (event: Event) => {
                        form.checkout.require_login = (event.target as HTMLInputElement).checked;
                      },
                      t('sitekit-shop.lib.require_login_hint')
                    )
                  )}
                </div>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.settings_methods')}</h2>
                  {field(
                    t('sitekit-shop.lib.payment_methods'),
                    checkboxGrid(
                      paymentMethods.map(function (method: string) {
                        return {
                          checked: form.checkout.payment_methods.includes(method),
                          label: t('sitekit-shop.lib.payment_method.' + method),
                          onChange: function () {
                            toggle(form.checkout.payment_methods, method);
                          },
                        };
                      })
                    )
                  )}
                  {field(
                    t('sitekit-shop.lib.delivery_methods'),
                    checkboxGrid(
                      deliveryMethods.map(function (method: string) {
                        return {
                          checked: form.checkout.delivery_methods.includes(method),
                          label: t('sitekit-shop.lib.delivery_method.' + method),
                          onChange: function () {
                            toggle(form.checkout.delivery_methods, method);
                          },
                        };
                      })
                    )
                  )}
                </div>
              </li>

              <li>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.settings_sections.payment')}</h2>
                  {field(
                    t('sitekit-shop.lib.online_payment'),
                    checkbox(
                      form.payment.online.enabled,
                      (event: Event) => {
                        form.payment.online.enabled = (event.target as HTMLInputElement).checked;
                      },
                      t('sitekit-shop.lib.online_payment_hint')
                    )
                  )}
                  {field(
                    t('sitekit-shop.lib.payment_provider'),
                    <select
                      class="Form-control"
                      value={form.payment.online.provider}
                      disabled={!form.payment.online.enabled}
                      onChange={(event: Event) => {
                        form.payment.online.provider = (event.target as HTMLSelectElement).value;
                      }}
                    >
                      <option value="alipay">{t('sitekit-shop.lib.provider.alipay')}</option>
                      <option value="test">{t('sitekit-shop.lib.provider.test')}</option>
                    </select>
                  )}
                  {field(
                    t('sitekit-shop.lib.test_channel'),
                    checkbox(
                      form.payment.online.test.enabled,
                      (event: Event) => {
                        form.payment.online.test.enabled = (event.target as HTMLInputElement).checked;
                      },
                      t('sitekit-shop.lib.test_channel_hint'),
                      !testActive
                    )
                  )}
                  {alipayActive && form.payment.online.alipay.app_id.trim() === '' && (
                    <p class="text-danger" role="alert">
                      {t('sitekit-shop.lib.alipay_credentials_missing')}
                    </p>
                  )}
                </div>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.settings_alipay')}</h2>
                  <p class="text-muted">{t('sitekit-shop.lib.settings_alipay_hint')}</p>
                  {field(
                    t('sitekit-shop.lib.alipay_app_id'),
                    input(
                      form.payment.online.alipay.app_id,
                      (event: Event) => {
                        form.payment.online.alipay.app_id = (event.target as HTMLInputElement).value;
                      },
                      'text',
                      !alipayActive
                    )
                  )}
                  {field(
                    t('sitekit-shop.lib.alipay_private_key'),
                    <textarea
                      class="Form-control"
                      rows="4"
                      disabled={!alipayActive}
                      style={{ fontFamily: 'monospace', fontSize: '12px' }}
                      value={form.payment.online.alipay.private_key}
                      onInput={(event: Event) => {
                        form.payment.online.alipay.private_key = (event.target as HTMLTextAreaElement).value;
                      }}
                    ></textarea>
                  )}
                  {field(
                    t('sitekit-shop.lib.alipay_public_key'),
                    <textarea
                      class="Form-control"
                      rows="4"
                      disabled={!alipayActive}
                      style={{ fontFamily: 'monospace', fontSize: '12px' }}
                      value={form.payment.online.alipay.public_key}
                      onInput={(event: Event) => {
                        form.payment.online.alipay.public_key = (event.target as HTMLTextAreaElement).value;
                      }}
                    ></textarea>
                  )}
                  {field(
                    t('sitekit-shop.lib.alipay_gateway'),
                    input(
                      form.payment.online.alipay.gateway,
                      (event: Event) => {
                        form.payment.online.alipay.gateway = (event.target as HTMLInputElement).value;
                      },
                      'text',
                      !alipayActive
                    )
                  )}
                  {field(
                    t('sitekit-shop.lib.alipay_timeout_express'),
                    narrow(
                      input(
                        form.payment.online.alipay.timeout_express,
                        (event: Event) => {
                          form.payment.online.alipay.timeout_express = (event.target as HTMLInputElement).value;
                        },
                        'text',
                        !alipayActive
                      )
                    ),
                    t('sitekit-shop.lib.alipay_timeout_hint')
                  )}
                  {field(
                    t('sitekit-shop.lib.notify_url'),
                    input(
                      form.payment.online.alipay.notify_url,
                      (event: Event) => {
                        form.payment.online.alipay.notify_url = (event.target as HTMLInputElement).value;
                      },
                      'text',
                      !alipayActive
                    ),
                    t('sitekit-shop.lib.callback_url_hint')
                  )}
                  {field(
                    t('sitekit-shop.lib.return_url'),
                    input(
                      form.payment.online.alipay.return_url,
                      (event: Event) => {
                        form.payment.online.alipay.return_url = (event.target as HTMLInputElement).value;
                      },
                      'text',
                      !alipayActive
                    ),
                    t('sitekit-shop.lib.callback_url_hint')
                  )}
                </div>
              </li>

              <li>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.settings_sections.notifications')}</h2>
                  <p class="text-muted">{t('sitekit-shop.lib.notifications_hint')}</p>
                  {checkboxGrid(
                    notificationKeys.map(function (key: string) {
                      return {
                        checked: !!form.notifications[key],
                        label: t('sitekit-shop.lib.notification_settings.' + key),
                        onChange: function (event: Event) {
                          form.notifications[key] = (event.target as HTMLInputElement).checked;
                        },
                      };
                    })
                  )}
                </div>
              </li>

              <li>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.reviews')}</h2>
                  {field(
                    t('sitekit-shop.lib.review_pending'),
                    checkbox(form.review.pending, (event: Event) => {
                      form.review.pending = (event.target as HTMLInputElement).checked;
                    }, t('sitekit-shop.lib.review_pending_hint'))
                  )}
                </div>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.settings_after_sale')}</h2>
                  {field(
                    t('sitekit-shop.lib.after_sale_days'),
                    narrow(
                      number(form.after_sale.apply_days, (event: Event) => {
                        form.after_sale.apply_days = Number((event.target as HTMLInputElement).value);
                      })
                    ),
                    t('sitekit-shop.lib.after_sale_days_hint')
                  )}
                </div>
              </li>

              <li>
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.settings_sections.profile')}</h2>
                  <p class="text-muted">{t('sitekit-shop.lib.profile_hint')}</p>
                  {checkboxGrid([
                    {
                      checked: form.profile.weight_pricing,
                      label: t('sitekit-shop.lib.profile.weight_pricing'),
                      onChange: function (event: Event) {
                        form.profile.weight_pricing = (event.target as HTMLInputElement).checked;
                      },
                    },
                    {
                      checked: form.profile.daily_stock,
                      label: t('sitekit-shop.lib.profile.daily_stock'),
                      onChange: function (event: Event) {
                        form.profile.daily_stock = (event.target as HTMLInputElement).checked;
                      },
                    },
                    {
                      checked: form.profile.delivery_slots,
                      label: t('sitekit-shop.lib.profile.delivery_slots'),
                      onChange: function (event: Event) {
                        form.profile.delivery_slots = (event.target as HTMLInputElement).checked;
                      },
                    },
                    {
                      checked: form.profile.weight_adjustment,
                      label: t('sitekit-shop.lib.profile.weight_adjustment'),
                      onChange: function (event: Event) {
                        form.profile.weight_adjustment = (event.target as HTMLInputElement).checked;
                      },
                    },
                    {
                      checked: form.profile.cold_chain_note,
                      label: t('sitekit-shop.lib.profile.cold_chain_note'),
                      onChange: function (event: Event) {
                        form.profile.cold_chain_note = (event.target as HTMLInputElement).checked;
                      },
                    },
                  ])}
                </div>
              </li>
              </ul>
            </div>
          </div>
        </form>
      );
    };
  },
});

export default SettingsPage;

ready(function () {
  mountComponent(SettingsPage, { el: '#shop-settings' });
});
