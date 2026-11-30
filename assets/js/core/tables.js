/**
 * Puts back the alignment row of a table that was written with dashes.
 *
 * GitHub-flavoured Markdown - marked's here, BookStack's in the wiki -
 * recognises a table by the row under its header, and that row has to be made
 * of hyphen-minus: `| --- | :---: |`. One drawn with en or em dashes, as in
 * `| – | – | – |`, is just text, and the whole table is printed as lines of
 * pipes. A model, a pasted text or a typographer's pass can produce that row,
 * because to the eye it is the same one.
 *
 * The same rule as Markdown::repairTables() on the server, which puts the row
 * right on its way to BookStack; both are held to tools/table-fixtures.json
 * (`node tools/tables-test.mjs`, tests/tables.test.php). Only a row that cannot
 * be anything else is touched - all dashes, at least one of them not a
 * hyphen-minus, directly under a row with a pipe and with as many cells - and
 * nothing inside a fenced block. Each run of dashes becomes `---` and nothing
 * else moves, so the preview's line anchors stay where they were.
 */

const DASHES = '\\-\\u{2010}-\\u{2015}\\u{2212}';
const UNICODE_DASH = /[\u{2010}-\u{2015}\u{2212}]/u;
const DASH_RUN = new RegExp(`[${DASHES}]+`, 'gu');
const CELL = `[ \\t]*:?[${DASHES}]+:?[ \\t]*`;
const ALIGNMENT = new RegExp(`^ {0,3}\\|?${CELL}(?:\\|${CELL})*\\|?[ \\t]*$`, 'u');
const FENCE = /^[ \t]{0,3}(`{3,}|~{3,})/;

/** How many cells a table row has: pipes between them, an outer pair optional, an escaped one text. */
function cellCount(row) {
  let text = row.replace(/^[ \t]+|[ \t]+$/g, '');
  if (text.startsWith('|')) text = text.slice(1);
  if (text.endsWith('|') && !text.endsWith('\\|')) text = text.slice(0, -1);
  return text.split(/(?<!\\)\|/).length;
}

/** The text with every table alignment row that was drawn with dashes made of hyphens again. */
export function repairTables(markdown) {
  const text = String(markdown ?? '');
  if (!UNICODE_DASH.test(text)) return text;

  const lines = text.split(/(?<=\n)/);
  let fence = null;
  let above = '';
  for (let i = 0; i < lines.length; i++) {
    const line = lines[i];
    const body = line.replace(/[\r\n]+$/, '');
    const opener = body.match(FENCE);
    if (opener) {
      if (fence === null) fence = opener[1];
      else if (opener[1][0] === fence[0] && opener[1].length >= fence.length) fence = null;
      above = '';
      continue;
    }
    if (fence !== null) continue;
    if (body.includes('|')
      && UNICODE_DASH.test(body)
      && ALIGNMENT.test(body)
      && above.includes('|')
      && cellCount(above) === cellCount(body)) {
      lines[i] = body.replace(DASH_RUN, '---') + line.slice(body.length);
    }
    above = body;
  }
  return lines.join('');
}
