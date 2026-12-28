/**
 * The pictures: what each one shows, where it is taken and what is numbered on
 * it. The numbers follow the list that explains them in the text, so a mark
 * added here needs an entry there.
 *
 * `clip` answers with what to show: locators, rectangles, and a number for the
 * space around them. `marks` answers with [locator, where on its edge].
 */
export function define({ shot, nav, open, tab, page, button, card, answer, wiki, fresh }) {
  const wizard = (p) => p.locator('form.card');

  /* ------------------------------------------------------------ first steps */

  shot('setup', 'The first screen of a new installation: a form with fields for the invite code, a user name, a name and a password', {
    at: fresh, width: 1180, height: 1180,
    go: async (p) => { await p.getByLabel('Invite code').waitFor(); },
    clip: (p) => [p.locator('h1').first(), p.locator('section.card').first(), wizard(p), 26],
    marks: (p) => [
      [p.getByRole('heading', { name: 'Find the invite code' }), 'left'],
      [p.getByLabel('Invite code'), 'end'],
      [p.getByLabel('User name'), 'end'],
      [p.getByLabel('Password', { exact: true }), 'end'],
      [wizard(p).locator('button[type=submit]'), 'end'],
    ],
  });

  shot('security-check', 'The Security screen after the check: this server keeps its private files private', {
    height: 640,
    before: (p) => answer(p, /admin\/security$/, (data) => { data.security.server.https = true; return data; }),
    go: (p) => nav(p, 'Security'),
    clip: (p) => [p.locator('main')],
    marks: (p) => [
      [p.locator('main').getByText('This server keeps its private files private.'), 'right'],
      [button(p, 'Check again'), 'corner'],
      [p.locator('main').getByText('What was detected', { exact: true }), 'right'],
    ],
  });

  /* ----------------------------------------------------- finding your way */

  shot('courses', 'The Courses screen with four courses at different stages', { height: 720, go: (p) => nav(p, 'Courses') });

  shot('window', 'The Courses screen, with the parts of the window numbered', {
    height: 720, go: (p) => nav(p, 'Courses'),
    marks: (p) => [
      [p.locator('aside, nav').getByRole('button', { name: /^Courses/ }).first(), 'right'],
      [p.locator('aside, nav').getByRole('button', { name: /^Accounts/ }).first(), 'right'],
      [button(p, 'New course'), 'corner'],
      [p.getByLabel('Search courses'), 'corner'],
      [p.getByRole('button', { name: 'Open First aid at work', exact: true }), 'corner'],
      [p.locator('aside, nav').getByRole('button', { name: /Guided tour/ }).first(), 'corner'],
      [p.locator('aside, nav').getByRole('button', { name: /Alex Baker/ }).first(), 'corner'],
    ],
  });

  shot('new-course', 'The New course dialog with a topic filled in and the quality level Balanced chosen', {
    height: 1300,
    go: async (p) => {
      await nav(p, 'Courses'); await button(p, 'New course').click();
      await p.getByLabel('What should this course teach?').fill('Baking bread at home - from the first simple loaf to a sourdough you can rely on. For people who have never baked bread; an ordinary kitchen is enough.');
      await p.getByLabel('Course name').fill('Baking bread at home');
    },
    clip: (p) => [p.getByRole('dialog'), 0],
    marks: (p) => [
      [p.getByLabel('What should this course teach?'), 'end'],
      [p.getByLabel('Course name'), 'end'],
      [p.getByLabel('Profile'), 'end'],
      [p.getByRole('dialog').getByText('Balanced', { exact: true }).first(), 'right'],
      [p.getByRole('dialog').locator('.btn--primary').last(), 'end'],
    ],
  });

  /* ------------------------------------------------------------- the profile */

  const accounts = async (p) => { await nav(p, 'Profiles'); await p.getByText('Our courses', { exact: true }).first().click(); };
  const block = (p, title) => p.locator('section.col').filter({ has: p.getByRole('heading', { name: title, exact: true }) }).last();

  shot('ai-account', 'The AI accounts part of a profile, with one account at Anthropic', {
    width: 1360, height: 900, narrow: true,
    before: (p) => answer(p, /profiles\/\d+\/check/, (data) => ({ ...data, ok: true })),
    go: accounts,
    clip: (p) => [block(p, 'AI accounts'), 14],
    marks: (p) => [
      [block(p, 'AI accounts').getByRole('button', { name: 'Add', exact: true }), 'corner'],
      [block(p, 'AI accounts').getByText('change', { exact: true }).first(), 'end'],
      [block(p, 'AI accounts').getByLabel('API key').first(), 'end'],
      [block(p, 'AI accounts').getByRole('button', { name: /Check this/ }).first(), 'right'],
    ],
  });

  shot('providers', 'The list of AI providers a new account can use', {
    width: 1180, height: 860,
    go: async (p) => { await accounts(p); await block(p, 'AI accounts').getByText('change', { exact: true }).first().click(); await p.getByRole('dialog').waitFor(); },
    clip: (p) => [p.getByRole('dialog'), 0],
  });

  shot('bookstack-account', 'The BookStack instances part of a profile, with one wiki', {
    width: 1360, height: 900, narrow: true, go: accounts,
    clip: (p) => [block(p, 'BookStack instances'), 14],
    marks: (p) => [
      [block(p, 'BookStack instances').getByRole('button', { name: 'Add', exact: true }), 'corner'],
      [block(p, 'BookStack instances').getByLabel('Base URL').first(), 'end'],
      [block(p, 'BookStack instances').getByLabel('Token ID').first(), 'end'],
      [block(p, 'BookStack instances').getByLabel('Token secret').first(), 'end'],
      [block(p, 'BookStack instances').getByLabel(/BookStackDev look/).first(), 'end'],
    ],
  });

  shot('models', 'The Models tab of a profile: one model for the outline and one for the pages', {
    width: 1280, height: 860,
    go: async (p) => { await accounts(p); await tab(p, 'Models'); },
    clip: (p) => [p.locator('main section.pane').last()],
    marks: (p) => [
      [card(p, 'Course outline').getByText('Course outline', { exact: true }), 'right'],
      [card(p, 'Course pages').getByText('Course pages', { exact: true }), 'right'],
      [card(p, 'Course pages').getByRole('button', { name: /fetch list/ }).first(), 'top'],
      [p.getByText('Queue the pages of a course instead of writing them one by one'), 'left'],
      [button(p, 'Save'), 'corner'],
    ],
  });

  /* -------------------------------------------------------------- the outline */

  shot('design', 'The Structure tab of a new course: an empty outline and the panel that designs one', {
    height: 760, go: async (p) => { await open(p, 'Spanish for travellers'); await tab(p, 'Structure'); },
    clip: (p) => [p.locator('main')],
    marks: (p) => [
      [p.getByText('Course prompt', { exact: true }).first(), 'right'],
      [p.locator('.pane--right .btn--primary').first(), 'corner'],
    ],
  });

  shot('outline', 'The Structure tab with the outline of a course as text, as a preview and with the AI panel', {
    width: 1440, height: 860, go: async (p) => { await open(p); await tab(p, 'Structure'); await p.locator('.outline-chapters').first().waitFor(); },
    clip: (p) => [p.locator('main')],
    marks: (p) => [
      [p.locator('.cm-editor').first(), 'inside'],
      [p.locator('.outline-chapters').first(), 'corner'],
      [button(p, 'Apply'), 'corner'],
      [p.getByText('Course prompt', { exact: true }).first(), 'right'],
      [p.getByText('Request changes', { exact: true }).first(), 'right'],
    ],
  });

  /* ---------------------------------------------------------------- the pages */

  shot('content', 'The Content tab: the list of pages, the editor with its preview, and the panel for details', {
    width: 1640, height: 940,
    go: async (p) => { await open(p); await tab(p, 'Content'); await page(p, 'The recipe at a glance'); await p.locator('.cf-diagram svg').first().waitFor(); },
    clip: (p) => [p.locator('main')],
    marks: (p) => [
      [p.locator('.pane--left .tree__page.is-active'), 'right'],
      [p.locator('.pane--left .pane__foot .btn--primary'), 'corner'],
      [p.locator('.cm-editor').first(), 'inside'],
      [p.locator('.split__half').last(), 'end'],
      [button(p, 'Save'), 'corner'],
      [p.locator('.pane--right .btn-group').first(), 'corner'],
    ],
  });

  shot('write', 'Below the list of pages: what to write, and the button that starts it', {
    width: 1440, height: 860, narrow: true,
    go: async (p) => { await open(p, 'First aid at work'); await tab(p, 'Content'); },
    clip: (p) => [p.locator('.pane--left')],
    marks: (p) => [
      [p.getByLabel('Which pages to list'), 'corner'],
      [p.locator('.pane--left .tree__page').nth(5), 'right'],
      [p.getByLabel('What to write'), 'corner'],
      [p.locator('.pane--left .pane__foot .btn--primary'), 'corner'],
      [p.getByRole('button', { name: /or write them now/ }), 'corner'],
      [p.getByRole('button', { name: 'How much will this use?' }), 'corner'],
    ],
  });

  shot('estimate', 'What the selected pages would use, measured before anything is written', {
    width: 1440, height: 860,
    go: async (p) => {
      await open(p, 'First aid at work'); await tab(p, 'Content');
      await p.getByRole('button', { name: 'How much will this use?' }).click();
      await p.locator('[role=dialog]').waitFor();
    },
    clip: (p) => [p.getByRole('dialog'), 0],
  });

  shot('running', 'A run at work: the bar shows how many pages are written', {
    width: 1440, height: 860, narrow: true,
    before: (p) => answer(p, /projects\/\d+\/runs$/, (data, now) => ({
      ...data,
      runs: [{
        id: 1, kind: 'live', status: 'running', remote_state: '', model: 'claude-sonnet-5-6', error: null, terminal: false,
        created_at: now - 260, updated_at: now - 4, polled_at: now - 4, finished_at: null,
        pages: { total: 8, written: 5, failed: 0, skipped: 0, open: 3, pending: 3, submitted: 0, writing: 1 },
      }],
    })),
    go: async (p) => { await open(p, 'First aid at work'); await tab(p, 'Content'); await p.waitForTimeout(800); },
    clip: (p) => [p.locator('.pane--left')],
  });

  shot('rewrite', 'The context panel of a page: extra facts, feedback for a rewrite and the check', {
    width: 1440, height: 1180, narrow: true,
    go: async (p) => {
      await open(p); await tab(p, 'Content'); await page(p, 'Mixing and kneading'); await tab(p, 'context');
      await p.getByLabel('Extra context for this page').fill('Our kitchen course uses fresh yeast: 15 g instead of 4 g dry yeast.');
      if (await button(p, 'Save').isEnabled()) { await button(p, 'Save').click(); await p.waitForTimeout(900); }
      await p.getByLabel('Feedback for a rewrite').fill('Shorter introduction, and a tip for people who knead with a machine.');
    },
    clip: (p) => [p.locator('.pane--right')],
    marks: (p) => [
      [p.getByLabel('What this page alone teaches'), 'corner'],
      [p.getByLabel('Extra context for this page'), 'corner'],
      [p.getByLabel('Feedback for a rewrite'), 'corner'],
      [p.getByRole('button', { name: 'Rewrite this page' }), 'corner'],
      [p.getByRole('button', { name: 'Check this page' }), 'corner'],
    ],
  });

  /* -------------------------------------------------------------- the details */

  const details = async (p, course) => { await open(p, course); await tab(p, 'Details'); };

  shot('quality', 'The four quality levels: As in 5.5, Lean, Balanced and Thorough', {
    height: 900, go: (p) => details(p),
    clip: (p) => [card(p, 'Quality level'), 6],
  });

  shot('elements', 'The switches for what every page is made of', {
    width: 1280, height: 1900, go: (p) => details(p),
    clip: async (p) => {
      const box = await card(p, 'What every page of this course is made of').boundingBox();
      return [{ ...box, height: Math.min(box.height, 760) }, 6];
    },
  });

  shot('briefing', 'The course briefing: what is current about the subject, with its sources', {
    width: 1280, height: 3600, go: (p) => details(p),
    clip: (p) => [card(p, 'Course briefing'), 6],
  });

  shot('plans', 'The chapter plans: which chapters have one, and the buttons that make, show and replace them', {
    width: 1280, height: 4400,
    go: async (p) => { await details(p); },
    clip: (p) => [card(p, 'Chapter plans'), 6],
  });

  shot('plan', 'The plan of one chapter: the facts it teaches from, and what belongs to each page', {
    width: 1280, height: 900,
    go: async (p) => { await details(p); await card(p, 'Chapter plans').getByRole('button', { name: 'Read and edit' }).first().click(); await p.locator('dialog .cm-content, [role=dialog] .cm-content').first().waitFor(); },
    clip: (p) => [p.getByRole('dialog'), 0],
  });

  shot('usage', 'What a course has used so far: requests and tokens by kind of work', {
    width: 1280, height: 2600, go: async (p) => { await open(p); await tab(p, 'Settings'); },
    clip: (p) => [card(p, 'Tokens used'), 6],
  });

  /* --------------------------------------------------------------- publishing */

  shot('publish', 'The Publish tab: one button for everything, the wiki with its numbers, and the log', {
    width: 1280, height: 860, go: async (p) => { await open(p); await tab(p, 'Publish'); },
    clip: (p) => [p.locator('main')],
    marks: (p) => [
      [button(p, 'Publish everything'), 'corner'],
      [p.getByRole('switch', { name: /Publish to/ }).first(), 'top'],
      [card(p, 'Publish log'), 'inside'],
    ],
  });

  const exporting = async (p) => { await open(p); await tab(p, 'Export'); await p.locator('.file-list li').first().waitFor(); };
  shot('export', 'The Export tab: the programs to choose from, and the files with their sizes', {
    width: 1280, height: 790, go: exporting,
    clip: (p) => [p.locator('main')],
    marks: (p) => [
      [card(p, 'Where will you read it?'), 'corner'],
      [card(p, 'What you get'), 'corner'],
      [button(p, 'Download the ZIP'), 'corner'],
    ],
  });

  shot('export-options', 'What goes into the files: what one of them holds, how large it may get, and three switches', {
    width: 1280, height: 900,
    go: async (p) => { await exporting(p); await card(p, 'What goes into the files').scrollIntoViewIfNeeded(); await p.waitForTimeout(200); },
    clip: (p) => [card(p, 'What goes into the files')], narrow: true,
  });

  // Known without a wiki as well, so that their places are kept: an empty address leaves a picture as it is.
  const inWiki = (path) => (wiki ? `https://wiki.example.com/books/${path}` : '');
  shot('bookstack', 'The finished course as a book in BookStack', {
    at: inWiki('baking-bread-at-home'), width: 1360, height: 900,
    go: (p) => p.waitForTimeout(800),
  });
  shot('bookstack-page', 'A page of the course in BookStack, with a table and a diagram', {
    at: inWiki('baking-bread-at-home/page/the-recipe-at-a-glance'), width: 1360, height: 900,
    go: async (p) => { await p.locator('main svg[id*=mermaid], .page-content svg').first().waitFor({ timeout: 20000 }); await p.waitForTimeout(500); },
  });

  shot('look', 'BookStackDev: the features a wiki can be given, each with a switch', {
    width: 1280, height: 800, go: (p) => nav(p, 'BookStackDev'), clip: (p) => [p.locator('main')],
  });

  shot('look-line', 'The one line that switches a look on in BookStack', {
    width: 1280, height: 1200, go: async (p) => { await nav(p, 'BookStackDev'); await tab(p, 'Link'); },
    clip: async (p) => { const box = await p.locator('main section.pane').last().boundingBox(); return [{ ...box, height: 620 }]; },
  });

  shot('tags', 'The Tags screen with three tags', { height: 560, go: (p) => nav(p, 'Tags'), clip: (p) => [p.locator('main')] });

  /* ------------------------------------------------------ connecting AI apps */

  shot('connection', 'The form for a new connection, with the groups of things it may do', {
    width: 1280, height: 2300,
    go: async (p) => { await nav(p, 'Connect'); await p.getByLabel('Name', { exact: true }).fill('Claude on my laptop'); },
    clip: (p) => [card(p, 'New connection', 'section'), 6],
  });

  shot('connection-ready', 'A new connection: its key, and the instructions for each AI app', {
    width: 1280, height: 1500,
    before: (p) => answer(p, /r=connect$/, (data) => JSON.parse(JSON.stringify(data).replaceAll(data.token ?? '\u0000', 'cf_example-key-shown-only-once'))),
    go: async (p) => {
      await nav(p, 'Connect');
      await p.getByLabel('Name', { exact: true }).fill('Claude on my laptop');
      await card(p, 'New connection', 'section').locator('.btn--primary').last().click();
      await p.getByText('is ready').waitFor();
    },
    clip: (p) => [p.locator('section.card').filter({ hasText: 'is ready' }).first(), 6],
  });

  /* ---------------------------------------------------------- administration */

  shot('accounts', 'The Accounts screen: who can sign in, with role and state', {
    width: 1280, height: 640, go: (p) => nav(p, 'Accounts'),
    clip: (p) => [card(p, 'Who can sign in', 'section'), 6],
  });
  shot('invite', 'The form that invites somebody, and the invites that are open', {
    width: 1280, height: 2200, go: (p) => nav(p, 'Accounts'),
    clip: (p) => [card(p, 'Invite somebody', 'section'), 6],
  });
  shot('settings', 'The Settings screen: groups on the left, settings with their explanations on the right', {
    width: 1280, height: 820, go: (p) => nav(p, 'Settings'), clip: (p) => [p.locator('main')],
  });
  shot('updates', 'The Updates screen: a newer version is out, with its release notes and the button that installs it', {
    width: 1280, height: 760,
    before: (p) => answer(p, /admin\/update$/, (data, now) => ({
      ...data, version: '5.5.2', available: true,
      latest: { ...data.latest, tag: 'v5.6.0', version: '5.6.0', name: 'CourseForge 5.6.0', published_at: now - 90000, body: '**Quality levels.** One choice per course decides how much is spent on research, planning and checking.\n\n**Researched chapter plans.** Each chapter is planned before its pages are written, so that they do not repeat one another.' },
      preconditions: data.preconditions.map((one) => ({ ...one, ok: true })),
    })),
    go: (p) => nav(p, 'Updates'), clip: (p) => [p.locator('main')],
  });
  shot('prompts', 'The Prompts screen with the global system prompt open', {
    width: 1280, height: 800, go: (p) => nav(p, 'Prompts'), clip: (p) => [p.locator('main')],
  });
}
