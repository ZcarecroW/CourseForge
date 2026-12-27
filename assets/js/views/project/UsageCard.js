/**
 * What writing the course has used, as the providers counted it.
 *
 * Tokens and searches, never money: a price depends on the model, the account
 * and the month, and a wrong one is worse than none.
 */
import { computed, onActivated, ref, watch } from 'vue';
import { openCourse } from '@/core/store.js';
import { get } from '@/core/api.js';
import { attempt } from '@/core/toast.js';
import { compactNumber } from '@/core/format.js';
import AppIcon from '@/components/AppIcon.js';
import EmptyState from '@/components/EmptyState.js';

export const UsageCard = {
  name: 'UsageCard',
  components: { AppIcon, EmptyState },
  setup() {
    const usage = ref(null);

    const load = () => {
      const id = openCourse.value.id;
      if (id) attempt(async () => { usage.value = (await get(`projects/${id}/usage`)).usage; }, 'Usage');
    };
    watch(() => openCourse.value.id, () => { usage.value = null; load(); });
    // Every time the tab is opened, the first included: it is kept alive
    // between visits, and pages are written in between.
    onActivated(load);

    const share = computed(() => {
      const total = usage.value?.total;
      const read = total ? total.input + total.cache_read + total.cache_write : 0;
      return read ? Math.round((total.cache_read / read) * 100) : 0;
    });

    return { usage, share, compactNumber };
  },
  template: `
    <section class="card">
      <div class="card__head">
        <span class="tile tile--accent"><app-icon name="activity" :size="17"/></span>
        <div class="card__heading">
          <span class="card__title">Tokens used</span>
          <span class="card__desc">What CourseForge's own requests for this course have used, counted by the provider.</span>
        </div>
        <span v-if="usage && usage.requests" class="badge none">{{ usage.requests }} requests</span>
      </div>
      <div class="card__body col gap-3">
        <template v-if="usage && usage.requests">
          <div class="scroll-x" tabindex="0" role="group" aria-label="Tokens used">
            <table class="table">
              <thead>
                <tr><th>For</th><th class="table__num">Requests</th><th class="table__num">Input</th>
                  <th class="table__num">From cache</th><th class="table__num">Output</th>
                  <th class="table__num">of it thinking</th><th class="table__num">Searches</th></tr>
              </thead>
              <tbody>
                <tr v-for="row in usage.kinds" :key="row.kind">
                  <td>{{ row.label }}</td>
                  <td class="table__num nums">{{ row.requests }}</td>
                  <td class="table__num nums">{{ compactNumber(row.input + row.cache_write) }}</td>
                  <td class="table__num nums">{{ compactNumber(row.cache_read) }}</td>
                  <td class="table__num nums">{{ compactNumber(row.output) }}</td>
                  <td class="table__num nums dim">{{ row.reasoning ? compactNumber(row.reasoning) : '–' }}</td>
                  <td class="table__num nums">{{ row.searches || '–' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="hint">
            <template v-if="usage.per_page">
              A finished page took {{ compactNumber(usage.per_page.output) }} output tokens on average, everything
              around it included.
            </template>
            {{ share }} % of the input came from the provider's cache, at a fraction of the price. Output is what
            costs most, and the page length decides most of it. Models: {{ usage.models.join(', ') }}.
          </p>
        </template>
        <empty-state v-else-if="usage" icon="activity" title="Nothing used yet"
                     hint="Counted from CourseForge 5.6 on. What a connected client writes on its own subscription is not in here."/>
      </div>
    </section>`,
};

export default UsageCard;
