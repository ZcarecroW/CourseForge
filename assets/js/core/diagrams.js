/**
 * Mermaid diagrams for the preview.
 *
 * The AI is told to draw flows, state machines and timelines as ```mermaid
 * blocks (see the "Mermaid diagrams" content detail), and BookStack renders
 * them once published. This module renders the same blocks while the page is
 * still being written, so a broken diagram is caught here rather than after a
 * publish.
 *
 * Mermaid is vendored as its ES build, with every chunk beside it, and loaded
 * with an import on the first diagram. The single-file build it replaced was
 * 3.5 MB in Mermaid 11 and is 5.5 MB in 12, which inlines the ELK layout engine
 * whether a diagram asks for it or not; the ES build fetches the 700 KB core
 * and then only the chunks the diagram on screen needs - a flowchart is about
 * another 160 KB. The chunks come from this installation, not from a CDN, and
 * their names carry a content hash, so the year-long immutable caching on the
 * vendor directory stays true without a version stamp on each of them.
 *
 * Rendering is not incremental — a diagram is laid out from scratch every time
 * — so results are cached by source and theme. Retyping a line above a diagram
 * therefore does not redraw it.
 */
import DOMPurify from 'dompurify';

import { stamped } from '@/core/assets.js';

// Stamped by hand: a query string is not inherited through new URL(), and this
// file is served immutable for a year (see core/assets.js). The chunks it
// imports are named by content hash and need no stamp.
const MODULE_URL = stamped(new URL('../../vendor/mermaid/mermaid.esm.min.mjs', import.meta.url).href);
const CACHE_LIMIT = 60;

const cache = new Map();     // theme and source → sanitised SVG, or the parse error
let loading = null;
let appliedTheme = null;
let counter = 0;

function load() {
  // Every way this can fail forgets the attempt, not only the network one: a
  // rejected promise left in `loading` answered every later diagram with the
  // same stale error until the page was reloaded.
  loading ??= import(MODULE_URL).then(
    (module) => {
      if (module?.default?.render) return module.default;
      loading = null;
      throw new Error('Mermaid loaded but is not the library this preview expects.');
    },
    () => {
      loading = null;
      throw new Error('Mermaid could not be loaded.');
    },
  );
  return loading;
}

/**
 * Mermaid resolves its palette at initialise time, so a theme change means
 * re-initialising and redrawing. Both built-in themes are close enough to the
 * CourseForge surfaces that only the text and line colours need overriding.
 */
function configure(mermaid, theme) {
  if (appliedTheme === theme) return;

  // Read the palette out of the document rather than restating it: tokens.css
  // has already resolved the right value for whichever theme is stamped on
  // <html>, and nothing outside it is allowed to name a colour.
  const styles = getComputedStyle(document.documentElement);
  const token = (name) => styles.getPropertyValue(name).trim();

  mermaid.initialize({
    startOnLoad: false,
    securityLevel: 'strict',           // labels are sanitised, no click handlers
    suppressErrorRendering: true,      // a failed parse must not inject its own SVG
    // Mermaid 12 changed its defaults to the ELK layout and the "neo" look,
    // and gave flowchart nodes a 120 px minimum width and labels a 120 px
    // wrapping width - which together doubled the size of a small flowchart,
    // so the preview shrank it to fit and its text to half size. All four are
    // pinned to the 11.x values, measured to give the same geometry, and
    // BookStackDev sets the same ones: a published book does not change its
    // diagrams because a library moved, and the ELK chunk (1.6 MB, about
    // 520 KB gzipped) is fetched only by a diagram that asks for `layout: elk`
    // in its own front matter.
    layout: 'dagre',
    look: 'classic',
    flowchart: { minNodeWidth: 0, wrappingWidth: 200 },
    // A global layout wins over a diagram type's own default, so the pin above
    // also laid mindmaps out with dagre instead of cose-bilkent and turned a
    // swimlane diagram into plain boxes without its lanes. Those two get their
    // own layout back; everything else keeps the 11.x geometry.
    mindmap: { layout: 'cose-bilkent' },
    swimlane: { layout: 'swimlane' },
    theme: theme === 'light' ? 'default' : 'dark',
    fontFamily: token('--font'),
    themeVariables: {
      background: 'transparent',
      primaryTextColor: token('--text'),
      lineColor: token('--text-dim'),
    },
  });
  appliedTheme = theme;
}

/**
 * SVG for one diagram. Throws with Mermaid's own message when the source does
 * not parse, which is what the preview shows the author.
 */
export async function renderDiagram(source, theme) {
  const key = `${theme}\n${source}`;
  const hit = cache.get(key);
  if (hit) {
    if (hit.error) throw new Error(hit.error);
    return hit.svg;
  }

  const mermaid = await load();
  configure(mermaid, theme);

  const remember = (entry) => {
    if (cache.size >= CACHE_LIMIT) cache.delete(cache.keys().next().value);
    cache.set(key, entry);
    return entry;
  };

  let svg;
  try {
    counter += 1;
    ({ svg } = await mermaid.render(`cf-diagram-${counter}`, source));
  } catch (error) {
    // A half-written diagram fails on nearly every keystroke, so failures are
    // remembered too; otherwise Mermaid would re-parse the same broken source
    // on every render.
    throw new Error(remember({ error: reason(error) }).error);
  }

  // Mermaid sanitises the labels it puts into the SVG; this is the second pass,
  // because the source is AI-written text that reaches the DOM as markup.
  //
  // Mermaid writes node labels as real HTML inside <foreignObject>, which is
  // how it wraps and styles them — and exactly what BookStack will show. Both
  // have to be allowed through by name: DOMPurify drops the tag by default, and
  // treats the HTML inside it as a namespace escape unless foreignObject is
  // named as an integration point. What is inside is still sanitised as HTML,
  // so an `onerror`, a `javascript:` href or a <script> does not survive.
  return remember({
    svg: DOMPurify.sanitize(svg, {
      USE_PROFILES: { svg: true, svgFilters: true, html: true },
      ADD_TAGS: ['foreignObject'],
      HTML_INTEGRATION_POINTS: { foreignobject: true, 'annotation-xml': true },
    }),
  }).svg;
}

/** Mermaid reports a parse failure as `str`, not as a message. */
const reason = (error) => String(error?.str ?? error?.message ?? error).trim()
  || 'This diagram could not be drawn.';
