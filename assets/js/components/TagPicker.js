/**
 * Tag chips plus a fuzzy picker, for a course, a chapter or a page.
 *
 * Colour is the whole legend: accent = attached by hand, violet = written by
 * the AI into the structure, dashed = arriving through inheritance, struck
 * through = deactivated but kept.
 */
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { state } from '@/core/store.js';
import { useFuzzy } from '@/core/fuzzy.js';
import AppIcon from '@/components/AppIcon.js';

let sequence = 0;

export const TagPicker = {
  name: 'TagPicker',
  components: { AppIcon },
  props: {
    label: { type: String, default: 'Tags' },
    tags: { type: Array, default: () => [] },        // directly assigned
    inherited: { type: Array, default: () => [] },   // arriving from above
    canInherit: { type: Boolean, default: true },    // false for pages
    busy: { type: Boolean, default: false },
  },
  emits: ['add', 'remove', 'inherit', 'toggle'],
  setup(props, { emit }) {
    const name = ref('');
    const value = ref('');
    const inheritNew = ref(false);
    const open = ref(false);
    const root = ref(null);
    /** The suggestion the arrow keys are on, or -1 while Enter means what was typed. */
    const active = ref(-1);
    const listId = `tags-${++sequence}`;

    const assigned = computed(() => new Set(props.tags.map((t) => t.name.toLowerCase())));
    const matches = useFuzzy(computed(() => state.tags), name, { keys: ['name', 'value'], limit: 40 });
    const suggestions = computed(() =>
      matches.value.filter((t) => !assigned.value.has(t.name.toLowerCase())).slice(0, 10)
    );

    watch(name, () => { active.value = -1; });
    const move = (delta) => {
      open.value = true;
      const count = suggestions.value.length;
      if (count) active.value = active.value < 0 && delta < 0 ? count - 1 : (active.value + delta + count) % count;
    };

    const submit = () => {
      if (open.value && suggestions.value[active.value]) {
        pick(suggestions.value[active.value]);
        return;
      }
      const clean = name.value.trim();
      if (!clean) return;
      emit('add', { name: clean, value: value.value.trim(), inherit: inheritNew.value });
      name.value = '';
      value.value = '';
      open.value = false;
    };

    const pick = (tag) => {
      emit('add', { name: tag.name, value: tag.value || '', inherit: inheritNew.value });
      name.value = '';
      value.value = '';
      open.value = false;
      active.value = -1;
    };

    /** The list takes Escape for itself, so the drawer around it stays open. */
    const onEscape = (event) => {
      if (open.value && suggestions.value.length) event.stopPropagation();
      open.value = false;
    };

    const isOff = (tag) => tag.enabled === false;
    const chipClass = (tag) => (isOff(tag) ? 'chip--off' : tag.auto ? 'chip--magic' : '');

    const onOutside = (event) => {
      if (root.value && !root.value.contains(event.target)) open.value = false;
    };
    onMounted(() => document.addEventListener('mousedown', onOutside));
    onBeforeUnmount(() => document.removeEventListener('mousedown', onOutside));

    return { name, value, inheritNew, open, root, active, listId, suggestions, move, submit, pick, onEscape, isOff, chipClass };
  },
  template: `
    <div ref="root" class="col gap-2">
      <div class="row between gap-2">
        <span class="eyebrow">{{ label }}</span>
        <label v-if="canInherit" class="row gap-1 t-2xs dim" style="cursor:pointer">
          <input type="checkbox" v-model="inheritNew">
          <app-icon name="sitemap" :size="12"/> new tags inherit
        </label>
      </div>

      <div class="row wrap gap-1">
        <span v-for="tag in tags" :key="'own-' + tag.id" class="chip" :class="chipClass(tag)"
              :title="tag.auto ? (isOff(tag) ? 'Written by the AI — deactivated' : 'Written by the AI into the structure') : 'Attached by hand'">
          <app-icon v-if="tag.auto" name="sparkles" :size="11"/>
          <span class="truncate">{{ tag.name }}<span v-if="tag.value" class="chip__value">={{ tag.value }}</span></span>

          <button v-if="tag.auto" class="chip__btn" :disabled="busy"
                  :title="isOff(tag) ? 'Deactivated — click to use it again' : 'Active — click to deactivate'"
                  @click="$emit('toggle', { tag_id: tag.id, enabled: isOff(tag) })">
            <app-icon :name="isOff(tag) ? 'eye-off' : 'eye'" :size="11"/>
          </button>

          <button v-if="canInherit" class="chip__btn" :disabled="busy"
                  :title="tag.inherit ? 'Inherited by everything below — click to stop' : 'Not inherited — click to pass it down'"
                  :style="tag.inherit ? 'color:var(--success);opacity:1' : ''"
                  @click="$emit('inherit', { tag_id: tag.id, inherit: !tag.inherit })">
            <app-icon :name="tag.inherit ? 'sitemap' : 'unlink'" :size="11"/>
          </button>

          <button class="chip__btn chip__btn--danger" :disabled="busy" title="Remove this tag"
                  @click="$emit('remove', { tag_id: tag.id })">
            <app-icon name="x" :size="11"/>
          </button>
        </span>

        <span v-for="tag in inherited" :key="'inh-' + tag.id" class="chip chip--inherited"
              title="Arrives through inheritance from the course or the chapter">
          <app-icon name="inherit" :size="11"/>
          <span class="truncate">{{ tag.name }}<span v-if="tag.value" class="chip__value">={{ tag.value }}</span></span>
        </span>

        <span v-if="!tags.length && !inherited.length" class="t-xs faint">No tags yet.</span>
      </div>

      <div class="row gap-2" style="position:relative">
        <input v-model="name" @focus="open = true" @keydown.enter.prevent="submit" @keydown.esc="onEscape"
               @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.tab="open = false"
               class="grow" placeholder="Add or search a tag…" spellcheck="false" autocomplete="off"
               role="combobox" aria-autocomplete="list" :aria-expanded="open && suggestions.length ? 'true' : 'false'"
               :aria-controls="listId" :aria-activedescendant="open && active > -1 ? listId + '-' + active : null"
               aria-label="Tag name">
        <input v-model="value" @keydown.enter.prevent="submit" placeholder="Value"
               style="width:96px;flex:none" title="Optional BookStack tag value" aria-label="Tag value">
        <button class="btn btn--primary btn--icon none" :disabled="busy || !name.trim()" @click="submit"
                title="Attach" aria-label="Attach this tag">
          <app-icon name="plus" :size="14"/>
        </button>

        <div v-if="open && suggestions.length" class="popover" style="width:280px" role="listbox" :id="listId">
          <button type="button" v-for="(tag, i) in suggestions" :key="tag.id" class="popover__item" tabindex="-1" role="option"
                  :id="listId + '-' + i" :aria-selected="i === active ? 'true' : 'false'" :class="{ 'is-active': i === active }"
                  @mousedown.prevent @click="pick(tag)" @mouseenter="active = i">
            <span class="truncate grow">{{ tag.name }}</span>
            <span v-if="tag.value" class="t-2xs faint">{{ tag.value }}</span>
            <span class="t-2xs faint nums">{{ tag.usage_count }}×</span>
          </button>
        </div>
      </div>

      <p class="t-2xs faint">Enter attaches. An unknown name creates the tag.</p>
    </div>`,
};

export default TagPicker;
