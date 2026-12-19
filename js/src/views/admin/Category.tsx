import { ready, mountComponent } from '@sitekit/core/runtime';
import { defineComponent, getCurrentInstance, nextTick, onMounted, reactive, ref } from 'vue';
import { Dialog, confirm } from '@sitekit/core/components';

/** `Dialog` 组件经 `expose` 暴露的方法。 */
type DialogHandle = { open(): void; close(): void };

type Term = {
  id: number;
  title?: string;
  slug?: string;
  description?: string;
  parent_id?: number;
  position?: number;
  [key: string]: unknown;
};

type CategoryData = {
  taxonomy?: { label?: string; [key: string]: unknown } | null;
  terms?: Term[];
};

const Category = defineComponent({
  name: 'shop-category',
  setup() {
    const self = getCurrentInstance()!.proxy as any;
    const data: CategoryData = ((window as any).$data || {}) as CategoryData;

    const terms = ref<Term[]>(data.terms || []);
    const loading = ref(false);
    const error = ref('');
    const saving = ref(false);
    const formError = ref('');
    const dialog = ref<DialogHandle | null>(null);

    const form = reactive({
      id: 0,
      title: '',
      slug: '',
      description: '',
      parent_id: 0,
      position: 0,
    });

    function t(key: string, params?: Record<string, any>): string {
      return self.$trans(key, params);
    }

    function load(): void {
      loading.value = true;
      error.value = '';

      self.$resource('api/shop/category{/id}').query().then(
        function (res: any) {
          loading.value = false;
          terms.value = res.data || [];
        },
        function (res: any) {
          loading.value = false;
          error.value = typeof res.data === 'string' && res.data ? res.data : t('core.lib.request_failed');
        }
      );
    }

    function open(): void {
      formError.value = '';
      nextTick(function () {
        if (dialog.value) {
          dialog.value.open();
        }
      });
    }

    function reset(): void {
      form.id = 0;
      form.title = '';
      form.slug = '';
      form.description = '';
      form.parent_id = 0;
      form.position = 0;
      open();
    }

    function edit(term: Term): void {
      form.id = Number(term.id);
      form.title = term.title || '';
      form.slug = term.slug || '';
      form.description = term.description || '';
      form.parent_id = Number(term.parent_id || 0);
      form.position = Number(term.position || 0);
      open();
    }

    function close(): void {
      if (dialog.value) {
        dialog.value.close();
      }
    }

    function save(): void {
      if (!form.title.trim()) {
        formError.value = t('core.lib.title_cannot_be_blank');
        return;
      }

      saving.value = true;
      formError.value = '';

      self
        .$resource('api/shop/category{/id}')
        .save({ id: form.id || 0 }, { term: Object.assign({}, form) })
        .then(
          function () {
            saving.value = false;
            close();
            load();
            self.$toast(t('sitekit-shop.lib.category_saved'));
          },
          function (res: any) {
            saving.value = false;
            formError.value = typeof res.data === 'string' && res.data ? res.data : t('core.lib.request_failed');
          }
        );
    }

    function remove(term: Term): void {
      confirm(t('sitekit-shop.lib.category.delete_confirm'), function () {
        self.$resource('api/shop/category{/id}').delete({ id: term.id }).then(
          function () {
            load();
            self.$toast(t('sitekit-shop.lib.category_deleted'));
          },
          function (res: any) {
            self.$toast(typeof res.data === 'string' && res.data ? res.data : t('core.lib.request_failed'), 'danger');
          }
        );
      });
    }

    function parentTitle(id: number): string {
      if (!id) {
        return t('sitekit-shop.lib.category.none');
      }

      const parent = terms.value.find(function (term) {
        return Number(term.id) === Number(id);
      });

      return parent ? String(parent.title || '') : '';
    }

    onMounted(function () {
      if (!terms.value.length) {
        load();
      }
    });

    return function render() {
      const parents = terms.value.filter(function (term) {
        return Number(term.id) !== Number(form.id);
      });

      return (
        <div id="shop-category" class="Form">
          <div class="Space Cluster Cluster--between">
            <h2>{t('sitekit-shop.lib.product_categories')}</h2>
            <button class="Button Button--primary" type="button" onClick={reset}>
              {t('sitekit-shop.lib.category.add')}
            </button>
          </div>

          {error.value && (
            <p class="text-danger" role="alert">
              {error.value}
            </p>
          )}

          {terms.value.length === 0 && !loading.value && <p class="text-muted">{t('sitekit-shop.lib.category.no_categories')}</p>}

          <div class="scroll">
            <table class="DataTable DataTable--hover DataTable--middle">
              <thead>
                <tr>
                  <th>{t('sitekit-shop.lib.category.title')}</th>
                  <th>{t('sitekit-shop.lib.category.slug')}</th>
                  <th>{t('sitekit-shop.lib.category.parent')}</th>
                  <th class="DataTable--width-100">{t('sitekit-shop.lib.category.position')}</th>
                  <th class="DataTable--width-150"></th>
                </tr>
              </thead>
              <tbody>
                {terms.value.map(function (term: Term) {
                  return (
                    <tr key={term.id}>
                      <td>{term.title}</td>
                      <td>{term.slug}</td>
                      <td>{parentTitle(Number(term.parent_id || 0))}</td>
                      <td>{term.position || 0}</td>
                      <td>
                        <a
                          class="Space--end-sm"
                          href="#"
                          onClick={(event: Event) => {
                            event.preventDefault();
                            edit(term);
                          }}
                        >
                          {t('core.lib.edit')}
                        </a>
                        <a
                          href="#"
                          onClick={(event: Event) => {
                            event.preventDefault();
                            remove(term);
                          }}
                        >
                          {t('core.lib.delete')}
                        </a>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          <Dialog ref={dialog}>
            <form
              class="Form Form--stacked"
              onSubmit={(event: Event) => {
                event.preventDefault();
                event.stopPropagation();
                save();
              }}
            >
              <div class="Dialog-header">
                <h2>{t(form.id ? 'sitekit-shop.lib.category.edit' : 'sitekit-shop.lib.category.add')}</h2>
              </div>

              {formError.value && (
                <p class="text-danger" role="alert">
                  {formError.value}
                </p>
              )}

              <div class="Field">
                <label class="Field-label">{t('sitekit-shop.lib.category.title')}</label>
                <div class="Field-controls">
                  <input
                    class="Form-control"
                    type="text"
                    value={form.title}
                    onInput={(event: Event) => {
                      form.title = (event.target as HTMLInputElement).value;
                    }}
                  />
                </div>
              </div>

              <div class="Field">
                <label class="Field-label">{t('sitekit-shop.lib.category.slug')}</label>
                <div class="Field-controls">
                  <input
                    class="Form-control"
                    type="text"
                    value={form.slug}
                    onInput={(event: Event) => {
                      form.slug = (event.target as HTMLInputElement).value;
                    }}
                  />
                </div>
              </div>

              <div class="Field">
                <label class="Field-label">{t('sitekit-shop.lib.category.parent')}</label>
                <div class="Field-controls">
                  <select
                    class="Form-control"
                    value={String(form.parent_id)}
                    onChange={(event: Event) => {
                      form.parent_id = Number((event.target as HTMLSelectElement).value) || 0;
                    }}
                  >
                    <option value="0">{t('sitekit-shop.lib.category.none')}</option>
                    {parents.map(function (term: Term) {
                      return (
                        <option key={term.id} value={String(term.id)}>
                          {term.title}
                        </option>
                      );
                    })}
                  </select>
                </div>
              </div>

              <div class="Field">
                <label class="Field-label">{t('sitekit-shop.lib.category.description')}</label>
                <div class="Field-controls">
                  <textarea
                    class="Form-control"
                    rows="3"
                    value={form.description}
                    onInput={(event: Event) => {
                      form.description = (event.target as HTMLTextAreaElement).value;
                    }}
                  ></textarea>
                </div>
              </div>

              <div class="Field">
                <label class="Field-label">{t('sitekit-shop.lib.category.position')}</label>
                <div class="Field-controls">
                  <input
                    class="Form-control"
                    type="number"
                    value={String(form.position)}
                    onInput={(event: Event) => {
                      form.position = Number((event.target as HTMLInputElement).value) || 0;
                    }}
                  />
                </div>
              </div>

              <div class="Dialog-footer text-right">
                <button class="Button Button--link Dialog-close" type="button">
                  {t('core.lib.cancel')}
                </button>
                <button class="Button Button--link" type="submit" disabled={saving.value}>
                  {t('core.lib.save')}
                </button>
              </div>
            </form>
          </Dialog>
        </div>
      );
    };
  },
});

ready(function () {
  mountComponent(Category, { el: '#shop-category' });
});

export default Category;
