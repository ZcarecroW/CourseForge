import { computed, defineAsyncComponent, nextTick, ref, watch } from 'vue';
import { state, openCourse, currentProfile, featureByKey, paramByKey, declareUnsaved, go } from '@/core/store.js';
import { busy, patchDetails, saveResearch, runResearch } from '@/views/project/actions.js';
import { plural } from '@/core/format.js';
import { useScrollSync } from '@/core/scrollsync.js';

import AppIcon from '@/components/AppIcon.js';
import EmptyState from '@/components/EmptyState.js';
import DetailEditor from '@/components/DetailEditor.js';
import MarkdownPreview from '@/components/MarkdownPreview.js';
import QualityLevel from '@/components/QualityLevel.js';
import ChapterPlans from '@/views/project/ChapterPlans.js';
import Overlaps from '@/views/project/Overlaps.js';

/**
 * The briefing is Markdown - headings, bullets and a list of sources - and it is
 * read and edited here as often as it is written by a client. A textarea showed
 * it as one wall of grey while every other Markdown box in CourseForge is
 * highlighted, so it gets the same editor, fetched the same way the Content tab
 * fetches it: on demand, because it is the largest dependency in the
 * application and nobody who never opens this tab should pay for it.
 */
const notice = (text, tone = '') => ({
  inheritAttrs: false,          // Vue hands the error component the error itself
  template: `<div class="cf-editor cf-editor--notice ${tone}">${text}</div>`,
});

const MarkdownEditor = defineAsyncComponent({
  loader: () => import('@/components/MarkdownEditor.js'),
  delay: 250,
  loadingComponent: notice('Loading the editor…'),
  errorComponent: notice('The editor could not be loaded. Reload the page to try again.', 'c-danger'),
});

