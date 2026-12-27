import {
  ref, reactive, computed, watch, nextTick, defineAsyncComponent,
  onMounted, onBeforeUnmount, onActivated, onDeactivated,
} from 'vue';
import {
  state, openCourse, concurrency, mergePage, markPageStatus, refreshProject, declareUnsaved, applyProject,
} from '@/core/store.js';
import { get, put, post } from '@/core/api.js';
import { toast, attempt } from '@/core/toast.js';
import { useFuzzy } from '@/core/fuzzy.js';
import { useScrollSync } from '@/core/scrollsync.js';
import { closeOnEscape } from '@/core/drawer.js';
import { compactNumber, plural, relativeTime, docs } from '@/core/format.js';
import { words } from '@/core/outline.js';
import {
  busy, patchDetails, tagAdd, tagRemove, tagInherit, tagToggle, inheritedTags, saveChapter,
  fixTypography, typographyCount,
} from '@/views/project/actions.js';
import {
  runs, openRuns, doneRuns, cronStalled, loadRuns, stopPolling, resetRuns, pollNow,
  startRun, cancelRun, forgetRun, runTone, runProgress, runWhere, cronProblem,
} from '@/views/project/runs.js';

import AppIcon from '@/components/AppIcon.js';
import AppModal from '@/components/AppModal.js';
import EmptyState from '@/components/EmptyState.js';
import DetailEditor from '@/components/DetailEditor.js';
import TagPicker from '@/components/TagPicker.js';
import MarkdownPreview from '@/components/MarkdownPreview.js';

// CodeMirror is by some distance the heaviest thing the application loads, and
// only this tab has any use for it. Fetching it when the tab first renders
// keeps the sign-in screen exactly as light as it was. Both stand-ins matter:
// an empty half where the editor should be reads as lost work.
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

const FILTERS = {
  all: () => true,
  missing: (page) => !page.has_content,
  written: (page) => page.has_content,
  dirty: (page) => page.dirty,
  errors: (page) => page.status === 'error',
};

