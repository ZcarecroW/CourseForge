/**
 * The course outline, read the way the server reads it.
 *
 * `Structure::parse()` in src/Domain/Structure.php is the parser that decides
 * what an outline means when it is applied. This is the same grammar in the
 * browser, so the Structure tab can show what Apply would do while the outline
 * is still being typed: which chapters and pages it keeps, which it adds, and
 * which written pages it deletes. It must never disagree with the server, so
 * tools/outline-test.mjs runs it over the outlines in tools/outline-fixtures.json,
 * whose expected answers the PHP parser wrote - and tests/outline-fixtures.test.php
 * fails the moment the PHP parser stops agreeing with that file, which is the
 * signal to regenerate it and re-run the Node side.
 *
 * What this one carries that the server has no use for: the line every
 * chapter and page came from, which is what lets the preview scroll with the
 * editor.
 */

/** Longer than this and a list item is not a title. */
const TITLE_MAX_CHARS = 200;
/** A sentence this long that also ends like a sentence is not a title. */
const TITLE_MAX_WORDS = 10;
/** Longer than this, and ending in a Chinese or Japanese full stop, a list item is a sentence. */
const SENTENCE_MIN_CHARS = 25;

const CJK = '\\p{Script_Extensions=Han}\\p{Script_Extensions=Hiragana}\\p{Script_Extensions=Katakana}';
const WORD = new RegExp(`(?=[\\p{L}\\p{N}])[${CJK}]|(?:(?![${CJK}])[\\p{L}\\p{N}])(?:(?![${CJK}])[\\p{L}\\p{M}\\p{N}'’-])*`, 'gu');

/** Word count that behaves on non-ASCII text - the same rule as Text::words(). */
export const words = (text) => (String(text ?? '').match(WORD) ?? []).length;

/** Text::tidy(): every run of whitespace is one space, and the ends are trimmed. */
const tidy = (text) => String(text ?? '').replace(/\s+/gu, ' ').trim();

