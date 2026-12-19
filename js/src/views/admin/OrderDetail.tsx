import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, reactive, ref } from 'vue';
import { apiErrorMessage, formatDate } from '@sitekit/core/helpers';

type ItemRecord = {
  id: number;
  product_title: string;
  sku_title: string;
  sku_code: string;
  unit: string;
  price: number;
  quantity: number;
  amount: number;
};

type EventRecord = {
  id: number;
  type: string;
  message: string;
  created: string | null;
};

type PaymentRecord = {
  id: number;
  method: string;
  status: string;
  amount: number;
  transaction_no: string;
  voucher: string;
  paid_at: string | null;
  note: string;
};

type RefundRecord = {
  id: number;
  refund_no: string;
  amount: number;
  reason: string;
  status: string;
  voucher: string;
  note: string;
  completed_at: string | null;
};

type Snapshot = {
  id: number;
  order_no: string;
  status: string;
  status_label: string;
  payment_method: string;
  currency: string;
  subtotal: number;
  shipping_fee: number;
  discount: number;
  adjustment: number;
  total: number;
  paid_amount: number;
  refunded_amount: number;
  contact_name: string;
  contact_phone: string;
  contact_email: string;
  shipping_address: string;
  delivery_method: string;
  delivery_date: string;
  delivery_slot: string;
  customer_note: string;
  tracking_company: string;
  tracking_no: string;
  created: string | null;
  items: ItemRecord[];
  events: EventRecord[];
};

type DetailData = {
  order: Snapshot;
  payments: PaymentRecord[];
  refunds: RefundRecord[];
  statuses: Record<string, string>;
  paymentMethods: Record<string, string>;
  couriers: string[];
  outstanding: number;
  refundable: number;
  can: { confirm: boolean; ship: boolean; cancel: boolean; complete: boolean; refund: boolean };
};

