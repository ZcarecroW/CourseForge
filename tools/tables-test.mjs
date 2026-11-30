/**
 * The preview's table repair against the cases the server's is held to.
 *
 *   node tools/tables-test.mjs
 *
 * assets/js/core/tables.js and Markdown::repairTables() are one rule written
 * twice - once for the preview, once for what goes to BookStack - and a preview
 * that draws a table the wiki will not, or the other way round, is worse than
 * either one alone. Both read tools/table-fixtures.json; tests/tables.test.php
 * runs the PHP half.
 */
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

import { repairTables } from '../assets/js/core/tables.js';

const here = dirname(fileURLToPath(import.meta.url));
const fixtures = JSON.parse(readFileSync(join(here, 'table-fixtures.json'), 'utf8'));

let failed = 0;
for (const { name, input, expected } of fixtures) {
  const got = repairTables(input);
  if (got === expected) {
    console.log(`  ok    ${name}`);
  } else {
    failed++;
    console.log(`  FAIL  ${name}\n        expected ${JSON.stringify(expected)}\n        got      ${JSON.stringify(got)}`);
  }
  // Repairing twice changes nothing more: the way out may run over a page again.
  if (repairTables(got) !== got) {
    failed++;
    console.log(`  FAIL  ${name} - a second pass changed it again`);
  }
}

console.log(`\n${fixtures.length - failed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
