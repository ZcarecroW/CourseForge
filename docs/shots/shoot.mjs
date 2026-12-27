#!/usr/bin/env node
/**
 * Takes the pictures of the documentation, each in the light and in the dark
 * theme, and writes down where the numbers on them stand.
 *
 *   npm install --prefix <folder> playwright-core sharp
 *   node docs/shots/shoot.mjs <address> <user> <password> --modules <folder>
 *        [--fresh <address>] [--wiki <address>] [--cron <address>] [--only name,name]
 *
 * Runs against an installation filled by seed.mjs, with an installed Chrome.
 * --fresh is a second installation nobody has set up yet, --wiki the BookStack
 * the course was published to, open to everybody and with the look's line in its
 * head; without them their pictures are left as they are. --cron is the
 * scheduler's address, called before each picture so that it is not shown as
 * absent.
 * Playwright and sharp are not part of this repository, which has no packages
 * to install, and only this script needs them.
 *
 * list.mjs says what each picture shows. The numbers are not drawn into the
 * picture: images/shots.json holds their places, and docs/build.mjs puts them on
 * top.
 */
import { readFileSync, writeFileSync, existsSync, mkdirSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { Client } from './client.mjs';

const HERE = dirname(fileURLToPath(import.meta.url));
const IMAGES = join(HERE, '../images');
const args = process.argv.slice(2);
const option = (name) => { const at = args.indexOf(`--${name}`); return at < 0 ? '' : args.splice(at, 2)[1]; };
const [modules, wiki, fresh, cron, only] = [option('modules'), option('wiki'), option('fresh'), option('cron'), option('only').split(',').filter(Boolean)];
const [base, username, password] = args;
if (!password || !modules) { console.error('usage: node docs/shots/shoot.mjs <address> <user> <password> --modules <folder> [--fresh <address>] [--wiki <address>] [--cron <address>] [--only a,b]'); process.exit(1); }
const load = createRequire(join(modules, 'package.json'));
const { chromium } = load('playwright-core');
const sharp = load('sharp');

const COURSE = 'Baking bread at home';
const nav = (p, name) => p.locator('aside, nav').getByRole('button', { name: new RegExp(`^${name}`) }).first().click();
const open = async (p, course = COURSE) => { await nav(p, 'Courses'); await p.getByRole('button', { name: `Open ${course}`, exact: true }).click(); await p.locator('[role=tab]', { hasText: 'Structure' }).waitFor(); };
const tab = (p, name) => p.locator('[role=tab]', { hasText: name }).first().click();
const button = (p, name) => p.locator('main, dialog, [role=dialog]').getByRole('button', { name: new RegExp(`^\\s*${name}`) }).first();
const card = (p, title, tag = '.card') => p.locator(tag).filter({ has: p.getByText(title, { exact: true }) }).last();
const page = async (p, title) => { await p.locator('.tree__page', { hasText: title }).first().click(); await p.waitForTimeout(700); };

/** Lets a request through and changes what comes back: for a state that is hard to be in, such as a run at work. */
const PUBLIC = 'https://courses.example.com';
const answer = (p, route, change) => p.route((url) => route.test(decodeURIComponent(url.href)), async (request) => {
  const response = await request.fetch();
  const data = JSON.parse((await response.text()).replaceAll(base.replaceAll('/', '\\/').replace(/\\\/$/, ''), PUBLIC).replaceAll(base.replace(/\/$/, ''), PUBLIC));
  await request.fulfill({ response, json: change(data, Math.floor(Date.now() / 1000)) });
});

/** [name, what it shows in words, { at, width, height, before, go, clip, marks, narrow }] */
const SHOTS = [];
const shot = (name, alt, how) => SHOTS.push({ name, alt, width: 1280, height: 800, ...how });

(await import('./list.mjs')).define({ shot, nav, open, tab, page, button, card, answer, wiki, fresh });

/* ------------------------------------------------------------ taking them */

mkdirSync(IMAGES, { recursive: true });
const FILE = join(IMAGES, 'shots.json');
const places = existsSync(FILE) ? JSON.parse(readFileSync(FILE, 'utf8')) : {};
const SCALE = 1.5;
const failed = [];

const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--lang=en-GB'] });
for (const theme of ['light', 'dark']) {
  const context = await browser.newContext({ colorScheme: theme, reducedMotion: 'reduce', deviceScaleFactor: SCALE, locale: 'en-GB', timezoneId: 'Europe/London' });
  // The wiki and CourseForge under the addresses the example gives them.
  const stand = { 'wiki.example.com': wiki, 'courses.example.com': base };
  if (wiki) await context.route((url) => url.host in stand, async (route) => {
    const url = new URL(route.request().url());
    const target = stand[url.host].replace(/\/$/, '');
    const response = await route.fetch({ url: target + url.pathname + url.search });
    if (!/text|javascript|json/.test(response.headers()['content-type'] ?? '')) return route.fulfill({ response });
    return route.fulfill({ response, body: (await response.text()).replaceAll(target, url.origin) });
  });
  const p = await context.newPage();
  p.setDefaultTimeout(8000);
  await answer(context, /api\/index\.php/, (data) => data);
  p.theme = theme;
  const home = async (at) => {
    await p.goto(at ?? base);
    if (at) return;
    await p.locator('main, #setup-code, input[autocomplete=username]').first().waitFor();
    if (await p.getByLabel('Username').count()) {
      await p.getByLabel('Username').fill(username);
      await p.getByLabel('Password', { exact: true }).fill(password);
      await p.getByRole('button', { name: 'Sign in' }).click();
    }
    await p.locator('main').waitFor();
    // Messages come and go; none of them belongs into a picture.
    await p.addStyleTag({ content: '.toasts, .toast-stack, [class*="toast"] { display: none !important } * { caret-color: transparent !important }'
      // A dialog is the whole picture, and the page rounds its pictures itself:
      // round corners of its own would show the darkened screen behind them.
      + ' .modal { border-radius: 0 !important; border-color: transparent !important }' });
    await p.waitForTimeout(300);
  };

  for (const { name, alt, at, width, height, before, go, clip, marks = async () => [], narrow = false } of SHOTS) {
    if ((only.length && !only.includes(name)) || at === '') continue;
    try {
      if (cron) await fetch(cron);
      await p.setViewportSize({ width, height });
      await before?.(p);
      await home(at);
      await go(p);
      // A number field writes its decimals the way the operating system does.
      await p.evaluate(() => {
        document.activeElement?.blur();
        for (const field of document.querySelectorAll('input[type=number]')) { const { value } = field; field.type = 'text'; field.value = value; }
      });
      await p.mouse.move(2, 2);
      await p.waitForTimeout(500);
      const part = clip ? await area(await clip(p), width, height) : { x: 0, y: 0, width, height };
      const file = join(IMAGES, `${name}-${theme}.webp`);
      await sharp(await p.screenshot({ clip: part })).webp({ quality: 82, effort: 6 }).toFile(file);
      if (theme === 'light') {
        const points = [];
        for (const [locator, at = 'left'] of await marks(p)) {
          const box = await locator.boundingBox();
          const [fx, fy, dx, dy] = { left: [0, 0.5, -17, 0], right: [1, 0.5, 17, 0], top: [0.5, 0, 0, -9], corner: [0, 0, -3, -2], end: [1, 0, 1, -2], inside: [0, 0, 20, 20] }[at];
          const x = ((box.x + box.width * fx + dx - part.x) / part.width) * 100;
          const y = ((box.y + box.height * fy + dy - part.y) / part.height) * 100;
          points.push([Math.min(98.5, Math.max(1.5, x)), Math.min(97.5, Math.max(2.5, y))].map((n) => Math.round(n * 10) / 10));
        }
        places[name] = { alt, ...(narrow ? { narrow: true } : {}), ...(points.length ? { marks: points } : {}) };
      }
      process.stdout.write(`${name}-${theme} `);
    } catch (error) {
      process.stdout.write(`[${name}-${theme} failed] `);
      failed.push(`${name} (${theme}): ${error.message.split('\n').slice(0, 2).join(' ')}`);
      await p.screenshot({ path: join(modules, `failed-${name}-${theme}.png`) }).catch(() => {});
    }
    await p.unrouteAll();
  }
  await context.close();
}
await browser.close();

// The connection one of the pictures makes is not left behind.
const api = new Client(base);
await api.signIn(username, password);
for (const client of (await api.call('GET', 'connect')).connect.clients ?? []) await api.call('DELETE', `connect/${client.id}`);

/** The part of the window a locator, a rectangle, or two locators and what lies between them take up. */
async function area(what, width, height) {
  const list = Array.isArray(what) ? what : [what];
  const boxes = [];
  let pad = 0;
  for (const one of list) {
    if (typeof one === 'number') pad = one;
    else boxes.push(typeof one.boundingBox === 'function' ? await one.boundingBox() : one);
  }
  const x = Math.max(0, Math.min(...boxes.map((b) => b.x)) - pad);
  const y = Math.max(0, Math.min(...boxes.map((b) => b.y)) - pad);
  return {
    x, y,
    width: Math.min(width, Math.max(...boxes.map((b) => b.x + b.width)) + pad) - x,
    height: Math.min(height, Math.max(...boxes.map((b) => b.y + b.height)) + pad) - y,
  };
}

const known = new Set(SHOTS.map((one) => one.name));
const kept = Object.fromEntries(Object.entries(places).filter(([name]) => known.has(name)).sort(([a], [b]) => a.localeCompare(b)));
writeFileSync(FILE, `${JSON.stringify(kept, null, 1).replace(/\[\s+([\d.]+),\s+([\d.]+)\s+\]/g, '[$1, $2]')}\n`);
console.log(`\n${SHOTS.length} pictures known, ${failed.length} failed`);
if (failed.length) { console.error(failed.join('\n')); process.exitCode = 1; }
