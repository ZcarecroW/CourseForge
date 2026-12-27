/**
 * Passages two pages of the course both explain.
 *
 * Found by comparing words, on the server and without a model, so it can be
 * asked as often as somebody likes. It points at candidates: a page may well
 * recall something on purpose, and telling the two apart takes a reader.
 */
import { ref, watch } from 'vue';
import { state, openCourse, currentProfile, mergePage } from '@/core/store.js';
import { get, post } from '@/core/api.js';
import { attempt, toast } from '@/core/toast.js';
import { plural } from '@/core/format.js';
import AppIcon from '@/components/AppIcon.js';
import EmptyState from '@/components/EmptyState.js';

export const Overlaps = {
  name: 'Overlaps',
  components: { AppIcon, EmptyState },
  emits: ['open-page'],
  setup(props, { emit }) {
    const pairs = ref(null);
    const searching = ref(false);
    const checking = ref(0);
    const shown = ref(-1);

    watch(() => openCourse.value?.id, () => { pairs.value = null; shown.value = -1; });

    const search = () => attempt(async () => {
      searching.value = true;
      shown.value = -1;
      try {
        pairs.value = (await get(`projects/${openCourse.value.id}/overlaps`)).overlaps;
      } finally {
        searching.value = false;
      }
    }, 'Repeated passages');

    const correct = (pair) => attempt(async () => {
      checking.value = pair.page.page_id;
      const course = openCourse.value.id;
      try {
        const { page, result } = await post(`projects/${course}/pages/${pair.page.page_id}/review`);
        mergePage(page);
        const changes = result.changes.length;
        toast.success(changes ? `${plural(changes, 'passage')} corrected on “${page.title}”.` : `Nothing had to change on “${page.title}”.`);
      } finally {
        checking.value = 0;
      }
      if (openCourse.value.id === course) await search();
    }, 'Correct page');

    const strength = (pair) => {
      if (pair.copied) return { label: 'copied', tone: 'badge--danger' };
      return pair.score >= 0.55 ? { label: 'strong', tone: 'badge--warning' } : { label: 'possible', tone: '' };
    };

    return { state, pairs, searching, checking, shown, search, correct, strength, currentProfile, plural, emit };
  },
  template: `
    <section class="card">
      <div class="card__head">
        <span class="tile tile--accent"><app-icon name="copy" :size="17"/></span>
        <div class="card__heading">
          <span class="card__title">Repeated passages</span>
          <span class="card__desc">Where two pages explain the same thing, anywhere in the course.</span>
        </div>
        <span v-if="pairs" class="badge none" :class="pairs.length ? 'badge--warning' : 'badge--success'">{{ pairs.length }} found</span>
      </div>
      <div class="card__body col gap-3">
        <p class="t-sm muted">
          CourseForge compares the words of all written pages by itself: no model, no tokens. What it finds
          are candidates. Shorten the later page to a reference where it really explains the point again, or
          let the page model do it.
        </p>
        <div>
          <button class="btn btn--sm" :disabled="searching || checking > 0" @click="search">
            <app-icon :name="searching ? 'refresh' : 'search'" :size="12" :spin="searching"/>
            {{ searching ? 'Comparing…' : (pairs ? 'Search again' : 'Look for repeated passages') }}
          </button>
        </div>
        <empty-state v-if="pairs && !pairs.length" icon="check-circle" title="No two pages explain the same thing"
                     hint="Only pages that have text are compared."/>
        <div v-if="pairs && pairs.length" class="col gap-2">
          <div v-for="(pair, index) in pairs" :key="index" class="overlap">
            <div class="row wrap gap-2">
              <span class="badge none" :class="strength(pair).tone">{{ strength(pair).label }}</span>
              <span class="grow t-sm">
                <strong>{{ pair.page.number }} {{ pair.page.title }}</strong>
                <span class="muted"> repeats </span>
                <strong>{{ pair.earlier.number }} {{ pair.earlier.title }}</strong>
              </span>
              <button class="btn btn--ghost btn--sm" :aria-expanded="String(shown === index)" @click="shown = shown === index ? -1 : index">
                <app-icon name="eye" :size="12"/> {{ shown === index ? 'Hide' : 'Compare' }}
              </button>
              <button class="btn btn--ghost btn--sm" @click="emit('open-page', pair.page.page_id)">
                <app-icon name="pencil" :size="12"/> Open
              </button>
              <button v-if="currentProfile" class="btn btn--sm" :disabled="checking > 0"
                      title="One request on the page model: checks this page against its facts and earlier pages"
                      @click="correct(pair)">
                <app-icon :name="checking === pair.page.page_id ? 'refresh' : 'sparkles'" :size="12" :spin="checking === pair.page.page_id"/> Correct
              </button>
            </div>
            <div v-if="shown === index" class="overlap__pair">
              <div v-for="side in [pair.earlier, pair.page]" :key="side.page_id">
                <span class="eyebrow">{{ side.number }} {{ side.heading || side.title }}</span>
                <p class="t-sm muted">{{ side.text }}</p>
              </div>
            </div>
            <p v-if="shown === index" class="hint">Words in common: {{ pair.shared.join(', ') }}</p>
          </div>
        </div>
      </div>
    </section>`,
};

export default Overlaps;
