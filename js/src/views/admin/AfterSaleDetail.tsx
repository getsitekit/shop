import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, reactive, ref } from 'vue';
import { apiErrorMessage, formatDate } from '@sitekit/core/helpers';

type Ticket = {
  id: number | string;
  ticket_no?: string;
  order_id?: number | string;
  order_no?: string;
  type_label?: string;
  status?: string;
  status_label?: string;
  reason?: string;
  description?: string;
  resolution?: string;
  handled_at?: string | null;
  created?: string;
  [key: string]: unknown;
};

type Message = {
  id: number | string;
  from_admin?: boolean;
  content?: string;
  created?: string;
  [key: string]: unknown;
};

type AfterSaleDetailData = {
  ticket?: Ticket;
  messages?: Message[];
  statuses?: Record<string, string>;
  refundable?: number;
  can?: { reply?: boolean; refund?: boolean };
};

const AfterSaleDetail = defineComponent({
  name: 'shop-after-sale-detail',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: AfterSaleDetailData = ((window as any).$data || {}) as AfterSaleDetailData;

    const ticket = ref<Ticket>(data.ticket || ({} as Ticket));
    const messages = ref<Message[]>(data.messages || []);
    const statuses: Record<string, string> = data.statuses || {};
    const can = data.can || {};
    const refundable = Number(data.refundable || 0);

    const replyContent = ref('');
    const statusValue = ref(String(ticket.value.status || 'pending'));
    const resolution = ref(String(ticket.value.resolution || ''));
    const refund = reactive({
      amount: '',
      reason: String(ticket.value.reason || ''),
      note: '',
    });
    const saving = ref(false);
    const error = ref('');

    function t(key: string, params?: Record<string, any>): string {
      return self.$trans(key, params);
    }

    function money(cents: number): string {
      return '¥' + (cents / 100).toFixed(2);
    }

    function failed(res: any): void {
      saving.value = false;
      error.value = apiErrorMessage(res, t('core.lib.request_failed'), (key: string) => self.$trans(key));
    }

    function done(res: any): void {
      saving.value = false;
      error.value = '';
      self.$toast(res.data.message || t('sitekit-shop.lib.after_sale_updated'));
      window.location.reload();
    }

    function sendReply(): void {
      if (replyContent.value.trim() === '') {
        return;
      }

      saving.value = true;
      error.value = '';
      self.$resource('api/shop/admin/after-sale{/id}/reply')
        .save({ id: ticket.value.id }, { content: replyContent.value })
        .then(done, failed);
    }

    function saveStatus(): void {
      saving.value = true;
      error.value = '';
      self.$resource('api/shop/admin/after-sale{/id}/status')
        .save({ id: ticket.value.id }, { status: statusValue.value, resolution: resolution.value })
        .then(done, failed);
    }

    function submitRefund(): void {
      saving.value = true;
      error.value = '';
      self.$resource('api/shop/admin/after-sale{/id}/refund')
        .save({ id: ticket.value.id }, { amount: refund.amount, reason: refund.reason, note: refund.note })
        .then(done, failed);
    }

    function orderUrl(): string {
      return self.$url.route('admin/shop/order/detail', { id: ticket.value.order_id });
    }

    function statusTone(status: string | undefined): string {
      switch (status) {
        case 'resolved':
          return 'Tag Tag--success';
        case 'pending':
          return 'Tag Tag--warning';
        case 'processing':
          return 'Tag';
        case 'closed':
          return 'Tag';
        default:
          return 'Tag Tag--warning';
      }
    }

    function infoRow(label: string, value: any): any {
      return (
        <div>
          <dt>{label}</dt>
          <dd>{value}</dd>
        </div>
      );
    }

    return function render() {
      const statusOptions = Object.keys(statuses);
      const lastMessage = messages.value.length > 0 ? messages.value[messages.value.length - 1] : null;

      return (
        <div id="shop-after-sale-detail">
          <header class="ShopAdmin-head">
            <div class="ShopAdmin-headMain">
              <h1 class="Prose-title">
                {t('sitekit-shop.lib.after_sale')} {ticket.value.ticket_no}
              </h1>
              <div class="ShopAdmin-meta">
                <span class={statusTone(ticket.value.status)}>{ticket.value.status_label}</span>
                <span class="ShopAdmin-chip">{ticket.value.type_label}</span>
                {ticket.value.created && <span>{formatDate(ticket.value.created)}</span>}
                {ticket.value.order_no && <span>{t('sitekit-shop.lib.order_no')} · {ticket.value.order_no}</span>}
              </div>
            </div>
            <div class="ShopAdmin-headActions">
              <a class="Button" href={self.$url.route('admin/shop/after-sale')}>
                {t('sitekit-shop.lib.back_to_after_sales')}
              </a>
            </div>
          </header>

          {error.value && (
            <p class="text-danger" role="alert">
              {error.value}
            </p>
          )}

          <div class="Grid Grid--large" data-grid-margin>
            <div class="Span--lg-2-3">
              <div class="Surface">
                <h2 class="Surface-title">{t('sitekit-shop.lib.after_sale_info')}</h2>
                <dl class="DescriptionList">
                  {infoRow(t('sitekit-shop.lib.after_sale_ticket_no'), ticket.value.ticket_no)}
                  {infoRow(
                    t('sitekit-shop.lib.order_no'),
                    ticket.value.order_no ? <a href={orderUrl()}>{ticket.value.order_no}</a> : '-'
                  )}
                  {infoRow(t('sitekit-shop.lib.after_sale_type_label'), ticket.value.type_label)}
                  {infoRow(t('core.lib.status'), ticket.value.status_label)}
                  {infoRow(t('sitekit-shop.lib.after_sale_reason'), ticket.value.reason)}
                  {ticket.value.description
                    ? infoRow(
                        t('sitekit-shop.lib.after_sale_description'),
                        <span class="ShopAdmin-address">{ticket.value.description}</span>
                      )
                    : null}
                  {ticket.value.resolution
                    ? infoRow(
                        t('sitekit-shop.lib.after_sale_resolution'),
                        <span class="ShopAdmin-address">{ticket.value.resolution}</span>
                      )
                    : null}
                  {ticket.value.created ? infoRow(t('sitekit-shop.lib.created_at'), formatDate(ticket.value.created)) : null}
                  {ticket.value.handled_at
                    ? infoRow(t('sitekit-shop.lib.after_sale_handled_at'), formatDate(ticket.value.handled_at))
                    : null}
                </dl>
              </div>

              <div class="Surface">
                <h2 class="Surface-title">
                  {t('sitekit-shop.lib.after_sale_messages')}
                  <span class="text-muted" style={{ fontWeight: 'normal', fontSize: '13px' }}>
                    {' '}
                    ({messages.value.length})
                  </span>
                </h2>

                {messages.value.length === 0 ? (
                  <p class="text-muted">{t('sitekit-shop.user_center.no_messages')}</p>
                ) : (
                  <div class="ShopAdmin-chat">
                    {messages.value.map(function (message: Message) {
                      return (
                        <div key={message.id} class={'ShopAdmin-chatItem' + (message.from_admin ? ' is-admin' : '')}>
                          <div class="ShopAdmin-chatMeta">
                            <strong>
                              {t(message.from_admin ? 'sitekit-shop.lib.after_sale_from_admin' : 'sitekit-shop.lib.after_sale_from_customer')}
                            </strong>
                            <span>{message.created ? formatDate(message.created) : ''}</span>
                          </div>
                          <div class="ShopAdmin-chatBubble">{message.content}</div>
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>
            </div>

            <div class="Span--lg-1-3">
              {can.reply && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.after_sale_reply')}</h2>
                  {lastMessage ? (
                    <p class="ShopAdmin-replyBubble">
                      {t(lastMessage.from_admin ? 'sitekit-shop.lib.after_sale_from_admin' : 'sitekit-shop.lib.after_sale_from_customer')}
                      {' · '}
                      {lastMessage.content}
                    </p>
                  ) : null}
                  <form
                    class="Form"
                    onSubmit={(event: Event) => {
                      event.preventDefault();
                      sendReply();
                    }}
                  >
                    <textarea
                      class="Form-control Span--1-1"
                      rows="4"
                      placeholder={t('sitekit-shop.user_center.reply_after_sale')}
                      value={replyContent.value}
                      onInput={(event: Event) => {
                        replyContent.value = (event.target as HTMLTextAreaElement).value;
                      }}
                    ></textarea>
                    <button class="Button Button--primary Space--top-sm" type="submit" disabled={saving.value}>
                      {t('sitekit-shop.user_center.send_message')}
                    </button>
                  </form>
                </div>
              )}

              {ticket.value.status !== 'closed' && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.after_sale_update_status')}</h2>
                  <form
                    class="Form"
                    onSubmit={(event: Event) => {
                      event.preventDefault();
                      saveStatus();
                    }}
                  >
                    <div class="Field">
                      <label class="Field-label">{t('core.lib.status')}</label>
                      <div class="Field-controls">
                        <select
                          class="Form-control"
                          value={statusValue.value}
                          onChange={(event: Event) => {
                            statusValue.value = (event.target as HTMLSelectElement).value;
                          }}
                        >
                          {statusOptions.map(function (status: string) {
                            return (
                              <option key={status} value={status}>
                                {t(statuses[status] || '')}
                              </option>
                            );
                          })}
                        </select>
                      </div>
                    </div>
                    <div class="Field">
                      <label class="Field-label">{t('sitekit-shop.lib.after_sale_resolution')}</label>
                      <div class="Field-controls">
                        <textarea
                          class="Form-control"
                          rows="3"
                          value={resolution.value}
                          onInput={(event: Event) => {
                            resolution.value = (event.target as HTMLTextAreaElement).value;
                          }}
                        ></textarea>
                      </div>
                    </div>
                    <button class="Button Button--primary" type="submit" disabled={saving.value}>
                      {t('sitekit-shop.lib.after_sale_save_status')}
                    </button>
                  </form>
                </div>
              )}

              {can.refund && (
                <div class="Surface">
                  <h2 class="Surface-title">{t('sitekit-shop.lib.create_refund')}</h2>
                  <p class="text-muted" style={{ marginTop: 0 }}>
                    {t('sitekit-shop.lib.after_sale_refund_hint')} <strong>{money(refundable)}</strong>
                  </p>
                  <form
                    class="Form"
                    onSubmit={(event: Event) => {
                      event.preventDefault();
                      submitRefund();
                    }}
                  >
                    <div class="Field">
                      <label class="Field-label">{t('sitekit-shop.lib.refund_amount')}</label>
                      <div class="Field-controls">
                        <input
                          class="Form-control"
                          type="number"
                          step="0.01"
                          min="0"
                          placeholder={(refundable / 100).toFixed(2)}
                          value={refund.amount}
                          onInput={(event: Event) => {
                            refund.amount = (event.target as HTMLInputElement).value;
                          }}
                        />
                      </div>
                    </div>
                    <div class="Field">
                      <label class="Field-label">{t('sitekit-shop.lib.refund_reason')}</label>
                      <div class="Field-controls">
                        <input
                          class="Form-control"
                          type="text"
                          value={refund.reason}
                          onInput={(event: Event) => {
                            refund.reason = (event.target as HTMLInputElement).value;
                          }}
                        />
                      </div>
                    </div>
                    <div class="Field">
                      <label class="Field-label">{t('sitekit-shop.lib.note')}</label>
                      <div class="Field-controls">
                        <input
                          class="Form-control"
                          type="text"
                          value={refund.note}
                          onInput={(event: Event) => {
                            refund.note = (event.target as HTMLInputElement).value;
                          }}
                        />
                      </div>
                    </div>
                    <button class="Button Button--primary" type="submit" disabled={saving.value}>
                      {t('sitekit-shop.lib.refund_created')}
                    </button>
                  </form>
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
  mountComponent(AfterSaleDetail, { el: '#shop-after-sale-detail' });
});

export default AfterSaleDetail;
