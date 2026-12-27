#!/usr/bin/env node
/**
 * Fills an installation with the example the documentation shows: a course on
 * baking bread, three more courses at other stages, a profile, tags, a look and
 * two colleagues.
 *
 *   node docs/shots/seed.mjs http://localhost:8092/ <administrator> <password> [wiki.json]
 *
 * For an installation made for this and thrown away afterwards. Everything goes
 * through CourseForge's own API, and no model is called: the pages are the
 * files in course/. wiki.json, if there is a BookStack to publish to, holds
 * {"base_url", "token_id", "token_secret"}.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Client } from './client.mjs';

const HERE = dirname(fileURLToPath(import.meta.url));
const [base, username, password, wikiFile] = process.argv.slice(2);
if (!password) { console.error('usage: node docs/shots/seed.mjs <address> <administrator> <password> [wiki.json]'); process.exit(1); }
const text = (name) => readFileSync(join(HERE, 'course', name), 'utf8');
const wiki = wikiFile ? JSON.parse(readFileSync(wikiFile, 'utf8')) : null;

const api = new Client(base);
await api.signIn(username, password);

/* ------------------------------------------------------------ who and how */

const looks = (await api.call('POST', 'bookstackdev', { name: 'Our wiki' })).profile;
const data = {
  language: 'English',
  concurrency: 3,
  ai: [{ id: 'claude', name: 'Claude', kind: 'anthropic', base_url: '', api_key: process.env.SEED_KEY ?? 'an-example-key' }],
  models: {
    overview: { ai_id: 'claude', model: 'claude-opus-5-6', temperature: 0.7, max_tokens: 0 },
    page: { ai_id: 'claude', model: 'claude-sonnet-5-6', temperature: 0.7, max_tokens: 0 },
  },
  bookstack: wiki ? [{ id: 'wiki', name: 'Our wiki', bookstackdev_id: looks.id, ...wiki }] : [],
};
const profile = (await api.call('POST', 'profiles', { name: 'Our courses', data })).profile;
await api.call('POST', 'profiles', { name: 'Trying things out', data: { ...data, ai: [{ ...data.ai[0], name: 'Claude (trial key)' }], bookstack: [] } });

/* ------------------------------------------------- the course on the pages */

const TOPIC = 'Baking bread at home - from the first simple loaf to a sourdough you can rely on, for people who have never baked bread.';
const course = (await api.call('POST', 'projects', { name: 'Baking bread at home', topic: TOPIC, profile_id: profile.id, quality_level: 'balanced' })).project;
const outline = async (id, structure_md) => (await api.call('PUT', `projects/${id}/structure`, { structure_md })).project;
let tree = await outline(course.id, text('outline.md'));

for (const [c, chapter] of tree.chapters.entries()) {
  for (const [p, page] of chapter.pages.entries()) {
    const file = `${c + 1}-${p + 1}.md`;
    if (readdirSync(join(HERE, 'course')).includes(file)) await api.call('PUT', `projects/${course.id}/pages/${page.id}`, { content: text(file).trim() });
  }
}

await api.call('PUT', `projects/${course.id}/research`, { research: `## What is current

- The usual advice on sourdough has changed: starters are fed with equal weights of flour and water, not by cups.
- Dry yeast no longer has to be dissolved first; it is mixed straight into the flour.
- Baking in a closed pot has replaced spraying the oven with water in most home recipes.

## Safety

- Raw flour can carry bacteria. Dough is not for tasting.
- Pink or orange streaks in a starter mean mould, and it is thrown away.

## Sources

- https://example.com/guides/home-baking
- https://example.com/food-safety/flour` });

await api.call('PUT', `projects/${course.id}/chapters/${tree.chapters[1].id}/plan`, { plan: `## Facts to teach from

- 500 g flour, 325 g water, 10 g salt, 4 g dry yeast: 65 % hydration.
- First rise 90 minutes at 24 °C, second rise 45 minutes.
- Oven at 230 °C, preheated for 30 minutes; done at 96 °C in the middle.

## Page: The recipe at a glance

- Sections: what you need, the day at a glance, what the dough should look like
- Example: the 500 g loaf that the whole chapter bakes
- Introduces: first rise, second rise

## Page: Mixing and kneading

- Takes the amounts as known and does not repeat them
- Introduces: the windowpane test

## Page: Letting the dough rise

- Introduces: the tight skin, the finger test
- Leaves the effect of warmth to "Time and temperature"

## Page: Baking and cooling

- Introduces: steam, the knock test` });