/** Two titles are the same title when these are equal - the same rule as Text::titleKey(). */
const titleKey = (title) => String(title ?? '').normalize('NFC')
  .replace(/[\u2018\u2019\u201B\u02BC\u00B4`]/gu, "'").replace(/[\u201C\u201D\u201E\u201F\u00AB\u00BB]/gu, '"')
  .replace(/[\u2010-\u2015\u2212]/gu, '-').replace(/\u2026/gu, '...').replace(/[\u200B\u00AD\uFEFF]/gu, '')
  .replace(/\s+/gu, ' ').trim().toLowerCase();

/** Union of two name lists, first spelling wins, comparison is case-insensitive. */
export function mergeUnique(a, b) {
  const seen = new Map();
  for (const name of [...a, ...b]) {
    const key = String(name).toLowerCase();
    if (!seen.has(key)) seen.set(key, String(name));
  }
  return [...seen.values()];
}

/** Splits "Tag1, Tag2; Tag3" into a clean, case-insensitively unique list. */
export function splitList(list) {
  let out = [];
  for (const part of String(list ?? '').split(/[,;\n{}\uFF0C\u3001\uFF1B\u060C]+/u)) {
    const name = tagName(part);
    if (name !== '') out = mergeUnique(out, [name]);
  }
  return out;
}

/** Text::tagName(): a name without what was put around it. */
function tagName(part) {
  let name = tidy(part).replace(/^[\s"'`*_]+|[\s"'`*_]+$/gu, '');
  name = name.replace(/^\[(.*)\]$/u, '$1').replace(/^\((.*)\)$/u, '$1');
  // The hash only in front, where it is a hashtag. Behind a letter it is part of a name: C#, F#.
  return name.replace(/^[#\s"'`*_]+/u, '').trim();
}

/** A title in the only shape the outline format can carry unchanged. */
function clean(text) {
  const heading = (line) => line.replace(/^#{1,6}(?:\s+|$)/u, '');
  let out = heading(String(text).trim());
  out = out.replace(/^\*{4,}$/u, '').replace(/^(\*{2,3})(?!\*)((?:(?!\*\*).)+)(?<!\*)\1$/u, '$2');
  out = out.replace(/^__(?=.*\s)((?:(?!__).)+)__$/u, '$1');
  out = heading(out);
  // The other half of the escaping toMarkdown() does. After the heading strip
  // so that "\## Something" loses the backslash and keeps its hashes.
  out = out.replace(/^\\(?=(?:\d+[.)]|[-*+]|#+)\s)/u, '');
  return out.trim();
}

/**
 * [text without the marker, tag names]. A marker behind a backslash is text;
 * on a line of prose so is one padded with spaces, which is template syntax.
 */
function extractTags(text, prose = false) {
  const match = /(?<!\\)\{\{([^{}]*)\}\}\s*$/u.exec(text);
  if (!match || (prose && /^\s.*\s$/su.test(match[1]))) return [text, []];
  return [text.slice(0, match.index).replace(/[\s\u2013\u2014:-]+$/u, '').trim(), splitList(match[1])];
}

/** Whether the whole of it stands in bold, which marks a title that reads like a sentence. */
const emphasised = (text) => /^(\*\*|__).+\1$/su.test(text.trim());

/** The line of a chapter, a page or the book: [title, tags, wrapped in bold]. */
function readTitle(raw) {
  const [text, tags] = extractTags(clean(raw));
  if (!tags.length) return [text, tags, emphasised(raw)];
  return [clean(text), tags, emphasised(raw) || emphasised(text)];
}

/** One line of description or scope: its text, and any tag marker behind it. */
function proseLine(trimmed) {
  const [text, tags] = extractTags(clean(trimmed), true);
  return [text.replace(/\\(\{\{[^{}]*\}\}\s*)$/u, '$1'), tags];
}

/** Whether a list item's text is a paragraph rather than a title. */
function isProse(text) {
  if (text === '') return false;
  const length = [...text].length;
  if (length > TITLE_MAX_CHARS) return true;
  if (/[.!?\u0964\u061F\u06D4][)"'”’]?$/u.test(text) && text.trim().split(/\s+/u).length > TITLE_MAX_WORDS) return true;
  return /\u3002[)"'”’」]?$/u.test(text) && length > SENTENCE_MIN_CHARS;
}

/** Adds one line to a page's scope: continuations with a space, list fragments with a semicolon. */
function addScope(carried, text, item) {
  const line = tidy(text);
  if (line === '') return carried;
  if (carried === '') return line;
  return `${carried}${item ? '; ' : ' '}${line}`;
}

/** Adds one prose line to a description, keeping paragraphs apart. */
const join = (carried, text, brk) => (carried === '' ? text : `${carried}${brk ? '\n\n' : ' '}${text}`);

function attachTags(state, names) {
  if (!names.length) return;
  const { chapter, target } = state;
  if (target === 'page' && chapter && chapter.pages.length) {
    const last = chapter.pages[chapter.pages.length - 1];
    last.tags = mergeUnique(last.tags, names);
    return;
  }
  if (target === 'chapter' && chapter) {
    chapter.tags = mergeUnique(chapter.tags, names);
    return;
  }
  state.bookTags = mergeUnique(state.bookTags, names);
}

/**
 * @param {string} markdown
 * @returns {{
 *   title: string, titleLine: number|null, description: string, descriptionLine: number|null, tags: string[], prose: string[],
 *   chapters: Array<{ title: string, description: string, tags: string[], line: number,
 *     pages: Array<{ title: string, tags: string[], scope: string, line: number }> }>
 * }}
 */
export function parseOutline(markdown) {
  const whole = String(markdown ?? '').replace(/\uFEFF/g, '').replace(/\r\n?/g, '\n').replace(/\t/g, '   ');

  // A model that wraps its answer in a fence, and says something around it,
  // must not break parsing. The server cuts the outline out of it; here the
  // lines inside keep their numbers.
  const [text, offset] = unfence(whole);

  const state = { bookTags: [], chapter: null, target: 'book' };
  const prose = [];
  const chapters = [];
  let title = '';
  let titleLine = null;
  let description = '';
  let descriptionLine = null;
  let seenChapter = false;
  let bulletChapters = false;
  let blank = false;
  // How far the last page entry was indented; its scope sits deeper.
  let pageIndent = 0;

  text.split('\n').forEach((line, index) => {
    const number = index + offset;
    // Indented with spaces that do not break, as text copied from a web page is.
    const raw = line.replace(/^[ \u00A0\u2007\u202F]+/u, (margin) => ' '.repeat(margin.length)).replace(/\s+$/u, '');
    const trimmed = raw.trim();
    if (trimmed === '') {
      blank = true;
      return;
    }
    const brk = blank;
    blank = false;

    // A tag marker on its own line belongs to the entity written above it.
    const marker = /^(?:[-*+]\s+|\p{Nd}+[.)]\s+)?\{\{([^{}]*)\}\}$/u.exec(trimmed);
    if (marker) {
      attachTags(state, splitList(marker[1]));
      return;
    }

    // Book title.
    const heading = title === '' ? /^#\s+(.*)$/.exec(trimmed) : null;
    if (heading) {
      const [text2, tags] = readTitle(heading[1]);
      title = text2;
      titleLine = number;
      state.bookTags = mergeUnique(state.bookTags, tags);
      state.target = 'book';
      return;
    }

    const indent = raw.length - raw.replace(/^ +/, '').length;
    // Any script's digits: an outline in Arabic or Hindi may number with its own.
    const orderedMatch = /^(\p{Nd}+)[.)]\s+(.*)$/u.exec(trimmed);
    let ordered = orderedMatch !== null;
    const bulletMatch = ordered ? null : /^[-*+]\s+(.*)$/u.exec(trimmed);
    let bullet = bulletMatch !== null;
    const [itemText, itemTags, bold] = readTitle(ordered ? orderedMatch[2] : (bullet ? bulletMatch[1] : ''));

    // A marker in front of a paragraph is not a title, unless it stands in bold.
    if ((ordered || bullet) && !bold && isProse(itemText)) {
      prose.push(itemText);
      ordered = false;
      bullet = false;
    }

    // Chapter: an ordered item at indent 0 - or a top-level bullet when the
    // model refused to number chapters at all.
    if (indent <= 1 && (ordered || (bullet && (bulletChapters || !seenChapter)))) {
      bulletChapters = bulletChapters || bullet;
      if (itemText === '') {
        state.target = 'chapter';
        return;
      }
      if (state.chapter !== null) chapters.push(state.chapter);
      state.chapter = { title: itemText, description: '', tags: itemTags, pages: [], line: number };
      seenChapter = true;
      state.target = 'chapter';
      return;
    }

    // A page's scope: anything indented deeper than the page entry it
    // follows. Asked before the page branch, because a list item two levels
    // in is otherwise a page of its own.
    if (state.target === 'page' && state.chapter !== null && state.chapter.pages.length) {
      const deeperItem = (ordered || bullet) && indent >= pageIndent + 2;
      const deeperProse = !ordered && !bullet && indent > pageIndent;
      if (deeperItem || deeperProse) {
        const [scopeText, scopeTags] = deeperItem ? [itemText, itemTags] : proseLine(trimmed);
        const last = state.chapter.pages[state.chapter.pages.length - 1];
        last.tags = mergeUnique(last.tags, scopeTags);
        last.scope = addScope(last.scope, scopeText, deeperItem);
        return;
      }
    }

    // Page: any list item nested below a chapter.
    if ((ordered || bullet) && indent >= 2) {
      if (state.chapter === null) state.chapter = { title: 'Chapter 1', description: '', tags: [], pages: [], line: number };
      seenChapter = true;
      if (itemText !== '') {
        state.chapter.pages.push({ title: itemText, tags: itemTags, scope: '', line: number });
        state.target = 'page';
        pageIndent = indent;
      }
      return;
    }

    // Plain prose: the book description before the first chapter, the
    // chapter description afterwards.
    const [plain, plainTags] = proseLine(trimmed);
    if (plainTags.length) attachTags(state, plainTags);
    if (plain === '') return;
    if (!seenChapter) {
      if (description === '') descriptionLine = number;
      description = join(description, plain, brk);
    } else if (state.chapter !== null) {
      state.chapter.description = join(state.chapter.description, plain, brk);
      state.target = 'chapter';
    }
  });

  if (state.chapter !== null) chapters.push(state.chapter);

  return {
    title,
    titleLine,
    description: description.trim(),
    descriptionLine,
    tags: state.bookTags,
    chapters: chapters.filter((chapter) => chapter.title !== ''),
    prose,
  };
}

/** [the outline without a fence and what was said around it, how many lines were in front of it] */
function unfence(text) {
  const lines = (part) => (part.match(/\n/g) ?? []).length;
  const whole = /^\s*```[a-zA-Z]*\s*\n([\s\S]*)\n```\s*$/du.exec(text);
  if (whole) return [whole[1], lines(text.slice(0, whole.indices[1][0]))];
  const inside = /^([\s\S]*?)^```[a-zA-Z]* *\n([\s\S]*?)\n``` *$([\s\S]*)/dmu.exec(text);
  if (inside && inside.index === 0 && !/^(?:#|\d+[.)]|[-*+])\s/mu.test(`${inside[1]}\n${inside[3]}`) && /^\d+[.)]\s/mu.test(inside[2])) {
    return [inside[2], lines(text.slice(0, inside.indices[2][0]))];
  }
  return [text, 0];
}

/**
 * The chapters somebody renamed, as Structure::renamed() has it: entries
 * nothing is stored under, paired with the stored chapters nothing names, by
 * the pages they have in common - more than half of the smaller of the two.
 *
 * @returns {Map<number, number>} entry => position in `unclaimed`
 */
function renamed(entries, unclaimed) {
  const count = (pages) => pages.reduce((held, page) => held.set(titleKey(page.title), (held.get(titleKey(page.title)) ?? 0) + 1), new Map());
  const held = unclaimed.map((row) => count(row.pages ?? []));
  const pairs = [];
  entries.forEach((entry, ci) => {
    if (entry.row || !entry.pages.length) return;
    const named = count(entry.pages);
    held.forEach((has, at) => {
      let same = 0;
      named.forEach((n, key) => { same += Math.min(n, has.get(key) ?? 0); });
      if (same > 0 && same * 2 > Math.min(entry.pages.length, (unclaimed[at].pages ?? []).length)) pairs.push([same, ci, at]);
    });
  });
  pairs.sort((a, b) => b[0] - a[0] || a[1] - b[1] || a[2] - b[2]);
  const taken = new Map();
  for (const [, ci, at] of pairs) if (!taken.has(ci) && ![...taken.values()].includes(at)) taken.set(ci, at);
  return taken;
}

/**
 * What applying the outline would do to the course, worked out the way the
 * server works it out - see Structure::match(): chapters matched by title,
 * first come first served, and one with a new title by the pages it holds; a
 * page kept in the chapter it is in, then whatever is left matched by title
 * wherever it is.
 *
 * @param {ReturnType<typeof parseOutline>} parsed
 * @param {{ chapters: Array<{ id:number, title:string, pages: Array<{ id:number, title:string, chapter_id:number, has_content:boolean }> }> }} project
 */
export function diffOutline(parsed, project) {
  const chapterQueue = new Map();
  for (const row of project?.chapters ?? []) {
    const key = titleKey(row.title);
    if (!chapterQueue.has(key)) chapterQueue.set(key, []);
    chapterQueue.get(key).push(row);
  }
  const pageQueue = new Map();
  for (const chapter of project?.chapters ?? []) {
    for (const row of chapter.pages ?? []) {
      const key = titleKey(row.title);
      if (!pageQueue.has(key)) pageQueue.set(key, []);
      pageQueue.get(key).push({ ...row, chapter_id: row.chapter_id ?? chapter.id });
    }
  }

  const chapters = parsed.chapters.map((chapter) => {
    const queue = chapterQueue.get(titleKey(chapter.title)) ?? [];
    const row = queue.length ? queue.shift() : null;
    return { ...chapter, row, status: row ? 'kept' : 'new', pages: chapter.pages.map((page) => ({ ...page, row: null, status: 'new' })) };
  });
  const unclaimed = [...chapterQueue.values()].flat();
  const pairs = renamed(chapters, unclaimed);
  pairs.forEach((at, ci) => {
    chapters[ci].row = unclaimed[at];
    chapters[ci].status = 'renamed';
  });
  const removedChapters = unclaimed.filter((row, at) => ![...pairs.values()].includes(at));

  // Pass one: a page that is still in the chapter it was in keeps its row.
  for (const chapter of chapters) {
    const chapterId = chapter.row ? chapter.row.id : 0;
    for (const page of chapter.pages) {
      const queue = pageQueue.get(titleKey(page.title)) ?? [];
      const at = queue.findIndex((row) => row.chapter_id === chapterId);
      if (at >= 0) {
        page.row = queue.splice(at, 1)[0];
        page.status = 'kept';
      }
    }
  }
  // Pass two: what is left goes to the entries that found nothing.
  for (const chapter of chapters) {
    for (const page of chapter.pages) {
      const queue = pageQueue.get(titleKey(page.title)) ?? [];
      if (page.row === null && queue.length) {
        page.row = queue.shift();
        page.status = 'moved';
      }
    }
  }

  const removedPages = [...pageQueue.values()].flat();

  return {
    chapters,
    removedChapters,
    removedPages,
    atRisk: removedPages.filter((row) => row.has_content || row.status === 'queued' || row.status === 'generating'),
    counts: {
      chapters: chapters.length,
      pages: chapters.reduce((n, chapter) => n + chapter.pages.length, 0),
      newPages: chapters.reduce((n, chapter) => n + chapter.pages.filter((page) => page.status === 'new').length, 0),
      movedPages: chapters.reduce((n, chapter) => n + chapter.pages.filter((page) => page.status === 'moved').length, 0),
      newChapters: chapters.filter((chapter) => chapter.status === 'new').length,
    },
  };
}
