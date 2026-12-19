import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, reactive, ref } from 'vue';

type PaymentRecord = {
  id: number;
  method: string;
  status: string;
  amount: number;
  transaction_no: string;
  voucher: string;
  paid_at: string | null;
  confirmed_at: string | null;
  note: string;
};

type PaymentData = {
  order: {
    id: number;
    order_no: string;
    status: string;
    status_label: string;
    total: number;
    paid_amount: number;
    outstanding: number;
    payment_method: string;
    payment_method_label: string;
    is_cod: boolean;
    is_paid: boolean;
    order_url: string;
  };
  manual: {
    bank: { account_name: string; bank_name: string; account_no: string };
    wechat: { account: string };
    instructions: string;
  };
  currency: string;
  online: {
    enabled: boolean;
    provider: string;
    is_test: boolean;
    pay_url: string;
  };
  payments: PaymentRecord[];
  upload_url: string;
};

const EMPTY: PaymentData = {
  order: {
    id: 0,
    order_no: '',
    status: 'pending_payment',
    status_label: '',
    total: 0,
    paid_amount: 0,
    outstanding: 0,
    payment_method: 'bank_transfer',
    payment_method_label: '',
    is_cod: false,
    is_paid: false,
    order_url: '',
  },
  manual: {
    bank: { account_name: '', bank_name: '', account_no: '' },
    wechat: { account: '' },
    instructions: '',
  },
  currency: 'CNY',
  online: {
    enabled: false,
    provider: '',
    is_test: false,
    pay_url: '',
  },
  payments: [],
  upload_url: '',
};

