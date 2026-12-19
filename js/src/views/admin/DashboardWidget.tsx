import { defineComponent, getCurrentInstance, onMounted, ref } from 'vue';
import type { PropType } from 'vue';
import { Loader } from '@sitekit/core/components';
import { registerComponent } from '@sitekit/core/registry';

type Stats = {
  today_orders?: number;
  today_sales?: number;
  pending_payment?: number;
  pending_shipment?: number;
  refund_pending?: number;
  total_sales?: number;
};

/**
 * 后台首页「商店概览」小部件：展示今日与待办经营数据。
 *
 * 数据来自 `api/shop/admin/dashboard`；类型元数据挂在组件上，
 * 经 `registerComponent('dashboard', ...)` 注册到仪表盘命名空间。
 */
const ShopOverviewWidget = defineComponent({
  name: 'widget-shop-overview',
  props: {
    widget: { type: Object as PropType<Record<string, unknown>>, default: () => ({}) },
    editing: { type: Boolean, default: false },
  },
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const stats = ref<Stats>({});
    const loading = ref(true);
    const failed = ref(false);

    function t(key: string): string {
      return self.$trans(key);
    }

    function money(cents: number | undefined): string {
      return '¥' + (Number(cents || 0) / 100).toFixed(2);
    }

    function load(): void {
      loading.value = true;
      failed.value = false;

      self.$http.get('api/shop/admin/dashboard').then(
        function (res: any) {
          loading.value = false;
          stats.value = (res.data && res.data.stats) || {};
        },
        function () {
          loading.value = false;
          failed.value = true;
        }
      );
    }

    onMounted(load);

    return function render() {
      const cards = [
        { key: 'today_orders', label: t('sitekit-shop.dashboard.today_orders'), value: String(stats.value.today_orders || 0) },
        { key: 'today_sales', label: t('sitekit-shop.dashboard.today_sales'), value: money(stats.value.today_sales) },
        { key: 'pending_payment', label: t('sitekit-shop.dashboard.pending_payment'), value: String(stats.value.pending_payment || 0) },
        { key: 'pending_shipment', label: t('sitekit-shop.dashboard.pending_shipment'), value: String(stats.value.pending_shipment || 0) },
        { key: 'refund_pending', label: t('sitekit-shop.dashboard.refund_pending'), value: String(stats.value.refund_pending || 0) },
        { key: 'total_sales', label: t('sitekit-shop.dashboard.total_sales'), value: money(stats.value.total_sales) },
      ];

      return (
        <div>
          {loading.value ? (
            <div class="text-center">
              <Loader />
            </div>
          ) : failed.value ? (
            <p class="text-muted">{t('sitekit-shop.dashboard.load_failed')}</p>
          ) : (
            <div>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(2, minmax(0, 1fr))', gap: '12px' }}>
                {cards.map(function (card) {
                  return (
                    <div
                      key={card.key}
                      style={{
                        border: '1px solid rgba(0, 0, 0, .08)',
                        borderRadius: '8px',
                        padding: '10px 12px',
                      }}
                    >
                      <div style={{ fontSize: '12px', color: 'var(--muted-color)' }}>{card.label}</div>
                      <div
                        style={{
                          marginTop: '4px',
                          fontSize: '20px',
                          fontWeight: 700,
                          lineHeight: 1.15,
                          fontVariantNumeric: 'tabular-nums',
                        }}
                      >
                        {card.value}
                      </div>
                    </div>
                  );
                })}
              </div>
              <p style={{ margin: '12px 0 0' }}>
                <a href={self.$url.route('admin/shop/report')}>{t('sitekit-shop.dashboard.view_report')}</a>
              </p>
            </div>
          )}
        </div>
      );
    };
  },
});

(ShopOverviewWidget as unknown as { type: Record<string, unknown> }).type = {
  id: 'shop-overview',
  label: 'sitekit-shop.dashboard.widget_title',
  description: function () {},
  editable: false,
};

registerComponent('dashboard', 'shop-overview', ShopOverviewWidget);

export default ShopOverviewWidget;
