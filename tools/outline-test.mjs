/**
 * The browser outline parser against the PHP parser's answers.
 *
 *   node tools/outline-test.mjs
 *
 * tools/outline-fixtures.json is written by `php tools/outline-fixtures.php`
 * from Structure::parse(), and tests/outline-fixtures.test.php keeps it true.
 * This compares what assets/js/core/outline.js makes of the same outlines -
 * titles, descriptions, tags, chapters and pages - ignoring the line numbers
 * the browser side adds for its scroll link, which the server has no use for.
 */
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

import { parseOutline, diffOutline, words } from '../assets/js/core/outline.js';

const here = dirname(fileURLToPath(import.meta.url));
const fixtures = JSON.parse(readFileSync(join(here, 'outline-fixtures.json'), 'utf8'));

/** The browser result in the server's shape. */
function shape(parsed) {
  return {
    title: parsed.title,
    description: parsed.description,
    tags: parsed.tags,
    chapters: parsed.chapters.map((chapter) => ({
      title: chapter.title,
      description: chapter.description,
      tags: chapter.tags,
      pages: chapter.pages.map((page) => ({ title: page.title, tags: page.tags, scope: page.scope })),
    })),
    prose: parsed.prose,
  };
}

/** What the browser makes of an outline applied to a course, by id. */
function matched({ stored, outline }) {
  let next = 100;
  const chapters = stored.map(([title, pages], ci) => ({
    id: ci + 1, title, pages: pages.map((page) => ({ id: next++, title: page, chapter_id: ci + 1 })),
  }));
  const diff = diffOutline(parseOutline(outline), { chapters });
  const id = (row) => row?.id ?? null;
  return {
    chapters: diff.chapters.map((chapter) => id(chapter.row)),
    pages: diff.chapters.map((chapter) => chapter.pages.map((page) => id(page.row))),
    removed_chapters: diff.removedChapters.map(id),
    removed_pages: diff.removedPages.map(id),
  };
}

let failed = 0;
function compare(name, expected, result) {
  const got = JSON.stringify(result);
  const want = JSON.stringify(expected);
  if (got === want) {
    console.log(`  ok    ${name}`);
  } else {
    failed += 1;
    console.log(`  FAIL  ${name}\n        want ${want}\n        got  ${got}`);
  }
}

const matches = JSON.parse(readFileSync(join(here, 'outline-matches.json'), 'utf8'));
for (const fixture of fixtures) compare(fixture.name, fixture.expected, shape(parseOutline(fixture.markdown)));
for (const match of matches) compare(match.name, match.expected, matched(match));

// The editor counts the words of a page while it is typed, the server when it
// is saved, and two numbers for one text say that one of them is wrong.
const counts = JSON.parse(readFileSync(join(here, 'word-counts.json'), 'utf8'));
for (const [text, count] of counts) compare(`words in "${text}"`, count, words(text));

console.log(`\n${fixtures.length + matches.length + counts.length - failed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
