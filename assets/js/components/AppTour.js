/**
 * The overlay that shows the tour: a spotlight on one thing, a card beside it.
 *
 * For every step it goes to the screen the step names, waits for the thing the
 * step points at to be on screen, scrolls it into view, and cuts a hole in a
 * dimmed layer around it. The card sits below the hole where there is room,
 * above it where there is not, beside it as a last resort, and points at the
 * hole from whichever side it ended up on. Everything is measured again
 * whenever the window moves, so a screen that finishes loading under the
 * spotlight is caught up with.
 *
 * Three shapes of card:
 *   - the welcome and the last step are a larger card in the middle of the
 *     window, with the facts about the tour and how to move through it;
 *   - every other step is a compact card with its chapter, the step count and
 *     a progress track of one segment per chapter, each a place to jump to;
 *   - on a narrow window the compact card docks to the bottom edge as a sheet,
 *     because there is no "beside" on a phone.
 *
 * Finishing is the same as skipping as far as the server is concerned: both
 * record that the account has been shown round, so the tour does not start by
 * itself again. The last step used to call nextStep(), which only closed the
 * overlay - an account that read every step was shown the whole tour again at
 * its next sign-in, while one that skipped it was not.
 */
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue';
import { state, isAdmin, go, openProject } from '@/core/store.js';
import { post } from '@/core/api.js';
import { attempt, toast } from '@/core/toast.js';
import {
  tour, currentStep, stepCount, stopTour, nextStep, prevStep, goToStep, tourChapters, currentChapter,
} from '@/core/tour.js';
import AppIcon from '@/components/AppIcon.js';
import { focusableIn } from '@/components/AppModal.js';

const PAD = 8;       // the spotlight's margin around the thing it lights
const GAP = 18;      // between the spotlight and the card, room for the pointer
const MARGIN = 12;   // the card never comes closer than this to the window edge
const SHEET = 640;   // at or below this width the card docks to the bottom
const ARROW = 26;    // the pointer keeps this far from the card's corners