const PaymentView = defineComponent({
  name: 'shop-payment',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: PaymentData = ((window as any).$shopPayment || EMPTY) as PaymentData;
    const state = reactive<PaymentData>(JSON.parse(JSON.stringify(data)));

    const file = ref<File | null>(null);
    const uploading = ref(false);
    const paying = ref(false);
    const error = ref('');
    const payError = ref('');
    const success = ref('');
    const voucherUrl = ref('');

    function t(key: string, params?: Record<string, any>): string {
      return self.$trans(key, params);
    }

    function money(cents: number): string {
      return '¥' + (Number(cents) / 100).toFixed(2);
    }

    function pickFile(event: Event): void {
      const files = (event.target as HTMLInputElement).files;
      file.value = files && files.length ? files[0] : null;
    }

    function pay(): void {
      if (paying.value || !state.online.pay_url) {
        return;
      }

      paying.value = true;
      payError.value = '';

      self.$http.post(state.online.pay_url).then(
        function (res: any) {
          paying.value = false;
          const url = res.data && res.data.url ? String(res.data.url) : '';

          if (url !== '') {
            window.location.href = url;
          } else {
            payError.value = t('sitekit-shop.lib.online_payment_failed');
          }
        },
        function (res: any) {
          paying.value = false;
          payError.value =
            typeof res.data === 'string' && res.data ? res.data : t('sitekit-shop.lib.online_payment_failed');
        }
      );
    }

    function upload(): void {
      if (uploading.value) {
        return;
      }

      error.value = '';
      success.value = '';

      if (!file.value) {
        error.value = t('sitekit-shop.lib.voucher_required');
        return;
      }

      const form = new FormData();
      form.append('file', file.value);
      uploading.value = true;

      self.$http.post(state.upload_url, form).then(
        function (res: any) {
          uploading.value = false;
          const voucher = res.data && res.data.voucher ? String(res.data.voucher) : '';
          voucherUrl.value = voucher;
          success.value = t('sitekit-shop.lib.payment_voucher_uploaded');
        },
        function (res: any) {
          uploading.value = false;
          error.value = typeof res.data === 'string' && res.data ? res.data : t('sitekit-shop.lib.voucher_upload_failed');
        }
      );
    }

    function renderTransferInfo() {
      const rows: Array<{ label: string; value: string }> = [];

      if (state.order.payment_method === 'bank_transfer') {
        if (state.manual.bank.account_name) {
          rows.push({ label: t('sitekit-shop.lib.payment_bank_account_name'), value: state.manual.bank.account_name });
        }
        if (state.manual.bank.bank_name) {
          rows.push({ label: t('sitekit-shop.lib.payment_bank_name'), value: state.manual.bank.bank_name });
        }
        if (state.manual.bank.account_no) {
          rows.push({ label: t('sitekit-shop.lib.payment_bank_account_no'), value: state.manual.bank.account_no });
        }
      } else if (state.order.payment_method === 'wechat_transfer') {
        if (state.manual.wechat.account) {
          rows.push({ label: t('sitekit-shop.lib.payment_wechat_account'), value: state.manual.wechat.account });
        }
      }

      if (rows.length === 0 && !state.manual.instructions) {
        return <p class="text-muted">{t('sitekit-shop.lib.payment_info_missing')}</p>;
      }

      return (
        <div>
          {rows.length > 0 && (
            <dl class="DescriptionList">
              {rows.map(function (row) {
                return (
                  <div key={row.label}>
                    <dt>{row.label}</dt>
                    <dd>{row.value}</dd>
                  </div>
                );
              })}
            </dl>
          )}
          {state.manual.instructions && (
            <p class="text-muted" style={{ whiteSpace: 'pre-line' }}>
              {state.manual.instructions}
            </p>
          )}
        </div>
      );
    }

    return function render() {
      const order = state.order;
      const settled = order.is_paid || order.is_cod;

      return (
        <div>
          <div class="Surface">
            <h2 class="Surface-title">{t('sitekit-shop.lib.payment_summary')}</h2>
            <dl class="DescriptionList">
              <dt>{t('sitekit-shop.lib.order')}</dt>
              <dd>{order.order_no}</dd>
              <dt>{t('sitekit-shop.lib.order_status_label')}</dt>
              <dd>{order.status_label}</dd>
              <dt>{t('sitekit-shop.lib.payment_method_label')}</dt>
              <dd>{order.payment_method_label}</dd>
              <dt>{t('sitekit-shop.lib.total')}</dt>
              <dd>{money(order.total)}</dd>
              {order.paid_amount > 0 && (
                <div>
                  <dt>{t('sitekit-shop.lib.paid_amount')}</dt>
                  <dd>{money(order.paid_amount)}</dd>
                </div>
              )}
              {!order.is_paid && (
                <div>
                  <dt>
                    <strong>{t('sitekit-shop.lib.payment_amount_due')}</strong>
                  </dt>
                  <dd>
                    <strong>{money(order.outstanding)}</strong>
                  </dd>
                </div>
              )}
            </dl>
          </div>

          {settled && (
            <div class="Surface">
              <p class="text-muted">
                {order.is_paid ? t('sitekit-shop.lib.payment_paid_note') : t('sitekit-shop.lib.cod_payment_note')}
              </p>
            </div>
          )}

          {!settled && order.payment_method === 'online' && (
            <div class="Surface">
              <h2 class="Surface-title">{t('sitekit-shop.lib.online_payment')}</h2>

              {state.online.is_test && (
                <p class="text-muted">{t('sitekit-shop.lib.online_test_mode')}</p>
              )}

              <p class="text-muted">{t('sitekit-shop.lib.online_payment_hint')}</p>

              {payError.value && (
                <p class="text-danger" role="alert">
                  {payError.value}
                </p>
              )}

              <p>
                <button class="Button Button--primary" type="button" disabled={paying.value} onClick={pay}>
                  {paying.value ? t('sitekit-shop.lib.payment_processing') : t('sitekit-shop.lib.pay_now')}
                </button>
              </p>
            </div>
          )}

          {!settled && order.payment_method !== 'online' && (
            <div class="Surface">
              <h2 class="Surface-title">{t('sitekit-shop.lib.payment_transfer_info')}</h2>
              {renderTransferInfo()}

              <h3 class="Space--top">{t('sitekit-shop.lib.payment_upload_voucher')}</h3>
              <p class="text-muted">{t('sitekit-shop.lib.payment_voucher_hint')}</p>

              {error.value && (
                <p class="text-danger" role="alert">
                  {error.value}
                </p>
              )}
              {success.value && <p class="text-success">{success.value}</p>}

              <div class="Field">
                <div class="Field-controls">
                  <input type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" onChange={pickFile} />
                </div>
              </div>
              <p>
                <button class="Button Button--primary" type="button" disabled={uploading.value} onClick={upload}>
                  {uploading.value ? t('sitekit-shop.lib.payment_uploading') : t('sitekit-shop.lib.payment_submit_voucher')}
                </button>
              </p>

              {voucherUrl.value && (
                <p>
                  <a href={voucherUrl.value} target="_blank" rel="noopener">
                    {t('sitekit-shop.lib.payment_voucher_view')}
                  </a>
                </p>
              )}
            </div>
          )}

          {state.payments.length > 0 && (
            <div class="Surface">
              <h2 class="Surface-title">{t('sitekit-shop.lib.payment_records')}</h2>
              <ul class="list-plain">
                {state.payments.map(function (payment) {
                  return (
                    <li key={payment.id}>
                      {t('sitekit-shop.lib.payment_method.' + payment.method)} · {money(payment.amount)} ·{' '}
                      {t('sitekit-shop.lib.payment_status.' + payment.status)}
                      {payment.voucher && (
                        <span>
                          {' '}
                          <a href={payment.voucher} target="_blank" rel="noopener">
                            {t('sitekit-shop.lib.payment_voucher_view')}
                          </a>
                        </span>
                      )}
                    </li>
                  );
                })}
              </ul>
            </div>
          )}

          <p>
            <a class="Button" href={order.order_url}>
              {t('sitekit-shop.lib.back_to_order')}
            </a>
          </p>
        </div>
      );
    };
  },
});

ready(function () {
  mountComponent(PaymentView, { el: '#shop-payment' });
});

export default PaymentView;
