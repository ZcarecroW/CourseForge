/**
 * The chapter plans of a course: which chapters have one, what it says, and
 * the buttons that make, edit and drop them.
 *
 * Nobody has to come here. A run plans the chapters it needs, and a connected
 * client is handed the planning with the chapter. It is for reading a plan
 * before its pages are paid for, which is the cheapest moment there is to
 * correct a course.
 */
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { openCourse, currentProfile, declareUnsaved } from '@/core/store.js';
import { get, post, put } from '@/core/api.js';
import { attempt, toast } from '@/core/toast.js';
import { plural } from '@/core/format.js';
import AppIcon from '@/components/AppIcon.js';
import AppModal from '@/components/AppModal.js';
import EmptyState from '@/components/EmptyState.js';

const MarkdownEditor = defineAsyncComponent(() => import('@/components/MarkdownEditor.js'));

const MAX = 20000;

export const ChapterPlans = {
  name: 'ChapterPlans',
  components: { AppIcon, AppModal, EmptyState, MarkdownEditor },
  setup() {
    const chapters = ref([]);
    const loaded = ref(false);
    const working = ref(0);              // the chapter being planned right now
    const planning = ref(false);         // "Plan all" is running
    const stop = ref(false);
    const open = ref(null);              // { chapter, stored, draft, feedback }

    const path = (chapterId, course = openCourse.value.id) => `projects/${course}/chapters/${chapterId}/plan`;

    const load = () => attempt(async () => {
      const course = openCourse.value.id;
      const data = await get(`projects/${course}/plans`);
      if (openCourse.value?.id === course) {
        chapters.value = data.chapters;
        loaded.value = true;
      }
    }, 'Chapter plans');

    // The outline and the level both decide what there is to plan.
    watch(() => [openCourse.value?.id, openCourse.value?.updated_at, openCourse.value?.details], load, { immediate: true });

    const wanted = computed(() => chapters.value.some((chapter) => chapter.wanted));
    const missing = computed(() => chapters.value.filter((chapter) => chapter.pages && !chapter.planned));
    const planned = computed(() => chapters.value.filter((chapter) => chapter.planned).length);
    const outdated = computed(() => chapters.value.filter((chapter) => chapter.outdated).length);

    // A plan takes minutes, and the course may have been left by the time it is
    // there. Its chapters are then nobody's business on this screen.
    const make = async (chapter, feedback = '', course = openCourse.value.id) => {
      working.value = chapter.chapter_id;
      try {
        const data = await post(path(chapter.chapter_id, course), { feedback });
        if (openCourse.value.id === course) chapters.value = data.chapters;
        return data.plan;
      } finally {
        working.value = 0;
      }
    };

    const planOne = (chapter) => attempt(async () => {
      await make(chapter);
      toast.success(`Chapter ${chapter.number} is planned.`);
    }, 'Plan chapter');

    const planAll = () => attempt(async () => {
      planning.value = true;
      stop.value = false;
      const todo = [...missing.value];
      const course = openCourse.value.id;
      let done = 0;
      try {
        for (const chapter of todo) {
          if (stop.value || openCourse.value.id !== course) break;
          await make(chapter, '', course);
          done += 1;
        }
      } finally {
        planning.value = false;
      }
      toast.success(`${plural(done, 'chapter')} planned.`);
    }, 'Plan chapters');

    const show = (chapter) => attempt(async () => {
      const { plan } = await get(path(chapter.chapter_id));
      open.value = { chapter, stored: plan, draft: plan, feedback: '' };
    }, 'Open plan');

    /**
     * Puts a plan the server answered with into the editor it belongs to.
     *
     * A rewrite takes a minute, and the editor may be closed by then or hold
     * another chapter's plan. It was put in all the same, and Save stored it
     * for that other chapter.
     */
    const receive = (chapter, plan) => {
      if (open.value?.chapter.chapter_id !== chapter.chapter_id) return;
      open.value = { ...open.value, stored: plan, draft: plan, feedback: '' };
    };

    const save = () => attempt(async () => {
      const { chapter, draft } = open.value;
      const data = await put(path(chapter.chapter_id), { plan: draft });
      chapters.value = data.chapters;
      toast.success(data.plan ? 'Plan saved.' : 'Plan removed.');
      if (open.value?.chapter.chapter_id !== chapter.chapter_id) return;
      if (!data.plan) open.value = null;
      // What was typed while it was being saved is unsaved again.
      else open.value = { ...open.value, stored: data.plan, draft: open.value.draft === draft ? data.plan : open.value.draft };
    }, 'Save plan');

    const revise = () => attempt(async () => {
      const { chapter, feedback } = open.value;
      const plan = await make(chapter, feedback);
      receive(chapter, plan);
      toast.success(`The plan of chapter ${chapter.number} was rewritten.`);
    }, 'Rewrite plan');

    const dirty = computed(() => open.value !== null && open.value.draft !== open.value.stored);
    declareUnsaved(() => (dirty.value ? `unsaved edits to the plan of chapter ${open.value.chapter.number}` : ''));

    /** Up while closing the editor would lose what was typed into it. */
    const discarding = ref(false);
    const close = () => {
      if (dirty.value) { discarding.value = true; return; }
      open.value = null;
    };
    const discard = () => { discarding.value = false; open.value = null; };

    /** The chapter whose plan is about to be replaced by a new one. */
    const again = ref(null);
    const planAgain = () => { const chapter = again.value; again.value = null; planOne(chapter); };

    return {
      chapters, loaded, working, planning, stop, open, wanted, missing, planned, outdated, dirty,
      planOne, planAll, show, save, revise, close, discarding, discard, again, planAgain, currentProfile, plural, MAX,
    };
  },
  template: `
    <section class="card" :class="wanted || planned ? '' : 'card--flat'">
      <div class="card__head">
        <span class="tile" :class="wanted || planned ? 'tile--accent' : ''"><app-icon name="sitemap" :size="17"/></span>
        <div class="card__heading">
          <span class="card__title">Chapter plans</span>
          <span class="card__desc">What the pages of each chapter are written from: their sections, examples and facts, divided before any of them is written.</span>
        </div>
        <span class="badge none" :class="planned ? 'badge--success' : ''">{{ planned }} of {{ chapters.length }} planned</span>
      </div>
      <div class="card__body col gap-3">
        <p class="t-sm muted">
          <template v-if="wanted">
            A chapter without a plan gets one before its first page is written, by itself. Plan it here to read
            and correct it first.
          </template>
          <template v-else>
            This course writes its pages without chapter plans. A plan made here is used all the same; to have
            every chapter planned, choose a quality level above or switch on <strong>Plan each chapter first</strong>.
          </template>
          A connected client plans a chapter for nothing, through <code>get_chapter_brief</code>.
        </p>
        <p v-if="outdated" class="note-strip note-strip--warning">
          <app-icon name="alert" :size="14" class="c-warning"/>
          <span>The pages of {{ plural(outdated, 'chapter') }} have changed since the plan was made. It is still used; plan again if the change matters.</span>
        </p>

        <div v-if="chapters.length" class="scroll-x" tabindex="0" role="group" aria-label="Chapter plans">
          <table class="table">
            <thead><tr><th>Chapter</th><th style="width:120px">Pages written</th><th style="width:190px">Plan</th><th style="width:210px"></th></tr></thead>
            <tbody>
              <tr v-for="chapter in chapters" :key="chapter.chapter_id">
                <td>{{ chapter.number }}. {{ chapter.title }}</td>
                <td class="nums">{{ chapter.written }} / {{ chapter.pages }}</td>
                <td>
                  <span v-if="working === chapter.chapter_id" class="badge badge--accent"><app-icon name="refresh" :size="10" spin/> planning</span>
                  <span v-else-if="chapter.outdated" class="badge badge--warning">pages changed</span>
                  <span v-else-if="chapter.planned" class="badge badge--success">planned</span>
                  <span v-else class="badge">{{ chapter.wanted ? 'before its first page' : 'none' }}</span>
                </td>
                <td>
                  <div class="row gap-1" style="justify-content:flex-end">
                    <button v-if="chapter.planned" class="btn btn--ghost btn--sm" @click="show(chapter)">
                      <app-icon name="eye" :size="12"/> Read and edit
                    </button>
                    <button v-if="chapter.pages && currentProfile" class="btn btn--sm" :disabled="working > 0 || planning"
                            :title="chapter.planned ? 'Replaces the plan with a new one' : 'One request on the outline model'"
                            @click="chapter.planned ? (again = chapter) : planOne(chapter)">
                      <app-icon name="sparkles" :size="12"/> {{ chapter.planned ? 'Again' : 'Plan' }}
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <empty-state v-else-if="loaded" icon="sitemap" title="No chapters yet" hint="Design the outline on the Structure tab first."/>

        <div v-if="missing.length && currentProfile" class="row gap-2">
          <button v-if="!planning" class="btn btn--primary btn--sm" :disabled="working > 0" @click="planAll">
            <app-icon name="sparkles" :size="12"/> Plan {{ plural(missing.length, 'chapter') }} now
          </button>
          <button v-else class="btn btn--sm" :disabled="stop" @click="stop = true">
            <app-icon name="x" :size="12"/> {{ stop ? 'Stopping after this one…' : 'Stop' }}
          </button>
          <span class="hint">One request per chapter on the profile's outline model, with web searches where plans are researched.</span>
        </div>
      </div>

      <app-modal v-if="open" :title="'Plan of chapter ' + open.chapter.number + ': ' + open.chapter.title" icon="sitemap" wide @close="close">
        <div class="col gap-3">
          <p class="hint">
            Every page of the chapter is sent this text and writes the part headed with its own title. Keep the
            <code>## Page: </code> headings as they are.
          </p>
          <div class="plan-editor">
            <markdown-editor v-model="open.draft" :reset-key="open.chapter.chapter_id" :readonly="working > 0"
                             :markers="false" label="Chapter plan, Markdown"/>
          </div>
          <div class="row between wrap gap-2">
            <span class="hint" :class="{ 'c-danger': open.draft.length > MAX }">{{ open.draft.length.toLocaleString() }} / {{ MAX.toLocaleString() }} characters</span>
          </div>
          <div v-if="currentProfile" class="row gap-2">
            <input v-model="open.feedback" class="grow" type="text" aria-label="What to change in the plan" dir="auto"
                   placeholder="What should be different? The model rewrites the plan." :disabled="working > 0">
            <button class="btn btn--sm" :disabled="!open.feedback.trim() || working > 0 || dirty" @click="revise">
              <app-icon :name="working ? 'refresh' : 'sparkles'" :size="12" :spin="working > 0"/> Rewrite
            </button>
          </div>
        </div>
        <template #footer>
          <button class="btn" @click="close">Close</button>
          <button class="btn btn--primary" :disabled="!dirty || open.draft.length > MAX || working > 0" @click="save">
            <app-icon :name="open.draft.trim() ? 'save' : 'trash'" :size="14"/> {{ open.draft.trim() ? 'Save plan' : 'Remove plan' }}
          </button>
        </template>
      </app-modal>

      <app-modal v-if="discarding" title="Close without saving the plan?" icon="alert" @close="discarding = false">
        <p class="t-sm">What you have changed in the plan has not been saved.</p>
        <template #footer>
          <button class="btn" @click="discarding = false">Keep editing</button>
          <button class="btn btn--danger" @click="discard">Close and discard</button>
        </template>
      </app-modal>

      <app-modal v-if="again" :title="'Plan chapter ' + again.number + ' again?'" icon="alert" @close="again = null">
        <p class="t-sm">
          The model makes a new plan, and it replaces the one there is, with everything somebody changed in it by hand.
          To change only a part, choose <strong>Read and edit</strong> instead.
        </p>
        <template #footer>
          <button class="btn" @click="again = null">Cancel</button>
          <button class="btn btn--primary" @click="planAgain"><app-icon name="sparkles" :size="14"/> Plan again</button>
        </template>
      </app-modal>
    </section>`,
};

export default ChapterPlans;
