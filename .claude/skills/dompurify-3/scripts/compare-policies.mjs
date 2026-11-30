// Sanitises the same inputs with two DOMPurify builds, using CourseForge's three
// real policies, and prints SAME/DIFF per case. DOMPurify needs a real DOM, so
// this runs in a browser page (compare-policies.html), not in Node.
//
// Query parameters: ?old=<url of old purify.es.mjs>&new=<url of new purify.es.mjs>
// (relative to this file). Keep the policies below in step with:
//   PROSE   assets/js/core/markdown.js  PROSE_POLICY + the afterSanitizeAttributes hook
//   SHIKI   assets/js/core/highlight.js highlightCode()
//   SVG     assets/js/core/diagrams.js  renderDiagram()
const params = new URLSearchParams(location.search);
const OLD = (await import(params.get('old') ?? '../old/purify.es.mjs')).default;
const NEW = (await import(params.get('new') ?? '../new/purify.es.mjs')).default;

const hook = (node) => {
  if (node.tagName === 'A' && node.hasAttribute('href')) {
    node.setAttribute('target', '_blank');
    node.setAttribute('rel', 'noopener noreferrer');
  }
};
OLD.addHook('afterSanitizeAttributes', hook);
NEW.addHook('afterSanitizeAttributes', hook);

const PROSE = {
  FORBID_TAGS: ['style', 'form', 'input', 'button', 'select', 'option', 'textarea'],
  FORBID_ATTR: ['style'],
  HTML_INTEGRATION_POINTS: { 'annotation-xml': true },
};
const SHIKI = { HTML_INTEGRATION_POINTS: { 'annotation-xml': true } };
const SVG = {
  USE_PROFILES: { svg: true, svgFilters: true, html: true },
  ADD_TAGS: ['foreignObject'],
  HTML_INTEGRATION_POINTS: { foreignobject: true, 'annotation-xml': true },
};

const cases = [
  ['prose: links, task list, inline HTML', PROSE,
    '<p data-src-line="0">Hi <a href="https://x.test">x</a> <a href="javascript:alert(1)">j</a></p>'
    + '<ul><li><input disabled="" type="checkbox"> todo</li></ul><kbd>K</kbd><sub>2</sub>'
    + '<details><summary>s</summary>d</details><abbr title="t">a</abbr>'],
  ['prose: hostile', PROSE,
    '<img src=x onerror=alert(1)><svg><script>alert(1)</script></svg><form action="/x"><button>b</button></form>'
    + '<div style="position:fixed">o</div><style>*{}</style>'
    + '<math><mi><style><img src=x onerror=alert(2)></style></mi></math>'],
  ['prose: placeholders', PROSE,
    '<pre class="cf-code" data-info="js title=&quot;a&quot;" data-src-line="3"><code><span class="line">a &lt; b --&gt; c</span>\n</code></pre>'
    + '<div class="cf-diagram" data-src-line="5">graph TD; A--&gt;B</div><span class="cf-math">x_i &lt; y</span>'
    + '<table data-src-line="7"><thead><tr><th align="left">a</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>'],
  ['shiki output', SHIKI,
    '<pre class="shiki shiki-themes a b" style="--shiki-light:#000;--shiki-dark:#fff" tabindex="0"><code>'
    + '<span class="line"><span style="--shiki-light:#D73A49;--shiki-dark:#F97583">const</span></span></code></pre>'],
  ['mermaid svg', SVG,
    '<svg id="m" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10" style="max-width:10px" role="graphics-document document">'
    + '<style>#m{fill:red}</style><g class="node"><rect x="0" y="0" width="5" height="5"></rect>'
    + '<foreignObject width="5" height="5"><div xmlns="http://www.w3.org/1999/xhtml" style="display:table-cell">'
    + '<span class="nodeLabel"><p>Label <a href="https://x.test">l</a></p></span></div></foreignObject></g>'
    + '<marker id="arr"><path d="M0,0 L1,1"/></marker><a href="javascript:alert(1)"><text>t</text></a>'
    + '<foreignObject><img src=x onerror=alert(1)></foreignObject></svg>'],
];

const out = [];
for (const [name, cfg, html] of cases) {
  const a = OLD.sanitize(html, cfg);
  const b = NEW.sanitize(html, cfg);
  out.push(`${a === b ? 'SAME' : 'DIFF'} ${name}\n  ${OLD.version}: ${a}` + (a === b ? '' : `\n  ${NEW.version}: ${b}`));
}
document.getElementById('out').textContent = out.join('\n\n');
