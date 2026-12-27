import { ref, reactive, computed, watch, nextTick } from 'vue';
import { state, loadTags } from '@/core/store.js';
import { post, put, del } from '@/core/api.js';
import { toast, attempt } from '@/core/toast.js';
import { useFuzzy } from '@/core/fuzzy.js';
import { formatDate, plural } from '@/core/format.js';

import AppIcon from '@/components/AppIcon.js';
import AppModal from '@/components/AppModal.js';
import EmptyState from '@/components/EmptyState.js';
import ViewHeader from '@/components/ViewHeader.js';

export const TagsView = {
  name: 'TagsView',
  components: { AppIcon, AppModal, EmptyState, ViewHeader },
  setup() {
    const search = ref('');
    const sortKey = ref('name');
    const sortDir = ref('asc');
    const perPage = ref(100);
    const page = ref(1);
    const busy = ref(false);

    const draft = reactive({ name: '', value: '' });
    const editingId = ref(null);
    const edit = reactive({ name: '', value: '' });
    const confirmDelete = ref(null);

    const found = useFuzzy(computed(() => state.tags), search, { keys: ['name', 'value'] });

    const sorted = computed(() => {
      const direction = sortDir.value === 'asc' ? 1 : -1;
      const key = sortKey.value;
      return [...found.value].sort((a, b) => {
        const x = a[key] ?? '';
        const y = b[key] ?? '';
        if (typeof x === 'number' || typeof y === 'number') return (Number(x) - Number(y)) * direction;
        return String(x).localeCompare(String(y), undefined, { sensitivity: 'base' }) * direction;
      });
    });

    const pageCount = computed(() =>
      perPage.value === 0 ? 1 : Math.max(1, Math.ceil(sorted.value.length / perPage.value))
    );
    const visible = computed(() => {
      if (perPage.value === 0) return sorted.value;
      const start = (page.value - 1) * perPage.value;
      return sorted.value.slice(start, start + perPage.value);
    });

    watch([sorted, perPage], () => { if (page.value > pageCount.value) page.value = pageCount.value; });
    watch(search, () => { page.value = 1; });

    /** A caret in the header, so the current sort is visible and reversible. */
    const caret = (key) => (sortKey.value === key ? (sortDir.value === 'asc' ? ' ▲' : ' ▼') : '');

    const ariaSort = (key) => (sortKey.value === key ? (sortDir.value === 'asc' ? 'ascending' : 'descending') : 'none');

    const reload = () => attempt(loadTags, 'Reload tags');

    const sortBy = (key) => {
      if (sortKey.value === key) sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
      else { sortKey.value = key; sortDir.value = key === 'usage_count' ? 'desc' : 'asc'; }
    };

    const run = (action, label) => attempt(async () => {
      busy.value = true;
      try { return await action(); } finally { busy.value = false; }
    }, label);

    const create = () => run(async () => {
      if (!draft.name.trim()) { toast.error('A tag needs a name.'); return; }
      const data = await post('tags', { name: draft.name.trim(), value: draft.value.trim() });
      state.tags = data.tags ?? state.tags;
      draft.name = '';
      draft.value = '';
      toast.success('Tag created.');
    }, 'Create tag');

    const startEdit = (tag) => {
      editingId.value = tag.id;
      edit.name = tag.name;
      edit.value = tag.value || '';
      nextTick(() => document.getElementById('tag-edit-name')?.focus());
    };

    /* The boxes and their buttons go, and the keyboard would start again at
       the top of the page: it goes back to where it came from. */
    const endEdit = (tag) => {
      editingId.value = null;
      nextTick(() => document.getElementById(`tag-edit-${tag.id}`)?.focus());
    };

    const save = (tag) => run(async () => {
      if (!edit.name.trim()) { toast.error('A tag needs a name.'); return; }
      const data = await put(`tags/${tag.id}`, { name: edit.name.trim(), value: edit.value.trim() });
      state.tags = data.tags ?? state.tags;
      endEdit(tag);
      toast.success('Tag saved.');
    }, 'Save tag');

    const remove = (tag) => run(async () => {
      const data = await del(`tags/${tag.id}`);
      state.tags = data.tags ?? state.tags;
      confirmDelete.value = null;
      if (editingId.value === tag.id) editingId.value = null;
      toast.success('Tag deleted.');
    }, 'Delete tag');

    return {
      state, search, perPage, page, pageCount, visible, sorted,
      draft, editingId, edit, busy, confirmDelete,
      create, startEdit, endEdit, save, remove, sortBy, caret, ariaSort, reload,
      formatDate, plural,
    };
  },
  template: `
    <view-header title="Tags" icon="tag" subtitle="The tags a course carries into BookStack, and where each one is used">
      <template #actions>
        <span class="badge hide-sm">{{ plural(state.tags.length, 'tag') }}</span>
        <button class="btn btn--ghost btn--icon" title="Reload" aria-label="Reload the tags" @click="reload">
          <app-icon name="refresh" :size="15"/>
        </button>
      </template>
    </view-header>

    <div class="view-scroll">
      <div class="view-pad container-narrow">
        <div class="card mb-4">
          <div class="card__head">
            <span class="tile tile--accent"><app-icon name="plus" :size="17"/></span>
            <div class="card__heading">
              <span class="card__title">New tag</span>
              <span class="card__desc">A name, and optionally the value BookStack shows beside it.</span>
            </div>
          </div>
          <div class="card__body">
            <div class="row wrap gap-3 items-end">
              <div class="form-row grow" style="min-width:200px">
                <label for="tag-name">Name</label>
                <input id="tag-name" v-model="draft.name" placeholder="JavaScript" @keydown.enter="create">
              </div>
              <div class="form-row grow" style="min-width:200px">
                <label for="tag-value">Value <span class="faint">(optional, pushed to BookStack)</span></label>
                <input id="tag-value" v-model="draft.value" placeholder="frontend" @keydown.enter="create">
              </div>
              <button class="btn btn--primary none" :disabled="busy || !draft.name.trim()" @click="create">
                <app-icon name="plus" :size="15"/> Add
              </button>
            </div>
          </div>
        </div>

        <div class="row wrap gap-3 mb-3" v-if="state.tags.length">
          <div class="input-icon grow" style="max-width:360px">
            <app-icon name="search" :size="14"/>
            <input v-model="search" placeholder="Search name or value…" spellcheck="false" aria-label="Search tags">
          </div>
          <div class="row gap-2 push none">
            <label for="tags-per-page" class="t-xs dim">Per page</label>
            <select id="tags-per-page" v-model.number="perPage" style="width:auto">
              <option :value="25">25</option>
              <option :value="50">50</option>
              <option :value="100">100</option>
              <option :value="250">250</option>
              <option :value="0">All</option>
            </select>
          </div>
        </div>

        <div v-if="visible.length" class="card" style="overflow:hidden">
          <div class="scroll-x" tabindex="0" role="group" aria-label="Tags">
            <table class="table">
              <thead>
                <tr>
                  <th :aria-sort="ariaSort('name')"><button type="button" class="table__sort" @click="sortBy('name')">Name{{ caret('name') }}</button></th>
                  <th :aria-sort="ariaSort('value')"><button type="button" class="table__sort" @click="sortBy('value')">Value{{ caret('value') }}</button></th>
                  <th class="table__num" style="width:90px" :aria-sort="ariaSort('usage_count')"><button type="button" class="table__sort" @click="sortBy('usage_count')">Used{{ caret('usage_count') }}</button></th>
                  <th style="width:120px" :aria-sort="ariaSort('updated_at')"><button type="button" class="table__sort" @click="sortBy('updated_at')">Updated{{ caret('updated_at') }}</button></th>
                  <td style="width:140px"></td>
                </tr>
              </thead>
              <tbody>
                <tr v-for="tag in visible" :key="tag.id">
                  <template v-if="editingId === tag.id">
                    <td><input id="tag-edit-name" v-model="edit.name" :aria-label="'Name of ' + tag.name" @keydown.enter="save(tag)" @keydown.esc="endEdit(tag)"></td>
                    <td><input v-model="edit.value" :aria-label="'Value of ' + tag.name" @keydown.enter="save(tag)" @keydown.esc="endEdit(tag)"></td>
                    <td class="table__num nums dim">{{ tag.usage_count }}</td>
                    <td class="t-xs dim">{{ formatDate(tag.updated_at) }}</td>
                    <td>
                      <div class="row gap-1 end">
                        <button class="btn btn--success btn--sm" :disabled="busy" @click="save(tag)">Save</button>
                        <button class="btn btn--sm" @click="endEdit(tag)">Cancel</button>
                      </div>
                    </td>
                  </template>
                  <template v-else>
                    <td><span class="chip"><app-icon name="tag" :size="11"/>{{ tag.name }}</span></td>
                    <td class="mono t-xs dim">{{ tag.value || '—' }}</td>
                    <td class="table__num nums" :class="tag.usage_count ? '' : 'faint'">{{ tag.usage_count }}</td>
                    <td class="t-xs dim">{{ formatDate(tag.updated_at) }}</td>
                    <td>
                      <div class="row gap-1 end">
                        <button :id="'tag-edit-' + tag.id" class="btn btn--ghost btn--sm btn--icon" title="Edit"
                                :aria-label="'Edit ' + tag.name" @click="startEdit(tag)">
                          <app-icon name="pencil" :size="13"/>
                        </button>
                        <button class="btn btn--ghost btn--sm btn--icon" title="Delete" :aria-label="'Delete ' + tag.name"
                                :disabled="busy" @click="confirmDelete = tag">
                          <app-icon name="trash" :size="13"/>
                        </button>
                      </div>
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <empty-state v-else-if="state.tags.length" icon="search" title="No tag matches this search"/>
        <empty-state v-else icon="tag" title="No tags yet"
                     hint="Tags travel with a course into BookStack. Create them here, or let the AI propose them from the course structure."/>

        <div v-if="pageCount > 1" class="row between mt-3 t-xs dim">
          <span>{{ plural(sorted.length, 'tag') }} · page {{ page }} of {{ pageCount }}</span>
          <div class="row gap-1">
            <button class="btn btn--sm btn--icon" :disabled="page === 1" @click="page = 1" aria-label="First page">
              <app-icon name="chevrons-left" :size="13"/>
            </button>
            <button class="btn btn--sm btn--icon" :disabled="page === 1" @click="page--" aria-label="Previous page">
              <app-icon name="chevron-left" :size="13"/>
            </button>
            <button class="btn btn--sm btn--icon" :disabled="page === pageCount" @click="page++" aria-label="Next page">
              <app-icon name="chevron-right" :size="13"/>
            </button>
            <button class="btn btn--sm btn--icon" :disabled="page === pageCount" @click="page = pageCount" aria-label="Last page">
              <app-icon name="chevrons-right" :size="13"/>
            </button>
          </div>
        </div>
      </div>
    </div>

    <app-modal v-if="confirmDelete" title="Delete this tag?" icon="alert" @close="confirmDelete = null">
      <p class="t-sm">
        <strong>{{ confirmDelete.name }}</strong>
        <span v-if="confirmDelete.usage_count"> is attached {{ confirmDelete.usage_count === 1 ? 'once' : confirmDelete.usage_count + ' times' }} and will be detached everywhere.</span>
        <span v-else> is not attached to anything.</span>
      </p>
      <template #footer>
        <button class="btn" @click="confirmDelete = null">Cancel</button>
        <button class="btn btn--danger" :disabled="busy" @click="remove(confirmDelete)">
          <app-icon name="trash" :size="14"/> Delete
        </button>
      </template>
    </app-modal>`,
};

export default TagsView;