const tag = (target, id, name, value = '', inherit = false) =>
  api.call('POST', `projects/${course.id}/tags`, { target, ...(id ? { target_id: id } : {}), name, value, inherit });
await tag('course', null, 'Level', 'beginner', true);
await tag('chapter', tree.chapters[3].id, 'Sourdough', '', true);
await tag('page', tree.chapters[1].pages[0].id, 'Recipe');
await tag('page', tree.chapters[3].pages[2].id, 'Recipe');

if (wiki) await api.call('PUT', `projects/${course.id}/targets`, { targets: [{ instance_id: 'wiki' }] });

/* --------------------------------------------- three others, less far along */

const short = (title, about, chapters) => `# ${title}\n\n${about}\n\n` + chapters.map(([chapter, goal, pages], i) =>
  `${i + 1}. ${chapter}\n   ${goal}\n` + pages.map(([page, scope], j) => `   ${j + 1}. ${page}\n      ${scope}`).join('\n')).join('\n') + '\n';

const aid = (await api.call('POST', 'projects', { name: 'First aid at work', topic: 'First aid at work, for first aiders in an office who took their course a while ago.', profile_id: profile.id, quality_level: 'thorough' })).project;
tree = await outline(aid.id, short('First aid at work', 'What to do in the minutes before help arrives.', [
  ['Before anything happens', 'Know where things are and who does what.', [['The first aid kit', 'what is in it; where it hangs; who refills it'], ['Calling for help', 'the five questions; who meets the ambulance']]],
  ['The first minutes', 'Act in the right order.', [['Look, call, help', 'your own safety; checking for a response; the order of steps'], ['The recovery position', 'when to use it; how to turn somebody'], ['Chest compressions', 'where; how fast; the defibrillator']]],
  ['Common injuries', 'Treat what happens most often in an office.', [['Cuts and bleeding', 'pressure; bandages; when it needs a doctor'], ['Burns', 'cooling; what not to put on them'], ['Fainting', 'raising the legs; warning signs']]],
]));
for (const page of tree.chapters.flatMap((chapter) => chapter.pages).slice(0, 5)) {
  await api.call('PUT', `projects/${aid.id}/pages/${page.id}`, { content: `## In short\n\nWhat to do, in the right order, and why.\n\n## Step by step\n\n1. Stay calm and look around.\n2. Make sure you are safe yourself.\n3. Help, or call somebody who can.\n\n## Summary\n\n- Your own safety comes first.` });
}

const team = (await api.call('POST', 'projects', { name: 'Welcome to the team', topic: 'The first two weeks in our company, for new colleagues in every department.', profile_id: profile.id, quality_level: 'lean' })).project;
await outline(team.id, short('Welcome to the team', 'Your first two weeks, one day at a time.', [
  ['Your first day', 'Find your way around and get your things working.', [['Arriving', 'the entrance; your badge; who meets you'], ['Your computer', 'signing in; e-mail; the calendar']]],
  ['How we work', 'Know the rules that nobody writes down.', [['Meetings', 'when; how long; who writes the notes'], ['Holidays and sick days', 'who to tell; the form']]],
]));

await api.call('POST', 'projects', { name: 'Spanish for travellers', topic: 'Spanish for a two-week holiday: ordering, asking the way and being polite, without grammar tables.', profile_id: profile.id, quality_level: 'balanced' });

/* --------------------------------------------------------------- colleagues */

for (const [name, display_name] of [['maria', 'Maria Santos'], ['jonas', 'Jonas Weber']]) {
  await api.call('POST', 'admin/users', { username: name, display_name, role: 'user', password: `Example-${name}-Passw0rd` });
}
await api.call('POST', 'admin/invite', { role: 'user', ttl_hours: 48, label: 'New colleague in Lisbon', max_uses: 1 });
await api.call('POST', 'account/tour', {});

/* ---------------------------------------------------- the finished one, published */

if (wiki) {
  // Worked here, slice by slice, as the browser does when no scheduler runs.
  let { task } = await api.call('POST', `projects/${course.id}/tasks`, { kind: 'publish', scope: 'all' });
  for (let slice = 0; slice < 60 && !task.terminal; slice += 1) {
    task = (await api.call('POST', `projects/${course.id}/tasks/${task.id}/run`, {})).task ?? task;
  }
  if (task.status !== 'done') throw new Error(`the course was not published: ${task.status} ${task.error ?? ''}`);
}

console.log(JSON.stringify({ course: course.id, look: looks.id, profile: profile.id }));
