/**
 * Chooses how much a course spends on research, planning and checking.
 *
 * One question with a handful of answers, because the settings behind it are a
 * dozen and mean little one by one: nobody can say whether they want "earlier
 * pages in full" before they know what it is for. Each answer says in words
 * what it is good for, what it brings and roughly what it costs.
 *
 * It sits in three places - a new course, the Details tab of one, and a
 * profile - and is the same control in all of them. An empty value follows the
 * level above, which is shown as the one that applies.
 */
import { computed } from 'vue';
import { state, featureByKey } from '@/core/store.js';
import AppIcon from '@/components/AppIcon.js';

const ICONS = { classic: 'undo', lean: 'target', balanced: 'layers', thorough: 'sparkles' };

export const QualityLevel = {
  name: 'QualityLevel',
  components: { AppIcon },
  props: {
    modelValue: { type: String, default: '' },
    /** The level that applies while nothing is chosen here. */
    inherited: { type: String, default: '' },
    /** What that is called: "the installation default". */
    parentLabel: { type: String, default: 'the installation default' },
    busy: { type: Boolean, default: false },
  },
  emits: ['update:modelValue'],
  setup(props, { emit }) {
    const active = computed(() => props.modelValue || props.inherited);

    const levels = computed(() => state.levels.map((level) => {
      const { min_length: min, max_length: max } = { ...state.baseline.params, ...level.params };
      return {
        ...level,
        icon: ICONS[level.key] ?? 'layers',
        brings: [
          ...Object.entries(level.features).filter(([, on]) => on)
            .map(([key]) => featureByKey.value[key]?.label ?? key),
          ...(level.params.max_length ? [`${min.toLocaleString()} to ${max.toLocaleString()} words a page`] : []),
        ],
      };
    }));

    const choose = (key) => { if (!props.busy && key !== props.modelValue) emit('update:modelValue', key); };

    return { active, levels, choose };
  },
  template: `
    <div class="col gap-3 level-picker">
      <div class="level-grid" role="radiogroup" aria-label="Quality level">
        <button v-for="level in levels" :key="level.key" type="button" role="radio" class="level-card"
                :class="{ 'is-active': active === level.key }" :aria-checked="String(active === level.key)"
                :disabled="busy" @click="choose(level.key)">
          <span class="level-card__head">
            <app-icon :name="level.icon" :size="15"/>
            <span class="level-card__name">{{ level.label }}</span>
            <app-icon v-if="active === level.key" name="check-circle" :size="15" class="c-accent"/>
          </span>
          <span class="level-card__text">{{ level.description }}</span>
          <span v-if="level.brings.length" class="level-card__list">
            <span v-for="item in level.brings" :key="item"><app-icon name="check" :size="11"/> {{ item }}</span>
          </span>
          <span v-if="level.cost" class="level-card__cost">Cost: {{ level.cost }}</span>
        </button>
      </div>
      <p class="hint row wrap gap-2">
        <span v-if="!modelValue">Nothing is chosen here, so {{ parentLabel }} applies.</span>
        <template v-else>
          <button type="button" class="btn btn--ghost btn--sm" :disabled="busy" @click="choose('')">
            <app-icon name="inherit" :size="12"/> Follow {{ parentLabel }}
          </button>
        </template>
        <span>
          Costs compare with the same course at 3,000 words a page and no research. They are calculated,
          not measured; the Settings tab of a course shows the tokens it has really used.
        </span>
      </p>
    </div>`,
};

export default QualityLevel;
