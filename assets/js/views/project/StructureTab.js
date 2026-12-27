/**
 * The Structure tab: the outline, edited and previewed side by side.
 *
 * The outline is a Markdown document with a strict shape - one title, numbered
 * chapters with a description each, their pages numbered under them - and it
 * is the one document in CourseForge that decides which pages exist and which
 * keep the text on them, because Apply matches by title. So it is edited the
 * way a page is: in the highlighted editor, with the parsed result beside it
 * and the two halves scrolling together. The right-hand half is not rendered
 * Markdown, it is what Apply would do: every chapter and page as the server
 * would read it, marked kept, moved or new, and below them the written pages
 * the outline no longer names - which are what Apply deletes, and what it asks
 * about first.
 *
 * The AI lives in the side panel: the course prompt and the button that
 * designs an outline from it, and the box that asks for changes to the one
 * already there. Both used to sit above the parsed result and push it off the
 * screen; they are a column now, and on a narrow screen a drawer, the way the
 * Content tab's inspector is.
 */
import { ref, computed, watch, nextTick, defineAsyncComponent } from 'vue';
import { state, openCourse, applyProject, refreshProject, declareUnsaved } from '@/core/store.js';
import { post, put } from '@/core/api.js';
import { toast, attempt } from '@/core/toast.js';
import { plural } from '@/core/format.js';
import { useScrollSync } from '@/core/scrollsync.js';
import { closeOnEscape } from '@/core/drawer.js';
import { saveSettings } from '@/views/project/actions.js';

import AppIcon from '@/components/AppIcon.js';
import AppModal from '@/components/AppModal.js';
import OutlinePreview from '@/components/OutlinePreview.js';

// The same lazy editor the Content tab uses, for the same reason: CodeMirror is
// the heaviest thing the application loads, and a course with no outline yet
// is the first screen a new installation shows.
const notice = (text, tone = '') => ({
  inheritAttrs: false,
  template: `<div class="cf-editor cf-editor--notice ${tone}">${text}</div>`,
});

const MarkdownEditor = defineAsyncComponent({
  loader: () => import('@/components/MarkdownEditor.js'),
  delay: 250,
  loadingComponent: notice('Loading the editor…'),
  errorComponent: notice('The editor could not be loaded. Reload the page to try again.', 'c-danger'),
});