export const ContentTab = {
  name: 'ContentTab',
  components: { AppIcon, AppModal, EmptyState, DetailEditor, TagPicker, MarkdownEditor, MarkdownPreview },
  setup() {
    const project = openCourse;

    /* -- selection ------------------------------------------------------ */
    const selection = reactive({ type: 'page', id: null });
    const draft = reactive({ title: '', scope: '', content: '', extra_context: '' });
    const loaded = ref(null);            // the page detail last fetched
    const loadingPage = ref(false);
    const savingPage = ref(false);
    const pageFeedback = ref('');
    const viewMode = ref('split');
    const inspectorTab = ref('details');
    const outlineOpen = ref(false);
    const inspectorOpen = ref(false);
    closeOnEscape(outlineOpen, inspectorOpen);
    const collapsed = reactive({});
    const search = ref('');
    const filter = ref('all');
    const confirmDiscard = ref(null);

    const chapterDraft = reactive({ title: '', description: '' });

    const selectedPage = computed(() =>
      selection.type === 'page' ? allPages.value.find((p) => p.id === selection.id) ?? null : null
    );
    const selectedChapter = computed(() => {
      if (selection.type === 'chapter') {
        return project.value.chapters.find((c) => c.id === selection.id) ?? null;
      }
      return selectedPage.value
        ? project.value.chapters.find((c) => c.id === selectedPage.value.chapter_id) ?? null
        : null;
    });

    const dirty = computed(() => {
      if (!selectedPage.value || !loaded.value) return false;
      return draft.title !== loaded.value.title
        || draft.scope !== (loaded.value.scope ?? '')
        || draft.content !== (loaded.value.content ?? '')
        || draft.extra_context !== (loaded.value.extra_context ?? '');
    });

    /** The title or the text, that is: what a rewrite replaces and does not take along. */
    const textDirty = computed(() => dirty.value
      && (draft.title !== loaded.value.title || draft.content !== (loaded.value.content ?? '')));

    const chapterDirty = computed(() => {
      const chapter = selection.type === 'chapter' ? selectedChapter.value : null;
      if (!chapter) return false;
      return chapterDraft.title !== chapter.title || chapterDraft.description !== chapter.description;
    });

    // The same guard the other screens use, so leaving the course - by the
    // sidebar or by the back arrow - asks first. This tab warned about a
    // closed browser tab and about switching pages inside itself, and not
    // about the one exit that loses the most: another screen.
    declareUnsaved(() => {
      if (dirty.value) return `unsaved edits to "${draft.title || 'this page'}"`;
      if (chapterDirty.value) return `unsaved edits to the chapter "${chapterDraft.title || ''}"`;
      return '';
    });

    /* -- tree ----------------------------------------------------------- */
    const term = computed(() => search.value.trim().toLowerCase());

    /**
     * Fuzzy over the page titles, resolved once per search rather than per
     * page: the tree is rebuilt for every chapter, and running a search inside
     * that loop would run it as many times as there are chapters.
     */
    const allPages = computed(() => project.value.chapters.flatMap((chapter) => chapter.pages));
    const found = useFuzzy(allPages, search, { keys: ['title'] });
    const foundIds = computed(() => new Set(found.value.map((page) => page.id)));

    const matches = (page) => FILTERS[filter.value](page)
      && (term.value === '' || foundIds.value.has(page.id));

    const tree = computed(() => project.value.chapters
      .map((chapter) => ({ ...chapter, visible: chapter.pages.filter(matches) }))
      .filter((chapter) => chapter.visible.length > 0 || (term.value === '' && filter.value === 'all')));

    const filtering = computed(() => term.value !== '' || filter.value !== 'all');
    const isCollapsed = (id) => collapsed[id] === true;
    const toggleChapter = (id) => { collapsed[id] = !isCollapsed(id); };
    const collapseAll = () => {
      const anyOpen = project.value.chapters.some((c) => !isCollapsed(c.id));
      project.value.chapters.forEach((c) => { collapsed[c.id] = anyOpen; });
    };

    const pageDotClass = (page) => {
      if (page.status === 'error') return 'dot--error';
      if (page.status === 'generating') return 'dot--generating';
      if (page.status === 'queued') return 'dot--queued';
      if (!page.has_content) return 'dot--pending';
      if (page.dirty) return 'dot--dirty';
      return page.pushed ? 'dot--pushed' : 'dot--generated';
    };

    /* -- loading a page ------------------------------------------------- */

    /**
     * Two clicks in the outline start two requests, and the network decides
     * which answers first. Without the guard below, page A arriving after
     * page B has been selected wrote A's title and text into the editor while
     * the tree still highlighted B — and a save from that state sent A's text
     * to B. The larger page is the slower one, so this got likelier the more
     * there was to lose.
     *
     * The check is the one generateOne() already makes for the same reason:
     * before writing anything, ask whether this answer is still the one being
     * waited for. mergePage stays outside it, because fresher data about a page
     * is worth keeping in the tree whichever page is now open.
     */
    const isOpen = (pageId) => selection.type === 'page' && selection.id === pageId;

    /** Puts a page as the server has it into the editor. */
    const show = (page) => {
      loaded.value = page;
      draft.title = page?.title ?? '';
      draft.scope = page?.scope ?? '';
      draft.content = page?.content ?? '';
      draft.extra_context = page?.extra_context ?? '';
    };

    /** Why the page that is selected could not be fetched. */
    const loadError = ref('');

    async function loadPage(pageId) {
      loadingPage.value = true;
      loadError.value = '';
      try {
        const data = await get(`projects/${project.value.id}/pages/${pageId}`);
        mergePage(data.page);
        if (isOpen(pageId)) show(data.page);
      } catch (error) {
        if (isOpen(pageId) && !loaded.value) loadError.value = error.message;
        throw error;
      } finally {
        // Only the request still being waited for owns the spinner: an
        // overtaken one turning it off would clear it while its replacement
        // is still in flight.
        if (isOpen(pageId)) loadingPage.value = false;
      }
    }

    // Both kinds of unsaved edit ask before they are replaced. Only the page's
    // were checked, so an edited chapter title or goal vanished the moment
    // another chapter or any page was picked - while the guard on leaving the
    // course already counted it as unsaved work.
    const selectPage = (page) => {
      if (savingPage.value) { afterSave = () => selectPage(page); return; }
      if (dirty.value || chapterDirty.value) { confirmDiscard.value = { type: 'page', id: page.id }; return; }
      selection.type = 'page';
      selection.id = page.id;
      pageFeedback.value = '';
      // Nothing of the page before stays standing under this one's name. When
      // the request failed, its text did, and a save sent it here.
      show(null);
      outlineOpen.value = false;
      attempt(() => loadPage(page.id), 'Load page');
    };

    const selectChapter = (chapter) => {
      if (selection.type === 'chapter' && selection.id === chapter.id) return;
      if (savingPage.value) { afterSave = () => selectChapter(chapter); return; }
      if (dirty.value || chapterDirty.value) { confirmDiscard.value = { type: 'chapter', id: chapter.id }; return; }
      selection.type = 'chapter';
      selection.id = chapter.id;
      chapterDraft.title = chapter.title;
      chapterDraft.description = chapter.description;
      outlineOpen.value = false;
    };

    const discardAndGo = () => {
      const target = confirmDiscard.value;
      confirmDiscard.value = null;
      if (!target) return;
      loaded.value = null;                 // drops the dirty comparison
      if (selectedChapter.value) {         // and the chapter's
        chapterDraft.title = selectedChapter.value.title;
        chapterDraft.description = selectedChapter.value.description;
      }
      if (target.type === 'page') {
        const page = allPages.value.find((p) => p.id === target.id);
        if (page) selectPage(page);
      } else {
        const chapter = project.value.chapters.find((c) => c.id === target.id);
        if (chapter) selectChapter(chapter);
      }
    };

    // Open the first page automatically so the tab is never blank.
    watch(() => project.value?.id, (id, previous) => {
      if (previous !== undefined && id !== previous) {
        // Another course: its runs are not this course's, and neither is the
        // page that was open. The shell keys this view by course, so today a
        // different course arrives as a new instance and this branch does not
        // run - but it called resetBatches(), a name that has not existed since
        // runs replaced batches, so the day it did run it would have thrown
        // before loading the new course's runs or opening its first page.
        resetRuns();
        selection.type = 'page';
        selection.id = null;
        loaded.value = null;
        attempt(loadRuns, 'Load runs');
      }
      // Somebody may have come here for one page in particular.
      const wanted = allPages.value.find((p) => p.id === state.pageFocus);
      state.pageFocus = null;
      const first = wanted ?? allPages.value[0];
      if (first && selection.id === null) selectPage(first);
    }, { immediate: true });

    // The tab is kept alive between visits, so arriving for a particular page
    // is not always an opening of the tab.
    watch(() => state.pageFocus, (id) => {
      const page = id === null ? null : allPages.value.find((p) => p.id === id);
      if (!page) return;
      state.pageFocus = null;
      selectPage(page);
    });

    // The open page is also written elsewhere: by a background run, by a
    // connected client, in another tab. The tree hears of it with the next
    // poll, and the editor follows as long as nothing has been typed into it.
    // It used to go on showing the text from before, and saving it.
    watch(() => `${selectedPage.value?.id} ${selectedPage.value?.updated_at}`, () => {
      const page = selectedPage.value;
      if (!page || loaded.value?.id !== page.id || loaded.value.updated_at === page.updated_at) return;
      if (dirty.value || loadingPage.value || savingPage.value || regenerating.value) return;
      attempt(() => loadPage(page.id), 'Load page');
    });

    // The same for the chapter form: a title or a goal changed elsewhere is
    // taken over while the box still holds what was stored before.
    watch(() => (selection.type === 'chapter' && selectedChapter.value
      ? { id: selectedChapter.value.id, title: selectedChapter.value.title, description: selectedChapter.value.description }
      : null), (now, before) => {
      if (!now || now.id !== before?.id) return;
      if (chapterDraft.title === before.title) chapterDraft.title = now.title;
      if (chapterDraft.description === before.description) chapterDraft.description = now.description;
    });

    /* -- saving --------------------------------------------------------- */

    /** Up while the server holds a newer text than the one that was edited. */
    const conflict = ref(false);

    /** What somebody asked for while a page was being saved: another page, or to save once more. */
    let afterSave = null;

    const savePage = ({ overwrite = false } = {}) => attempt(async () => {
      if (!selectedPage.value || !dirty.value) return;
      // One at a time. The second one carried the fingerprint from before the
      // first, and the server took it for somebody else's text.
      if (savingPage.value) { afterSave ??= () => savePage(); return; }
      savingPage.value = true;
      const id = selectedPage.value.id;
      const before = loaded.value;
      // Only what was edited is sent. Sending all four put an old text back
      // whenever somebody corrected a title on a page written since.
      const body = Object.fromEntries(['title', 'scope', 'content', 'extra_context']
        .filter((field) => draft[field] !== (before[field] ?? ''))
        .map((field) => [field, draft[field]]));
      if ('content' in body && !overwrite) body.content_hash = before.content_hash;
      try {
        const data = await put(`projects/${project.value.id}/pages/${id}`, body);
        mergePage(data.page);
        // A title and a scope are both lines of the outline, and either
        // rewrites it on the server; pull the whole tree back.
        if ('title' in body || 'scope' in body) await refreshProject();
        toast.success('Page saved.');
        if (selection.type !== 'page' || selection.id !== id) return;
        loaded.value = data.page;
        // The server tidies these two. What was typed while the request was
        // on its way stays and is unsaved again.
        for (const field of ['title', 'scope']) {
          if (field in body && draft[field] === body[field]) draft[field] = data.page[field] ?? '';
        }
      } catch (error) {
        afterSave = null;
        if (error?.payload?.conflict !== true) throw error;
        conflict.value = true;
      } finally {
        savingPage.value = false;
        const next = afterSave;
        afterSave = null;
        if (next) nextTick(next);
      }
    }, 'Save page');

    const keepMine = () => { conflict.value = false; savePage({ overwrite: true }); };
    const takeTheirs = () => {
      conflict.value = false;
      attempt(() => loadPage(selection.id), 'Load page');
    };

    const saveChapterEdits = async () => {
      const chapter = selectedChapter.value;
      if (!chapter || !chapterDirty.value) return;
      // What was edited and nothing else, for the reason given at savePage().
      const sent = Object.fromEntries(['title', 'description']
        .filter((field) => chapterDraft[field] !== chapter[field])
        .map((field) => [field, chapterDraft[field]]));
      if (!await saveChapter(chapter.id, sent)) return;
      // The server tidies a title. A space behind it stayed in the box, and the
      // chapter was "unsaved" for good.
      if (selection.type !== 'chapter' || selection.id !== chapter.id) return;
      for (const field of Object.keys(sent)) {
        if (chapterDraft[field] === sent[field]) chapterDraft[field] = selectedChapter.value?.[field] ?? '';
      }
    };

    /* -- generation ------------------------------------------------------ */
    const gen = reactive({ running: false, stop: false, reason: '', done: 0, total: 0, errors: 0, waiting: 0, mode: 'missing', limit: 5 });

    /** How often a page is tried again in this tab while its provider is too busy to answer. */
    const BUSY_TRIES = 5;
    const confirmRegenerateAll = ref(false);

    /**
     * Whether something stands in the editor that the server does not have.
     * `sent` is what went along with a request and will come back in its answer.
     */
    const typedInto = (pageId, sent = {}) => isOpen(pageId) && loaded.value?.id === pageId
      && Object.keys(draft).some((field) => draft[field] !== (sent[field] ?? loaded.value[field] ?? ''));

    async function generateOne(pageId, { extra, feedback, scope } = {}) {
      const before = allPages.value.find((p) => p.id === pageId)?.status ?? 'pending';
      markPageStatus(pageId, 'generating');
      const body = {};
      if (extra !== undefined) body.extra_context = extra;
      if (scope !== undefined) body.scope = scope;
      if (feedback) body.feedback = feedback;

      let data;
      try {
        data = await post(`projects/${project.value.id}/pages/${pageId}/generate`, body);
      } catch (error) {
        // The page was marked as being written before the request left, and its
        // old error cleared. A failure puts both right, or the tree keeps an
        // amber dot for work that is not happening. 409 is not a failure of the
        // page: somebody else is writing it, or has just written it by hand.
        const page = allPages.value.find((p) => p.id === pageId);
        markPageStatus(pageId, error.status === 409 ? before : 'error');
        if (page && error.status !== 409) page.error = error.message;
        throw error;
      }
      mergePage(data.page);
      // What somebody typed while the page was being written exists nowhere
      // else. The new text is stored, so it can wait; they are asked.
      if (typedInto(pageId, { extra_context: extra, scope })) conflict.value = true;
      else if (isOpen(pageId)) show(data.page);
      return data.page;
    }

    /** The page a "Rewrite this page" click is still waiting on, so a second click cannot double it. */
    const regenerating = ref(false);

    const regeneratePage = () => attempt(async () => {
      if (!selectedPage.value || regenerating.value || !loaded.value || textDirty.value) return;
      if (selectedPage.value.status === 'queued') {
        toast.error('This page is waiting in a batch. Cancel the batch first, or wait for it to arrive.');
        return;
      }
      const pageId = selectedPage.value.id;
      const feedback = pageFeedback.value;
      regenerating.value = true;
      try {
        const scopeChanged = draft.scope !== (loaded.value?.scope ?? '');
        await generateOne(pageId, {
          extra: draft.extra_context,
          scope: scopeChanged ? draft.scope : undefined,
          feedback: feedback.trim(),
        });
        // A new scope is a new line in the outline the Structure tab shows.
        if (scopeChanged) await refreshProject();
      } finally {
        regenerating.value = false;
      }
      // Only what this page was told: the box may hold a word for another one by now.
      if (isOpen(pageId) && pageFeedback.value === feedback) pageFeedback.value = '';
      toast.success('Page written.');
    }, 'Generate page');

    /** Has the page model check the open page against its facts and the pages before it. */
    const checking = ref(false);
    const checkPage = () => attempt(async () => {
      const id = selectedPage.value.id;
      checking.value = true;
      try {
        const { page, result } = await post(`projects/${project.value.id}/pages/${id}/review`);
        const typed = typedInto(id);
        mergePage(page);
        // With nothing corrected there is still only one version, and what was
        // typed meanwhile is an ordinary unsaved edit.
        if (typed) conflict.value = result.changes.length > 0;
        else if (isOpen(id)) await loadPage(id);
        toast.success(result.changes.length ? `${plural(result.changes.length, 'passage')} corrected.` : 'Nothing had to change.');
      } finally {
        checking.value = false;
      }
    }, 'Check page');

    const review = computed(() => loaded.value?.review ?? null);

    // A page waiting in a batch, or being written in another tab, is excluded
    // from every selection. Writing it now would race the answer that is already
    // on its way: whichever landed second would win, and the user asked for
    // neither outcome.
    const free = () => allPages.value.filter((p) => p.status !== 'queued' && p.status !== 'generating');
    const queue = () => {
      const pages = free();
      if (gen.mode === 'all') return pages.map((p) => p.id);
      const missing = pages.filter((p) => !p.has_content);
      if (gen.mode === 'limited') return missing.slice(0, Math.max(1, gen.limit)).map((p) => p.id);
      if (gen.mode === 'errors') return pages.filter((p) => p.status === 'error').map((p) => p.id);
      return missing.map((p) => p.id);
    };

    async function runQueue(ids) {
      gen.running = true;
      state.generating = true;
      gen.stop = false;
      gen.reason = '';
      gen.done = 0;
      gen.errors = 0;
      gen.total = ids.length;

      // The queue belongs to this course and this tab. Leaving either used to
      // leave the workers running: they went on posting for the pages that were
      // left - against course 0 once the tab had gone - and every one of them
      // came back as a "Page failed" toast on whatever screen was open by then.
      const course = project.value.id;

      // Pages of a chapter that is planned first, or whose pages continue each
      // other, are written one after another: a page started beside the one
      // before it would find that one missing. They go into one line, and the
      // workers take a line each - so several chapters still go side by side.
      const lines = [];
      const lineOf = new Map();
      for (const id of ids) {
        const chapter = project.value.chapters.find((c) => c.pages.some((p) => p.id === id));
        const features = chapter?.details.effective.features ?? {};
        const line = features.previous_pages || features.chapter_plans ? lineOf.get(chapter.id) : null;
        if (line) { line.push(id); continue; }
        lines.push([id]);
        if (chapter) lineOf.set(chapter.id, lines[lines.length - 1]);
      }

      const going = () => !gen.stop && !unmounted && project.value.id === course;

      // A provider that is too busy says so, and how long to stay away. That
      // is no failure of the page: it is tried again, by this worker, after a
      // wait that grows. Without it a rate limit failed one page after another
      // until the list was empty.
      const tries = new Map();

      // A wrong key, an empty account, a model that is not there: whatever stops
      // one page stops them all, and forty red messages say no more than one.
      let sameReason = '';
      let inARow = 0;
      const SAME_REASON = 3;

      const wait = async (seconds) => {
        gen.waiting += 1;
        for (let left = seconds; left > 0 && going(); left -= 1) {
          await new Promise((resolve) => { setTimeout(resolve, 1000); });
        }
        gen.waiting -= 1;
      };

      const worker = async () => {
        let line = [];
        while (going() && (line.length || lines.length)) {
          if (!line.length) line = lines.shift();
          const id = line.shift();
          const was = allPages.value.find((p) => p.id === id)?.status ?? 'pending';
          try {
            await generateOne(id);
            inARow = 0;
          } catch (error) {
            // The session ended. The page is as it was, and the rest waits for
            // whoever signs in again.
            if (error.status === 401) {
              gen.stop = true;
              markPageStatus(id, was);
              continue;
            }
            // An answer that got lost on its way may have been given, and paid
            // for. Asking again is for a person to decide.
            const asked = error?.payload?.uncertain ? null : error?.payload?.retry_after;
            const tried = tries.get(id) ?? 0;
            if (Number.isFinite(asked) && tried < BUSY_TRIES && going()) {
              tries.set(id, tried + 1);
              line.unshift(id);
              markPageStatus(id, 'generating');
              await wait(Math.min(600, Math.max(asked, 20 * 2 ** tried)));
              // Stopped while it waited: it stays what the refusal made it, and
              // "Retry the failed pages" finds it.
              if (!going()) markPageStatus(id, 'error');
              continue;
            }
            gen.errors += 1;
            inARow = error.message === sameReason ? inARow + 1 : 1;
            if (inARow === 1) toast.error(`Page failed: ${error.message}`);
            sameReason = error.message;
            if (inARow >= SAME_REASON && !gen.stop && (line.length || lines.length)) {
              gen.stop = true;
              gen.reason = sameReason;
            }
          }
          gen.done += 1;
        }
      };

      await Promise.all(Array.from({ length: concurrency.value }, worker));
      gen.running = false;
      if (unmounted) return;
      state.generating = false;
      await attempt(refreshProject, 'Reload');

      const written = gen.done - gen.errors;
      if (gen.reason) toast.error(`Stopped: page after page failed for the same reason. ${gen.reason}${written ? ` ${plural(written, 'page')} had been written by then.` : ''}`, 20000);
      else if (gen.stop) toast.info(`Generation stopped after ${gen.done} of ${plural(gen.total, 'page')}.`);
      else if (gen.errors) toast.error(`Finished with ${plural(gen.errors, 'error')}. ${plural(written, 'page')} written.`);
      else toast.success(`${plural(written, 'page')} written.`);
    }

    /**
     * "Rewrite everything" replaces the text of every page in the course, so
     * it is asked about first - whichever of the three buttons starts it. The
     * question used to be asked only by the in-tab path, and the two primary
     * buttons above it queued the same rewrite without a word.
     */
    const confirmRewriteAll = (count, go) => {
      confirmRegenerateAll.value = { count, go };
    };

    const startGeneration = () => {
      const ids = queue();
      if (!ids.length) { toast.info('Nothing to generate with this selection.'); return; }
      if (gen.mode === 'all') { confirmRewriteAll(ids.length, () => runQueue(ids)); return; }
      runQueue(ids);
    };

    const stopGeneration = () => {
      gen.stop = true;
      toast.info('Stopping once the running requests come back…');
    };

    /**
     * Hands the current selection to the server instead of writing it here.
     *
     * "The next N pages" has no server-side equivalent, so that one is sent as
     * an explicit list of ids; the other three are named selections the server
     * resolves itself, which keeps them correct even if the tree moved on.
     */
    const sendSelection = (mode = '') => {
      if (gen.mode === 'limited') {
        const ids = queue();
        if (!ids.length) { toast.info('Nothing to start with this selection.'); return; }
        startRun(ids, mode);
        return;
      }
      if (gen.mode === 'all') {
        const count = free().length;
        confirmRewriteAll(count, () => startRun('all', mode));
        return;
      }
      startRun(gen.mode, mode);
    };

    // Nobody writes a background run except the scheduler, so a scheduler that
    // is not running turns "Run in the background" into a queue that never
    // moves. Ask first, and offer the tab as the way out - the pages can be
    // written here without any scheduler at all.
    const confirmBackground = ref(null);

    const startSelection = (mode = '') => {
      if (mode === 'live' && cronStalled.value) { confirmBackground.value = mode; return; }
      sendSelection(mode);
    };

    /* What the selected pages would use, asked before they are written. The
       server builds the real prompts and measures them; nothing is sent. */
    const estimate = ref(null);
    const estimating = ref(false);
    const askEstimate = () => attempt(async () => {
      const ids = queue();
      if (!ids.length) { toast.info('There is nothing to write with this selection.'); return; }
      estimating.value = true;
      try {
        const { estimate: answer } = await post(`projects/${project.value.id}/runs/estimate`, { pages: ids });
        estimate.value = answer;
      } finally {
        estimating.value = false;
      }
    }, 'Estimate');

    const backgroundAnyway = () => {
      const mode = confirmBackground.value;
      confirmBackground.value = null;
      sendSelection(mode);
    };

    const writeHereInstead = () => {
      confirmBackground.value = null;
      startGeneration();
    };

    /* -- details and tags for the selected level ------------------------ */
    const detailTarget = computed(() => (selection.type === 'chapter' ? 'chapter' : 'page'));
    const detailEntity = computed(() => (selection.type === 'chapter' ? selectedChapter.value : selectedPage.value));

    const onDetailChange = (patch) => {
      if (!detailEntity.value) return;
      patchDetails(detailTarget.value, detailEntity.value.id, patch);
    };

    /* -- editor conveniences -------------------------------------------- */

    // A different page means a fresh editor state rather than a replaced
    // document, so undo can never reach back into the page before it. `loaded`
    // is what to key that on: it changes in the same breath as the draft, which
    // `selection` does not — that moves as soon as a page is clicked, a fetch
    // before the text arrives.
    const editorKey = computed(() => loaded.value?.id ?? 0);

    const editor = ref(null);
    const previewPane = ref(null);
    const sync = useScrollSync(editor, previewPane);

    // Leaving and re-entering the split view means the halves have to find each
    // other again. The one that was on screen alone keeps its position and the
    // one being rebuilt starts at the top, so the survivor has to lead — reading
    // the preview and switching back must not scroll the editor to the top.
    watch(viewMode, (mode, previous) => {
      if (mode !== 'split') return;
      sync.claim(previous === 'preview' ? 'preview' : 'editor');
      nextTick(sync.realign);
    });

    const wordCount = computed(() => words(draft.content));
    /* One push at a time. The push is synchronous and takes as long as the
       wiki does; a second click sent a second push alongside it, and a page
       that had never been published was created twice in BookStack. */
    const pushing = ref(false);
    const pushScope = (scope, targetId, label) => (pushing.value ? undefined : attempt(async () => {
      pushing.value = true;
      try {
        await pushNow(scope, targetId, label);
      } finally {
        pushing.value = false;
      }
    }, 'Publish'));
    const pushNow = async (scope, targetId, label) => {
      const data = await post(`projects/${project.value.id}/push`, { scope, target_id: targetId });
      applyProject(data);
      // A course that publishes into several wikis answers 200 when only some
      // of them took it, and names the ones that did not in `failed` - which
      // the Publish tab reads and this button used to ignore, saying
      // "published" over a wiki that was never reached.
      const failed = data.failed ?? 0;
      if (failed) {
        const where = (data.log ?? []).filter((line) => /fail|could not|error/i.test(line)).slice(0, 2);
        toast.error(`${label} could not be published to ${plural(failed, 'destination')}.`
          + (where.length ? ` ${where.join(' ')}` : ' See the Publish tab.'));
      } else {
        toast.success(`${label} published.`);
      }
    };

    const pushPage = () => pushScope('page', selectedPage.value.id, 'Page');
    const pushChapter = () => pushScope('chapter', selectedChapter.value.id, 'Chapter');

    /* Correcting the punctuation rewrites the stored text, which is the one
       thing the editor is holding its own copy of. Unsaved edits are refused
       rather than reconciled: the request would win and the sentence being
       typed would not, and there is no version of that the author asked for.
       Afterwards the copy is re-read, because what is on disk has moved. */
    const typeset = (target) => attempt(async () => {
      const page = target === 'page';
      if (page ? dirty.value : chapterDirty.value) {
        toast.error('Save your changes first - correcting the punctuation rewrites what is stored.');
        return;
      }
      const id = page ? selectedPage.value?.id : selectedChapter.value?.id;
      if (!id) return;

      const result = await fixTypography(target, id);
      if (!result) return;

      if (page) await loadPage(id);
      else if (selectedChapter.value) {
        chapterDraft.title = selectedChapter.value.title;
        chapterDraft.description = selectedChapter.value.description;
      }

      toast.success(result.total
        ? `Punctuation corrected in ${typographyCount(result)}.`
        : 'Nothing needed correcting.');
    }, 'Correct punctuation');

    const typesetPage = () => typeset('page');
    const typesetChapter = () => typeset('chapter');

    const onKey = (event) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        event.preventDefault();
        if (dirty.value) savePage();
        else if (chapterDirty.value) saveChapterEdits();
      }
    };
    const onLeave = (event) => {
      if (dirty.value || chapterDirty.value) { event.preventDefault(); event.returnValue = ''; }
    };

    // Ctrl+S only belongs to this tab, so it follows the tab in and out;
    // the unload warning stays as long as the workspace is open.
    onMounted(() => {
      window.addEventListener('keydown', onKey);
      window.addEventListener('beforeunload', onLeave);
      // Any batch queued in an earlier session is still out there; asking once
      // on arrival is what makes it reappear instead of looking lost.
      attempt(loadRuns, 'Load runs');
    });
    onActivated(() => window.addEventListener('keydown', onKey));
    onDeactivated(() => window.removeEventListener('keydown', onKey));

    // What can be written, and how, depends on the profile, and the profile is
    // chosen on another tab of this course.
    watch(() => project.value.profile_id, () => attempt(loadRuns, 'Load runs'));

    let unmounted = false;
    onBeforeUnmount(() => {
      unmounted = true;
      gen.stop = true;
      window.removeEventListener('keydown', onKey);
      window.removeEventListener('beforeunload', onLeave);
      state.generating = false;
      stopPolling();
    });

    return {
      state, project, allPages, busy, selection, selectedPage, selectedChapter, draft, chapterDraft,
      dirty, textDirty, loaded, loadError, loadPage, chapterDirty, loadingPage, savingPage, pageFeedback, viewMode, inspectorTab,
      outlineOpen, inspectorOpen, search, filter, tree, filtering, isCollapsed, toggleChapter,
      collapseAll, pageDotClass, selectPage, selectChapter, savePage, saveChapterEdits,
      gen, startGeneration, stopGeneration, regeneratePage, regenerating, confirmRegenerateAll, runQueue,
      runs, openRuns, doneRuns, cronStalled, pollNow, cancelRun, forgetRun,
      runTone, runProgress, runWhere, cronProblem, startSelection,
      confirmBackground, backgroundAnyway, writeHereInstead,
      onDetailChange, detailTarget, detailEntity, tagAdd, tagRemove, tagInherit, tagToggle, inheritedTags,
      wordCount, pushing, pushPage, pushChapter, typesetPage, typesetChapter, confirmDiscard, discardAndGo,
      conflict, keepMine, takeTheirs, attempt,
      estimate, estimating, askEstimate, docs,
      concurrency, compactNumber, checking, checkPage, review, relativeTime, plural,
      editor, previewPane, editorKey,
      syncEnabled: sync.enabled, toggleSync: sync.toggle, claim: sync.claim,
      fromEditor: sync.fromEditor, fromPreview: sync.fromPreview, realign: sync.realign,
    };
  },
  template: `
    <div class="workspace">
      <div v-if="outlineOpen || inspectorOpen" class="scrim"
           @click="outlineOpen = false; inspectorOpen = false"></div>

      <!-- ============================================== outline ========= -->
      <aside class="pane pane--left" :class="{ 'is-open': outlineOpen }">
        <div class="pane__head">
          <div class="input-icon grow">
            <app-icon name="search" :size="13"/>
            <input v-model="search" placeholder="Filter pages…" spellcheck="false" aria-label="Filter pages"
                   style="font-size:var(--t-xs)">
          </div>
          <button class="btn btn--ghost btn--sm btn--icon none" title="Collapse or expand all chapters"
                  aria-label="Collapse or expand all chapters"
                  @click="collapseAll"><app-icon name="chevrons-left" :size="14"/></button>
          <button class="btn btn--ghost btn--sm btn--icon none menu-toggle" title="Close" aria-label="Close the outline"
                  @click="outlineOpen = false"><app-icon name="x" :size="14"/></button>
        </div>

        <div class="pane__head" style="border-bottom:1px solid var(--border-soft)">
          <app-icon name="filter" :size="13" class="dim none"/>
          <select v-model="filter" style="font-size:var(--t-xs)" aria-label="Which pages to list">
            <option value="all">All pages</option>
            <option value="missing">Not written yet</option>
            <option value="written">Written</option>
            <option value="dirty">Changed since publish</option>
            <option value="errors">Failed</option>
          </select>
        </div>

        <div class="pane__body">
          <div class="tree">
            <div v-for="chapter in tree" :key="chapter.id" class="tree__chapter">
              <div class="row" style="gap:0">
                <button class="btn btn--ghost btn--sm btn--icon none" style="padding:5px"
                        :title="isCollapsed(chapter.id) ? 'Expand' : 'Collapse'"
                        :aria-label="(isCollapsed(chapter.id) ? 'Expand ' : 'Collapse ') + chapter.title" :aria-expanded="isCollapsed(chapter.id) ? 'false' : 'true'"
                        @click="toggleChapter(chapter.id)">
                  <app-icon :name="isCollapsed(chapter.id) ? 'chevron-right' : 'chevron-down'" :size="12"/>
                </button>
                <button class="tree__chapter-head grow"
                        :class="{ 'is-active': selection.type === 'chapter' && selection.id === chapter.id }"
                        @click="selectChapter(chapter)">
                  <span class="tree__chapter-title grow">{{ chapter.idx + 1 }}. {{ chapter.title }}</span>
                  <span v-if="chapter.dirty" class="dot dot--dirty" title="Changed since the last publish"></span>
                  <span v-if="chapter.effective_tags.length" class="t-2xs faint nums"
                        :title="chapter.effective_tags.map(t => t.name).join(', ')">{{ chapter.effective_tags.length }}</span>
                </button>
              </div>

              <div v-if="!isCollapsed(chapter.id) || filtering">
                <button v-for="page in chapter.visible" :key="page.id" class="tree__page"
                        :class="{ 'is-active': selection.type === 'page' && selection.id === page.id }"
                        @click="selectPage(page)" :title="page.title">
                  <span class="dot" :class="pageDotClass(page)"></span>
                  <span class="tree__page-idx">{{ page.idx + 1 }}</span>
                  <span class="truncate grow">{{ page.title }}</span>
                  <app-icon v-if="page.link_markers" name="link" :size="11" class="faint none"
                            :title="plural(page.link_markers, 'cross reference')"/>
                  <app-icon v-if="page.details.effective.features.anki" name="layers" :size="11" class="faint none"
                            title="Anki cards on"/>
                </button>
                <p v-if="!chapter.visible.length" class="t-2xs faint" style="padding:4px 10px">no matching page</p>
              </div>
            </div>

            <empty-state v-if="!tree.length" icon="sitemap" title="Nothing here"
                         :hint="filtering ? 'No page matches this filter.' : 'Create a structure first.'"/>
          </div>
        </div>

        <!-- generation controls -->
        <div class="pane__foot col gap-2">
          <div class="row gap-2">
            <select v-model="gen.mode" class="grow" style="font-size:var(--t-xs)" :disabled="gen.running" aria-label="What to write">
              <option value="missing">Write all missing pages</option>
              <option value="limited">Write the next N pages</option>
              <option value="errors">Retry the failed pages</option>
              <option value="all">Rewrite everything</option>
            </select>
            <input v-if="gen.mode === 'limited'" v-model.number="gen.limit" type="number" min="1" aria-label="How many pages"
                   style="width:60px;flex:none" :disabled="gen.running">
          </div>

          <!-- Three ways to write the same pages, and the headline is whichever
               the course is actually set up for. Writing them in the tab stays
               one click away: it is still the right thing for three pages you
               are watching. -->
          <template v-if="!gen.running">
            <button v-if="runs.capability.batch_available" class="btn btn--primary btn--block"
                    :disabled="runs.busy" @click="startSelection()">
              <app-icon :name="runs.busy ? 'refresh' : 'layers'" :size="14" :spin="runs.busy"/>
              Queue as a batch · half price
            </button>
            <button v-else-if="runs.capability.background_available" class="btn btn--primary btn--block"
                    :disabled="runs.busy" @click="startSelection('live')">
              <app-icon :name="runs.busy ? 'refresh' : 'layers'" :size="14" :spin="runs.busy"/>
              Run in the background
            </button>
            <button v-else class="btn btn--primary btn--block" @click="startGeneration">
              <app-icon name="play" :size="14"/> Generate · {{ concurrency }} at a time
            </button>

            <button v-if="runs.capability.batch_available || runs.capability.background_available"
                    class="btn btn--ghost btn--sm btn--block" @click="startGeneration">
              or write them now, in this tab
            </button>
            <button v-if="state.project && state.project.profile_id" class="btn btn--ghost btn--sm btn--block" :disabled="estimating" @click="askEstimate">
              <app-icon v-if="estimating" name="refresh" :size="12" spin/> {{ estimating ? 'Measuring…' : 'How much will this use?' }}
            </button>
          </template>
          <button v-else class="btn btn--block" :disabled="gen.stop" @click="stopGeneration">
            <app-icon name="pause" :size="14"/> {{ gen.stop ? 'Finishing…' : 'Stop' }}
          </button>

          <p v-if="runs.capability.reason" class="t-2xs c-warning">{{ runs.capability.reason }}</p>

          <!-- What the provider cannot do and what the scheduler is not doing
               are two separate problems, and the second one is at its most
               likely exactly when the first one has pushed the user onto the
               background path - so this chain starts again rather than
               continuing the one above, which used to hide it. -->
          <p v-if="!runs.capability.batch_available && !runs.capability.background_available"
             class="t-2xs faint">
            Set up the scheduler to run these in the background and close the tab.
          </p>
          <p v-else-if="cronStalled" class="t-2xs c-danger">{{ cronProblem() }}</p>

          <div v-if="gen.running || gen.done">
            <div class="bar"><div class="bar__fill"
                 :style="{ width: (gen.total ? (gen.done / gen.total * 100) : 0) + '%' }"></div></div>
            <p class="t-2xs dim mt-1 nums">
              {{ gen.done }}/{{ gen.total }} done<span v-if="gen.errors" class="c-danger"> · {{ gen.errors }} failed</span>
            </p>
            <p v-if="gen.waiting" class="t-2xs c-warning mt-1">The AI provider is busy. Waiting a moment, then trying again.</p>
          </div>

          <!-- One card per run. These outlive the tab, so a course reopened
               tomorrow finds its run still here and still counting. -->
          <div v-for="job in openRuns" :key="job.id" class="card card--flat card--pad col gap-1">
            <div class="row gap-2">
              <span class="badge" :class="runTone(job)">{{ job.remote_state || job.status }}</span>
              <span class="t-2xs dim">{{ runWhere(job) }}</span>
              <span class="t-2xs dim truncate grow" :title="job.model">{{ job.model }}</span>
              <button class="btn btn--ghost btn--sm btn--icon none" title="Check now" aria-label="Check this run now"
                      :disabled="runs.busy" @click="pollNow">
                <app-icon name="refresh" :size="12" :spin="runs.busy"/>
              </button>
            </div>
            <div class="bar"><div class="bar__fill"
                 :style="{ width: (job.pages.total ? ((job.pages.written + job.pages.failed + job.pages.skipped) / job.pages.total * 100) : 0) + '%' }"></div></div>
            <p class="t-2xs dim nums">{{ runProgress(job) }}</p>
            <p v-if="job.error" class="t-2xs c-warning">{{ job.error }}</p>
            <button class="btn btn--ghost btn--sm" :disabled="runs.busy" @click="cancelRun(job.id)">
              <app-icon name="x" :size="12"/> Stop this run
            </button>
          </div>

          <div v-for="job in doneRuns" :key="job.id" class="row gap-2 t-2xs dim">
            <span class="badge" :class="runTone(job)">{{ job.status }}</span>
            <span class="grow truncate">{{ runProgress(job) }}</span>
            <button class="btn btn--ghost btn--sm btn--icon none" title="Remove this record" aria-label="Remove this run's record"
                    @click="forgetRun(job.id)"><app-icon name="x" :size="11"/></button>
          </div>
        </div>
      </aside>

      <!-- ============================================== editor ========== -->
      <section class="pane">
        <!-- page editor -->
        <template v-if="selection.type === 'page' && selectedPage">
          <div class="pane__head">
            <button class="btn btn--ghost btn--sm btn--icon none outline-toggle" title="Show the outline" aria-label="Show the outline"
                    @click="outlineOpen = true"><app-icon name="menu" :size="15"/></button>

            <input v-model="draft.title" class="grow" style="max-width:520px" placeholder="Page title" aria-label="Page title"
                   dir="auto" :disabled="!loaded">
            <span v-if="dirty" class="badge badge--warning none">unsaved</span>
            <span v-if="loadingPage" class="badge none">loading…</span>

            <div class="row gap-2 push none">
              <div class="btn-group hide-sm" role="radiogroup" aria-label="How the page is shown">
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
              <button class="btn btn--success btn--sm" :disabled="!dirty || savingPage" @click="savePage()"
                      title="Ctrl+S">
                <app-icon name="save" :size="13"/> Save
              </button>
              <button class="btn btn--ghost btn--sm btn--icon drawer-toggle" title="Show the inspector" aria-label="Show the inspector"
                      @click="inspectorOpen = true"><app-icon name="panel-right" :size="15"/></button>
            </div>
          </div>

          <div v-if="selectedPage.error" class="pane__head" style="background:var(--danger-soft);border:0" role="alert">
            <app-icon name="alert-circle" :size="14" class="c-danger none"/>
            <span class="t-xs c-danger grow" style="overflow-wrap:anywhere">{{ selectedPage.error }}</span>
          </div>

          <div v-if="loadError" class="pane__body">
            <empty-state icon="alert-circle" title="This page could not be fetched" :hint="loadError">
              <button class="btn" @click="attempt(() => loadPage(selection.id), 'Load page')">
                <app-icon name="refresh" :size="14"/> Try again
              </button>
            </empty-state>
          </div>
          <div v-else class="split" :class="{ 'split--both': viewMode === 'split' }">
            <div v-if="viewMode !== 'preview'" class="split__half"
                 @pointerdown="claim('editor')" @wheel.passive="claim('editor')"
                 @focusin="claim('editor')" @keydown="claim('editor')">
              <markdown-editor ref="editor" v-model="draft.content" :reset-key="editorKey" :readonly="!loaded"
                               placeholder="Nothing written yet. Type the page here, or open the context tab on the right and press Write this page."
                               @scroll="fromEditor"/>
            </div>
            <div v-if="viewMode !== 'edit'" class="split__half"
                 @pointerdown="claim('preview')" @wheel.passive="claim('preview')">
              <!-- Keyed on the page for the same reason the editor is: a new
                   page must start at the top, not wherever the last one was. -->
              <markdown-preview ref="previewPane" :key="editorKey" :source="draft.content"
                                @scroll="fromPreview" @rendered="realign"/>
            </div>
          </div>

          <div class="pane__foot row wrap gap-3 t-2xs dim">
            <span class="nums">{{ compactNumber(wordCount) }} words</span>
            <span v-if="selectedPage.link_markers" class="nums">
              <app-icon name="link" :size="11"/> {{ plural(selectedPage.link_markers, 'cross reference') }}
            </span>
            <span v-if="selectedPage.pushed" class="push">
              <a v-if="selectedPage.bs_url" :href="selectedPage.bs_url" target="_blank" rel="noopener">
                open in BookStack <app-icon name="external" :size="10"/>
              </a>
              <span v-else>published</span>
            </span>
          </div>
        </template>

        <!-- chapter editor -->
        <template v-else-if="selection.type === 'chapter' && selectedChapter">
          <div class="pane__head">
            <button class="btn btn--ghost btn--sm btn--icon none outline-toggle" title="Show the outline" aria-label="Show the outline"
                    @click="outlineOpen = true"><app-icon name="menu" :size="15"/></button>
            <span class="tile tile--sm tile--accent none"><app-icon name="sitemap" :size="14"/></span>
            <span class="eyebrow grow">Chapter {{ selectedChapter.idx + 1 }}</span>
            <span v-if="chapterDirty" class="badge badge--warning">unsaved</span>
            <button class="btn btn--success btn--sm" :disabled="!chapterDirty || busy" @click="saveChapterEdits">
              <app-icon name="save" :size="13"/> Save
            </button>
            <button class="btn btn--sm" :disabled="busy || chapterDirty" @click="typesetChapter"
                    title="Set the punctuation of this chapter and its pages the way the course language does">
              <app-icon name="quote" :size="13"/> Punctuation
            </button>
            <button class="btn btn--sm" :disabled="busy || pushing || chapterDirty" @click="pushChapter"
                    :title="chapterDirty ? 'Save your changes first' : 'Publish this chapter and its pages to BookStack'">
              <app-icon name="upload" :size="13"/> Publish chapter
            </button>
            <button class="btn btn--ghost btn--sm btn--icon drawer-toggle" title="Show the inspector" aria-label="Show the inspector"
                    @click="inspectorOpen = true"><app-icon name="panel-right" :size="15"/></button>
          </div>

          <div class="pane__body view-pad container-narrow col gap-4">
            <div class="form-row">
              <label for="chapter-title" class="row gap-2"><app-icon name="pencil" :size="13"/> Chapter title</label>
              <input id="chapter-title" v-model="chapterDraft.title" dir="auto">
              <p class="hint">Renaming rewrites the outline. Page content stays attached to its own title.</p>
            </div>
            <div class="form-row">
              <label for="chapter-goal" class="row gap-2"><app-icon name="target" :size="13"/> Chapter goal</label>
              <textarea id="chapter-goal" v-model="chapterDraft.description" rows="4" dir="auto"></textarea>
              <p class="hint">Sent to the AI with every page of this chapter, and published as the chapter description.</p>
            </div>

            <div class="card">
              <div class="card__head">
                <span class="tile tile--sm none"><app-icon name="file-text" :size="14"/></span>
                <span class="card__title grow">Pages</span>
                <span class="badge">{{ selectedChapter.pages.length }}</span></div>
              <div class="card__body col" style="gap:2px">
                <button v-for="page in selectedChapter.pages" :key="page.id" class="tree__page"
                        @click="selectPage(page)">
                  <span class="dot" :class="pageDotClass(page)"></span>
                  <span class="tree__page-idx">{{ page.idx + 1 }}</span>
                  <span class="truncate grow">{{ page.title }}</span>
                  <span class="t-2xs faint nums">{{ compactNumber(page.word_count) }}w</span>
                </button>
              </div>
            </div>
          </div>
        </template>

        <!-- Nothing selected. This branch owns the only way back to the outline
             below 1024px, where the outline is a drawer rather than a column:
             without a head of its own it used to be a dead end, and with it the
             page list, the filter and the generation controls were all out of
             reach on a phone. -->
        <template v-else>
          <div class="pane__head">
            <button class="btn btn--ghost btn--sm btn--icon none outline-toggle" title="Show the outline" aria-label="Show the outline"
                    @click="outlineOpen = true"><app-icon name="menu" :size="15"/></button>
            <span class="eyebrow grow">Content</span>
          </div>

          <div class="pane__body">
            <empty-state v-if="allPages.length" icon="file-text" title="Nothing selected"
                         hint="Pick a page or a chapter in the outline to edit it, give it context, or have it written.">
              <button class="btn outline-toggle" @click="outlineOpen = true">
                <app-icon name="menu" :size="14"/> Open the outline
              </button>
            </empty-state>

            <!-- A course with no pages at all has nothing to pick, so pointing
                 at the outline would be pointing at an empty list. -->
            <empty-state v-else icon="sitemap" title="This course has no pages yet"
                         hint="The outline decides which pages exist. Write one on the Structure tab, or have CourseForge design it, then come back here to fill the pages in.">
              <div class="row wrap gap-2" style="justify-content:center">
                <button class="btn btn--primary" @click="state.projectTab = 'structure'">
                  <app-icon name="sitemap" :size="14"/> Go to Structure
                </button>
                <button class="btn outline-toggle" @click="outlineOpen = true">
                  <app-icon name="menu" :size="14"/> Open the outline
                </button>
              </div>
            </empty-state>
          </div>
        </template>
      </section>

      <!-- ============================================== inspector ======= -->
      <aside class="pane pane--right" :class="{ 'is-open': inspectorOpen }">
        <div class="pane__head">
          <div class="btn-group grow" role="tablist" aria-label="Inspector">
            <button v-for="tab in [['details','list-check'],['tags','tag'],['context','pen']]" :key="tab[0]"
                    role="tab" :aria-selected="inspectorTab === tab[0]"
                    :class="{ 'is-active': inspectorTab === tab[0] }" @click="inspectorTab = tab[0]"
                    style="flex:1"><app-icon :name="tab[1]" :size="12"/>{{ tab[0] }}</button>
          </div>
          <button class="btn btn--ghost btn--sm btn--icon none drawer-toggle" title="Close" aria-label="Close the inspector"
                  @click="inspectorOpen = false"><app-icon name="x" :size="14"/></button>
        </div>

        <div class="pane__body view-pad">
          <template v-if="detailEntity">
            <!-- details -->
            <div v-if="inspectorTab === 'details'">
              <p class="hint mb-3">
                Applies to
                <strong v-if="detailTarget === 'page'">this page only</strong>
                <strong v-else>this chapter and all its pages</strong>.
              </p>
              <detail-editor :level="detailTarget" :details="detailEntity.details" :busy="busy"
                             columns="one" @change="onDetailChange"/>
            </div>

            <!-- tags -->
            <div v-else-if="inspectorTab === 'tags'" class="col gap-6">
              <tag-picker v-if="selection.type === 'page'" label="Page tags"
                          :tags="selectedPage.tags" :inherited="inheritedTags(selectedPage)"
                          :can-inherit="false" :busy="busy"
                          @add="tagAdd('page', selectedPage.id, $event)"
                          @remove="tagRemove('page', selectedPage.id, $event)"
                          @toggle="tagToggle('page', selectedPage.id, $event)"/>

              <tag-picker v-if="selectedChapter"
                          :label="'Chapter tags — ' + selectedChapter.title"
                          :tags="selectedChapter.tags" :inherited="inheritedTags(selectedChapter)" :busy="busy"
                          @add="tagAdd('chapter', selectedChapter.id, $event)"
                          @remove="tagRemove('chapter', selectedChapter.id, $event)"
                          @inherit="tagInherit('chapter', selectedChapter.id, $event)"
                          @toggle="tagToggle('chapter', selectedChapter.id, $event)"/>

              <tag-picker label="Course tags" :tags="project.tags" :inherited="[]" :busy="busy"
                          @add="tagAdd('course', null, $event)"
                          @remove="tagRemove('course', null, $event)"
                          @inherit="tagInherit('course', null, $event)"
                          @toggle="tagToggle('course', null, $event)"/>
            </div>

            <!-- context and regeneration -->
            <div v-else class="col gap-5">
              <template v-if="selection.type === 'page'">
                <div class="form-row">
                  <label for="page-scope" class="row gap-2"><app-icon name="target" :size="13"/> What this page alone teaches</label>
                  <input id="page-scope" v-model="draft.scope" type="text" dir="auto" :disabled="!loaded"
                         placeholder="Concepts this page owns, separated by semicolons">
                  <p class="hint">
                    The page's scope, the line under its title in the outline. Every page is written knowing every other
                    page's scope, so it leaves those concepts to their pages. Saved with the page.
                  </p>
                </div>

                <div class="form-row">
                  <label for="page-context" class="row gap-2"><app-icon name="pen" :size="13"/> Extra context for this page</label>
                  <textarea id="page-context" v-model="draft.extra_context" rows="6" class="mono" spellcheck="false" dir="auto" :disabled="!loaded"
                            placeholder="Facts, snippets or requirements the AI must respect on this page."></textarea>
                  <p class="hint">Outranks the model's own assumptions. Saved with the page.</p>
                </div>

                <div class="form-row">
                  <label for="page-feedback" class="row gap-2"><app-icon name="sparkles" :size="13"/> Feedback for a rewrite</label>
                  <textarea id="page-feedback" v-model="pageFeedback" rows="4" dir="auto"
                            placeholder="More examples, shorter intro, focus on PhpStorm…"></textarea>
                  <button class="btn btn--primary btn--block mt-2" :disabled="gen.running || regenerating || !loaded || textDirty"
                          :title="textDirty ? 'Save your changes first: a rewrite replaces the text' : ''"
                          @click="regeneratePage">
                    <app-icon :name="regenerating ? 'refresh' : 'sparkles'" :size="14" :spin="regenerating"/>
                    {{ regenerating ? 'Writing…' : (selectedPage.has_content ? 'Rewrite this page' : 'Write this page') }}
                  </button>
                  <p v-if="textDirty" class="hint c-warning">You have changed this page. Save it first, or the rewrite would replace what you wrote.</p>
                  <p v-else class="hint">Leaving the box empty writes the page from scratch.</p>
                </div>

                <div class="divider"></div>

                <div class="col gap-2">
                  <span class="eyebrow row gap-2"><app-icon name="check-circle" :size="12"/> Check</span>
                  <button class="btn btn--block" :disabled="gen.running || checking || dirty || !selectedPage.has_content"
                          @click="checkPage">
                    <app-icon :name="checking ? 'refresh' : 'check-circle'" :size="14" :spin="checking"/>
                    {{ checking ? 'Checking…' : 'Check this page' }}
                  </button>
                  <p class="hint">
                    One request on the page model. It corrects what contradicts the researched facts and shortens
                    what repeats an earlier page. Everything else stays word for word.
                  </p>
                  <div v-if="review" class="col gap-2">
                    <p class="t-sm">
                      Checked {{ relativeTime(review.at) }}:
                      {{ review.changes.length ? plural(review.changes.length, 'passage') + ' corrected.' : 'nothing had to change.' }}
                    </p>
                    <details v-for="(change, index) in review.changes" :key="index" class="review-change">
                      <summary>{{ change.why }}</summary>
                      <p class="review-change__before">{{ change.before }}</p>
                      <p class="review-change__after">{{ change.after || '(taken out)' }}</p>
                    </details>
                  </div>
                </div>

                <div class="divider"></div>

                <div class="col gap-2">
                  <span class="eyebrow row gap-2"><app-icon name="quote" :size="12"/> Punctuation</span>
                  <button class="btn btn--block" :disabled="busy || dirty || !selectedPage.has_content"
                          @click="typesetPage">
                    <app-icon name="quote" :size="14"/> Correct this page
                  </button>
                  <p class="hint">
                    Quotation marks, apostrophes, ellipses, dashes and spacing, set the way the course
                    language sets them. Code, links and formulas are never touched, and running it twice
                    changes nothing.
                  </p>
                </div>

                <div class="divider"></div>

                <div class="col gap-2">
                  <span class="eyebrow row gap-2"><app-icon name="upload" :size="12"/> Publish</span>
                  <button class="btn btn--block" :disabled="!selectedPage.has_content || pushing || dirty" @click="pushPage"
                          :title="dirty ? 'Save your changes first' : ''">
                    <app-icon name="upload" :size="14"/> Publish just this page
                  </button>
                  <p class="hint">
                    Cross references are turned into real links during a full publish, once every target has a URL.
                  </p>
                </div>
              </template>

              <empty-state v-else icon="info" title="Chapter selected"
                           hint="Extra context and rewrites are page-level. Pick a page to use them."/>
            </div>
          </template>

          <empty-state v-else icon="list-check" title="Nothing selected"
                       hint="Details, tags and context appear once you pick a page or a chapter."/>
        </div>
      </aside>
    </div>

    <app-modal v-if="confirmDiscard" title="Discard unsaved changes?" icon="alert" @close="confirmDiscard = null">
      <p class="t-sm">The current page has edits that were never saved.</p>
      <template #footer>
        <button class="btn" @click="confirmDiscard = null">Keep editing</button>
        <button class="btn btn--danger" @click="discardAndGo">Discard and switch</button>
      </template>
    </app-modal>

    <app-modal v-if="conflict" title="There are two versions of this page now" icon="alert" @close="conflict = false">
      <p class="t-sm">
        While you were changing it, the page was written again - by the AI, a connected client or in another
        tab. What you typed is still in the editor, and the other version is stored. Neither has been lost.
      </p>
      <p class="hint mt-2">
        To combine the two, go on editing, copy your text, and load the other version.
      </p>
      <template #footer>
        <button class="btn" @click="conflict = false">Go on editing</button>
        <button class="btn" @click="takeTheirs">Load the other version</button>
        <button class="btn btn--danger" @click="keepMine">Save mine over it</button>
      </template>
    </app-modal>

    <app-modal v-if="estimate" title="What this will use" icon="activity" @close="estimate = null">
      <p class="t-sm">
        <strong>{{ plural(estimate.pages, 'page') }}</strong> with <strong>{{ estimate.model }}</strong>:
        about <strong>{{ compactNumber(estimate.tokens.output) }}</strong> tokens written
        and <strong>{{ compactNumber(estimate.tokens.input) }}</strong> read.
        <template v-if="estimate.batched">Through the batch queue, at about half the price.</template>
      </p>
      <ul v-if="estimate.extras.lines.length" class="col gap-2 t-sm mt-3" style="padding-left:18px">
        <li v-for="line in estimate.extras.lines" :key="line">{{ line }}</li>
      </ul>
      <p class="hint mt-3">
        Measured on the real instructions, not a quotation. CourseForge does not know what your account pays: multiply
        the tokens by the prices of your provider. <a :href="docs('costs')" target="_blank" rel="noopener noreferrer">Examples in dollars</a>
      </p>
      <template #footer>
        <button class="btn btn--primary" @click="estimate = null">Close</button>
      </template>
    </app-modal>

    <app-modal v-if="confirmBackground" title="Nothing is collecting background runs" icon="alert"
               @close="confirmBackground = null">
      <p class="t-sm">{{ cronProblem() }}</p>
      <p class="hint mt-2">
        A background run is written down here and picked up by the scheduler, so this one would be queued
        and then wait. Writing the pages in this tab needs no scheduler at all — it keeps the tab busy
        until they are done.
      </p>
      <template #footer>
        <button class="btn" @click="confirmBackground = null">Cancel</button>
        <button class="btn" @click="backgroundAnyway">Queue it anyway</button>
        <button class="btn btn--primary" @click="writeHereInstead">Write them here instead</button>
      </template>
    </app-modal>

    <app-modal v-if="confirmRegenerateAll" title="Rewrite every page?" icon="alert"
               @close="confirmRegenerateAll = null">
      <p class="t-sm">
        All {{ confirmRegenerateAll.count }} pages will be written again and their current content replaced.
      </p>
      <template #footer>
        <button class="btn" @click="confirmRegenerateAll = null">Cancel</button>
        <button class="btn btn--danger"
                @click="confirmRegenerateAll.go(); confirmRegenerateAll = null">
          Rewrite everything
        </button>
      </template>
    </app-modal>`,
};

export default ContentTab;
