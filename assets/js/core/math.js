/**
 * MathJax formulas for the preview.
 *
 * The delimiter contract is the one the prompt library hands the AI and the one
 * BookStack renders: `\( … \)` inline, `$$ … $$` as a block. Markdown would
 * destroy both — CommonMark treats `\(` as an escaped bracket and `_` inside
 * `$$` as emphasis — so `core/markdown.js` lifts every formula out of the text
 * before parsing and leaves a placeholder carrying the untouched LaTeX. This
 * module turns those placeholders into SVG.
 *
 * Three deliberate choices:
 *
 * - **SVG output, not CHTML.** The SVG component carries the common glyph
 *   outlines inside the one vendored file, and the rarer ranges (calligraphic,
 *   Cyrillic and so on) are vendored beside it, so there are no web fonts to
 *   ship and nothing is fetched from anywhere but this server.
 * - **`require` and `autoload` are switched off.** Both fetch extension files
 *   on demand, which cannot work from a vendored single file, and `autoload` is
 *   what would otherwise pull in `\href` — the one TeX macro that can put a
 *   `javascript:` URL into the page. The accessibility extras are off for the
 *   same reason: they would load the speech engine from a CDN.
 * - **Formulas are converted one at a time** rather than by typesetting the
 *   container, so nothing that merely looks like a delimiter inside a code
 *   block is ever picked up.
 */
import { stamped } from '@/core/assets.js';

// Stamped by hand: a query string is not inherited through new URL(), and this
// file is served immutable for a year (see core/assets.js).
const SCRIPT_URL = stamped(new URL('../../vendor/mathjax/tex-mml-svg.js', import.meta.url).href);
// MathJax builds the file names under this itself, so no stamp can reach them.
// The version in the folder name does the stamp's job on this immutable path.
const FONT_URL = new URL('../../vendor/mathjax/newcm-4.1.3', import.meta.url).href;
// The same for the TeX extensions below: MathJax builds their file names too.
const TEX_EXT_URL = new URL('../../vendor/mathjax/tex-ext-4.1.3', import.meta.url).href;

/**
 * TeX packages the combined component does not carry, loaded up front.
 *
 * Autoload stays off (it could fetch from anywhere and brings href), so
 * without these \color, \textcolor, \boldsymbol, \cancel, \braket,
 * \coloneqq and \verb were drawn as red macro names in the preview - while BookStack,
 * which autoloads, renders them. The files are vendored beside the font, under
 * a folder that names the version. Not mhchem: ce fetches a font extension of
 * its own from a CDN. Not bbox: it takes a raw CSS string.
 */
const TEX_EXTENSIONS = ['color', 'boldsymbol', 'cancel', 'braket', 'mathtools', 'enclose', 'verb'];
const CACHE_LIMIT = 400;

const cache = new Map();     // 'b' or 'i' plus the LaTeX → rendered HTML
let loading = null;

function load() {
  loading ??= new Promise((resolve, reject) => {
    globalThis.MathJax = {
      loader: { paths: { tex: TEX_EXT_URL }, load: TEX_EXTENSIONS.map((name) => `[tex]/${name}`) },
      tex: {
        packages: { '[+]': TEX_EXTENSIONS, '[-]': ['require', 'autoload'] },
        inlineMath: [['\\(', '\\)']],
        displayMath: [['$$', '$$']],
        processEscapes: false,
      },
      svg: { fontCache: 'local', displayAlign: 'left', displayIndent: '0', fontPath: FONT_URL },
      options: {
        enableMenu: false,
        // In the menu's settings because those overwrite the enable* options
        // when the document is created, menu or no menu. Left on, the speech
        // worker starts, cannot be found, and every formula waits on it forever.
        menuOptions: { settings: { enrich: false, speech: false, braille: false, collapsible: false } },
      },
      startup: { typeset: false },
    };

    const script = document.createElement('script');
    script.src = SCRIPT_URL;
    script.async = true;
    // Every way this can fail forgets the attempt, not only the network one:
    // a rejected promise left in `loading` kept every later formula as raw
    // LaTeX until the page was reloaded.
    const fail = (error) => {
      loading = null;
      reject(error instanceof Error ? error : new Error(String(error)));
    };
    script.onload = () => {
      const mathjax = globalThis.MathJax;
      if (!mathjax?.startup?.promise) { fail(new Error('MathJax did not start.')); return; }
      mathjax.startup.promise
        .then(() => {
          // The SVG output needs one stylesheet in the document; it is the same
          // for every formula, so it is added once and left there. The lookup
          // is scoped to the head because an `id` survives sanitising, and a
          // page claiming that one would otherwise leave every formula unstyled.
          if (!document.head.querySelector('#MJX-SVG-styles')) {
            document.head.append(mathjax.svgStylesheet());
          }
          resolve(mathjax);
        })
        .catch(fail);
    };
    script.onerror = () => fail(new Error('MathJax could not be loaded.'));
    document.head.append(script);
  });
  return loading;
}

/**
 * Rendered HTML for one formula. TeX that does not compile comes back as
 * MathJax's own error markup, which names the offending macro — more useful to
 * an author than a silent blank.
 */
export async function renderMath(tex, display) {
  const key = `${display ? 'b' : 'i'}${tex}`;
  const hit = cache.get(key);
  if (hit !== undefined) return hit;

  const mathjax = await load();
  const node = await mathjax.tex2svgPromise(tex, { display });

  // MathJax output is not markup the author wrote, so it does not go through
  // DOMPurify — the sanitiser would strip the custom elements it is made of.
  // Disabling `autoload` already removes `\href`; this closes the one remaining
  // way TeX can name a URL, `\mmlToken` with an attribute list.
  //
  // It cannot simply remove every href, though, and doing so was a bug worth
  // recording: MathJax draws each character as `<use xlink:href="#MJX-…">`
  // against `<path>` definitions in the same fragment, so stripping those made
  // every formula render as blank space — with the occasional fraction rule
  // surviving, because a rule is a `<rect>` rather than a glyph.
  //
  // So the two cases are told apart by what the value is. A reference is kept
  // only when it is a bare fragment naming an id defined inside this very
  // fragment: that is exactly what a glyph reference is, and exactly what no
  // URL can be. Anything else — absolute, relative, protocol-relative,
  // `javascript:`, or a fragment pointing at something elsewhere on the page —
  // is removed as before.
  const own = new Set([...node.querySelectorAll('[id]')].map((element) => element.id));

  for (const element of node.querySelectorAll('[href], [*|href]')) {
    for (const { name, value } of [...element.attributes]) {
      if (name !== 'href' && !name.endsWith(':href')) continue;

      const target = value.trim();
      const internal = target.startsWith('#') && own.has(target.slice(1));
      if (!internal) element.removeAttribute(name);
    }
  }

  const html = node.outerHTML;      // the <mjx-container> itself carries the styling

  if (cache.size >= CACHE_LIMIT) cache.delete(cache.keys().next().value);
  cache.set(key, html);
  return html;
}
