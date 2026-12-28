# CourseForge 5

**Say in two sentences what a course should teach. CourseForge designs it, has an
AI write every page, and publishes it as a book on your own website.** You read,
correct and decide at every step.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/bookstack-page-dark.webp">
  <img src="docs/images/bookstack-page-light.webp" alt="A finished course page in BookStack, with a table, a diagram and the navigation">
</picture>

- **Researched, not remembered.** The AI looks up what is true today before it
  writes, and every page is given the facts it needs.
- **Pages that fit together.** Every page knows what all the others teach, so
  nothing is explained three times.
- **Yours to change.** Edit a page like any text, or say what should be different
  and have it rewritten.
- **Published and kept up to date** in [BookStack](https://www.bookstackapp.com/),
  the free wiki - one or several. Only what has changed is sent again.
- **Or taken along.** Download a course as Markdown files that suit Typora, Obsidian,
  VS Code, GitHub or Notion.
- **Your server, your AI.** Free and open source, on ordinary web space, with
  Claude, GPT, Gemini, twenty other providers or a model on your own computer.
- **Or let your AI app do it.** Claude, Codex, Cursor and others can do everything
  the browser can, on the subscription you already have.

## Documentation

**[zcarecrow.github.io/CourseForge](https://zcarecrow.github.io/CourseForge/)** - with a picture of
every step, in plain words.

| You want to… | Start here |
|---|---|
| know what this is and what you need for it | [What CourseForge is](https://zcarecrow.github.io/CourseForge/introduction/) |
| make a course | [Your first course](https://zcarecrow.github.io/CourseForge/quick-start/) |
| look up how something is done | [How do I…?](https://zcarecrow.github.io/CourseForge/how-to/) |
| know what it costs | [What it costs](https://zcarecrow.github.io/CourseForge/costs/) |
| install it | [Installation](https://zcarecrow.github.io/CourseForge/installation/) |
| work from Claude, Codex or another AI app | [Working from an AI app](https://zcarecrow.github.io/CourseForge/mcp/) |

## Getting started

1. Copy the files to web space with PHP 8.5.13 or newer, and let PHP write to the
   folder `data/`.
2. Open the address in a browser. CourseForge writes a code into a file on the
   server, `INVITE-CODE.txt`, and asks for it: that makes you the administrator.
3. Follow the guided tour. Then create a **profile** with an AI account and a
   BookStack, and your first **course**.

There is no database to create, nothing to compile and no configuration file to
edit. `php tools/diagnose.php` checks the installation if you have a shell;
**Settings › Installation check** does the same in the browser.

## A look around

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/outline-dark.webp">
  <img src="docs/images/outline-light.webp" alt="The outline of a course as text and as a preview, with the panel that designs it">
</picture>

**The outline.** The AI proposes chapters and pages; you move, rename and delete,
or say what should be different. The line under each page says what this page
teaches, and no other.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/content-dark.webp">
  <img src="docs/images/content-light.webp" alt="The list of pages, the editor with its preview, and the panel for details">
</picture>

**The pages.** Written while you watch, in the background, or within a day at about
half the price. The preview shows code, diagrams and formulas as your readers will
see them.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/quality-dark.webp">
  <img src="docs/images/quality-light.webp" alt="The four quality levels: As in 5.5, Lean, Balanced and Thorough">
</picture>

**How much effort.** One choice per course decides how much goes into research,
planning and checking. Everything behind it can still be decided by hand.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/publish-dark.webp">
  <img src="docs/images/publish-light.webp" alt="The Publish tab: one button for everything, one card for each wiki, and the log">
</picture>

**Publishing.** One button. It goes on with the browser closed, carries on where it
stopped if a wiki does not answer, and never creates anything twice.

## What it is made of

No build step, no package manager, no framework runtime to compile at load time.

| Layer      | Choice                                                              |
|------------|---------------------------------------------------------------------|
| Frontend   | Vue 3 as native ES modules through an import map, hand-written CSS  |
| Editor     | CodeMirror 6; Shiki, Mermaid and MathJax in the preview             |
| Backend    | PHP 8.5.13+ (or any 8.6), no Composer, one front controller         |
| Storage    | SQLite, migrated automatically                                      |
| AI         | Anthropic, OpenAI, Google Gemini, OpenRouter, twenty-odd gateways, or a local model |
| Bulk runs  | In the background from cron, or a provider batch queue at half price |
| Publishing | The BookStack REST API                                              |
| Automation | A Model Context Protocol server with the whole application on it    |

The technical background - why things are built the way they are - is in
[docs.md](docs.md) and under
[Architecture](https://zcarecrow.github.io/CourseForge/architecture/).

## What is new in 5.7

- **Take a course with you.** The new tab **Export** gives you a course as Markdown
  files: for Typora, Obsidian, VS Code, GitHub, Notion or any other Markdown program,
  or as one single file. No BookStack needed.
- **Files your program can open.** A whole course in one piece is more than many
  programs take; Typora refuses everything over 2 MB. So you say where you will read
  it, and the course is divided to suit: at its chapters, and between two pages where
  a chapter is too much. How large a file may get can also be set exactly.
- **Everything still fits together.** Headings are arranged so that course, chapter,
  page and section stand where they belong, links between pages lead to the right
  file, and formulas are written the way these programs read them.

You see every file and its size before you download anything. How to open the files in
each program is explained in
[Taking a course with you](https://zcarecrow.github.io/CourseForge/export/).

**Your courses stay as they are.** Updating is one click.

> **Your web host uses `open_basedir`, and you are on 5.4 to 5.5.2?** Then these
> versions refuse to install an update from the browser. Let the scheduler do it, or
> [update by hand](https://zcarecrow.github.io/CourseForge/updates/#updating-by-hand)
> once; from 5.6 on it works again.

### Also

- Typora's limit is not only a size. Formulas slow it down far more than text, which
  was measured, so a chapter full of them is divided earlier.
- Pages are now written with at most three levels of headings below their title, so
  that they fit into Markdown's six in one single file as well. Where a page has more,
  the deepest become a line in bold. A prompt library you have changed stays as it is.
- Two pages that each have a footnote 1 keep their own when they end up in one file,
  and a code block somebody forgot to close no longer swallows what comes after it.
- Connected AI apps can do the same with `export_course`. One that can write files,
  such as Claude Code, puts the whole course into a folder of yours.
- Downloading needs PHP's `zip` extension, which updating needs as well. Without it,
  the files can be downloaded one at a time.

## What is new in 5.6

- **You choose how much effort goes into a course** - and see beforehand roughly
  what it costs.
- **Courses are researched and planned** before they are written, so that they are
  current and do not repeat themselves.
- **Everything was looked at once more**, file by file, and well over a hundred
  mistakes are gone. [What was fixed](#what-was-fixed) lists the ones you may have
  noticed.
- **A new documentation** explains CourseForge to people who are not technical, with
  a picture of every step.

**Courses you already have stay exactly as they were** until you choose something
else for them. Updating from 5.5 is one click.

> **Your web host uses `open_basedir`, and you are on 5.4 to 5.5.2?** Then these
> versions refuse to install an update from the browser, although nothing is wrong.
> Let the scheduler do it: switch on *Settings › Updates › Install them
> automatically* and wait until the next morning. Or
> [update by hand](https://zcarecrow.github.io/CourseForge/updates/#updating-by-hand),
> once. From 5.6 on it works again.

### Quality levels

*Lean*, *Balanced*, *Thorough* - and *As in 5.5* - decide in one choice how much is
spent on research, planning and checking. Each says what it brings and roughly what
it costs, and every single setting behind it can still be decided by hand. New
courses start on *Balanced*. *How much will this use?*, below the button that
writes the pages, measures the real instructions before anything is sent.

### Current knowledge, in enough detail to teach it

- **Chapters are planned before they are written.** One request per chapter
  divides sections, examples and facts between its pages. Researched plans bring
  exact names, signatures and short code excerpts from the current documentation.
  A list of what is new was never enough: told only that something changed, a
  model writes the old version with a new number on it.
- **The researched facts are no longer played down.** They stood in a block of
  the prompt that opened with "for orientation only, never repeat it". They now
  come first, with the instruction to teach from them, and the outline has to
  give every important finding a page. This applies to every course.
- **CourseForge's own model researches the course** and keeps what it found.
  Until now only a connected client or a person could store a briefing; the
  documentation said otherwise.

### Pages that build on each other

- **Pages continue the ones before them.** They get the full text of the earlier
  pages of their chapter, which a provider's cache makes cheap, and are written
  in order.
- **Repeated passages are found without a model** and without tokens, across the
  whole course: *Details › Repeated passages*.
- **Shorter pages by default.** 3,000 words for a topic of one line made pages
  borrow from their neighbours. *Balanced* asks for 1,500 to 3,500.
- **A finished page can be checked** against its facts and the earlier pages. The
  answer replaces single passages and names a reason for each; *Thorough* does it
  after every page.

### Writing with Claude over MCP

- **`get_chapter_brief` hands out a chapter at a time**, planning included. A
  client writing a whole course in one conversation ran out of context, and lost
  the researched facts with it, while CourseForge believed it still had them.
  Every chapter now stands on its own and can go to a fresh context or a
  subagent.
- `get_page_brief` sends the facts again even to a client that has the rest.
- New: `store_chapter_plan`, `get_chapter_plans`, `generate_chapter_plan`,
  `generate_research`, `find_overlaps`, `check_page`, `get_usage`.
  `create_course` takes a `quality_level`.

### What it really used

*Settings › Tokens used* shows what the provider counted for a course: briefing,
outline, plans, pages and checks apart, how much came from the cache, and what a
page took on average. *Thinking effort* can be set for Claude, OpenAI, Gemini and
OpenRouter.

### What was fixed

**Writing**

- A page that took longer than a minute or two was reported as failed on many web
  hosts, because the web server had cut the connection - although the page was
  written, stored and paid for. The browser now comes back for the answer.
- If the AI company was busy, a run used up all attempts of its pages within
  seconds. It now waits and carries on by itself. What can never succeed - a wrong
  key, a refusal - is no longer tried and paid for again and again.
- A batch that came back without its pages, one of which only a part was accepted,
  one whose submission may or may not have arrived: none of these loses pages any
  more, and none is sent and paid for twice.
- What you have typed is not lost any more: not when your session ends, not when
  the AI writes the same page at that moment, and not when somebody changed the
  page, the outline or the profile elsewhere. Both versions are kept, and
  CourseForge asks which one counts.
- A wrong key or an empty account stops the writing after three pages, with one
  message instead of one for every page.
- The thoughts some models put in front of their answer no longer end up on the
  page, and models that cannot search the web are no longer told to name sources.

**Outlines**

- Titles in Russian, Greek, Hebrew, Hindi, Chinese, Japanese and others could lose
  their last letter when tags stood behind them. The update repairs them.
- A chapter you rename in the outline stays the same chapter, with its plan, its
  settings and its place in the wiki.
- An outline the AI was still working on is no longer laid over changes you made in
  the meantime.

**Publishing**

- If a wiki's answer got lost, the next attempt created the page or book a second
  time. It is now found again.
- A sign-in page in front of a wiki was taken for success, and pages counted as
  published that had never arrived.
- Changing the order no longer sends every page again, and pages that leave a course
  but stay in the wiki are named, with links.

**Everything else**

- Opening a course while another one was being written could take as long as writing
  a page. Large courses with many links open in a few seconds instead of half a
  minute.
- Diagrams in the preview were tiny for people whose computer is set to reduce
  motion.
- Repeated passages are also found in Chinese, Japanese, Korean and Thai, and in
  courses of any size.
- A new password ends every other session, and removing or demoting somebody also
  ends the invites they had sent.
- An AI account changed to another company no longer hands the old company's key to
  the new one, and the text of a page can no longer imitate CourseForge's own
  dialogs.
- Updates install under `open_basedir`, put back exactly what they changed if
  something goes wrong, and a version you went back from is not installed again
  overnight.
- AI apps connected to CourseForge get an error for an argument that does not exist,
  instead of a run over the whole course because of a typing mistake.
- Every field can be read by a screen reader and every screen be used with the
  keyboard. Text in Arabic and Hebrew runs the right way.

### Libraries and providers

Vue 3.5.48, marked 18.4.4, DOMPurify 3.5.2, CodeMirror view 6.44.5, and Shiki
4.8.2 with eighteen more languages, among them jq, D2, Go templates and ReScript.
Mermaid 12.4.1 no longer hangs on a diagram whose container is nested in itself.
Mermaid 13 was looked at and left for later: it redraws every published diagram.
Gemini Helium can be queued; Claude 5.6, GPT-6.3 Astra and Gemini Helium work as
they are. OpenRouter batches can be stopped where OpenRouter allows it.

## What is new in 5.5.2

**A table whose alignment row was drawn with dashes is a table again.** The row
under a table's header has to be made of hyphens - `| --- | --- |` - for the
preview and for BookStack to see a table at all. Drawn with en or em dashes, as
in `| – | – | – |`, it is plain text, and the table above it came out as lines
of pipes. A model, a pasted text or the punctuation pass could draw it that
way. Such a row is now shown in the preview and sent to BookStack as hyphens -
only where it can be nothing else: directly under a row with as many cells,
never inside a code block. The page keeps the text it was written with, like
the cross references that are resolved on the way out.

A page already published with such a table shows as out of sync after the
update, because what would be sent now differs from what the wiki has. One
publish puts the table into BookStack.

**The punctuation pass leaves every alignment row alone.** It kept its hands off
a row with outer pipes, but one written without them, `:--- | --- | ---:`, had
its middle turned into an en dash, and a rule drawn as `- - -` became `- – -`.
Both are now lifted out before the rules run, with rows drawn in any dash.

The preview and the server repair a row by the same rule, held to one set of
cases (`tools/table-fixtures.json`) from both sides: `node tools/tables-test.mjs`
for the preview, `tests/tables.test.php` for the server, and the Checks workflow
runs both.

Upgrading from 5.5.1 is a normal update with nothing to migrate.

## What is new in 5.5.1

**If you installed 5.5.0, take this one.** In 5.5.0 the Publish tab of every
course was empty. One line of a change had landed a block too deep, so a name
the tab hands its template did not exist where the tab handed it over, and the
tab stopped before it drew anything. Publishing from the Content tab, from the
scheduler and over MCP kept working, and nothing stored was touched: the tab
comes back exactly as it was.

### Why no test saw it, and what sees it now

The front end has no build step - what is in `assets/js` is what the browser
runs - so nothing compiled it, and a name that does not exist where it is used
is not a syntax error: the module loaded and every one of the PHP tests passed.
`tools/check-js.mjs` now stands in for that compiler. It reads every module with
the JavaScript parser the editor already ships and fails on a name no enclosing
scope declares, on a name a template reads that its component does not provide,
and on an import the import map cannot resolve or a module does not export. Run
against the file 5.5.0 shipped, it names the line. The test suite runs it when
Node is installed, and a new GitHub workflow runs it, the other Node checks and
the PHP suite on 8.1, 8.5 and 8.6 on every push.

### Checked on an upgraded installation, both ways

A 5.4.0 installation with a course published to two wikis was upgraded straight
to 5.5.1, and a copy of it through 5.5.0 first. On both, every screen, every
course tab and all 42 steps of the tour opened with nothing in the browser
console. The first publish after the upgrade wrote nothing to BookStack and
recorded where every page stands; a page moved after that showed as out of sync
in each wiki until it was pushed, and a push to one wiki left the other marked
as still to do.

### Also

- The tour that starts by itself for a new account was put together on sign-in
  before the account's courses and profiles had arrived, and left out the
  chapters about them - 32 steps instead of 42. It now waits for them.
- Where no side of a large highlighted panel has room for the tour's card - the
  Publish panels on a 1024×768 window - the card takes the side where it covers
  least, rather than sitting on the button the step is about.
- A course opened and left again before it had finished loading no longer pulls
  the screen back to itself when its answer arrives.
- Whether PHP refuses CourseForge's session settings while upload-progress
  tracking is on is now asked of PHP rather than read off its version number.
  Distributions backport the November 2026 fix to older branches, so the
  installation check could call a host's sessions fine that were running on
  the host's defaults. The first run of the new workflow found it: the packaged
  PHP 8.1.34 there refuses, the 8.1.34 from php.net does not.

Upgrading from 5.5.0 is a normal update with nothing to migrate. From 5.4, it is
the 5.5 upgrade described below.

## What is new in 5.5

**PHP 8.5.13 or newer.** On 21 October 2026 PHP fixed CVE-2026-109618 and
CVE-2026-109619 - unauthenticated remote code execution through PHP-FPM,
mod_php, php-cgi, FrankenPHP and LiteSpeed, reached before any application code
runs - and on 19 November it fixed further critical issues. What matters is the
patch release, not the branch, so the floor is the first 8.5 that carries both
(every 8.6 qualifies). Below it the installation check fails and names the
vulnerabilities; CourseForge keeps running there, because refusing to start
would protect nothing and lock you out of the screen that says what to do.
Upgrading PHP on the server is the fix. From this release on, the updater reads
the floor of a release before it installs it and refuses one the server's PHP
cannot run.

**Nothing written in a failed request is lost any more on PHP 8.1 to 8.3.** Up to
PHP 8.3, PDO does not see a transaction begun the way CourseForge begins one.
Every nested transaction failed there, and a transaction whose work threw was
never rolled back, so the rest of the request wrote into a transaction that was
never committed. About a hundred tests failed on 8.1; none does now.

**A guided tour that looks the part.** The welcome and the last step are a card
of their own, with what the tour covers and how to move through it. Every other
step names its chapter, points at what it describes, and shows its progress as
one segment per chapter - each one a place to jump to. On a phone the card docks
to the bottom edge, and on a narrow window the tour opens the sidebar when it has
something there to show. Finishing the tour now counts as having seen it - it
used to start again at the next sign-in - and the tour no longer starts over
unsaved work, where the "Leave without saving?" question opened underneath it
and could not be answered.

**The providers, as they are today.**
- *Claude:* a declined page says what to change (an instruction asking the model
  to show its reasoning is never retried anywhere), a retired model is named as
  one, aliases such as `claude-haiku-4-5` find their dated listing, and an option
  a model refuses is not paid for again on every page.
- *OpenAI:* accounts on a data-residency address (`eu.api.openai.com` and the
  other regions) are recognised as OpenAI; the `-pro` models, which OpenAI serves
  only through its Responses API, write pages instead of failing; the output limit
  is sent as `max_completion_tokens`.
- *Gemini:* Gemini 4 Neon and Hydrogen join the batch queue; live Gemini 4 pages
  follow long decode past the per-request cap; a finished batch that comes back
  without its answers is asked again instead of written off; a failed call never
  quotes a reply from anything but Google.
- *OpenRouter:* batches use the published Batch API (`/api/v1/batches`) and are
  given the up to 96 hours a provider may take; researched pages are no longer
  queued with a search the queue refuses, and searches are capped per page
  rather than per search; Claude batches keep their cache for an hour; finished
  batches are deleted from OpenRouter once their pages are stored.
- *Presets:* DeepSeek's documented address; Kimi is no longer sent a
  temperature it refuses; DeepInfra's and Kimi's queues are on, while Fireworks
  (paused), Together and xAI (not OpenAI-shaped), DeepSeek and Z.ai run live.
- Every download asks for gzip or deflate only, rather than whatever the cURL
  build supports - Brotli included, which CVE-2026-111497 was reachable through.

**MCP, on the current revision.** Requests on the 2026-07-28 revision are held
to its envelope and headers, an unknown tool is a protocol error, a form is only
sent to a client that can show one, and `structuredContent` is always an object.
The Connect screen's recipes follow the clients as they are now: the Claude
desktop app takes a remote server as a custom connector (reached from
Anthropic's cloud, so it needs public HTTPS), and VS Code's recommended format is
the portable `mcpServers` file.

**The preview draws what BookStack draws.** Mindmaps and swimlane diagrams get
their own layout back (the pinned `dagre` layout had taken it from them), task
lists show their boxes, bold and italic survive code highlighting, and `\color`,
`\cancel`, `\boldsymbol`, `\braket`, `\coloneqq` and `\verb` render instead of
showing as red macro names. BookStackDev recognises the diagram types Mermaid 12
added.

**Work that is no longer lost on the way.** A slow answer for one course no
longer replaces the course or screen opened since; signing out asks about unsaved
work like leaving a screen does; a failed save no longer resets the course
settings; an edited chapter asks before another chapter or page replaces it;
deleting a stored secret or minting the cron token keeps the other unsaved
settings; generating an outline over unapplied edits shows the new outline; a
publish button cannot send the same push twice; and an in-tab generation stops
when its tab or course goes away.

**A security review, and what it found.**
- The security check followed no redirects and counted a 301 as a refusal, so a
  server that redirected every probe - http to https, a proxy - could be judged
  secure while it served the data directory. It now follows them and judges the
  final answer. Accepting the risk once no longer keeps secrets unlocked after a
  later check finds the server exposed.
- The block on the cloud metadata service could be passed with other spellings
  of its address (`http://2852039166/`, hex, octal, `169.254.169.254.nip.io`). It
  now reads every spelling and is checked again where the connection lands, on
  every request including batch downloads.
- Failed sign-ins could flush the audit log; the sign-in throttle let about
  twice its limit through under concurrent guessing; an unknown user name
  answered faster than a real one; and a deleted account's BookStackDev looks
  went to the next account with that name. All four are closed.
- Sessions lasted 24 minutes whatever the setting said, because PHP's own
  clean-up deleted them; they now live in a directory of their own under
  `data/`. Everyone is signed out once by this update.
- A host that sets `session.upload_progress.enabled = On` - which PHP's security
  release of 19 November turns into an error for any runtime session setting -
  no longer answers every request with a 500, and the installation check says
  to switch it off. A very large number in a setting or a content detail is a
  refusal, not a 500, on PHP 8.5 and later.
- Updates: an edited `.user.ini` is kept, and an edited `.htaccess` too (the new
  one is written beside it as `.htaccess.new`); a refused or failed update
  leaves no runnable copy of the release under `data/`; the check that boots the
  new version runs from a web request too; a checksum file for another archive
  no longer refuses a good update.

**Courses, runs and publishing.**
- A background run no longer overwrites a page that was written or edited by
  hand after it was queued, and no longer pays for it twice.
- A page title shaped like a long sentence survives the outline round trip: it
  used to be read back as a description, and the next apply deleted the page.
- Moving a page to another chapter, and reordering chapters or pages, now
  reaches BookStack - before, the wiki kept the old place and order while the
  badges said "up to date". The badges now count a move or a reorder as
  something to push, per destination, from the first push after the update on.
  A renamed book's page addresses are updated too.
- One wiki that fails slowly no longer keeps a push from ever reaching the
  others; a resumed push no longer skips the rest of a chapter whose page was
  removed meanwhile; BookStack's rate limit is waited out - for exactly as long
  as its `Retry-After` asks, within the push's time budget - instead of failing
  the wiki, and a refused page says which field BookStack refused.
- Background writers stay within the number of workers set; a long BookStack
  call can no longer let a second worker publish the same page twice; a batch
  still running past its deadline is waited for instead of written off; a task
  without a scheduler no longer stays "running" for good, and one whose job
  keeps failing stops at its attempt limit.
- Cross references to titles with parentheses ("Arrays (Teil 1)") resolve;
  `{{ msg }}` in a scope stays text instead of becoming a tag; a heading such as
  "C#" keeps its `#` in what the next page is told.

**Libraries current.** Vue 3.5.46, marked 18.3.0, DOMPurify 3.5.0 (two security
fixes), Mermaid 12.4.0, CodeMirror view 6.44.2 with commands, search,
lang-markdown and four Lezer packages, style-mod 4.1.5; Shiki 4.6.0, MathJax 4.1.3
and Fuse.js 7.5.0 were already current.

Upgrading from 5.4 is a normal update - on a server running PHP 8.5.13 or
newer. The database migrates itself to schema version 12 on first open (two
nullable columns that remember where each page and chapter was pushed). On an older PHP the update installs and runs, and
the installation check says what the server needs. Everyone is signed out once,
because sessions move to their own directory.

## What is new in 5.4

**Web research works on OpenAI again.** The endpoint CourseForge used can only
search on search-tuned models, and the ones it recognised have been shut down,
so the switch quietly did nothing and the page was written from memory. A live
page that researches now goes through OpenAI's Responses API, on any model,
within the course's search budget. OpenAI's batch queue cannot search, so a
queued page is still written from what the model knows; generate it live when
it has to be researched.

**Claude reads less of what it searches.** Where the model list says a model can,
research uses the search tool that filters the results with code before they
reach the model, which is where a searching page spends most of its input. The
same list now decides which models get a search tool at all. A long search that
the API pauses used to fail the page after the searches had been paid for; it is
now resumed.

**A page Claude declines can still be written.** Live pages ask Anthropic to
retry a declined request on the model it recommends for that kind of refusal,
which is mostly what a security or biology course needs. The page is kept and a
line naming both models goes to the log. Queued pages cannot use this, because
the batch queue rejects the option.

**Gemini, as it is today.** The queue knows `gemini-4-carbon`, released on 10 November.
Every request now sets `store: false`, because new paid projects have kept
requests in AI Studio's logs for 55 days by default since October. The profile's
temperature is no longer sent, since Google has deprecated it. The advice about
API keys says what Google says now rather than what it announced in August.

**Gateways.** The Nebius preset points at Nebius Token Factory; an account saved
with the old address keeps working. Six preset documentation links that had moved
are corrected.

**Libraries current.** Vue 3.5.45, marked 18.2.0, Shiki 4.6.0, Mermaid 12.3.0 and
MathJax 4.1.3. The preview now draws formulas with the same major version your
published pages use, from a main script 13% smaller than before. The rarer glyph
ranges are vendored too, 9.5 MB fetched one file at a time and only when a
formula needs them, so the preview still never reaches a CDN.

Upgrading from 5.3 is a normal update with no database change. Courses with web
research on that run live against OpenAI will now search, and be billed for it.

## What is new in 5.3

**Every page knows what every other page teaches.** The outline now carries a
*scope* under each page - one line naming what that page and no other page
teaches - and every page is written from a course map that shows every page with
its scope. A page that needs a concept another page owns builds on it or names
that page, instead of explaining it again. The AI plans the scopes together when
it designs the outline; **Plan missing scopes** fills them in for an outline that
has none in one request. A page also sees the section headings of the pages
already written in its chapter, which is where plans drift.

**A third of the prompt, and most of it cached.** The page prompt used to carry
the whole outline - six hundred words per chapter - with every page. It now
carries the compact map and its own chapter, measured at 47,000 characters
instead of 139,000 per page on a course of 20 chapters × 7 pages. The shared part
comes first, is byte-identical from page to page, and is marked for each
provider's prompt cache: breakpoints for Anthropic, explicit cache points and a
cache key for OpenAI's gpt-5.6 and later, cache markers through OpenRouter, the
right order for Gemini and every gateway. On a live run with Anthropic the billed
input falls by a little over nine tenths. The cache breakpoint 5.2 set was on a
part of the prompt that differed for every page as soon as pages had tags, so it
paid the cache-write premium on every page and was never read back.

**Connected clients read the map once.** `get_page_brief` hands out the shared
context with ids, and a client that passes them back as `known_context` is not
sent the same text again. `plan_page_scopes` and `update_page`'s new `scope` give
a client what the browser has.

**The providers as they are today.** OpenAI's GPT-6 family (`gpt-6-sol`,
`gpt-6-luna`, `gpt-6-astra`, `gpt-6.1-sol`, `gpt-6.1-terra`) was hidden from the
model picker and, typed in by hand, sent parameters it refuses; it is offered and
handled as the reasoning family it is. Gemini's batch queue knows `gemini-4-argon`
and `gemini-3.8-flash`; Anthropic's offline fallback names the current models.
Claude is now asked on API version `2026-10-21`, which refuses `temperature`,
`top_p` and `top_k` on every model, so none is sent: the profile's temperature no
longer applies to Claude. Current Claude models already refused a custom value,
so pages they write read the same; Claude 4.6 and Haiku 4.5 now sample at their
default.

**Libraries current.** Vue 3.5.44, marked 18.1.2, DOMPurify 3.4.17, CodeMirror
(with the new `@codemirror/streamparser` it now needs), Shiki 4.5.0 and
Mermaid 12.2.0. Mermaid is vendored as its ES build: a flowchart in the preview
now fetches 863 KB instead of the 3.5 MB single file of 11 - or the 5.5 MB one
of 12. Diagrams keep the 11.x look and layout, in the preview and through
BookStackDev, because 12 changed four defaults that doubled a small flowchart.

**Fixed.** Saving or resetting the update token, repository or channel in
Settings ended in a fatal error after the change was written. A diagram, a
formula or highlighted code that arrived while you were on another tab was
thrown away, and the block stayed raw when you came back. A page stored over MCP
was left with a status nothing else uses. A clean clone on Windows failed two
tests before anything had been changed, because Git rewrote line endings; files
are now checked out exactly as committed.

Upgrading from 5.2 is a normal update: the database gains one column on first
start. Existing courses have no scopes until the outline is revised or **Plan
missing scopes** is pressed; they are written as before, with the compact map,
in the meantime.

## What is new in 5.2

**Publishing is a task, not a request.** Pressing Publish writes a task down
and returns; the scheduler works it in slices of one tick each, and the tab can
be closed. A push interrupted half way - a wiki that stopped answering, a host
time limit, a process that died - is picked up again from the page it stopped
at, never from the start, with a growing pause between attempts and a ceiling
you can set. One wiki failing does not stop the others, and only the failed one
is tried again. On an installation with no scheduler the browser works a queued
task itself, one bounded slice per request, and says so.

**The publish log lives on the server.** Every line a task says is written down
as it is said, with the wiki it belongs to, and shown whenever the tab is
opened - including the pushes that ran while nobody was looking. Stop and Retry
are yours; Retry carries on from where the task got to.

**Each destination has its own card.** The book, the shelf, pages published,
out of sync, never published, how the cross references resolve, and the last
outcome - per wiki, beside a card that speaks for all of them. *Publish here*,
*Book only* and *Resolve links here* act on one wiki.

**Several invites at once.** An invite carries a label - who it is for - and
any number may be open together. A code issued from the app is shown exactly
once and written to no file; only the first-run invite still goes into
`INVITE-CODE.txt`. Revoke one and the others stand.

**A guided tour.** It starts by itself the first time an account signs in and
walks through every screen and every setting, spotlighting each section as it
explains it. An administrator and a user get different tours. Cancel it at any
time; open it again from the button above the theme switch.

**Administration › Security.** CourseForge asks the server for its own private
files over HTTP and reports which came back - the data directory, the
database, the deny file, the configuration. Until every one is refused, every
field that would store a secret is locked and carries a red mark that leads to
the screen; the screen names the server it detected and gives the configuration
block for it, and the one arrangement that is safe everywhere. An administrator
who has verified the server by hand can accept the risk by typing a code shown
on the screen, which is recorded with their name.

**A security review, applied.** Addresses a profile carries are vetted before
they are called and never have their answers quoted back; the shared cURL
wrapper speaks HTTP only; a blank secret is carried forward only for the address
it was stored against; `Host` is used only when it looks like a host and
`X-Forwarded-Host` never; sessions use strict mode and are renewed on a password
change; password changes are throttled like sign-ins, in the browser and over
MCP; an account lock no longer shuts out the address the owner signs in from;
request bodies are capped; connection tokens minted over MCP die with the
connection that minted them and never carry a scope the account lacks; the MCP
origin check measures against the configured address; tool results are cut at
the size the tool declared; a look may load its libraries only from the module
CDNs or the installation itself; the BookStackDev endpoint varies its cache on
the header that decided, answers preflights only for allowed origins, and no
longer names the look in a refusal; embeds run sandboxed; the deny lists gained
`.git`, `.github` and `.tmp`; and a content security policy is sent.

Upgrading from 5.1 is a normal update: the database gains two tables and three
columns on first start. The first sign-in afterwards starts the tour once, and
the key fields stay locked until Administration › Security has been opened - the
check runs there by itself.

## What is new in 5.1

**BookStackDev lives in CourseForge.** The BookStack enhancements — Shiki code
highlighting in every language it ships, Mermaid diagrams, MathJax formulas,
link embeds, an audio player, external-link marks, a light/dark toggle, page
styling — are configured on a new **BookStackDev** screen as *looks*: every
value a card, every feature a switch, defaults exactly as the standalone script
ships them. A look gives you one line for BookStack's custom head, served by
`bs.php`, and that line works only on the wikis the look allows: the instances
in your profiles that wear it, plus any origin you add by hand. One look serves
any number of wikis. A conventions check compares each look with the prompts of
the profiles using it and offers the wording that keeps them in agreement — on
the look, in the profile's prompts and in the administration prompts.

**The Structure tab is a split view.** The outline is edited in the Markdown
editor with its markers highlighted, and beside it is what Apply would make of
it, parsed as you type: chapters, pages, what is new, moved or removed. The
halves scroll together. The AI moved to a panel on the right, so the outline
has the width.

**Defaults you can start with.** New courses ask for 3,000 to 15,000 words a
page, five Anki cards and as many searches as the model sees fit; the Anthropic
output ceiling is 32,000 tokens so a long page is not cut short. The time-zone
setting is a fuzzy search over the whole list, and the Settings screen itself
has a search box.

**The Claude subscription provider is retired.** CourseForge runs on ordinary
web servers, which cannot hold a desktop sign-in. An account of that kind is
kept and shown as retired so nothing referring to it breaks; give the profile
an API account to write with.

**Libraries current.** Shiki 4, highlight.js 11, Mermaid 11, MathJax 4 and
Font Awesome 7 on the wiki side, and an unlabelled code block is recognised by
CourseForge's own detector before highlight.js is asked — which stops six lines
of Python being coloured as a DNS zone file.

Upgrading from 5.0 is a normal update: the database gains one table on first
start, and nothing else changes shape.

## What is new in 5.0

A release about the interface: what it looks like, how it is organised, and
whether it can be used without a mouse. No pipeline changes and no schema
change - but a profile can now decide what every course written with it
starts from, which is the one new thing under the surface.

### An interface that can be read before it is read

Every screen, every card, every setting and every tab now carries a glyph
from the Nucleo icon set, drawn to one grid and one stroke, so a list is
skimmed by its pictures before a single label is read. A hundred icons, each
named in `assets/js/components/AppIcon.js` by the Nucleo id it came from,
inlined as SVG that takes the text colour around it - no font, no CDN, no
flash of missing glyphs.

The sidebar is divided into **Workspace** and **Administration**, each
destination has a hint, and the account entry at the foot shows who is signed
in, as an avatar, a name and a role. The theme control has three positions -
light, dark and **Auto**, which follows the system and keeps following it -
instead of a toggle that took the choice away. Every screen opens with a line
saying what it is for.

**Settings** gained an index down its side that follows the scroll, marks the
group on screen, and counts what this installation has changed in each - so an
inherited installation can be surveyed without reading a single row. Every
setting has a glyph that says what kind of thing it is, and every switch is a
switch rather than a checkbox that had to be read to be understood.

**Courses** cards carry a tile that says where each course stands - being
written, written but not published, published, a run open, a page failed -
and an empty course list explains the whole application in five steps. The
course header says how big the course is; the Details tab says what its
"inherit" position points at, and can take you there.

### Course defaults look like the Details tab, because they are the same list

The fourteen elements and eight values a course can decide were drawn on the
Settings screen as a plain list of settings rows - a checkbox called "Learning
objectives" with no glyph, a number box called "Minimum length" - that looked
nothing like the Details tab the same fourteen elements are switched on a
course with. They are now drawn as that tab draws them: the same rows, the same
tiles, the same order, the same words. What differs is the control, and it
differs for a reason: every other level has three answers - on, off, or follow
the level above - and this level has nothing above it, so its switch has two.

### A profile decides what every course on it starts from

Until now the only way to give twenty courses the same house style -
objectives on, 1,500 words, a standing audience of working developers - was
twenty Details tabs. The profile is what those courses already share, so it is
where a default belongs. A profile has a fourth tab, **Content defaults**, with
the same editor as a course, one level up; the chain is now

```
installation  →  profile  →  course  →  chapter  →  page
```

and the value that wins is the one closest to the page. Only deviations are
stored at every level, so a course that never disagreed with its profile
follows it when it changes, a profile that never disagreed with the
installation follows that, and a course whose profile is deleted goes back to
the installation. A course's Details tab says which of the two its "inherit"
position points at, and one button opens the profile on the right tab.

Over MCP the same thing is `set_profile_details`: features as 1, -1 or 0,
values as numbers or text, `reset_all` to drop what the profile decided, and
the crossed-lengths refusal every other door to that pair has. `get_profile`
reports the decisions, and `get_details` on a course names the profile as
where an inherited answer comes from.

### Usable without a mouse, and readable without sight

Every icon-only button has a name. Every tab bar is a tab list, every
segmented control a radio group, every switch a switch, and the current
navigation entry says so. Progress bars carry their numbers. A skip link
takes the keyboard past the navigation to the page. Error strips are
announced. A decorative icon is hidden from assistive technology; one that
stands for something on its own is named.

### Upgrading

Nothing to do, and no schema change. A profile gains its content-defaults
layer the first time it is saved, and an empty layer means exactly what no
layer meant: whatever the installation says.

383 tests pass, 4 of them new in `tests/profile-defaults.test.php`. Every
Vue template was compiled with the shipped Vue before release, and every
screen was driven in a browser against a scratch installation - dark and
light, desktop and phone width.

## What was new in 4.10

Eleven readers went over the whole application with one instruction — find
what is actually wrong, not what could be tidier — and this release is what
they found. Twenty-odd fixes and no features; the ones worth knowing about are
below, in the order of the damage they did.

### Stopping a batch threw away the pages it had already written

"Stop this run" on a batch asked the provider to cancel and then closed the run
on the spot: every page still waiting was released, and the run was over. But a
cancel is asynchronous everywhere, and a batch keeps whatever it answered before
the request landed — pages that were paid for. Nothing could download them while
the batch was still winding down, and nothing ever tried afterwards, because a
closed run is never polled. So the button reliably discarded finished work, and
on OpenRouter — which has no cancel route at all — it closed the run while the
batch ran on, billing, with nobody left to collect it.

The run now stays open until the provider has said its last word. The next check
collects the pages that were finished, releases only the ones that never ran,
and closes the run then. A provider that cannot be stopped says so, and its run
stays open for the same reason.

### A book created twice, once per retry

A course's first publish created its book, attached it to the shelf, and then
wrote the book's id down. A shelf that had been deleted, or a token not allowed
to edit shelves, failed the middle step — and the id was thrown away with the
exception. The next push found no book on record, created another, and failed
the same way: one orphaned book per attempt until somebody fixed the shelf and
deleted the extras by hand. The id is now written down the moment the book
exists.

### A setting saved, and lost to a page load

Reading `data/config.json` rewrote it, on every request, whenever the file held
a `prompts` key at its top level — which is not only a 3.x document but any
installation that has overridden a single prompt. The rewrite took no lock. A
request that read the file just before an administrator saved a setting wrote
its stale copy back just after: HTTP 200 for the save, and the setting gone.
Reading no longer writes anything, and the one-time reduction of a 3.x document
happens under the same lock as every other write.

### Deleting a profile stranded the batch running under it

The Profiles screen deleted a profile without looking. The next poll of a run
submitted under it found no credentials, wrote the run off as failed, and
stopped asking — while the batch went on running at the provider with nobody
left to collect it. A profile with an open run under it is now refused, on both
surfaces, with the count.

### The course editor was the one screen that never asked

Every other screen asks "Leave without saving?" before it throws unsaved work
away. The course editor did not: a page edited and not saved, an outline edited
and not applied, a destinations list not saved — one click on the sidebar or
the back arrow, and it was gone. All five tabs now ask, and the back arrow asks
the way the sidebar does. Two more things in the same tab: **Rewrite
everything** now asks before it starts from the two primary buttons, as it
always did from the third, and an edit to the outline is no longer discarded
when a title is renamed on the Content tab.

### Smaller, and still real

- `create_course` over MCP let an administrator create a course under their own
  name pointing at somebody else's profile — a course that then failed "Profile
  not found" on every call after. It is refused, as the browser refuses it.
- `update_profile` ignored `preset_key`, the per-kind extras and
  `bookstack_name` when adding a profile's *first* account or instance — which
  is every profile made in the browser. A Groq account asked for that way was
  stored as "custom" with an empty endpoint, and no error.
- `gpt-5-chat-latest` was taken for a reasoning model and had its temperature
  stripped before the first request went out.
- The Claude subscription account passed the model id to the command line
  unchecked. A model id is letters, digits and a few separators; anything else
  is refused before it goes anywhere near a shell.
- The word count for Chinese and Japanese counted a whole sentence as one word.
  Each character counts, as every word processor counts them.
- A four-backtick fence quoting a three-backtick example inside it was closed
  at the example, and the rest of the block was set as prose.
- A placeholder inside a *value* — a page about Vue templates quoting its own
  `{{tags}}` back for a rewrite — had the real tag list written into it before
  the model saw it.
- A course update refused for its shelf had already renamed the course.
- Publishing one page or one chapter from the Content tab reported success when
  one of several wikis had failed.
- Creating a second account with a generated password, or a second connection,
  replaced the card holding the first password or token — the only copy there
  was. Both wait now until the card has been acknowledged.
- Mermaid and MathJax, once they failed to load for any reason but the network,
  stayed failed until the page was reloaded. The editor's language modes had the
  same memory.
- A batch the provider accepted but the database could not record is withdrawn
  from the provider rather than left running under an id nothing knows.
- `tools/deploy.php --full --prune` pruned nothing; the development router could
  be walked past with `/x/../`; two workers adding the same column after an
  upgrade no longer answer one of them with a 500.

Nothing to do when upgrading, and no schema change.

## What was new in 4.9

### Two page counts disagreed, and the wrong one was believed

`list_pages` reported seven finished pages of a course as 194, 283 and 954 words
long. They were 3,893, 4,677 and more. Nothing was lost — the count was wrong,
and it was wrong in the direction that gets work destroyed: a model reading that
list sees pages that look like failed generations and rewrites them, spending
money to replace text that was already there.

The count ran the Markdown through `strip_tags` first. Markdown is not HTML:
`List<String>`, `Map<String, Object>` and a written-out `<div class="card">` are
prose *about* code, and `strip_tags` removes each of them along with everything
up to the next `>`. Worse, a single `a<b` with no later `>` anywhere on the page
is an unterminated tag, so the rest of the document is discarded — a 2,408-word
page came back as two words.

It now counts the page as it is stored, which is what `get_page` and the browser
have always counted. Three surfaces answering "how long is this page" differently
is worse than any one of them being wrong, because the difference reads as
information.

### Everything the browser can do, a connected client can do

That was the claim. It was audited screen by screen against the tool registry,
and it was untrue in eighteen places, so this release closes them. Thirteen new
tools, and arguments added to five that existed.

The one that prompted it: a profile could be given its **first** BookStack
instance and never a second, because `update_profile` names *the* instance of a
profile that has one. 4.7 made publishing a course into several wikis at once a
headline feature, and a client setting an installation up over MCP could
configure exactly one of them. `add_bookstack_instance`,
`delete_bookstack_instance`, `add_ai_account` and `delete_ai_account` are the
Add and Remove buttons the browser has always had beside those two lists.

Also new:

- **`preset_key`** on `create_profile`, `add_ai_account` and `update_profile`.
  The browser's provider picker offers two dozen rows — Groq, Together,
  Fireworks, DeepSeek, a local llama.cpp — and most are the same
  OpenAI-compatible driver at a different endpoint. The tools took only the six
  raw driver kinds underneath them. So did `organization`, `cli_path`,
  `site_url` and `site_name`, the fields only some kinds use.
- **`set_model_slot`**, which sets one slot alone — its account, its model, its
  temperature, its token ceiling. `update_profile` writes both together, which
  is right for a profile with one account and wrong the moment it has two.
- **`set_profile_prompts`** and **`list_prompt_slots`**: a profile's prompt
  overrides were readable and not writable, and the library naming them needed
  an administrator to read. Overriding a slot for one profile is not the same
  power as rewriting it for everybody.
- **`revoke_invite`**, because an invite could be issued and not withdrawn.
- **`get_cron_url`**, because the scheduler URL could only be read by rotating
  the secret in it first — which stops every scheduler already using it.
- **`list_detail_overrides`**, which answers "what does this course override,
  anywhere" in one call instead of one call per page.
- **`publish_course` with `part: "book"`**, for a renamed course that needs its
  book updated and not its five hundred pages.
- **`generate_page` with `extra_context`**, which the browser writes in the same
  click that generates.
- **`create_my_connection`**, **`rename_my_connection`** and **`list_scopes`**.
  A connection may not issue a wider one than itself: the request is checked
  against the groups the calling connection holds, an omitted scope list means
  "the same as mine" rather than "everything the account allows", and asking for
  a group this connection lacks is refused by name rather than quietly narrowed.
  A token can copy itself or make something smaller, never something larger.
  `update_profile` also finally takes `typography`, `ai_name` and
  `bookstack_name`.

Three things the browser does have no MCP equal and never will: signing in,
redeeming an invite and first-run setup all create or resume the very credential
a tool call needs before it can happen.

## What was new in 4.8

### The punctuation pass reads a quotation mark the way a reader does

4.6 taught CourseForge to set a generated page's punctuation the way its
language sets it. It read each mark by position — a mark after a space opens, a
mark after a word closes — and position turned out not to be enough twice over.
`**"Wort"**` came out as `**"Wort“**`, because a Markdown asterisk stood where a
space should have been and the opening rule declined the mark on its account.
And correct French came out *wrong*: in `« bonjour » et`, the closing guillemet
has a space on both sides, exactly like an opening one, so every `»` was turned
back into a `«` — on text that had been right before the pass ran.

The mark is now decided by three signals in order. **Position** first, with
Markdown emphasis stepped over on the way to it, so a quotation with asterisks
around it is still a quotation. **Nesting depth** second, which is what tells a
closing guillemet from an opening one when both of its neighbours are spaces.
**The glyph** last, for a mark that only ever points one way. And what gets
written is not what was read: a closing mark takes the pair *its own opening
mark* took, which is why `„Wort"` comes out as a pair at all, and why a double
quotation inside a double quotation comes out as `„… ‚…‘ …“` whichever character
the model typed. The depth is forgotten at every blank line, heading, list item
and table row, so one unbalanced mark costs its own paragraph instead of every
paragraph after it.

The rest of the pass grew with it, and all of it is code rather than a prompt —
nothing here calls a model, and none of it costs anything:

- an em dash between two words becomes a spaced en dash in the languages that
  set one that way, which is the single most reliable thing an AI writing German
  reproduces from English;
- `1990-2000` becomes a span, while `2026-09-01` and `T-34` are left alone;
- `5"` after a digit with no quotation open is a measurement and becomes `5″`,
  while the `"` closing `"42"` stays a quotation mark;
- `don't`, `'90s`, `rock 'n' roll` and `dogs' bowls` each get the apostrophe
  they want, and none of them is mistaken for a quotation;
- four spaces become one, a space before a comma goes, `( innen )` closes on its
  content, three blank lines become one, and trailing whitespace goes — except
  the two spaces that are a line break in Markdown;
- HTML comments and characters escaped on purpose join fenced blocks, inline
  spans, links, addresses, tags, formulas and table alignment rows as things
  that are lifted out and put back untouched;
- and Polish, Czech, Slovak, Hungarian, Russian, Ukrainian, Greek, Swedish and
  Finnish now get their own marks rather than English ones.

### …and it can be pointed at a course that is already written

All of that runs when a page is stored, which was no help to the pages stored
before it existed, stored with the setting off, or stored by 4.6 and 4.7.

**Course → Settings → Punctuation** now runs the same rules over a course that
is already finished. One chapter and its pages have their own button beside
**Publish chapter**; one page has one in the inspector. It asks first: the button
runs the whole pass with the writing switched off and says how much would change
— “of 41 pages and 6 chapters, this would change 12 pages and 1 chapter” — and
only then offers to go through with it. The number in the dialog is the number
that changes, because it comes from the same run.

It runs whether or not the profile corrects new pages, which is the point: that
setting answers “correct the pages I am about to generate”, and this button is
somebody standing in front of a course they already have. It touches every
page's Markdown and title, every chapter's title and description, and the book
title and description, and it rewrites the outline from the titles afterwards. A
page that needed nothing is not written at all, so nothing goes newly out of sync
with a wiki over a change that never happened.

Over MCP: `fix_typography`, with `course_id`, an optional `chapter_id` or
`page_id`, an optional `language`, and `preview`.

## What was new in 4.7

### A course can be published into more than one BookStack

A course used to have one destination. Choosing a second one meant a second
course: the same outline, the same brief, the same pages generated and paid for
twice, and two things to keep in step by hand for the rest of their lives.

**Course → Publish → Destinations** is now a list. Add as many BookStack
instances as the course's profile defines — a staging wiki and a live one, the
wikis of two departments, a customer's install and your own — each with its own
shelf. **Publish everything** goes to all of them; each one also has a button of
its own, for the wiki that was behind. A destination has a switch: off keeps
everything already published there on record and leaves it out of the next push,
which is the difference between pausing a destination and removing one.

Each destination holds its own book, and that is not a detail: the books have
different ids and different slugs, and a page's cross references point *inside*
the wiki it is in, so the same page is written slightly differently into each. A
push knows what it last sent to each wiki separately, so the wiki that was
already current is skipped there and rewritten here, and nothing is ever
duplicated anywhere. A wiki that is down does not stop the others — its failure
is named in the log, the rest still go out, and only a push where every
destination failed is an error.

The counts fold across the destinations that are on, which is what makes them
worth reading: **published** means published in every one of them, **out of sync**
means at least one would be written to. Add a second destination to a finished
course and the whole course lights up as work outstanding, because it is.

Over MCP: `set_publish_targets` writes the list, `get_publish_status` reports
every destination with the book it holds and how much of the course is in it, and
`publish_course` takes an `instances` list to push to some of them.
`update_course`'s `bookstack_instance` still works and still means what it meant
in 4.6 — it *replaces* the course's first destination, so a client that switches
from one wiki to another does not quietly end up publishing to both. Adding a
second destination is `set_publish_targets`, which says out loud what leaving one
off the list costs.

## What was new in 4.6

### Punctuation set the way the language sets it

A model writing German opens a quotation with `„` and closes it with a straight
`"`. The two are one keystroke apart in the training data, it is not wrong
enough to notice while reading one page, and it is wrong on every page of a
five-hundred-page book — exactly the kind of error worth fixing with code
rather than with a sentence in a prompt, because a rule that runs beats a rule
that is asked for.

A generated page now has its punctuation set before it is stored: German gets
`„Wort“`, French its guillemets and the narrow spaces its typography asks for,
Spanish and Italian their own guillemets, English its curly marks and a real
apostrophe in `don't`. Every language gets `...` as one character and a spaced
hyphen as a dash.

It never touches anything that is not prose. Fenced blocks, inline spans, links
and their targets, bare addresses, HTML tags, formulas, a table's alignment row
and CourseForge's own cross-reference and cloze markers are lifted out before
the rules run and put back exactly as they were — a straight quote turned curly
inside a JSON sample is not a typographic improvement, it is a broken example,
and a course about a programming language is mostly examples. It reads position
rather than order, which is what makes the half-corrected pair the models
actually produce come out right. And it is idempotent, so a page written,
regenerated and re-imported is byte-for-byte the page written once.

Each profile decides for itself under **Profiles → Correct the punctuation of a
generated page**; what a new profile starts with is a setting an administrator
owns, and it is on.

### The baseline every course starts from is yours to set

Content details — learning objectives, a summary section, exercises, a minimum
length, an audience — are inherited downwards: catalogue, then course, then
chapter, then page. The catalogue end of that chain has always been a real
setting; what it never had was a way in. An installation that teaches one
subject to one audience had to open the file that ships with the release and
edit it there, which the next update then replaced.

Every element and every value is now a field on **Administration → Settings**,
under **Course defaults**. Set *Learning objectives* on, or a house minimum
length, or a standing audience, and every course that has not decided otherwise
follows — which is what "inherited" meant all along. They are ordinary settings:
only what you change is written, Reset hands the decision back to the release,
and `set_settings` over MCP reaches them by the same keys. They are generated
from the details catalogue rather than listed by hand, so an element added in a
later release arrives with its own field already in place.

### One course prompt, in both of the places it shows

The prompt a course is designed from is on the **Structure** tab beside the
outline and on the **Settings** tab, and it is one field — but each tab held its
own copy of it and only re-read it when a different course was opened. Saving it
in one place left the other showing what it had been, with *unsaved* lit up over
a change nobody had made, and **Save changes** on the Settings tab would then
push that stale prompt back over the one just saved next door.

Both boxes now follow the stored value, without either of them dragging an
unsaved outline or an unsaved course name along with it, and without either
overwriting an edit typed into the other and not yet saved — two boxes
disagreeing is a question for whoever typed in them, and silently answering it
by throwing one away is the worse half. The Structure tab also says *unsaved*
while an edit is only in the box, which is the state that made the two look as
though they disagreed in the first place.

### The research briefing has both halves

Course → **Details** → **Research** was the one Markdown box in CourseForge that
was still a plain textarea: headings, bullets and the list of sources all one
wall of grey, and no way to see the rendering at all, while the page beside it
has had both halves all along.

It is now the same split the Content tab gives a page: Markdown on the left,
highlighted as you type, rendered on the right, **edit / split / preview**, and
the same linked scrolling that keeps the two on the same passage. The page-only
markers are switched off — a cross reference and a cloze deletion mean nothing
in a briefing — and CodeMirror is still fetched on demand, so nobody who never
opens the tab pays for it.

### An invite can be taken back

Issuing an invite always closed the one before it, so cancelling one was
possible — at the price of publishing a second live code to a file on the server,
which is the opposite of what somebody who sent the first to the wrong address
is asking for. **Administration → Accounts** now has **Revoke** beside the open
invite: it closes the row and deletes `INVITE-CODE.txt` in one step, the code
stops working immediately wherever it has already been sent, and afterwards
there is no open invite at all. Accounts already created with it are untouched,
and the withdrawal is in the audit log as `invite.revoke`.

## What was new in 4.5

### Descriptions that are prose, read as prose

4.5.0 escaped a description paragraph that began "3. Install the plugin" on the
way out and read it back correctly — but only for outlines CourseForge had
written itself. An outline written freehand, which is what a model or an MCP
client produces, had nothing escaping it, and the length ceiling that was meant
to be the net only caught paragraphs over 200 characters. The paragraph that
actually turns up is one ordinary sentence of about a hundred and ten.

The result, on a real 600-word outline: a chapter and three pages nobody asked
for, and a book description cut from 835 words to 266. A title is now told from
a paragraph by shape as well as length — a paragraph ends like a sentence and
runs past a title's worth of words — and a freehand 600-word outline keeps every
chapter, every page and every word.

### Research the subject once, before the course is designed

A course about WordPress, a framework, an API or a standard is out of date the
moment the model's training data is. CourseForge could already tell whoever was
writing a page to look things up first — but that is *per page*, so a
two-hundred-page course researched that way searches the same handful of facts
two hundred times and gets two hundred slightly different answers to "which
version are we teaching".

4.5 moves the question up a level. The facts are established **once**, stored on
the course with the date they were established, and read from then on by the
outline and by every single page.

The client does the searching, which is the point: connect **Claude Code** and
it costs nothing.

```
get_research_brief   →  the assignment: current stable version and when it
                        shipped, what changed recently enough that a model
                        would get it wrong, what was deprecated and what
                        replaced it, where the documentation now lives
        ↓  Claude Code searches the web with its own tools
store_research       →  the findings, stamped with today's date
        ↓
get_structure_brief  →  designs the outline *against those findings*
get_page_brief       →  every page carries them too
```

`get_next_step` knows about it: a course that asks for research and has none is
sent to find it **before** the outline, because the outline is the decision every
page inherits — a chapter list built around a version that no longer exists
cannot be repaired by researching the pages underneath it.

- **`create_course` takes `web_research`**, so one call sets up a course whose
  every later brief asks for current facts.
- **Findings never expire on their own.** Everything that reports them says how
  old they are — "stored today", "stored 95 days ago – worth refreshing" — and
  deciding a briefing is too old is a person's call, not a timer's.
- **A new `research` connection scope**, so a token that researches cannot also
  delete a course.
- **The browser has the same door.** Course → Details → Research shows what a
  connected client found, and you can edit it or write your own.
- **Outline generation honours web research too.** It reached only pages before,
  which meant a course could be told to stay current and then have its chapter
  list designed entirely from memory.
- **The Claude Code CLI provider can search.** Running CourseForge on your own
  machine against your own subscription, `web_research` now hands the child
  process `WebSearch` and `WebFetch` and a turn budget to use them. It was the
  one provider that could genuinely go and look, and the one that had been told
  it had no tools.

### Descriptions worth reading

Book and chapter descriptions are now roughly **600 words** rather than a few
hundred characters — the course's own prospectus: what the reader will be able
to do, which ideas arrive in which order, what is assumed, what is commonly got
wrong.

That length breaks assumptions the outline format was built on, so the parser
was rebuilt around it. A description can now run to several paragraphs and keep
them; a paragraph that begins "3. Install the plugin" is escaped on the way out
and read back as prose rather than becoming a page nobody asked for; and a list
item too long to be a title is treated as the prose it is.

> **BookStack caps a description at 2000 characters of HTML** and answers 422 for
> anything longer. The full text stays whole in CourseForge — it is what the
> pages are written from — and the cover page gets as many whole paragraphs as
> fit, with the publish log saying how many were left off. Raise
> `app.bookstack_description_max` if your BookStack raised its own limit.

### Libraries

`@codemirror/state` 6.7.2, `@codemirror/view` 6.43.10, `@codemirror/search`
6.7.2 and `@lezer/php` 1.0.6. Everything else vendored was already current, and
MathJax stays deliberately at 3.2.2 — version 4 fetches font ranges from a CDN
at runtime, which an offline install cannot do. See
[assets/vendor/VENDOR.md](assets/vendor/VENDOR.md).

## What is new in 4

### The whole application, over MCP

CourseForge 3.2 offered a connected client six tools, all of them variations on
"here is a writing brief, give me the page back". That is still here, and it is
still the cheapest way to write a course: the writing happens inside the client,
on your own subscription, and the server never holds a credential.

Version 4 adds the other half — everything the browser can do:

```bash
claude mcp add --transport http courseforge https://your-install/api/mcp.php \
  --header "Authorization: Bearer cf4_..."
```

The endpoint is ordinary streamable HTTP with a bearer token, so it is not a
Claude feature — Codex takes the same connection in `~/.codex/config.toml`:

```toml
[mcp_servers.courseforge]
url = "https://your-install/api/mcp.php"
bearer_token_env_var = "COURSEFORGE_TOKEN"
tool_timeout_sec = 1800
```

The **Connect** screen writes the exact configuration for whichever client you
use, so neither of these has to be typed from memory.

> *"Create a Vue 3 course in CourseForge, design the outline, then queue the
> whole thing to Anthropic's batch queue and tell me what it will cost."*

Create courses, research the subject against what the web says today, design
outlines with the profile's own model, edit pages and chapters, set content
details at any level, manage tags, start and watch generation runs, publish to
BookStack, resolve cross references — and, for an administrator, manage
accounts, change any setting, rotate the cron token, read the diagnostics and
install an update. Eighty-odd tools in eleven groups.

A connection can be **narrowed to some of those groups**, so a token that only
writes pages cannot delete a course or read your settings. It inherits the role
of the account that made it, and inherits it *on every request* — demote somebody
and their connections lose the administrator tools immediately, rather than
whenever they happen to reconnect.

The endpoint speaks **both eras of the protocol**. Revision `2026-07-28` rebuilt
MCP as a stateless protocol with no `initialize` handshake and no session; every
client installed today still speaks the older one, and an old client has no way
to fall forward. So CourseForge answers `server/discover` for the new ones and
`initialize` for the old ones, on the same URL, with the same tools.

### Accounts, with roles

An installation is no longer one password in a JSON file.

- The first administrator is created from a **setup screen**, gated on the code
  in `INVITE-CODE.txt`. Somebody who can read that file can already read
  `config/`, so it proves exactly the right thing — and an installation that is
  reachable from the internet before you have finished setting it up is not a
  race you can lose.
- An administrator **creates accounts**, changes anybody's role afterwards,
  disables and deletes them. Deleting an account never silently deletes its
  courses: you choose between removing them and handing them to somebody else.
- Everyone's courses, profiles and tags are their own. An administrator can see
  and manage all of them, and a course opened by an administrator still resolves
  *its owner's* profile, tags and BookStack instance — never theirs.
- The last enabled administrator cannot be deleted, disabled or demoted, because
  an installation with no administrator can only be repaired from the file
  system.

### Everything is configurable in the UI

The configuration is now two layers. `config/defaults.json` ships with the
release and is replaced wholesale by an update. `data/config.json` holds only
what this installation changed, and nothing else touches it — so an update
brings new defaults and new prompt slots along with it without ever stepping on
a decision you made.

Every setting is declared once, in one place, and three things read that
declaration: the Settings screen, which renders a field per entry; the API,
which validates against it; and the MCP tools, which describe and change
settings without a second catalogue that could disagree. A setting added later
appears in all three without a line of frontend code.

That includes the **cron token**, which is what makes background work possible
at all. The Settings screen generates one and hands you the finished URL to
paste into your hosting control panel.

### Updates, from GitHub, in one click

An administrator can check whether a newer release exists and install it —
or turn on unattended updates at, say, five in the morning.

An update takes a backup first, stages the release, replaces the files, runs the
database migration in a *child process* so that a broken release cannot pass by
reusing the current one's connection, and rolls back automatically if the new
version fails to start. The backup is a single archive rather than a live tree,
because a directory full of executable PHP under the document root is an old
version of the application waiting to be served next to the new one.

### More providers, and batch generation that is worth using

CourseForge speaks the **Anthropic Messages API**, **OpenAI**, the **Google
Gemini Developer API** and **OpenRouter** natively — not through a compatibility
shim, because every one of those four reports at least one kind of failure with
an HTTP 200 and a body that has to be read properly. An empty course page is a
worse outcome than a loud error.

Everything else that speaks `/chat/completions` is a **preset**: Groq, DeepSeek,
xAI, Together, Fireworks, Cerebras, DeepInfra, Nebius, Moonshot, Z.ai, Mistral,
a LiteLLM proxy, and the local servers — Ollama, LM Studio, vLLM, llama.cpp —
which never ask for an API key and always let you type a model id by hand.

Batch queues are the point of all this. A course does not need to be written
quickly; it needs to be written well, and a provider's batch queue answers within
a day at about half the price. Write `claude-opus-5:batch`, or tick the box, and
the whole course goes to the queue.

- **Four queue shapes are implemented**, because there is no common one:
  Anthropic's inline Message Batches, OpenAI's upload-a-JSONL-file flow (which
  also serves Groq and every preset whose queue is OpenAI-shaped), Gemini's
  long-running operation, and OpenRouter's beta endpoint.
- **Work is split by bytes, not by row count.** OpenAI's 200 MB input limit binds
  at around 25,000 course prompts — half its 50,000-row cap — so chunking by rows
  silently produces failures.
- **Two expiry dates are tracked, not one:** when the batch dies, and when the
  results stop being downloadable. Gemini's batches expire after 48 hours
  returning *nothing*, and results are kept for between 29 days and six weeks
  depending on the provider.
- **An endpoint is asked whether it has a queue** rather than assumed, with three
  free GET requests. The most useful thing that probe catches is a provider that
  has a batch API but no compatible file upload, which would fail only on submit.
- **`estimate_run` tells you the size of it before you spend anything.**

## What was new in 3

The 3.x notes — the content-detail system, auto links, the prompt library, the
Markdown editor with 232 languages of syntax highlighting, diagrams and formulas
in the preview, and runs that survive a closed browser — are in
[docs.md](docs.md). All of it is still here.

## Upgrading

From **4.6**: nothing to do. The destination each course already has becomes the
first entry of its list, carrying its book, its shelf and its fingerprints, so
the first push after the upgrade sends exactly what it would have sent before —
nothing is republished. The columns that destination used to live in are still
written, as a copy of the first entry, so a rollback to 4.6 finds its book where
it left it.

From **3.x**: copy your `data/` directory across. The database gains its new
tables on first start, `users.json` is imported once into the accounts table and
renamed, and `data/config.json` is reduced to the settings you actually changed
so that the new defaults apply to everything else. An AI account with no type
recorded is still read as the OpenAI-compatible one it was.

From **2.x**: see [docs.md](docs.md). Take a copy of `app.sqlite` first.

## Licence

[MIT](LICENSE). The libraries vendored under `assets/vendor/` keep their own
licences, listed in [assets/vendor/VENDOR.md](assets/vendor/VENDOR.md).