export const AppTour = {
  name: 'AppTour',
  components: { AppIcon },
  setup() {
    const spot = ref(null);        // {top,left,width,height} or null for "nothing to light"
    // Starts in the middle of the window, where the first step is drawn, so the
    // card is never seen at the corner before it has been measured.
    const card = ref({
      top: Math.max(MARGIN, (window.innerHeight - 420) / 2),
      left: Math.max(MARGIN, (window.innerWidth - 500) / 2),
      centered: true, sheet: false, side: null, arrow: 0,
    });
    const cardEl = ref(null);
    const nextEl = ref(null);
    const settling = ref(false);
    const missing = ref(false);
    const direction = ref('next');
    let element = null;
    let ticker = null;
    let generation = 0;

    const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true;

    /** Below this width the sidebar is a drawer, closed unless something opens it (layout.css). */
    const drawer = () => window.matchMedia?.('(max-width: 1023px)').matches === true;

    /**
     * Whether the thing a step points at can actually be seen. An element in a
     * closed drawer, or one with no size, is in the document and nowhere on
     * screen: lighting it drew a ring around a corner of the window and put the
     * card beside nothing.
     */
    const onScreen = (el) => {
      const r = el.getBoundingClientRect();
      return r.width > 0 && r.height > 0
        && r.right > 0 && r.bottom > 0 && r.left < window.innerWidth && r.top < window.innerHeight;
    };

    /* ------------------------------------------------------------ placing */

    const place = () => {
      const c = cardEl.value;
      const vw = window.innerWidth;
      const vh = window.innerHeight;
      const cw = c ? c.offsetWidth : 384;
      const ch = c ? c.offsetHeight : 260;

      if (!element || !element.isConnected || !onScreen(element)) {
        if (element && !settling.value) missing.value = true;
        spot.value = null;
        card.value = {
          top: Math.max(MARGIN, (vh - ch) / 2),
          left: Math.max(MARGIN, (vw - cw) / 2),
          centered: true, sheet: false, side: null, arrow: 0,
        };
        return;
      }

      const r = element.getBoundingClientRect();
      const s = {
        top: Math.max(0, r.top - PAD),
        left: Math.max(0, r.left - PAD),
        width: Math.min(vw, r.width + PAD * 2),
        height: Math.min(vh, r.height + PAD * 2),
      };
      spot.value = s;

      if (vw <= SHEET) {
        card.value = { top: 0, left: 0, centered: false, sheet: true, side: null, arrow: 0 };
        return;
      }

      const clampLeft = (x) => Math.min(Math.max(MARGIN, x), Math.max(MARGIN, vw - cw - MARGIN));
      const clampTop = (y) => Math.min(Math.max(MARGIN, y), Math.max(MARGIN, vh - ch - MARGIN));
      const midX = s.left + s.width / 2;
      const midY = s.top + s.height / 2;

      let top;
      let left;
      let side = null;
      if (s.top + s.height + GAP + ch <= vh - MARGIN) {
        top = s.top + s.height + GAP;
        left = clampLeft(midX - cw / 2);
        side = 'below';
      } else if (s.top - GAP - ch >= MARGIN) {
        top = s.top - GAP - ch;
        left = clampLeft(midX - cw / 2);
        side = 'above';
      } else if (s.left + s.width + GAP + cw <= vw - MARGIN) {
        top = clampTop(midY - ch / 2);
        left = s.left + s.width + GAP;
        side = 'right';
      } else if (s.left - GAP - cw >= MARGIN) {
        top = clampTop(midY - ch / 2);
        left = s.left - GAP - cw;
        side = 'left';
      } else {
        // No side has room for the whole card - a large panel on a laptop
        // screen. Of the four sides, pushed back inside the window, it takes
        // the one where it covers least of what it is talking about. Centred
        // at the bottom, as it used to be, it sat on the very button a step
        // was pointing out. It overlaps, so it has no pointer.
        const covered = (c) => Math.max(0, Math.min(c.left + cw, s.left + s.width) - Math.max(c.left, s.left))
          * Math.max(0, Math.min(c.top + ch, s.top + s.height) - Math.max(c.top, s.top));
        const best = [
          { top: clampTop(midY - ch / 2), left: clampLeft(s.left + s.width + GAP) },
          { top: clampTop(midY - ch / 2), left: clampLeft(s.left - GAP - cw) },
          { top: clampTop(s.top + s.height + GAP), left: clampLeft(midX - cw / 2) },
          { top: clampTop(s.top - GAP - ch), left: clampLeft(midX - cw / 2) },
        ].reduce((a, b) => (covered(b) < covered(a) ? b : a));
        top = best.top;
        left = best.left;
      }

      // Where along its edge the pointer sits: opposite the middle of the
      // spotlight, kept clear of the rounded corners. When the middle of the
      // spotlight is not opposite the card at all the pointer would point at
      // nothing, so it is left off.
      let arrow = 0;
      if (side === 'below' || side === 'above') {
        arrow = midX - left;
        if (arrow < ARROW / 2 || arrow > cw - ARROW / 2) side = null;
        arrow = Math.min(Math.max(ARROW, arrow), cw - ARROW);
      } else if (side === 'right' || side === 'left') {
        arrow = midY - top;
        if (arrow < ARROW / 2 || arrow > ch - ARROW / 2) side = null;
        arrow = Math.min(Math.max(ARROW, arrow), ch - ARROW);
      }

      card.value = { top, left, centered: false, sheet: false, side, arrow };
    };

    /**
     * Waits for the step's target to appear, for a little while. A step with
     * no target has nothing to wait for: it used to sit out the whole four
     * seconds here, with the card drawn at the corner of the window until then.
     */
    const waitFor = (selector, ms) => new Promise((resolve) => {
      if (!selector) {
        resolve(null);
        return;
      }
      const started = Date.now();
      const look = () => {
        const found = selector ? document.querySelector(selector) : null;
        if (found) return resolve(found);
        if (Date.now() - started > ms) return resolve(null);
        setTimeout(look, 100);
      };
      look();
    });

    const show = async (step) => {
      const mine = ++generation;
      settling.value = true;
      missing.value = false;
      element = null;
      spot.value = null;

      // Stand on the right screen first.
      if (step.view === 'project') {
        const first = state.projects[0];
        if (first) {
          if (!state.project || state.view !== 'project') {
            await attempt(() => openProject(first.id), 'Open the course');
          }
          if (step.tab) state.projectTab = step.tab;
        }
      } else if (step.view && state.view !== step.view) {
        go(step.view);
      }
      // A step about the sidebar opens the drawer on a narrow window, and every
      // other step closes it again. Set after go(), which closes it.
      state.sidebarOpen = Boolean(step.sidebar) && drawer();
      if (mine !== generation) return;

      await nextTick();
      const found = await waitFor(step.target, 4000);
      if (mine !== generation) return;

      element = found;
      if (found) {
        found.scrollIntoView({ block: 'center', inline: 'nearest', behavior: reduced() ? 'auto' : 'smooth' });
        await new Promise((r) => setTimeout(r, reduced() ? 50 : 380));
        if (mine !== generation) return;
      }
      missing.value = Boolean(step.target) && !(found && onScreen(found));
      await nextTick();
      place();
      settling.value = false;
      (nextEl.value ?? cardEl.value)?.focus?.({ preventScroll: true });
    };

    watch(currentStep, (step) => {
      if (tour.active && step) show(step);
    }, { immediate: true });

    // The drawer the tour opened is not left standing open behind it.
    watch(() => tour.active, (active) => {
      if (!active && drawer()) state.sidebarOpen = false;
    });

    watch(() => tour.index, (now, before) => {
      direction.value = before !== undefined && now < before ? 'back' : 'next';
    });

    /* A move the store holds up - unsaved edits, a generation still running -
       raises a question in a dialog that sits under this overlay. The tour
       does not start over either (startTour refuses), but should one ever
       appear, the dialog wins: the tour steps aside rather than leave the
       person facing a question nothing on screen can answer. */
    watch(() => Boolean(state.leaving), (asking) => {
      if (asking && tour.active) {
        stopTour();
        toast.info('The tour stopped so you can answer the question about unsaved work. Open it again from the sidebar.');
      }
    });

    /* ------------------------------------------------------------ events */

    /* The tour covers the page, so the keyboard stays on its card. Tab used to
       walk on into the page behind it, where Enter pressed whatever it had
       reached. */
    const keepInside = (event) => {
      const stops = cardEl.value ? focusableIn(cardEl.value) : [];
      const at = stops.indexOf(document.activeElement);
      const edge = event.shiftKey ? 0 : stops.length - 1;
      if (at > -1 && at !== edge) return;
      event.preventDefault();
      (event.shiftKey ? stops.at(-1) : stops[0])?.focus();
    };

    const onKey = (event) => {
      if (!tour.active) return;
      if (event.key === 'Tab') keepInside(event);
      else if (event.key === 'Escape') { event.preventDefault(); finish(); }
      else if (event.key === 'ArrowRight' || event.key === 'Enter') {
        // Enter on a focused button already presses it; acting on it here too
        // would move two steps at once.
        if (event.key === 'Enter' && cardEl.value?.contains(event.target) && event.target.closest('button')) return;
        event.preventDefault();
        forward();
      } else if (event.key === 'ArrowLeft') { event.preventDefault(); prevStep(); }
    };
    const onMove = () => { if (tour.active && !settling.value) place(); };

    onMounted(() => {
      document.addEventListener('keydown', onKey);
      window.addEventListener('resize', onMove);
      window.addEventListener('scroll', onMove, true);
      ticker = setInterval(onMove, 400);
    });
    onBeforeUnmount(() => {
      document.removeEventListener('keydown', onKey);
      window.removeEventListener('resize', onMove);
      window.removeEventListener('scroll', onMove, true);
      clearInterval(ticker);
    });

    /** Ends the tour, and tells the server it has been seen so it stops starting by itself. */
    const finish = () => {
      stopTour();
      if (state.user && !state.user.tour_seen) {
        attempt(async () => {
          const data = await post('account/tour', {});
          if (data.user) state.user = data.user;
        }, 'Tour');
      }
    };

    const last = computed(() => tour.index >= stepCount.value - 1);
    const forward = () => (last.value ? finish() : nextStep());

    /* ------------------------------------------------------------ drawing */

    const hero = computed(() => ['welcome', 'finish'].includes(currentStep.value?.id));
    const welcome = computed(() => currentStep.value?.id === 'welcome');
    const minutes = computed(() => (tour.kind === 'admin' ? 'about five minutes' : 'a few minutes'));
    const chapterCount = computed(() => tourChapters.value.filter((c) => c.key !== 'welcome' && c.key !== 'finish').length);

    /** How full one chapter's segment is: done, under way, or not reached. */
    const fill = (chapter) => {
      const i = tour.index;
      if (i >= chapter.start + chapter.count) return 100;
      if (i < chapter.start) return 0;
      return Math.round(((i - chapter.start + 1) / chapter.count) * 100);
    };

    const spotStyle = computed(() => (spot.value
      ? { top: `${spot.value.top}px`, left: `${spot.value.left}px`, width: `${spot.value.width}px`, height: `${spot.value.height}px` }
      : null));
    const cardStyle = computed(() => (card.value.sheet
      ? {}
      : { top: `${card.value.top}px`, left: `${card.value.left}px`, '--tour-arrow': `${card.value.arrow}px` }));
    const cardClass = computed(() => ({
      'tour__card--hero': hero.value,
      'tour__card--centered': card.value.centered && !hero.value,
      'tour__card--sheet': card.value.sheet && !hero.value,
    }));

    return {
      tour, currentStep, stepCount, isAdmin, spot, spotStyle, card, cardStyle, cardClass, cardEl, nextEl,
      settling, missing, last, hero, welcome, minutes, direction, chapterCount,
      chapters: tourChapters, chapter: currentChapter, fill,
      nextStep, prevStep, goToStep, finish, forward,
    };
  },
  template: `
    <div v-if="tour.active && currentStep" class="tour" role="dialog" aria-modal="true"
         aria-labelledby="tour-title" aria-describedby="tour-body">
      <div v-if="spotStyle" class="tour__spot" :style="spotStyle"></div>
      <div v-else class="tour__dim"></div>

      <div ref="cardEl" class="tour__card" :class="cardClass" :style="cardStyle"
           :data-side="card.side || null" tabindex="-1">
        <span class="tour__sr" aria-live="polite">Step {{ tour.index + 1 }} of {{ stepCount }}: {{ currentStep.title }}</span>

        <!-- The welcome and the end -->
        <template v-if="hero">
          <div class="tour__hero" aria-hidden="true">
            <span class="tour__hero-icon">
              <app-icon :name="welcome ? 'compass' : 'flag'" :size="28"/>
            </span>
          </div>
          <button class="tour__close tour__close--hero" title="Close the tour" aria-label="Close the tour" @click="finish">
            <app-icon name="x" :size="14"/>
          </button>
          <div class="tour__hero-body">
            <p class="tour__eyebrow">{{ welcome ? 'Guided tour' : 'Tour complete' }}</p>
            <h2 id="tour-title" class="tour__title tour__title--hero">{{ currentStep.title }}</h2>
            <div id="tour-body">
              <p v-for="(paragraph, i) in currentStep.body" :key="i" class="tour__text">{{ paragraph }}</p>
            </div>
            <ul v-if="welcome" class="tour__facts">
              <li><app-icon name="list-ordered" :size="13"/> {{ stepCount }} steps</li>
              <li><app-icon name="route" :size="13"/> {{ chapterCount }} chapters</li>
              <li><app-icon name="clock" :size="13"/> {{ minutes }}</li>
            </ul>
            <p v-if="welcome" class="tour__keys">
              <span class="kbd">&larr;</span><span class="kbd">&rarr;</span> to move
              <span class="tour__keys-sep" aria-hidden="true"></span>
              <span class="kbd">Esc</span> to close
            </p>
          </div>
          <div class="tour__foot tour__foot--hero">
            <button v-if="welcome" class="tour__skip" @click="finish">Not now</button>
            <button v-else class="btn btn--sm tour__back" @click="prevStep">
              <app-icon name="arrow-left" :size="12"/> Back
            </button>
            <span class="push"></span>
            <button ref="nextEl" class="btn btn--primary tour__next tour__next--hero" @click="forward">
              <template v-if="welcome">Start the tour <app-icon name="arrow-right" :size="14"/></template>
              <template v-else><app-icon name="check" :size="14"/> Finish</template>
            </button>
          </div>
        </template>

        <!-- Every step in between -->
        <template v-else>
          <header class="tour__head">
            <span class="tour__icon"><app-icon :name="chapter ? chapter.icon : 'compass'" :size="16"/></span>
            <span class="tour__meta">
              <span class="tour__chapter">{{ chapter ? chapter.label : 'Guided tour' }}</span>
              <span class="tour__count">Step {{ tour.index + 1 }} of {{ stepCount }}</span>
            </span>
            <button class="tour__close" title="Close the tour" aria-label="Close the tour" @click="finish">
              <app-icon name="x" :size="14"/>
            </button>
          </header>

          <transition :name="'tour-swap-' + direction" mode="out-in">
            <div :key="currentStep.id" class="tour__content">
              <h2 id="tour-title" class="tour__title">{{ currentStep.title }}</h2>
              <div id="tour-body">
                <p v-for="(paragraph, i) in currentStep.body" :key="i" class="tour__text">{{ paragraph }}</p>
              </div>
              <p v-if="missing && !settling" class="tour__note">
                <app-icon name="info" :size="13"/>
                <span>This part of the screen is not on show right now, so the tour is describing it from here.</span>
              </p>
            </div>
          </transition>

          <nav class="tour__progress" aria-label="Chapters of the tour">
            <button v-for="c in chapters" :key="c.key" type="button" class="tour__seg"
                    :class="{ 'is-current': chapter && chapter.key === c.key }"
                    :style="{ flexGrow: c.count }"
                    :title="c.label" :aria-label="'Go to ' + c.label"
                    :aria-current="chapter && chapter.key === c.key ? 'step' : null"
                    @click="goToStep(c.start)">
              <span class="tour__seg-fill" :style="{ width: fill(c) + '%' }"></span>
            </button>
          </nav>

          <footer class="tour__foot">
            <button class="tour__skip" @click="finish">Skip tour</button>
            <span class="push"></span>
            <button class="btn btn--sm tour__back" :disabled="tour.index === 0" @click="prevStep">
              <app-icon name="arrow-left" :size="12"/> Back
            </button>
            <button ref="nextEl" class="btn btn--primary btn--sm tour__next" @click="forward">
              {{ last ? 'Finish' : 'Next' }} <app-icon :name="last ? 'check' : 'arrow-right'" :size="12"/>
            </button>
          </footer>
        </template>
      </div>
    </div>`,
};

export default AppTour;
