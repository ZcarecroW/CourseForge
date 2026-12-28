/**
 * The Export tab: a course as Markdown files somebody can take away.
 *
 * One question comes first, because everything else follows from it: which
 * program the files are for. The server knows what each of them can take, so
 * nobody has to know a number of kilobytes - and whoever does can still set it.
 * The right column always shows what would come out of the choice as it stands,
 * file by file, before anything is downloaded.
 */
import { computed, onActivated, reactive, ref, watch } from 'vue';
import { state, openCourse } from '@/core/store.js';
import { get, download } from '@/core/api.js';
import { attempt } from '@/core/toast.js';
import { docs, fileSize, plural } from '@/core/format.js';

import AppIcon from '@/components/AppIcon.js';
import AppSwitch from '@/components/AppSwitch.js';
import EmptyState from '@/components/EmptyState.js';

/** Kept while the application is open: whoever exports a second course reads it in the same program. */
const choice = reactive({ reader: '', split: '', max_kb: '', contents: true, intros: true, numbers: false });

/** What Typora refuses. The one limit that turns a file nobody can open into a surprise. */
const TYPORA_REFUSES = 2_000_000;

const HOLDS = [
  { key: 'chapters', label: 'a chapter' },
  { key: 'pages', label: 'a page' },
];

const EXTRAS = [
  { key: 'contents', label: 'Table of contents', hint: 'A list of all chapters and pages at the start, each a link to its place.' },
  { key: 'intros', label: 'Descriptions', hint: 'The introductions of the course and of its chapters, under their titles.' },
  { key: 'numbers', label: 'Numbers in front of the titles', hint: '“3.2 Title” instead of “Title”.' },
];