const OrderDetail = defineComponent({
  name: 'shop-order-detail',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: DetailData = ((window as any).$data || {}) as DetailData;
    const state = reactive<DetailData>(JSON.parse(JSON.stringify(data)));

    const error = ref('');
    const busy = ref('');

    const ship = reactive({ tracking_company: '', tracking_no: '' });
    const cancel = reactive({ reason: '' });
    const confirm = reactive({
      amount: ((Number(data.outstanding || 0)) / 100).toFixed(2),
      transaction_no: '',
      note: '',
    });
    const refund = reactive({
      amount: ((Number(data.refundable || 0)) / 100).toFixed(2),
      reason: '',
      note: '',
      voucher: '',
    });
    const reject = reactive({ id: 0, reason: '' });

    function t(key: string, params?: Record<string, any>): string {
      return self.$trans(key, params);
    }

    function money(cents: number | string | undefined): string {
      return '¥' + (Number(cents || 0) / 100).toFixed(2);
    }

    function cents(value: string): number {
      const parsed = Number(value);

      return isNaN(parsed) ? 0 : Math.round(parsed * 100);
    }

    function fail(e: any): void {
      error.value = apiErrorMessage(e, self.$trans('core.lib.request_failed'), function (key: string) {
        return self.$trans(key);
      });
      busy.value = '';
    }

    function done(message: string, reload: boolean): void {
      busy.value = '';
      error.value = '';
      self.$toast(message);

      if (reload) {
        window.setTimeout(function () {
          window.location.reload();
        }, 300);
      }
    }

    function submitShip(): void {
      busy.value = 'ship';
      error.value = '';

      if (ship.tracking_company === '') {
        busy.value = '';
        error.value = t('sitekit-shop.lib.select_courier');
        return;
      }

      self.$resource('api/shop/admin/order{/id}/ship')
        .save({ id: state.order.id }, { data: { tracking_company: ship.tracking_company, tracking_no: ship.tracking_no } })
        .then(function () {
          done(t('sitekit-shop.lib.shipped_success'), true);
        }, fail);
    }

    function submitCancel(): void {
      busy.value = 'cancel';
      error.value = '';
      self.$resource('api/shop/admin/order{/id}/cancel')
        .save({ id: state.order.id }, { reason: cancel.reason })
        .then(function () {
          done(t('sitekit-shop.lib.cancelled_success'), true);
        }, fail);
    }

    function submitComplete(): void {
      busy.value = 'complete';
      error.value = '';
      self.$resource('api/shop/admin/order{/id}/complete')
        .save({ id: state.order.id }, {})
        .then(function () {
          done(t('sitekit-shop.lib.completed_success'), true);
        }, fail);
    }

    function submitConfirm(): void {
      busy.value = 'confirm';
      error.value = '';
      self.$resource('api/shop/payment/order{/id}/confirm')
        .save(
          { id: state.order.id },
          { data: { amount: cents(confirm.amount), transaction_no: confirm.transaction_no, note: confirm.note } }
        )
        .then(function () {
          done(t('sitekit-shop.lib.payment_confirmed'), true);
        }, fail);
    }

    function submitRefund(): void {
      busy.value = 'refund';
      error.value = '';
      self.$resource('api/shop/admin/order{/id}/refund')
        .save(
          { id: state.order.id },
          { data: { amount: cents(refund.amount), reason: refund.reason, note: refund.note, voucher: refund.voucher } }
        )
        .then(function () {
          done(t('sitekit-shop.lib.refund_created'), true);
        }, fail);
    }

    function submitReject(): void {
      if (!reject.id) {
        return;
      }

      const reason = reject.reason.trim();

      if (!reason) {
        self.$toast(t('sitekit-shop.lib.refund_reject_reason_required'), 'danger');
        return;
      }

      busy.value = 'reject';
      error.value = '';
      self.$http
        .post('api/shop/admin/order/' + state.order.id + '/refund/reject', { refund_id: reject.id, reason })
        .then(function () {
          reject.id = 0;
          reject.reason = '';
          done(t('sitekit-shop.lib.refund_rejected_completed', { '%reason%': reason }), true);
        }, fail);
    }

    function uploadVoucher(event: Event): void {
      const files = (event.target as HTMLInputElement).files;

      if (!files || !files.length) {
        return;
      }

      const form = new FormData();
      form.append('file', files[0]);
      busy.value = 'voucher';
      error.value = '';

      self.$http.post('api/shop/admin/order/' + state.order.id + '/refund-voucher', form).then(
        function (res: any) {
          refund.voucher = res.data && res.data.voucher ? String(res.data.voucher) : '';
          busy.value = '';
          self.$toast(t('sitekit-shop.lib.voucher_uploaded'));
        },
        function (res: any) {
          busy.value = '';
          error.value = typeof res.data === 'string' && res.data ? res.data : t('sitekit-shop.lib.voucher_upload_failed');
        }
      );
    }

    function listUrl(): string {
      return self.$url.route('admin/shop/order');
    }

    function printUrl(): string {
      return self.$url.route('admin/shop/order/print', { id: state.order.id });
    }

    return function render() {
      const order = state.order;

      function statusBadgeClass(status: string): string {
        switch (status) {
          case 'completed':
          case 'paid':
            return 'Tag Tag--success';
          case 'pending_payment':
          case 'refund_pending':
          case 'partially_refunded':
            return 'Tag Tag--warning';
          case 'cancelled':
          case 'refunded':
            return 'Tag Tag--danger';
          default:
            return 'Tag';
        }
      }

      function paymentBadgeClass(status: string): string {
        switch (status) {
          case 'confirmed':
            return 'Tag Tag--success';
          case 'pending':
            return 'Tag Tag--warning';
          case 'failed':
            return 'Tag Tag--danger';
          default:
            return 'Tag';
        }
      }

      function refundBadgeClass(status: string): string {
        switch (status) {
          case 'completed':
            return 'Tag Tag--success';
          case 'pending':
          case 'approved':
            return 'Tag Tag--warning';
          case 'rejected':
            return 'Tag Tag--danger';
          default:
            return 'Tag';
        }
      }

      function actionField(label: string, control: any, hint: string = ''): any {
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

      function textControl(value: string, onInput: (event: Event) => void, type: string = 'text'): any {
        return <input class="Form-control" type={type} value={value} onInput={onInput} />;
      }

      function moneyControl(value: string, onInput: (event: Event) => void): any {
        return (
          <input
            class="Form-control"
            type="number"
            min="0"
            step="0.01"
            value={value}
            onInput={onInput}
          />
        );
      }

      /** 订单状态所处的进度步骤（1 提交、2 支付、3 发货、4 完成，5 表示全部完成）。 */
      function currentStep(): number {
        switch (order.status) {
          case 'pending_payment':
            return 2;
          case 'paid':
          case 'processing':
            return 3;
          case 'shipped':
            return 4;
          case 'completed':
            return 5;
          default:
            return 0;
        }
      }

      const step = currentStep();
      const stepKeys = ['order_step_submitted', 'order_step_paid', 'order_step_shipped', 'order_step_completed'];

      function stat(label: string, value: string, tone: string = ''): any {
        return (
          <div class="ShopAdmin-stat">
            <div class="ShopAdmin-statLabel">{label}</div>
            <div class={'ShopAdmin-statValue' + (tone ? ' is-' + tone : '')}>{value}</div>
          </div>
        );
      }

      return (
        <div id="shop-order-detail">
          <header class="ShopAdmin-head">
            <div class="ShopAdmin-headMain">
              <h1 class="Prose-title">
                {t('sitekit-shop.lib.order')} {order.order_no}
              </h1>
              <div class="ShopAdmin-meta">
                <span class={statusBadgeClass(order.status)}>{order.status_label}</span>
                {order.created && <span>{formatDate(order.created)}</span>}
                <span>
                  {t('sitekit-shop.lib.payment_method_label')} · {t('sitekit-shop.lib.payment_method.' + order.payment_method)}
                </span>
                <span class="ShopAdmin-chip">
                  {t('sitekit-shop.lib.delivery_method.' + order.delivery_method)}
                </span>
              </div>
            </div>
            <div class="ShopAdmin-headActions">
              <a class="Button" href={listUrl()}>
                {t('sitekit-shop.lib.back_to_orders')}
              </a>
              <a class="Button" href={printUrl()} target="_blank" rel="noopener">
                {t('sitekit-shop.lib.print_picking_slip')}
              </a>
            </div>
          </header>

          {error.value && (
            <p class="text-danger" role="alert">
              {error.value}
            </p>
          )}

          <div class="ShopAdmin-stats">
            {stat(t('sitekit-shop.lib.total'), money(order.total))}
            {stat(t('sitekit-shop.lib.paid_amount'), money(order.paid_amount), 'primary')}
            {stat(
              t('sitekit-shop.lib.payment_amount_due'),
              money(state.outstanding),
              state.outstanding > 0 ? 'warning' : ''
            )}
            {stat(t('sitekit-shop.lib.refunded_amount'), money(order.refunded_amount), order.refunded_amount > 0 ? 'danger' : '')}
          </div>

          {step > 0 && (
            <ol class="ShopAdmin-steps">
              {stepKeys.map(function (key: string, index: number) {
                const no = index + 1;
                const cls = no < step ? 'ShopAdmin-step is-done' : no === step ? 'ShopAdmin-step is-current' : 'ShopAdmin-step';

                return (
                  <li key={key} class={cls}>
                    <span class="ShopAdmin-stepDot">{no}</span>
                    {t('sitekit-shop.lib.' + key)}
                  </li>
                );
              })}
            </ol>
          )}

          <div class="Grid Grid--large" data-grid-margin>
            <div class="Span--lg-2-3">
              {order.status === 'shipped' || order.status === 'completed' ? (
                order.tracking_no !== '' && (
                  <div class="Surface">
                    <h2 class="Surface-title">{t('sitekit-shop.lib.shipping_info')}</h2>
                    <dl class="DescriptionList">
                      <dt>{t('sitekit-shop.lib.tracking_company')}</dt>
                      <dd>{order.tracking_company}</dd>
                      <dt>{t('sitekit-shop.lib.tracking_no')}</dt>
                      <dd class="ShopAdmin-num">{order.tracking_no}</dd>
                    </dl>
                  </div>
                )
              ) : null}

              <div class="Surface">
                <h2 class="Surface-title">{t('sitekit-shop.lib.order_items')}</h2>
                <div class="scroll">
                  <table class="DataTable DataTable--middle">
                    <thead>
                      <tr>
                        <th>{t('sitekit-shop.lib.product')}</th>
                        <th class="DataTable--width-100 text-right">{t('sitekit-shop.lib.price')}</th>
                        <th class="DataTable--width-100 text-right">{t('sitekit-shop.lib.quantity')}</th>
                        <th class="DataTable--width-100 text-right">{t('sitekit-shop.lib.amount')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {(order.items || []).map(function (item: ItemRecord) {
                        return (
                          <tr key={item.id}>
                            <td>
                              <strong>{item.product_title}</strong>
                              <div class="text-muted text-small">{item.sku_title || item.sku_code}</div>
                            </td>
                            <td class="text-right ShopAdmin-num">{money(item.price)}</td>
                            <td class="text-right ShopAdmin-num">{item.quantity}</td>
                            <td class="text-right ShopAdmin-amount">{money(item.amount)}</td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>

              <div class="Surface">
                <h2 class="Surface-title">{t('sitekit-shop.lib.amount_summary')}</h2>
                <dl class="DescriptionList">
                  <dt>{t('sitekit-shop.lib.subtotal')}</dt>
                  <dd class="ShopAdmin-num">{money(order.subtotal)}</dd>
                  <dt>{t('sitekit-shop.lib.shipping_fee')}</dt>
                  <dd class="ShopAdmin-num">{money(order.shipping_fee)}</dd>
                  {order.discount > 0 && (
                    <div>
                      <dt>{t('sitekit-shop.lib.discount')}</dt>
                      <dd class="ShopAdmin-num">-{money(order.discount)}</dd>
                    </div>
                  )}
                  {order.adjustment !== 0 && (
                    <div>
                      <dt>{t('sitekit-shop.lib.adjustment')}</dt>
                      <dd class="ShopAdmin-num">{money(order.adjustment)}</dd>
                    </div>
                  )}
                  <dt>
                    <strong>{t('sitekit-shop.lib.total')}</strong>
                  </dt>
                  <dd>
                    <strong class="ShopAdmin-amount">{money(order.total)}</strong>
                  </dd>
                </dl>
              </div>

              <div class="Surface">
                <h2 class="Surface-title">{t('sitekit-shop.lib.order_contact')}</h2>
                <dl class="DescriptionList">
                  <dt>{t('sitekit-shop.lib.contact_name')}</dt>
                  <dd>{order.contact_name}</dd>
                  <dt>{t('sitekit-shop.lib.contact_phone')}</dt>
                  <dd class="ShopAdmin-num">{order.contact_phone}</dd>
                  {order.contact_email !== '' && (
                    <div>
                      <dt>{t('sitekit-shop.lib.contact_email')}</dt>
                      <dd>{order.contact_email}</dd>
                    </div>
                  )}
                  {order.shipping_address !== '' && (
                    <div>
                      <dt>{t('sitekit-shop.lib.shipping_address')}</dt>
                      <dd class="ShopAdmin-address">{order.shipping_address}</dd>
                    </div>
                  )}
                  <dt>{t('sitekit-shop.lib.delivery_method_label')}</dt>
                  <dd>{t('sitekit-shop.lib.delivery_method.' + order.delivery_method)}</dd>
                  {order.delivery_date !== '' && (
                    <div>
                      <dt>{t('sitekit-shop.lib.delivery_date')}</dt>
                      <dd>
                        {order.delivery_date} {order.delivery_slot}
                      </dd>
                    </div>
                  )}
                  <dt>{t('sitekit-shop.lib.payment_method_label')}</dt>
                  <dd>{t('sitekit-shop.lib.payment_method.' + order.payment_method)}</dd>
                  {order.customer_note !== '' && (
                    <div>
                      <dt>{t('sitekit-shop.lib.customer_note')}</dt>
                      <dd class="ShopAdmin-address">{order.customer_note}</dd>
                    </div>
                  )}
                </dl>
              </div>

              {state.payments.length > 0 && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.payment_records')}</h2>
                  {state.payments.map(function (payment: PaymentRecord) {
                    return (
                      <div class="ShopAdmin-record" key={payment.id}>
                        <div class="ShopAdmin-recordHead">
                          <span class="ShopAdmin-recordTitle">
                            {t('sitekit-shop.lib.payment_method.' + payment.method)} ·{' '}
                            <span class="ShopAdmin-amount">{money(payment.amount)}</span>
                          </span>
                          <span class={paymentBadgeClass(payment.status)}>
                            {t('sitekit-shop.lib.payment_status.' + payment.status)}
                          </span>
                        </div>
                        <div class="ShopAdmin-recordMeta">
                          {payment.paid_at ? formatDate(payment.paid_at) : ''}
                          {payment.transaction_no !== '' && <span> · {payment.transaction_no}</span>}
                        </div>
                        {payment.note !== '' && <p class="ShopAdmin-muted ShopAdmin-small">{payment.note}</p>}
                        {payment.voucher && (
                          <a class="ShopAdmin-small" href={payment.voucher} target="_blank" rel="noopener">
                            {t('sitekit-shop.lib.payment_voucher_view')}
                          </a>
                        )}
                      </div>
                    );
                  })}
                </div>
              )}

              {state.refunds.length > 0 && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.refunds')}</h2>
                  {state.refunds.map(function (item: RefundRecord) {
                    return (
                      <div class="ShopAdmin-record" key={item.id}>
                        <div class="ShopAdmin-recordHead">
                          <span class="ShopAdmin-recordTitle">
                            {item.refund_no} · <span class="ShopAdmin-amount">{money(item.amount)}</span>
                          </span>
                          <span class={refundBadgeClass(item.status)}>
                            {t('sitekit-shop.lib.refund_status.' + item.status)}
                          </span>
                        </div>
                        {item.completed_at && <div class="ShopAdmin-recordMeta">{formatDate(item.completed_at)}</div>}
                        <p class="Space--top-sm">{item.reason}</p>
                        {item.note !== '' && <p class="ShopAdmin-muted ShopAdmin-small">{item.note}</p>}
                        {item.voucher && (
                          <a class="ShopAdmin-small" href={item.voucher} target="_blank" rel="noopener">
                            {t('sitekit-shop.lib.payment_voucher_view')}
                          </a>
                        )}
                        {item.status === 'pending' && order.status === 'refund_pending' && (
                          <div class="Space--top-sm">
                            {reject.id === item.id ? (
                              <div class="ShopAdmin-inlineActions">
                                <input
                                  class="Form-control"
                                  type="text"
                                  value={reject.reason}
                                  placeholder={t('sitekit-shop.lib.refund_reject_reason')}
                                  onInput={(event: Event) => {
                                    reject.reason = (event.target as HTMLInputElement).value;
                                  }}
                                />
                                <button
                                  class="Button Button--small Button--danger"
                                  type="button"
                                  disabled={busy.value !== ''}
                                  onClick={submitReject}
                                >
                                  {t('sitekit-shop.lib.refund_reject')}
                                </button>
                                <button
                                  class="Button Button--small"
                                  type="button"
                                  onClick={() => {
                                    reject.id = 0;
                                    reject.reason = '';
                                  }}
                                >
                                  {t('core.lib.cancel')}
                                </button>
                              </div>
                            ) : (
                              <button
                                class="Button Button--small"
                                type="button"
                                onClick={() => {
                                  reject.id = item.id;
                                  reject.reason = '';
                                }}
                              >
                                {t('sitekit-shop.lib.refund_reject')}
                              </button>
                            )}
                          </div>
                        )}
                      </div>
                    );
                  })}
                </div>
              )}

              {order.events.length > 0 && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.order_timeline')}</h2>
                  <ul class="ShopAdmin-timeline">
                    {order.events.map(function (event: EventRecord) {
                      return (
                        <li key={event.id}>
                          {event.created && <time>{formatDate(event.created)}</time>}
                          {event.message}
                        </li>
                      );
                    })}
                  </ul>
                </div>
              )}
            </div>

            <div class="Span--lg-1-3">
              {state.can.confirm && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.confirm_payment')}</h2>
                  <p class="text-muted">{t('sitekit-shop.lib.confirm_payment_hint')}</p>
                  {actionField(
                    t('sitekit-shop.lib.amount'),
                    moneyControl(confirm.amount, (event: Event) => {
                      confirm.amount = (event.target as HTMLInputElement).value;
                    })
                  )}
                  {actionField(
                    t('sitekit-shop.lib.transaction_no'),
                    textControl(confirm.transaction_no, (event: Event) => {
                      confirm.transaction_no = (event.target as HTMLInputElement).value;
                    })
                  )}
                  {actionField(
                    t('sitekit-shop.lib.note'),
                    textControl(confirm.note, (event: Event) => {
                      confirm.note = (event.target as HTMLInputElement).value;
                    })
                  )}
                  <button class="Button Button--primary" type="button" disabled={busy.value !== ''} onClick={submitConfirm}>
                    {t('sitekit-shop.lib.confirm_payment')}
                  </button>
                </div>
              )}

              {state.can.ship && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.ship_order')}</h2>
                  <p class="text-muted">{t('sitekit-shop.lib.ship_order_hint')}</p>
                  {actionField(
                    t('sitekit-shop.lib.tracking_company'),
                    <select
                      class="Form-control"
                      value={ship.tracking_company}
                      onChange={(event: Event) => {
                        ship.tracking_company = (event.target as HTMLSelectElement).value;
                      }}
                    >
                      <option value="">{t('sitekit-shop.lib.select_courier')}</option>
                      {state.couriers.map(function (name) {
                        return (
                          <option key={name} value={name}>
                            {name}
                          </option>
                        );
                      })}
                    </select>
                  )}
                  {actionField(
                    t('sitekit-shop.lib.tracking_no'),
                    textControl(ship.tracking_no, (event: Event) => {
                      ship.tracking_no = (event.target as HTMLInputElement).value;
                    })
                  )}
                  <button class="Button Button--primary" type="button" disabled={busy.value !== ''} onClick={submitShip}>
                    {t('sitekit-shop.lib.ship_order')}
                  </button>
                </div>
              )}

              {state.can.complete && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.complete_order')}</h2>
                  <p class="text-muted">{t('sitekit-shop.lib.complete_order_hint')}</p>
                  <button class="Button Button--primary" type="button" disabled={busy.value !== ''} onClick={submitComplete}>
                    {t('sitekit-shop.lib.complete_order')}
                  </button>
                </div>
              )}

              {state.can.refund && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.create_refund')}</h2>
                  <p class="text-muted">{t('sitekit-shop.lib.refund_hint')}</p>
                  {actionField(
                    t('sitekit-shop.lib.refund_amount'),
                    moneyControl(refund.amount, (event: Event) => {
                      refund.amount = (event.target as HTMLInputElement).value;
                    })
                  )}
                  {actionField(
                    t('sitekit-shop.lib.refund_reason'),
                    textControl(refund.reason, (event: Event) => {
                      refund.reason = (event.target as HTMLInputElement).value;
                    })
                  )}
                  {actionField(
                    t('sitekit-shop.lib.note'),
                    textControl(refund.note, (event: Event) => {
                      refund.note = (event.target as HTMLInputElement).value;
                    })
                  )}
                  {actionField(
                    t('sitekit-shop.lib.refund_voucher'),
                    <input type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" onChange={uploadVoucher} />
                  )}
                  <button class="Button Button--primary" type="button" disabled={busy.value !== ''} onClick={submitRefund}>
                    {t('sitekit-shop.lib.create_refund')}
                  </button>
                  {refund.voucher && (
                    <p>
                      <a href={refund.voucher} target="_blank" rel="noopener">
                        {t('sitekit-shop.lib.payment_voucher_view')}
                      </a>
                    </p>
                  )}
                </div>
              )}

              {state.can.cancel && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.cancel_order')}</h2>
                  <p class="text-muted">{t('sitekit-shop.lib.cancel_order_hint')}</p>
                  {actionField(
                    t('sitekit-shop.lib.cancel_reason'),
                    textControl(cancel.reason, (event: Event) => {
                      cancel.reason = (event.target as HTMLInputElement).value;
                    })
                  )}
                  <button class="Button Button--danger" type="button" disabled={busy.value !== ''} onClick={submitCancel}>
                    {t('sitekit-shop.lib.cancel_order')}
                  </button>
                </div>
              )}
            </div>
          </div>
        </div>
      );
    };
  },
});

ready(function () {
  mountComponent(OrderDetail, { el: '#shop-order-detail' });
});

export default OrderDetail;