export const DetailsTab = {
  name: 'DetailsTab',
  components: { AppIcon, EmptyState, DetailEditor, MarkdownEditor, MarkdownPreview, QualityLevel, ChapterPlans, Overlaps },
  setup() {
    const project = openCourse;
    const showInherited = ref(false);

    const onChange = (patch) => patchDetails('course', null, patch);

    /** Everything below the course that decided something for itself. */
    const overrides = computed(() => {
      const rows = [];
      const describe = (own) => [
        ...Object.entries(own.features ?? {}).map(([key, value]) => ({
          label: featureByKey.value[key]?.label ?? key,
          value: value === 1 ? 'on' : 'off',
          tone: value === 1 ? 'badge--success' : 'badge--danger',
        })),
        ...Object.entries(own.params ?? {}).map(([key, value]) => ({
          label: paramByKey.value[key]?.label ?? key,
          value: paramByKey.value[key]?.options?.find((option) => option.value === value)?.label ?? String(value),
          tone: 'badge--accent',
        })),
      ];

      for (const chapter of project.value.chapters) {
        const own = describe(chapter.details.own);
        if (own.length) rows.push({ kind: 'Chapter', name: `${chapter.idx + 1}. ${chapter.title}`, id: `c${chapter.id}`, items: own });
        for (const page of chapter.pages) {
          const pageOwn = describe(page.details.own);
          if (pageOwn.length) rows.push({ kind: 'Page', name: page.title, id: `p${page.id}`, items: pageOwn });
        }
      }
      return rows;
    });

    const clearOverride = (row) => {
      const [type, id] = [row.id[0], Number(row.id.slice(1))];
      const entity = type === 'c'
        ? project.value.chapters.find((c) => c.id === id)
        : project.value.chapters.flatMap((c) => c.pages).find((p) => p.id === id);
      if (!entity) return;
      patchDetails(type === 'c' ? 'chapter' : 'page', id, {
        features: Object.fromEntries(Object.keys(entity.details.own.features ?? {}).map((k) => [k, 0])),
        params: Object.fromEntries(Object.keys(entity.details.own.params ?? {}).map((k) => [k, null])),
      });
    };

    /**
     * Where the course's "inherit" position points. A profile that has decided
     * something sits between the installation and this course; one that has
     * not is passed through, and saying "follows the profile" then would send
     * somebody to a tab with nothing on it.
     */
    const profileDecides = computed(() => project.value.profile_decides === true);
    const parentLabel = computed(() => (profileDecides.value && currentProfile.value
      ? `the profile "${currentProfile.value.name}"`
      : 'the installation defaults'));
    const inheritLabel = computed(() => (profileDecides.value ? 'Profile' : 'Default'));

    /** Opens the course's profile on its Content tab. */
    const openProfileDefaults = () => {
      if (!currentProfile.value) return;
      state.profileFocus = { id: currentProfile.value.id, tab: 'content' };
      go('profiles');
    };

    /* ------------------------------------------------------- quality level */

    const level = computed({
      get: () => project.value.details.own.params?.quality_level ?? '',
      set: (value) => onChange({ features: {}, params: { quality_level: value || null } }),
    });
    const inheritedLevel = computed(() => project.value.details.inherited.params.quality_level ?? '');

    /** What was decided by hand among the things a level decides, by name. */
    const decidedByHand = computed(() => {
      const { features = {}, params = {} } = project.value.details.own;
      const names = (own, byKey, touched) => Object.keys(own)
        .filter((key) => key !== 'quality_level' && touched.some((lvl) => key in lvl))
        .map((key) => byKey[key]?.label ?? key);
      return [
        ...names(features, featureByKey.value, state.levels.map((lvl) => lvl.features)),
        ...names(params, paramByKey.value, state.levels.map((lvl) => lvl.params)),
      ];
    });

    /** Shows a page in the Content tab. */
    const openPage = (pageId) => {
      state.pageFocus = pageId;
      state.projectTab = 'content';
    };

    const autoLinksOn = computed(() => project.value.details.effective.features.auto_links === true);
    const linkStats = computed(() => project.value.stats.links ?? { markers: 0, resolved: 0, pending: 0 });

    /* ------------------------------------------------------------ research */

    const researchOn = computed(() => ['course_research', 'web_research']
      .some((key) => project.value.details.effective.features[key] === true));
    const research = computed(() => project.value.research ?? { text: '', freshness: 'none stored', source: '' });

    // A local copy, because the box is edited over several keystrokes and the
    // stored value is only replaced when Save is pressed. It follows what is
    // stored - a connected client researches the course, or designing the
    // outline does - as long as nobody has typed into it. What somebody typed
    // stays, and they are told that there is something newer.
    const draft = ref(research.value.text ?? '');
    const newer = ref(false);
    watch(() => ({ id: project.value.id, text: research.value.text ?? '' }), (now, before) => {
      if (now.id !== before.id || draft.value === before.text) draft.value = now.text;
      else if (now.text !== before.text && draft.value !== now.text) newer.value = true;
    });

    const dirty = computed(() => draft.value !== (research.value.text ?? ''));

    // Leaving the course asks about research findings that were edited and not saved.
    declareUnsaved(() => (dirty.value ? 'unsaved research findings' : ''));
    const tooLong = computed(() => draft.value.length > (research.value.max_characters ?? 12000));

    const sourceLabel = computed(() => ({
      client: 'researched by a connected client',
      model: 'researched by the AI account',
      manual: 'entered here',
    }[research.value.source] ?? ''));

    /**
     * True only while a save of the briefing is in flight.
     *
     * Not `busy`, which every action on this tab shares: toggling a course
     * default or clearing an override lit it too, and the editor is locked while
     * it is lit, so an unrelated request half a second long silently swallowed
     * whatever was typed into the briefing during it. What the lock is for is
     * the answer to OUR save landing through the watcher above, and that is the
     * only thing this follows.
     */
    const saving = ref(false);

    const save = async () => {
      saving.value = true;
      try {
        // As it was stored, which may be shorter than what was sent.
        if (await saveResearch(draft.value)) revert();
      } finally {
        saving.value = false;
      }
    };
    const revert = () => { draft.value = research.value.text ?? ''; newer.value = false; };

    /** Has the outline model search the web and write the briefing. */
    const researching = ref(false);
    const startResearch = async () => {
      researching.value = true;
      saving.value = true;
      try {
        await runResearch();
      } finally {
        researching.value = false;
        saving.value = false;
      }
    };

    /* -- the two halves --------------------------------------------------- */

    /**
     * The briefing is read far more often than it is written, and a list of
     * sources is worth seeing as links rather than as brackets - so it gets the
     * same split the Content tab gives a page, with the same scroll link.
     *
     * `useScrollSync` keeps the linked/unlinked choice in one place under one
     * localStorage key, which means the two screens share it. That is the right
     * answer rather than an accident of reuse: it is a preference about how
     * split views behave, not about which document is open.
     */
    const researchView = ref('split');
    const researchEditor = ref(null);
    const researchPreview = ref(null);
    const sync = useScrollSync(researchEditor, researchPreview);

    // Leaving the split unmounts one half, and coming back must not throw the
    // survivor to line 0: the half that is about to appear is the follower, and
    // the one that was on screen keeps the position it had.
    watch(researchView, (mode, previous) => {
      if (mode !== 'split') return;
      sync.claim(previous === 'preview' ? 'preview' : 'editor');
      nextTick(sync.realign);
    });

    return {
      state, project, busy, onChange, overrides, clearOverride, showInherited, autoLinksOn, linkStats, plural,
      profileDecides, parentLabel, inheritLabel, openProfileDefaults, currentProfile,
      level, inheritedLevel, decidedByHand, openPage, researching, startResearch, newer,
      researchOn, research, draft, dirty, tooLong, sourceLabel, save, revert, saving,
      researchView, researchEditor, researchPreview,
      syncEnabled: sync.enabled, toggleSync: sync.toggle, claim: sync.claim,
      fromEditor: sync.fromEditor, fromPreview: sync.fromPreview, realign: sync.realign,
    };
  },
  template: `
    <div class="view-scroll">
      <div class="view-pad container col gap-5">

        <section class="card" data-tour="quality-level">
          <div class="card__head">
            <span class="tile tile--accent"><app-icon name="layers" :size="17"/></span>
            <div class="card__heading">
              <span class="card__title">Quality level</span>
              <span class="card__desc">
                How much this course spends on research, planning and checking. It can be changed at any time
                and applies to what is written from then on.
              </span>
            </div>
          </div>
          <div class="card__body col gap-3">
            <quality-level v-model="level" :inherited="inheritedLevel" :parent-label="parentLabel" :busy="busy"/>
            <p v-if="decidedByHand.length" class="note-strip">
              <app-icon name="pencil" :size="14" class="c-accent"/>
              <span>Decided by hand below, so the level leaves it alone: {{ decidedByHand.join(', ') }}.</span>
            </p>
          </div>
        </section>

        <section class="card">
          <div class="card__head">
            <span class="tile tile--accent"><app-icon name="list-check" :size="17"/></span>
            <div class="card__heading">
              <span class="card__title">What every page of this course is made of</span>
              <span class="card__desc">
                The elements a page gets and the values that size them. A chapter or a page can decide
                otherwise; everything that does not follows what is set here.
              </span>
            </div>
          </div>
          <div class="card__body col gap-4">
            <div class="note-strip">
              <app-icon name="inherit" :size="15" class="c-accent"/>
              <span class="grow">
                Where this course has not decided, it follows <strong>{{ parentLabel }}</strong>.
                <template v-if="profileDecides">
                  The profile decides some of these for every course written with it; the rest come from the
                  installation.
                </template>
                <template v-else-if="currentProfile">
                  The profile <strong>{{ currentProfile.name }}</strong> has decided nothing of its own, so the
                  installation's defaults apply straight through - a profile can carry defaults of its own on
                  its Content tab, for every course written with it.
                </template>
                <template v-else>
                  This course has no profile, so the chain is the installation, then this course.
                </template>
              </span>
              <button v-if="currentProfile" class="btn btn--sm none" @click="openProfileDefaults">
                <app-icon name="sliders" :size="13"/> Profile defaults
              </button>
            </div>
            <detail-editor level="course" :details="project.details" :busy="busy"
                           :parent-label="parentLabel" :inherit-label="inheritLabel" @change="onChange"/>
          </div>
        </section>

        <section class="card" :class="autoLinksOn ? '' : 'card--flat'">
          <div class="card__head">
            <span class="tile" :class="autoLinksOn ? 'tile--accent' : ''"><app-icon name="link" :size="17"/></span>
            <div class="card__heading">
              <span class="card__title">Auto links</span>
              <span class="card__desc">Cross references between the pages of this course, turned into real links after publishing.</span>
            </div>
            <span class="badge none" :class="autoLinksOn ? 'badge--accent' : ''">{{ autoLinksOn ? 'on' : 'off' }}</span>
          </div>
          <div class="card__body col gap-3">
            <p class="t-sm muted">
              With auto links on, the AI drops a plain-text marker wherever another chapter or page of this
              course is worth pointing at. Nothing is a link yet at that point — it is just text inside the page.
            </p>
            <p class="t-sm muted">
              After the course has been published, CourseForge walks every page and swaps those markers for real
              BookStack links, matching them against the actual chapter and page titles. That step is pure code:
              no second AI call, no tokens, and it can be repeated safely as often as you like.
            </p>

            <div class="grid grid-3 mt-2">
              <div class="stat">
                <div class="stat__value"><app-icon name="pencil" :size="14" class="dim"/> {{ linkStats.markers }}</div>
                <div class="stat__label">markers written</div>
              </div>
              <div class="stat">
                <div class="stat__value c-success"><app-icon name="check-circle" :size="14"/> {{ linkStats.resolved }}</div>
                <div class="stat__label">resolve to a link</div>
              </div>
              <div class="stat">
                <div class="stat__value" :class="linkStats.pending ? 'c-warning' : ''"><app-icon name="hourglass" :size="14"/> {{ linkStats.pending }}</div>
                <div class="stat__label">waiting for a publish</div>
              </div>
            </div>

            <p class="hint">
              A marker whose target does not exist is published as plain text, so a hallucinated title never
              becomes a broken link. Resolve them from the <strong>Publish</strong> tab.
            </p>
          </div>
        </section>

        <section class="card" :class="researchOn ? '' : 'card--flat'">
          <div class="card__head">
            <span class="tile" :class="researchOn ? 'tile--accent' : ''"><app-icon name="search" :size="17"/></span>
            <div class="card__heading">
              <span class="card__title">Course briefing</span>
              <span class="card__desc">What is true about this subject today, established once and read by the outline, the chapter plans and every page.</span>
            </div>
            <span class="badge none" :class="research.text ? 'badge--success' : ''">{{ research.freshness }}</span>
          </div>
          <div class="card__body col gap-3">
            <p class="t-sm muted">
              What is actually true about this subject today — the current stable version, what changed
              recently, what has been deprecated, where the documentation now lives. It is established
              <strong>once</strong> and then read by the outline and by every single page, so a course about
              something that moves stays current without researching the same facts once per page.
            </p>
            <p class="t-sm muted">
              A course that asks for it is researched before its outline is designed: by the profile's outline
              model, if that one can search the web, or for nothing by a connected client, which gets the
              assignment from <code>get_research_brief</code> and posts its findings back. You can also write
              them yourself, or edit what was found.
            </p>
            <div v-if="currentProfile" class="row wrap gap-2">
              <button class="btn btn--sm" :disabled="busy || researching || dirty" @click="startResearch">
                <app-icon :name="researching ? 'refresh' : 'search'" :size="12" :spin="researching"/>
                {{ researching ? 'Searching the web…' : (research.text ? 'Research again' : 'Research now') }}
              </button>
              <span class="hint">One request with web searches on the profile's outline model{{ research.text ? '; replaces what is stored' : '' }}.</span>
            </div>

            <div class="research-split">
              <div class="research-split__head row gap-2">
                <span class="eyebrow grow">Briefing — Markdown</span>
                <div class="btn-group hide-sm">
                  <button v-for="mode in ['edit','split','preview']" :key="mode"
                          :class="{ 'is-active': researchView === mode }" @click="researchView = mode">{{ mode }}</button>
                </div>
                <button v-if="researchView === 'split'" class="btn btn--ghost btn--sm btn--icon cf-sync hide-sm"
                        :class="{ 'is-active': syncEnabled }" :aria-pressed="String(syncEnabled)"
                        :title="syncEnabled ? 'Scrolling is linked — click to unlink' : 'Scrolling is independent — click to link'"
                        @click="toggleSync">
                  <app-icon :name="syncEnabled ? 'arrow-down-up' : 'arrow-down-up-off'" :size="14"/>
                </button>
              </div>

              <div class="split" :class="{ 'split--both': researchView === 'split' }">
                <div v-if="researchView !== 'preview'" class="split__half"
                     @pointerdown="claim('editor')" @wheel.passive="claim('editor')"
                     @focusin="claim('editor')" @keydown="claim('editor')">
                  <!-- Keyed on the course, like every other document in the
                       application: a different course is a different document,
                       and undo must not reach back into the one before it. -->
                  <markdown-editor ref="researchEditor" v-model="draft" :reset-key="project.id"
                                   :readonly="saving" :markers="false" label="Research briefing, Markdown"
                                   placeholder="## Versions&#10;- ...&#10;&#10;## Recently changed&#10;- ...&#10;&#10;## Sources&#10;- ..."
                                   @scroll="fromEditor"/>
                </div>
                <div v-if="researchView !== 'edit'" class="split__half"
                     @pointerdown="claim('preview')" @wheel.passive="claim('preview')">
                  <markdown-preview ref="researchPreview" :key="project.id" :source="draft"
                                    empty-title="Nothing established yet"
                                    empty-hint="Write the findings on the left, or let a connected client research them."
                                    @scroll="fromPreview" @rendered="realign"/>
                </div>
              </div>
            </div>

            <div class="row between wrap gap-2">
              <p class="hint">
                {{ draft.length.toLocaleString() }} / {{ (research.max_characters ?? 12000).toLocaleString() }}
                characters<span v-if="sourceLabel">, {{ sourceLabel }}</span>.
                This text travels with every page, so it is paid for once per page.
              </p>
              <div class="row gap-2">
                <button class="btn btn--ghost btn--sm" :disabled="busy || !dirty" @click="revert">
                  <app-icon name="undo" :size="12"/> Revert
                </button>
                <!-- "Clear" only when there is actually something stored to clear:
                     on an empty panel the button read "Clear research" over an
                     empty box, which describes nothing that could happen. -->
                <button class="btn btn--primary btn--sm" :disabled="busy || !dirty || tooLong" @click="save">
                  <app-icon :name="!draft.trim() && research.text ? 'trash' : 'save'" :size="12"/>
                  {{ !draft.trim() && research.text ? 'Clear research' : 'Save research' }}
                </button>
              </div>
            </div>

            <p v-if="newer && dirty" class="note-strip note-strip--warning">
              <app-icon name="alert" :size="14" class="c-warning"/>
              <span>Other findings were stored here while you were typing. Saving replaces them with yours; <strong>Revert</strong> shows them.</span>
            </p>
            <p v-if="tooLong" class="t-sm c-danger">
              That is longer than the server stores. Shorten it, or it will be cut at a line boundary on save.
            </p>
            <p v-if="!researchOn" class="hint">
              This course does not ask to be researched, so nothing looks these facts up by itself — but anything
              stored here is still sent with every page. Choose a quality level, or switch on
              <strong>Course briefing</strong> above, to have it done before the outline is designed.
            </p>
          </div>
        </section>

        <chapter-plans/>

        <overlaps @open-page="openPage"/>

        <section class="card">
          <div class="card__head">
            <span class="tile" :class="overrides.length ? 'tile--accent' : ''"><app-icon name="sitemap" :size="17"/></span>
            <div class="card__heading">
              <span class="card__title">Decided below the course</span>
              <span class="card__desc">Every chapter and page that has decided something for itself, and what it decided.</span>
            </div>
            <span class="badge none">{{ overrides.length }}</span>
          </div>
          <div class="card__body">
            <div v-if="overrides.length" class="scroll-x" tabindex="0" role="group" aria-label="Chapters and pages that decide something themselves">
              <table class="table">
                <thead>
                  <tr><th style="width:90px">Level</th><th>Item</th><th>Decides</th><th style="width:60px"></th></tr>
                </thead>
                <tbody>
                  <tr v-for="row in overrides" :key="row.id">
                    <td><span class="badge">{{ row.kind }}</span></td>
                    <td class="truncate" style="max-width:340px">{{ row.name }}</td>
                    <td>
                      <div class="row wrap gap-1">
                        <span v-for="item in row.items" :key="item.label" class="badge" :class="item.tone">
                          {{ item.label }}: {{ item.value }}
                        </span>
                      </div>
                    </td>
                    <td>
                      <button class="btn btn--ghost btn--sm btn--icon" title="Follow the course again"
                              :aria-label="'Make ' + row.name + ' follow the course again'"
                              :disabled="busy" @click="clearOverride(row)">
                        <app-icon name="undo" :size="13"/>
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <empty-state v-else icon="check-circle" title="Everything follows the course"
                         hint="Chapters and pages can override any of these settings from the Content tab — nothing does right now."/>
          </div>
        </section>
      </div>
    </div>`,
};

export default DetailsTab;
