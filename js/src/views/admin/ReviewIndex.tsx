import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, ref, resolveComponent } from 'vue';
import { useIndexQuery } from '@sitekit/core/composables';
import { IndexState, IndexToolbar } from '@sitekit/core/components';
import { apiErrorMessage } from '@sitekit/core/helpers';

/** 评价列表过滤条件（与 `ReviewAdminApiController::indexAction` 对齐）。 */
type ReviewFilter = { search: string; status: string; rating: string; [key: string]: unknown };

type ReviewItem = {
  id: number | string;
  product_id?: number | string;
  product_title?: string;
  order_id?: number | string;
  order_no?: string;
  author?: string;
  rating?: number | string;
  content?: string;
  status?: number | string;
  status_label?: string;
  reply?: string;
  created?: string;
  [key: string]: unknown;
};

type ReviewData = {
  config?: { filter?: Partial<ReviewFilter> | null; page?: number | null };
  statuses?: Record<string, string>;
};

const ReviewIndex = defineComponent({
  name: 'shop-review',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: ReviewData = ((window as any).$data || {}) as ReviewData;

    const replyEditing = ref<number | string | null>(null);
    const replyDraft = ref('');

    const {
      config,
      selected,
      items: reviews,
      pages,
      count,
      loading,
      error,
      reload: load,
    } = useIndexQuery<ReviewItem, ReviewFilter>({
      name: 'shop_reviews',
      defaults: { search: '', status: '', rating: '' },
      initial: data.config && data.config.filter ? data.config.filter : null,
      page: data.config ? data.config.page : null,
      session: self.$session,
      load: function (state) {
        return self.$resource('api/shop/admin/review').query({ filter: state.filter, page: state.page }).then(function (res: any) {
          return { items: res.data.reviews, pages: res.data.pages, count: res.data.count };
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

    function failed(res: any): void {
      self.$toast(apiErrorMessage(res, t('core.lib.request_failed'), (key: string) => self.$trans(key)), 'danger');
    }

    function productUrl(review: ReviewItem): string {
      return self.$url.route('admin/shop/product/edit', { id: review.product_id });
    }

    function orderUrl(review: ReviewItem): string {
      return self.$url.route('admin/shop/order/detail', { id: review.order_id });
    }

    function moderate(review: ReviewItem, action: string): void {
      self.$resource('api/shop/admin/review{/id}/moderate').save({ id: review.id }, { action: action }).then(
        function (res: any) {
          self.$toast(res.data.message || t('sitekit-shop.lib.review_updated'));
          load();
        },
        failed
      );
    }

    function startReply(review: ReviewItem): void {
      replyEditing.value = review.id;
      replyDraft.value = review.reply || '';
    }

    function cancelReply(): void {
      replyEditing.value = null;
      replyDraft.value = '';
    }

    function reply(review: ReviewItem): void {
      self.$resource('api/shop/admin/review{/id}/reply').save({ id: review.id }, { reply: replyDraft.value }).then(
        function (res: any) {
          self.$toast(res.data.message || t('sitekit-shop.lib.review_updated'));
          cancelReply();
          load();
        },
        failed
      );
    }

    function statusTone(status: number | string | undefined): string {
      switch (Number(status)) {
        case 1:
          return 'Tag Tag--success';
        case 2:
          return 'Tag Tag--danger';
        default:
          return 'Tag Tag--warning';
      }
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
      const ratingOptions = [
        {
          label: t('sitekit-shop.lib.review_rating'),
          options: [5, 4, 3, 2, 1].map(function (star: number) {
            return { text: '★'.repeat(star), value: String(star) };
          }),
        },
      ];

      function stars(rating: number | string | undefined): any {
        const value = Math.max(0, Math.min(5, Number(rating) || 0));

        return (
          <span class="ShopAdmin-stars" title={value + ' / 5'}>
            {[0, 1, 2, 3, 4].map(function (index: number) {
              return (
                <span key={index} class={index < value ? '' : 'is-empty'}>
                  ★
                </span>
              );
            })}
          </span>
        );
      }

      return (
        <div id="shop-review" class="Form">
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

          <div class="scroll" v-show={reviews.value.length > 0 || (!loading.value && !error.value)}>
            <table class="DataTable DataTable--hover DataTable--large">
              <thead>
                <tr>
                  <th class="ShopAdmin-minw-180">{t('sitekit-shop.lib.product_order')}</th>
                  <th class="DataTable--min-width-100">{t('sitekit-shop.lib.review_author')}</th>
                  <th class="ShopAdmin-minw-110 nowrap">
                    <InputFilter
                      title={t('sitekit-shop.lib.review_rating')}
                      value={config.filter.rating}
                      onUpdate:value={(value: string) => {
                        config.filter.rating = value;
                      }}
                      options={ratingOptions}
                    />
                  </th>
                  <th class="ShopAdmin-minw-240">{t('sitekit-shop.lib.review_content')}</th>
                  <th class="ShopAdmin-minw-90 nowrap">
                    <InputFilter
                      title={t('core.lib.status')}
                      value={config.filter.status}
                      onUpdate:value={(value: string) => {
                        config.filter.status = value;
                      }}
                      options={statusOptions}
                    />
                  </th>
                  <th class="ShopAdmin-minw-220">{t('sitekit-shop.lib.review_reply')}</th>
                  <th class="DataTable--min-width-150 nowrap">{t('sitekit-shop.lib.actions')}</th>
                </tr>
              </thead>
              <tbody>
                {(reviews.value || []).map(function (review: ReviewItem) {
                  const editing = replyEditing.value === review.id;

                  return (
                    <tr key={review.id}>
                      <td>
                        <div class="ShopAdmin-productCell">
                          {review.product_id ? (
                            <a href={productUrl(review)}>{review.product_title || '-'}</a>
                          ) : (
                            <span>{review.product_title || '-'}</span>
                          )}
                          {review.order_no ? (
                            <a class="text-muted text-small" href={orderUrl(review)}>
                              {review.order_no}
                            </a>
                          ) : (
                            <span class="text-muted text-small">-</span>
                          )}
                        </div>
                      </td>
                      <td>{review.author || t('sitekit-shop.lib.review_anonymous')}</td>
                      <td>{stars(review.rating)}</td>
                      <td>
                        <div class="ShopAdmin-reviewText">{review.content}</div>
                      </td>
                      <td>
                        <span class={statusTone(review.status)}>{review.status_label}</span>
                      </td>
                      <td>
                        {editing ? (
                          <div class="ShopAdmin-replyForm">
                            <textarea
                              class="Form-control Span--1-1"
                              rows="3"
                              value={replyDraft.value}
                              placeholder={t('sitekit-shop.lib.review_reply')}
                              onInput={(event: Event) => {
                                replyDraft.value = (event.target as HTMLTextAreaElement).value;
                              }}
                            ></textarea>
                            <div class="ShopAdmin-inlineActions">
                              <button class="Button Button--small Button--primary" type="button" onClick={() => reply(review)}>
                                {t('sitekit-shop.lib.review_reply_submit')}
                              </button>
                              <button class="Button Button--small" type="button" onClick={cancelReply}>
                                {t('core.lib.cancel')}
                              </button>
                            </div>
                          </div>
                        ) : review.reply ? (
                          <div>
                            <p class="ShopAdmin-replyBubble">{review.reply}</p>
                            <button class="Button Button--small Space--top-sm" type="button" onClick={() => startReply(review)}>
                              {t('sitekit-shop.lib.review_reply_edit')}
                            </button>
                          </div>
                        ) : (
                          <div>
                            <span class="text-muted text-small">{t('sitekit-shop.lib.review_reply_empty')}</span>
                            <div class="Space--top-sm">
                              <button class="Button Button--small" type="button" onClick={() => startReply(review)}>
                                {t('sitekit-shop.lib.review_reply')}
                              </button>
                            </div>
                          </div>
                        )}
                      </td>
                      <td>
                        <div class="ShopAdmin-inlineActions">
                          {Number(review.status) !== 1 && (
                            <button class="Button Button--small Button--primary" type="button" onClick={() => moderate(review, 'approve')}>
                              {t('sitekit-shop.lib.review_approve')}
                            </button>
                          )}
                          {Number(review.status) !== 2 && (
                            <button class="Button Button--small Button--danger" type="button" onClick={() => moderate(review, 'reject')}>
                              {t('sitekit-shop.lib.review_reject')}
                            </button>
                          )}
                        </div>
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
            empty={!loading.value && !error.value && reviews.value.length === 0}
            emptyLabel={t('sitekit-shop.lib.no_reviews')}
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
  mountComponent(ReviewIndex, { el: '#shop-review' });
});

export default ReviewIndex;
