---
title: Quality levels
description: One choice for how much a course spends on research, planning and checking - what each level does, what it costs, and how to deviate from it.
---

A page that is current, does not repeat the others and gets its facts right costs more than one that does not try. How much more is worth it depends on the course, so CourseForge asks once: **which quality level?** The answer sets a dozen settings that would mean little one by one.

## The four levels

| | As in 5.5 | Lean | **Balanced** | Thorough |
|---|---|---|---|---|
| Course researched before the outline | - | yes | yes | yes |
| Chapters planned before they are written | - | yes | yes | yes |
| Plans researched, with checked excerpts | - | - | yes, about 6 searches each | yes, about 12 searches each |
| Pages continue the ones before them | - | - | yes | yes |
| Facts checked after writing | - | - | - | yes |
| Repeated passages corrected | - | - | - | yes |
| Words a page | 3,000 - 15,000 | 1,000 - 2,000 | 1,500 - 3,500 | 2,500 - 5,500 |
| Cost in tokens | | about a quarter less | about a third more | at least twice as much |

**Balanced** is what a new course starts on. Courses made before 5.6 are on **As in 5.5**, which adds nothing, until somebody chooses: an update must not make a running course more expensive.

The costs compare with the same course at 3,000 words a page without research. They are calculated for Claude Opus 5.6 with assumptions about thinking and search results, not measured on yours. **Settings › Tokens used** shows what a course has really used, by kind and per page.

## Choosing one

- In the **New course** dialog.
- On a course's **Details** tab, at any time. The level applies to what is written from then on and never touches a finished page.
- On a **profile**, for every course written with it, and under **Administration › Settings › Course defaults** for the whole installation.

A decision made by hand beats the level, wherever it was made: a page length set on the profile, a check switched off on one chapter. The Details tab lists what you decided yourself, so it is clear why a level does not change it. **Reset this level** below the switches drops those decisions and keeps the quality level.

## What the parts do

**The course briefing** establishes what is true about the subject today, once, before the outline is designed. See [Research](research.md).

**A chapter plan** is made before the first page of a chapter is written, in one request on the outline model. It divides the chapter between its pages: which sections and examples each page gets, what it introduces, what it takes as known, what it leaves to others. And it carries the facts to teach from - with **Research each chapter plan** on, exact names, signatures and short code excerpts from the current documentation. That matters more than it sounds: told only *that* something changed, a model writes about the new version from its memory of the old one.

**Write on from the earlier pages** gives each page the full text of the pages before it in its chapter. It continues them, with the same terms and examples. The pages of a chapter are then written one after another; different chapters still go side by side.

**Check facts after writing** compares the finished page with the briefing and the plan, and corrects what contradicts them. **Correct repeated passages** shortens a page where it explains again what an earlier page explains. Both answer with replacements for single passages, never with a new page, and the inspector's **context** tab shows each change with its reason.

**Thinking effort** is not part of any level. It changes how much a model thinks, hardly how long a page gets - the length settings do that.

## Reading the plans

**Details › Chapter plans** lists every chapter with its plan. Nobody has to go there: a run plans the chapters it needs. But a plan is the cheapest moment to correct a course, because no page has been paid for yet. Read it, edit it, or say what should be different and have it rewritten.

A plan stays in use when the outline changes. If the pages of its chapter changed, the list says so, and planning again is one button.

## Finding repetitions

**Details › Repeated passages** compares every page with every other - without a model, without tokens, across chapters. It works on the words two passages share, so it finds candidates: a page may recall something on purpose. **Compare** shows both passages side by side, **Correct** has the page model shorten the later one.

## In the batch queue

A batch writes all its pages at once, so no page can read the one before it. The chapter plans carry the coordination alone, which is what they are made for. They have to exist first: the scheduler plans the missing chapters, then sends the batch. The checks of a Thorough course follow as a run of their own when the answers are in.

For the best result on a course that is worth it, write live. For a large course on a budget, plan with research and write in the queue.

## Over MCP

A connected client gets the same: [`get_chapter_brief`](mcp.md#two-ways-to-write-a-course) hands it the planning first and then everything the chapter's pages need. It searches and writes on its own subscription, so on the server a level costs nothing. `create_course` takes a `quality_level`, `set_details` changes it, `find_overlaps` lists repetitions.