export const ExportTab = {
  name: 'ExportTab',
  components: { AppIcon, AppSwitch, EmptyState },
  setup() {
    const project = openCourse;
    const readers = ref([]);
    const plan = ref(null);
    const loading = ref(false);
    const saving = ref('');

    const query = (more = {}) => Object.entries({ ...choice, ...more })
      .filter(([, value]) => value !== '')
      .map(([key, value]) => `&${key}=${value === true ? 1 : value === false ? 0 : value}`).join('');

    // Only the last answer counts: somebody who clicks through the programs
    // must not end up with the files of the one before.
    let asked = 0;
    let timer = 0;
    const load = async () => {
      clearTimeout(timer);
      const turn = ++asked;
      loading.value = true;
      const answer = await attempt(() => get(`projects/${project.value.id}/export${query()}`), 'Export');
      if (turn !== asked) return;
      loading.value = false;
      if (!answer) return;
      readers.value = answer.readers;
      plan.value = answer.export;
    };
    // Every time the tab is opened, the first included: pages are written in between.
    onActivated(load);
    watch(choice, () => { clearTimeout(timer); timer = setTimeout(load, 200); });

    const reader = computed(() => readers.value.find(({ key }) => key === (choice.reader || plan.value?.reader)) ?? null);
    const split = computed(() => choice.split || reader.value?.split || 'one');

    // Another program starts from what suits that one.
    const choose = (key) => { if (reader.value?.key !== key) Object.assign(choice, { reader: key, split: '', max_kb: '' }); };
    const divide = (into) => { choice.split = into === reader.value.split ? '' : into; };

    const limit = computed(() => choice.max_kb || reader.value?.max_kb || 500);
    const setLimit = (event) => {
      const wanted = Math.round(Number(event.target.value));
      const kb = wanted > 0 ? Math.min(50000, Math.max(10, wanted)) : '';
      choice.max_kb = kb === reader.value.max_kb ? '' : kb;
      event.target.value = limit.value;
    };

    const several = computed(() => (plan.value?.files.length ?? 0) > 1);
    const tooLarge = computed(() => plan.value?.files.filter((file) => file.too_large).map((file) => file.name) ?? []);
    const refused = computed(() => plan.value?.split === 'one' && plan.value.bytes > TYPORA_REFUSES);

    const save = (file = null) => {
      if (saving.value) return;
      saving.value = file === null ? 'all' : String(file);
      attempt(() => download(`projects/${project.value.id}/export/download${query(file === null ? {} : { file })}`), 'Export')
        .finally(() => { saving.value = ''; });
    };

    return {
      HOLDS, EXTRAS, state, choice, readers, plan, loading, saving, reader, split, limit, several, tooLarge, refused,
      choose, divide, setLimit, save, docs, fileSize, plural,
    };
  },
  template: `
    <div class="view-scroll">
      <div class="view-pad container">
        <empty-state v-if="plan && !plan.pages" icon="download" title="Nothing to export yet"
                     hint="As soon as a page has text, the course can be taken along as Markdown files - to read it in Typora or Obsidian, or to keep a copy.">
          <button class="btn btn--primary" @click="state.projectTab = 'content'">
            <app-icon name="file-text" :size="14"/> Go to the pages
          </button>
        </empty-state>

        <div v-else class="grid grid-export" style="gap:var(--s-5)">

          <!-- left: what it is for ---------------------------------------- -->
          <div class="col gap-4">
            <section class="card" data-tour="export-reader">
              <div class="card__head">
                <span class="tile tile--accent"><app-icon name="download" :size="17"/></span>
                <div class="card__heading">
                  <span class="card__title">Where will you read it?</span>
                  <span class="card__desc">
                    The course as Markdown files, made to suit one program: how it is divided, how large a file
                    may get and how links and formulas are written.
                  </span>
                </div>
              </div>
              <div class="card__body level-picker">
                <div class="level-grid level-grid--wide" role="radiogroup" aria-label="The program the files are for">
                  <button v-for="one in readers" :key="one.key" type="button" role="radio" class="level-card"
                          :class="{ 'is-active': reader?.key === one.key }" :aria-checked="String(reader?.key === one.key)"
                          @click="choose(one.key)">
                    <span class="level-card__head">
                      <app-icon :name="one.icon" :size="15"/>
                      <span class="level-card__name">{{ one.label }}</span>
                      <app-icon v-if="reader?.key === one.key" name="check-circle" :size="15" class="c-accent"/>
                    </span>
                    <span class="level-card__text">{{ one.description }}</span>
                  </button>
                </div>
              </div>
            </section>

            <section v-if="reader" class="card">
              <div class="card__head">
                <span class="tile"><app-icon name="sliders" :size="17"/></span>
                <div class="card__heading">
                  <span class="card__title">What goes into the files</span>
                  <span class="card__desc">Set to what suits most people. Change what you like.</span>
                </div>
              </div>
              <div class="card__body col gap-2">
                <template v-if="reader.split !== 'one'">
                  <div class="switch-row switch-row--still">
                    <span class="grow">
                      One file holds
                      <span class="hint">A chapter is good for reading on; a page of its own is good for linking and looking up.</span>
                    </span>
                    <div class="btn-group none" role="radiogroup" aria-label="What one file holds">
                      <button v-for="one in HOLDS" :key="one.key" type="button" role="radio"
                              :aria-checked="String(split === one.key)" :class="{ 'is-active': split === one.key }"
                              @click="divide(one.key)">{{ one.label }}</button>
                    </div>
                  </div>
                  <label class="switch-row switch-row--still">
                    <span class="grow">
                      Largest file
                      <span class="hint">
                        {{ reader.max_kb.toLocaleString() }} KB suits {{ reader.key === 'other' ? 'most programs' : reader.label }}.
                        What is larger is divided between two pages.
                        <template v-if="reader.key === 'typora'">
                          Formulas, code and diagrams count for more than their size, because they are what slows
                          Typora down.
                        </template>
                      </span>
                    </span>
                    <span class="row gap-2 none">
                      <input type="number" class="nums" style="width:92px" min="10" max="50000" step="10" inputmode="numeric"
                             :value="limit" @change="setLimit"> KB
                    </span>
                  </label>
                </template>
                <label v-for="extra in EXTRAS" :key="extra.key" class="switch-row">
                  <span class="grow">{{ extra.label }} <span class="hint">{{ extra.hint }}</span></span>
                  <app-switch v-model="choice[extra.key]" :label="extra.label"/>
                </label>
              </div>
            </section>
          </div>

          <!-- right: what comes out --------------------------------------- -->
          <section v-if="plan" class="card" data-tour="export-files" :aria-busy="String(loading)">
            <div class="card__head">
              <span class="tile tile--success"><app-icon :name="several ? 'archive' : 'file-text'" :size="17"/></span>
              <div class="card__heading">
                <span class="card__title">What you get</span>
                <span class="card__desc">{{ several ? 'All files together as one ZIP, or each on its own.' : 'One Markdown file.' }}</span>
              </div>
              <app-icon v-if="loading" name="spinner" :size="15" spin class="dim none"/>
            </div>
            <div class="card__body col gap-4">
              <div class="grid grid-3">
                <div class="stat"><div class="stat__value">{{ plan.files.length }}</div><div class="stat__label">{{ several ? 'files' : 'file' }}</div></div>
                <div class="stat"><div class="stat__value">{{ plan.pages }}</div><div class="stat__label">{{ plan.pages === 1 ? 'page' : 'pages' }}</div></div>
                <div class="stat"><div class="stat__value">{{ fileSize(plan.bytes) }}</div><div class="stat__label">in all</div></div>
              </div>

              <button class="btn btn--primary btn--block" :disabled="loading || saving !== '' || (several && !plan.can_zip)" @click="save()">
                <app-icon :name="saving === 'all' ? 'spinner' : 'download'" :spin="saving === 'all'" :size="15"/>
                {{ saving === 'all' ? 'Putting it together…' : several ? 'Download the ZIP' : 'Download the file' }}
              </button>

              <p v-if="several && !plan.can_zip" class="note-strip note-strip--warning">
                <app-icon name="alert" :size="15" class="c-warning"/>
                <span>This server cannot make ZIP files, because PHP's “zip” extension is switched off. Download the files one at a time below, or take the course as one single file.</span>
              </p>
              <p v-if="refused" class="note-strip note-strip--warning">
                <app-icon name="alert" :size="15" class="c-warning"/>
                <span>Typora does not open files over 2 MB, and many other programs are slow with them. Choose your program above and the course is divided to suit it.</span>
              </p>
              <p v-if="tooLarge.length" class="note-strip note-strip--warning">
                <app-icon name="alert" :size="15" class="c-warning"/>
                <span>Larger than you asked for, because a single table, list or piece of code in it is: {{ tooLarge.join(', ') }}.</span>
              </p>
              <p v-if="plan.missing" class="note-strip">
                <app-icon name="info" :size="15" class="c-accent"/>
                <span>{{ plural(plan.missing, 'page has', 'pages have') }} no text yet and {{ plan.missing === 1 ? 'is' : 'are' }} left out.</span>
              </p>

              <p v-if="plan.bold" class="note-strip">
                <app-icon name="info" :size="15" class="c-accent"/>
                <span>{{ plural(plan.bold, 'heading is', 'headings are') }} deeper than Markdown's six levels go and {{ plan.bold === 1 ? 'becomes a line' : 'become lines' }} in bold.</span>
              </p>

              <ul class="file-list" tabindex="0" aria-label="The files">
                <li v-for="(file, i) in plan.files" :key="file.folder + '/' + file.name">
                  <app-icon name="file-text" :size="13" class="dim none"/>
                  <span class="grow truncate" :title="(file.folder ? file.folder + '/' : '') + file.name">
                    <span v-if="file.folder" class="dim">{{ file.folder }}/</span>{{ file.name }}
                  </span>
                  <span class="dim nums none">{{ fileSize(file.bytes) }}</span>
                  <button v-if="several" type="button" class="btn btn--ghost btn--sm btn--icon none" :disabled="saving !== ''"
                          :title="'Download only ' + file.name" :aria-label="'Download only ' + file.name" @click="save(i)">
                    <app-icon :name="saving === String(i) ? 'spinner' : 'download'" :spin="saving === String(i)" :size="13"/>
                  </button>
                </li>
              </ul>

              <p class="hint">
                Links between pages lead to the right file. Pictures from the web stay on the web.
                <a :href="docs('export')" target="_blank" rel="noopener">How to open the files</a>
              </p>
            </div>
          </section>
        </div>
      </div>
    </div>`,
};

export default ExportTab;