export const StructureTab = {
  name: 'StructureTab',
  components: { AppIcon, AppModal, MarkdownEditor, OutlinePreview },
  setup() {
    const project = openCourse;
    const topic = ref(project.value?.topic ?? '');
    const markdown = ref(project.value?.structure_md ?? '');
    /** The stored outline the text in the editor started from. */
    const base = ref(markdown.value);
    const feedback = ref('');
    const generating = ref(false);
    const applying = ref(false);
    const planning = ref(false);
    const viewMode = ref('split');
    const designOpen = ref(false);
    closeOnEscape(designOpen);

    /* The titles of pages the outline in the editor would delete, each of them
       with text on it. Non-empty means the dialog is up and nothing has been
       written yet: the server refuses such an apply and answers with this list,
       and the same list arrives when the AI designs an outline that would cost
       written pages, which is handed back rather than applied. */
    const atRisk = ref([]);

    /** Up while the stored outline is another one than the edits began with. */
    const conflict = ref(null);

    /** Up while a design was asked for that would replace edits nobody has applied. */
    const replacing = ref(null);

    /* Published pages and chapters the outline just let go of. CourseForge
       never deletes anything in a wiki and has forgotten them by now, so this
       dialog is the one place they are named. */
    const leftInWiki = ref([]);

    /** `<id>NUL<text>` split back into the two things a watcher below watches. */
    const parts = (key) => {
      const at = key.indexOf('\u0000');
      return [key.slice(0, at), key.slice(at + 1)];
    };

    /** The editor shows the stored outline, and edits start from it. */
    const adopt = (stored) => { markdown.value = stored; base.value = stored; };

    // Watched as one string rather than as an array, because an array getter
    // returns a fresh value every time the effect re-runs and the callback then
    // fires whenever `state.project` is merely replaced - which the batch poll
    // does every minute, and which would silently discard an unsaved edit.
    /* The box is re-seeded only while it still holds exactly what was stored
       before this change, which is to say while nothing has been typed into
       it. The server rewrites the stored outline whenever a title is edited on
       the Content tab or the punctuation pass touches one, and under
       keep-alive that arrives here while an edit may be half made - adopting
       it unconditionally threw the edit away. A different course replaces the
       box outright. */
    watch(
      () => `${project.value?.id ?? 0}\u0000${project.value?.structure_md ?? ''}`,
      (key, previous) => {
        const [id, stored] = parts(key);
        if (id !== parts(previous)[0] || markdown.value === base.value) adopt(stored);
      }
    );

    /* The prompt gets a watcher of its own rather than riding on that key. The
       Settings tab edits the same field, and under keep-alive both tabs are
       alive at once, so a prompt saved over there has to arrive here - but
       folding it into the key above would re-seed the outline every time the
       prompt changed, which is the unsaved edit that key was written to
       protect. The same narrow rule: adopted only while nothing has been typed. */
    watch(
      () => `${project.value?.id ?? 0}\u0000${project.value?.topic ?? ''}`,
      (key, previous) => {
        const [id, stored] = parts(key);
        const [wasId, wasStored] = parts(previous);
        if (id !== wasId || topic.value === wasStored) topic.value = stored;
      }
    );

    const dirty = computed(() => markdown.value !== (project.value?.structure_md ?? ''));
    const topicDirty = computed(() => topic.value !== (project.value?.topic ?? ''));
    const hasStructure = computed(() => (project.value?.structure_md ?? '').trim() !== '');
    const canRefine = computed(() => hasStructure.value && feedback.value.trim() !== '');

    /** The applied pages, and how many of them carry no scope yet. */
    const appliedPages = computed(() => (project.value?.chapters ?? []).flatMap((chapter) => chapter.pages ?? []));
    const unscoped = computed(() => appliedPages.value.filter((page) => !(page.scope ?? '').trim()).length);

    // Leaving the course asks about an outline that was edited and not applied.
    declareUnsaved(() => {
      // Its answer may need a decision before it can be applied, and by then
      // there would be nobody here to make it.
      if (generating.value) return 'an outline the AI is still working on';
      if (dirty.value) return 'an edited outline that has not been applied';
      if (topicDirty.value) return 'an unsaved course prompt';
      return '';
    });

    /* -- the two halves ------------------------------------------------- */

    const editor = ref(null);
    const preview = ref(null);
    const sync = useScrollSync(editor, preview);

    // Leaving and re-entering the split view means the halves have to find
    // each other again; the one that stayed on screen leads.
    watch(viewMode, (mode, previous) => {
      if (mode !== 'split') return;
      sync.claim(previous === 'preview' ? 'preview' : 'editor');
      nextTick(sync.realign);
    });

    /* -- the AI --------------------------------------------------------- */

    /** A chapter that leaves the outline takes its plan along, and that was researched and paid for. */
    const sayLostPlans = (titles) => {
      if (titles?.length) toast.info(`The chapter plan of ${titles.map((title) => `“${title}”`).join(', ')} went with ${titles.length === 1 ? 'the chapter' : 'the chapters'}.`);
    };

    const generate = (refine, { discard = false } = {}) => attempt(async () => {
      // The model works from the stored outline and never sees these edits.
      if (dirty.value && !discard) { replacing.value = { refine }; return; }
      replacing.value = null;
      generating.value = true;
      try {
        const body = { topic: topic.value };
        if (refine) body.feedback = feedback.value;
        const data = applyProject(await post(`projects/${project.value.id}/structure`, body));
        feedback.value = '';

        // The model has already been paid for, so an outline that would cost
        // written pages comes back unapplied instead of being thrown away. It
        // goes into the editor, and the dialog asks about the pages; applying
        // it from there costs nothing.
        if (data.applied === false) {
          base.value = project.value?.structure_md ?? '';
          markdown.value = data.structure_md ?? markdown.value;
          atRisk.value = data.at_risk ?? [];
          if (!atRisk.value.length) toast.error(`${data.reason} It is in the editor: look at it, and apply it from there if you want it.`);
          return;
        }
        // Applied on the server, so the editor shows what is stored now. The
        // watcher above adopts a stored outline only while nothing has been
        // typed, which kept edits made before the generation on screen - marked
        // unapplied, ready to put the old outline back over the new one.
        if (data.project?.id === project.value?.id) adopt(project.value.structure_md ?? '');
        leftInWiki.value = data.left_in_wiki ?? [];
        sayLostPlans(data.lost_plans);
        designOpen.value = false;
        toast.success(refine ? 'Structure revised.' : 'Structure generated.');
      } finally {
        generating.value = false;
      }
    }, refine ? 'Revise structure' : 'Generate structure');

    /* `confirmed` is somebody having read the dialog and pressed the red
       button. The server refuses the apply outright without it, which is the
       same refusal the MCP tool gets, so this is a question being passed on
       rather than a guard of its own that could drift away from it. */
    const apply = (confirmed = false) => attempt(async () => {
      applying.value = true;
      conflict.value = null;
      const sent = markdown.value;
      try {
        const data = applyProject(await put(`projects/${project.value.id}/structure`, {
          structure_md: sent,
          confirm_removals: confirmed,
          base: base.value,
        }));
        atRisk.value = [];
        base.value = project.value?.structure_md ?? '';
        if (markdown.value === sent) markdown.value = base.value;
        leftInWiki.value = data.left_in_wiki ?? [];
        const removed = data.removed ?? {};
        const note = removed.pages || removed.chapters
          ? ` Removed ${plural(removed.chapters ?? 0, 'chapter')} and ${plural(removed.pages ?? 0, 'page')}.`
          : '';
        toast.success(`Structure applied.${note}`);
        sayLostPlans(data.lost_plans);
      } catch (error) {
        // A refusal is not a failure worth a toast - it is the question the
        // dialog is about to ask, and one event must not raise two notices.
        const pages = error?.payload?.at_risk;
        if (Array.isArray(pages) && pages.length) {
          atRisk.value = pages;
          return;
        }
        if (error?.payload?.conflict === true) {
          atRisk.value = [];
          conflict.value = { stored: error.payload.structure_md ?? '' };
          return;
        }
        throw error;
      } finally {
        applying.value = false;
      }
    }, 'Apply structure');

    /* One request to the outline model plans the scope of every page that has
       none - or of every page, with `all`. The server writes them into the
       stored outline, and the watcher above brings that into the editor as
       long as nothing has been typed there. */
    const planScopes = (all) => attempt(async () => {
      planning.value = true;
      try {
        const data = applyProject(await post(`projects/${project.value.id}/scopes`, { all }));
        const missing = (data.unanswered ?? []).length;
        if (!data.planned && !missing) toast.success('Every page already has a scope.');
        else toast.success(`Planned ${plural(data.planned ?? 0, 'scope')}.${missing ? ` ${missing} came back without one - plan again for those.` : ''}`);
      } finally {
        planning.value = false;
      }
    }, 'Plan page scopes');

    // A refused save has already said so; it must not be followed by a success.
    const saveTopic = () => saveSettings({ topic: topic.value }, { silent: true })
      .then((saved) => { if (saved) toast.success('Course prompt saved.'); });

    const revert = () => adopt(project.value?.structure_md ?? '');

    /** Gives up the edits for the outline that is stored now. */
    const takeTheirs = () => {
      conflict.value = null;
      attempt(async () => {
        await refreshProject();
        revert();
      }, 'Load the outline');
    };
    const applyMine = () => {
      // What is stored now is known and will be replaced; anything newer than
      // that is asked about again.
      base.value = conflict.value?.stored ?? '';
      apply(false);
    };

    return {
      state, project, topic, markdown, feedback, generating, applying, planning, atRisk, leftInWiki, viewMode, designOpen,
      conflict, replacing, takeTheirs, applyMine,
      dirty, topicDirty, hasStructure, canRefine, appliedPages, unscoped, plural,
      generate, apply, planScopes, saveTopic, revert,
      editor, preview,
      syncEnabled: sync.enabled, toggleSync: sync.toggle, claim: sync.claim,
      fromEditor: sync.fromEditor, fromPreview: sync.fromPreview, realign: sync.realign,
    };
  },
  template: `
    <div class="workspace workspace--editor-aside">
      <div v-if="designOpen" class="scrim" @click="designOpen = false"></div>

      <!-- the outline ------------------------------------------------- -->
      <section class="pane">
        <div class="pane__head">
          <span class="tile tile--sm tile--accent none hide-sm"><app-icon name="sitemap" :size="14"/></span>
          <span class="eyebrow grow truncate">Outline</span>
          <span v-if="dirty" class="badge badge--warning none">unapplied edits</span>

          <div class="row gap-2 none">
            <div class="btn-group hide-sm" role="radiogroup" aria-label="How the outline is shown">
              <button v-for="mode in [['edit','pencil'],['split','panel-right'],['preview','eye']]" :key="mode[0]"
                      role="radio" :aria-checked="viewMode === mode[0]"
                      :class="{ 'is-active': viewMode === mode[0] }" @click="viewMode = mode[0]">
                <app-icon :name="mode[1]" :size="12"/>{{ mode[0] }}
              </button>
            </div>
            <button v-if="viewMode === 'split'" class="btn btn--ghost btn--sm btn--icon cf-sync hide-sm"
                    :class="{ 'is-active': syncEnabled }" :aria-pressed="String(syncEnabled)"
                    :title="syncEnabled ? 'Scrolling is linked — click to unlink' : 'Scrolling is independent — click to link'"
                    @click="toggleSync">
              <app-icon :name="syncEnabled ? 'arrow-down-up' : 'arrow-down-up-off'" :size="14"/>
            </button>
            <button class="btn btn--sm" :disabled="!dirty || generating" @click="revert" title="Put the stored outline back">
              <app-icon name="undo" :size="12"/> Revert
            </button>
            <!-- apply(false), never bare apply: a method reference is handed the
                 click event, which would arrive here as "yes, delete them". -->
            <button class="btn btn--success btn--sm" :disabled="applying || generating || !markdown.trim()" @click="apply(false)"
                    title="Parse the outline into chapters and pages, matched by title">
              <app-icon v-if="applying" name="refresh" :size="13" spin/><app-icon v-else name="check" :size="13"/>
              Apply
            </button>
            <button class="btn btn--ghost btn--sm btn--icon drawer-toggle" title="Design with AI" aria-label="Open the AI panel"
                    @click="designOpen = true"><app-icon name="sparkles" :size="15"/></button>
          </div>
        </div>

        <div class="split" :class="{ 'split--both': viewMode === 'split' }">
          <div v-if="viewMode !== 'preview'" class="split__half"
               @pointerdown="claim('editor')" @wheel.passive="claim('editor')"
               @focusin="claim('editor')" @keydown="claim('editor')">
            <!-- Keyed on the course, like every other document in the
                 application: a different course is a different document, and
                 undo must not reach back into the one before it. -->
            <markdown-editor ref="editor" v-model="markdown" :reset-key="project.id" :markers="false" outline :readonly="generating"
                             label="The outline, as strict Markdown"
                             placeholder="# Course title&#10;&#10;A short description of the whole course.&#10;&#10;1. First chapter&#10;   What the learner can do after it.&#10;   1. First page&#10;      What this page alone teaches; concept; concept&#10;   2. Second page&#10;      Its scope"
                             @scroll="fromEditor"/>
          </div>
          <div v-if="viewMode !== 'edit'" class="split__half"
               @pointerdown="claim('preview')" @wheel.passive="claim('preview')">
            <outline-preview ref="preview" :key="project.id" :source="markdown" :project="project"
                             @scroll="fromPreview" @rendered="realign"/>
          </div>
        </div>

        <div class="pane__foot row wrap gap-2 t-2xs dim">
          <app-icon name="info" :size="12" class="none"/>
          <span class="grow">
            Apply matches chapters and pages <strong>by title</strong>, so anything already written stays attached.
            A page this outline no longer names is deleted with its text - a rename is the usual way that happens - and
            CourseForge asks first if the page has text on it. The right-hand half shows exactly that.
          </span>
        </div>
      </section>

      <!-- the AI ------------------------------------------------------- -->
      <aside class="pane pane--right" :class="{ 'is-open': designOpen }">
        <div class="pane__head">
          <span class="tile tile--sm tile--magic none"><app-icon name="sparkles" :size="14"/></span>
          <span class="eyebrow grow">Design with AI</span>
          <button class="btn btn--ghost btn--sm btn--icon none drawer-toggle" title="Close" aria-label="Close the AI panel"
                  @click="designOpen = false"><app-icon name="x" :size="14"/></button>
        </div>

        <div class="pane__body view-pad col gap-4">
          <div class="card card--pad col gap-3">
            <div class="row gap-2">
              <span class="tile tile--sm tile--magic none"><app-icon name="wand-sparkle" :size="14"/></span>
              <span class="eyebrow grow">Course prompt</span>
              <span v-if="topicDirty" class="badge badge--warning">unsaved</span>
            </div>
            <textarea v-model="topic" rows="5" aria-label="Course prompt" dir="auto"
                      placeholder="Vue.js – complete course from beginner to professional"></textarea>
            <div class="row gap-2">
              <button class="btn btn--primary grow" :disabled="generating || !topic.trim()" @click="generate(false)">
                <app-icon v-if="generating" name="refresh" :size="14" spin/><app-icon v-else name="sparkles" :size="14"/>
                {{ generating ? 'Designing…' : (hasStructure ? 'Design a new outline' : 'Generate structure') }}
              </button>
              <button class="btn none" :disabled="!topicDirty" @click="saveTopic"
                      title="Save the prompt without generating" aria-label="Save the prompt without generating">
                <app-icon name="save" :size="14"/>
              </button>
            </div>
            <p class="hint">
              The same prompt the <strong>Settings</strong> tab shows. Generating saves it on the way past.
              <template v-if="hasStructure">A new design replaces the outline; to adjust the one you have, ask below.</template>
            </p>
          </div>

          <div class="card card--pad col gap-3">
            <div class="row gap-2">
              <span class="tile tile--sm none"><app-icon name="pencil" :size="14"/></span>
              <span class="eyebrow grow">Request changes</span>
            </div>
            <textarea v-model="feedback" rows="4" aria-label="Changes to request" :disabled="!hasStructure" dir="auto"
                      :placeholder="hasStructure
                        ? 'Add a chapter about testing, merge chapters 4 and 5, split the routing page…'
                        : 'Once there is an outline, ask for changes to it here.'"></textarea>
            <button class="btn btn--primary" :disabled="generating || !canRefine" @click="generate(true)">
              <app-icon :name="generating ? 'refresh' : 'pencil'" :size="14" :spin="generating"/>
              Revise the outline
            </button>
            <p class="hint">The AI rewrites the whole outline but changes only what you asked for, keeping untouched titles byte-identical so their pages survive.</p>
          </div>

          <div class="card card--pad col gap-3" data-tour="page-scopes">
            <div class="row gap-2">
              <span class="tile tile--sm none"><app-icon name="target" :size="14"/></span>
              <span class="eyebrow grow">Page scopes</span>
              <span v-if="appliedPages.length" class="badge" :class="unscoped ? 'badge--warning' : 'badge--success'">
                {{ unscoped ? unscoped + ' missing' : 'all planned' }}
              </span>
            </div>
            <p class="hint" style="margin:0">
              The line under each page title names what that page and no other page teaches. Every page is written
              knowing every other page's scope, so it leaves a concept to the page that owns it instead of teaching it twice.
            </p>
            <div class="row gap-2">
              <button class="btn btn--primary grow" :disabled="planning || generating || dirty || !appliedPages.length || !unscoped"
                      @click="planScopes(false)">
                <app-icon :name="planning ? 'refresh' : 'sparkles'" :size="14" :spin="planning"/>
                {{ planning ? 'Planning…' : 'Plan missing scopes' }}
              </button>
              <button class="btn none" :disabled="planning || generating || dirty || !appliedPages.length"
                      title="Plan every page's scope afresh" aria-label="Plan every page's scope afresh"
                      @click="planScopes(true)"><app-icon name="refresh" :size="14"/></button>
            </div>
            <p v-if="dirty && appliedPages.length" class="hint c-warning">
              Apply your edits first: the scopes are written into the stored outline, and applying afterwards would remove them again.
            </p>
            <p v-else class="hint">One request to the outline model for the whole course. New outlines come with scopes already.</p>
          </div>

          <div class="note-strip">
            <app-icon name="sitemap" :size="15" class="c-accent"/>
            <span>
              <strong>{{ project.stats.chapters }}</strong> {{ project.stats.chapters === 1 ? 'chapter' : 'chapters' }} and
              <strong>{{ project.stats.pages }}</strong> {{ project.stats.pages === 1 ? 'page' : 'pages' }} are applied right now.
              Editing the outline on the left changes nothing until you press <strong>Apply</strong>.
            </span>
          </div>
        </div>
      </aside>
    </div>

    <app-modal v-if="leftInWiki.length" title="Still in BookStack" icon="info" @close="leftInWiki = []">
      <p class="t-sm">
        The outline is applied. {{ leftInWiki.length === 1 ? 'This was' : 'These were' }} published before and
        {{ leftInWiki.length === 1 ? 'is' : 'are' }} no longer part of the course. CourseForge never deletes anything
        in a wiki, so readers still find {{ leftInWiki.length === 1 ? 'it' : 'them' }} there until you delete
        {{ leftInWiki.length === 1 ? 'it' : 'them' }} in BookStack.
      </p>
      <ul class="t-sm mt-3" style="padding-left:20px">
        <li v-for="item in leftInWiki" :key="item.type + item.url + item.title">
          {{ item.type === 'chapter' ? 'Chapter' : 'Page' }}:
          <a v-if="item.url" :href="item.url" target="_blank" rel="noopener">{{ item.title }}</a>
          <template v-else>{{ item.title }}</template>
        </li>
      </ul>
      <p class="hint mt-3">This list is shown once. Open the links now, or note the names.</p>
      <template #footer>
        <button class="btn btn--primary" @click="leftInWiki = []">Got it</button>
      </template>
    </app-modal>

    <app-modal v-if="replacing" title="Your edits are not applied yet" icon="alert" @close="replacing = null">
      <p class="t-sm">
        The AI works from the outline that is stored and never sees what you have changed in the editor. Its answer
        replaces your edits.
      </p>
      <p class="hint mt-2">To have them count, cancel and press <strong>Apply</strong> first.</p>
      <template #footer>
        <button class="btn" @click="replacing = null">Cancel</button>
        <button class="btn btn--danger" @click="generate(replacing.refine, { discard: true })">
          {{ replacing.refine ? 'Revise without my edits' : 'Design a new one without them' }}
        </button>
      </template>
    </app-modal>

    <app-modal v-if="conflict" title="The outline was changed somewhere else" icon="alert" @close="conflict = null">
      <p class="t-sm">
        Since you began editing, the stored outline has changed: a page was renamed, or a connected app or another tab
        added something. Nothing has been applied yet, and your text is still in the editor.
      </p>
      <p class="hint mt-2">
        Applying yours puts the course back to what your text says, without those changes. To combine the two, go on
        editing, copy your text, and load the other version.
      </p>
      <template #footer>
        <button class="btn" @click="conflict = null">Go on editing</button>
        <button class="btn" @click="takeTheirs">Load the other version</button>
        <button class="btn btn--danger" @click="applyMine">Apply mine</button>
      </template>
    </app-modal>

    <app-modal v-if="atRisk.length" title="Delete pages that have text?" icon="alert" @close="atRisk = []">
      <p class="t-sm">
        This outline no longer names {{ plural(atRisk.length, 'page') }} that
        {{ atRisk.length === 1 ? 'has' : 'have' }} text written on
        {{ atRisk.length === 1 ? 'it' : 'them' }}. Applying it deletes
        {{ atRisk.length === 1 ? 'that page' : 'those pages' }} and everything written on
        {{ atRisk.length === 1 ? 'it' : 'them' }}. There is no undo.
      </p>
      <ul class="t-sm mt-3" style="padding-left:20px">
        <li v-for="title in atRisk" :key="title">{{ title }}</li>
      </ul>
      <p class="hint mt-3">
        To keep a page, cancel and put its title back into the outline exactly as it was.
      </p>
      <template #footer>
        <button class="btn" @click="atRisk = []">Cancel</button>
        <button class="btn btn--danger" :disabled="applying" @click="apply(true)">
          <app-icon name="trash" :size="14"/> Delete and apply
        </button>
      </template>
    </app-modal>`,
};

export default StructureTab;
