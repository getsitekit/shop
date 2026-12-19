import { ready } from '@sitekit/core/runtime';

/**
 * 商品详情页的服务端渲染增强：多图画廊切换与选项卡。
 *
 * 画廊与选项卡由 `views/product.php` 服务端输出（不归 Vue 组件树），
 * 加购与 SKU 选择在 `ProductBuy.tsx`；这里只补静态标记上的交互。
 */

ready(function () {
  const root = document.querySelector('.Shop-product');

  if (!root) {
    return;
  }

  const main = root.querySelector<HTMLImageElement>('[data-shop-gallery-main]');
  const thumbs = Array.from(root.querySelectorAll<HTMLElement>('[data-shop-gallery-thumb]'));

  thumbs.forEach(function (thumb) {
    thumb.addEventListener('click', function () {
      const src = thumb.getAttribute('data-src');

      if (main && src !== null) {
        main.src = src;
      }

      thumbs.forEach(function (item) {
        item.classList.toggle('is-active', item === thumb);
      });
    });
  });

  const tabs = Array.from(root.querySelectorAll<HTMLElement>('[data-shop-tab]'));
  const panels = Array.from(root.querySelectorAll<HTMLElement>('[data-shop-panel]'));
  const tabsRoot = root.querySelector<HTMLElement>('[data-shop-tabs]');

  if (tabsRoot) {
    tabsRoot.classList.add('is-enhanced');
  }

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      const key = tab.getAttribute('data-shop-tab');

      tabs.forEach(function (item) {
        const active = item === tab;
        item.classList.toggle('is-active', active);
        item.setAttribute('aria-selected', active ? 'true' : 'false');
      });

      panels.forEach(function (panel) {
        panel.classList.toggle('is-active', panel.getAttribute('data-shop-panel') === key);
      });
    });
  });
});
