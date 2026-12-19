import { ready } from '@sitekit/core/runtime';

/**
 * 拣货单 / 发货单打印页：工具栏按钮走事件委托，模板不再内联 `onclick`。
 */

ready(function () {
  document.addEventListener('click', function (event) {
    const trigger = (event.target as HTMLElement | null)?.closest('[data-print]');

    if (trigger) {
      window.print();
    }
  });
});
