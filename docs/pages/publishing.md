---
title: Publishing
nav: Publishing
description: Sending a course to your wiki, sending changes later, publishing to several wikis, and what to do when something goes wrong.
for: everyone
---

> [!SHORT]
> Choose a wiki once, then press **Publish everything** - now, and again after every change. CourseForge creates the book, keeps it up to date, and never creates anything twice.

This needs a BookStack that is entered in your profile. If you have none yet: [Your BookStack](connect-bookstack.md).

::shot publish | The tab Publish.

1. **Publish everything** sends the course to every wiki that is switched on.
2. **A wiki** the course goes to. The switch leaves it out for a while.
3. **The log** says what was done, line by line. It is kept on the server.

## Choosing where the course goes

<div class="steps">

1. Click **Add destination** and pick a wiki from your profile.
2. If the book should stand on a shelf, click **fetch list** beside *Shelf* and choose one.
3. Click **Save destinations**.

</div>

A course can have several destinations: one wiki for trying things out and the real one, for example, or one for each department. Each gets its own book, its own shelf and its own links.

> [!IMPORTANT]
> To pause a wiki, use its **switch**. If you **remove** a destination, CourseForge forgets which book it made there, and publishing to it again creates a second one.

## Publishing

| Button | What it sends |
|---|---|
| **Publish everything** | The book and every chapter and page that is new or has changed |
| **Book metadata only** | Only the book's title, description, tags and shelf |
| **Resolve auto links** | Only pages whose [links](auto-links.md) can be completed now |
| **Force overwrite** (a tick) | Everything, even what has not changed. It also repairs pages that somebody edited in the wiki |
| **Publish here**, on one wiki's card | The same as the first, for this wiki alone |

On the tab **Content** you can publish a single page or chapter.

Publishing goes on in the background, so you may close the window. Pages without text are left out.

## What the numbers mean

- **Published everywhere**: pages that are in every wiki of this course.
- **Out of sync**: pages that have changed since they were published. Publish again, and the number goes to zero.
- **Never published**: written, but not yet in this wiki.

## Good to know

**Publishing again never creates anything twice.** Every book, chapter and page is created once and then updated, so links from outside keep working. If your wiki loses its answer in the middle of creating a page, CourseForge looks for that page before it tries again.

**If something breaks off** - the wiki does not answer, the server restarts - publishing carries on where it stopped, by itself, waiting longer each time. One wiki that is down does not hold up the others.

**Changes made in the wiki are overwritten** the next time that page is sent. Make your changes in CourseForge.

**CourseForge never deletes anything in your wiki.** If you take a published page out of the course, you are shown what is still there, with links, so that you can delete it yourself.

**A page somebody deleted in the wiki** is created again when you publish the next time.

> [!TIP]
> No wiki, or a reader who prefers files? The tab beside this one gives you the course as [files to download](export.md).

## When it does not work

The card of the wiki and the log quote the wiki's own words.

| What you see | What to do |
|---|---|
| *BookStack's address answered, but not as BookStack's API does* | The address is not quite right, or something in front of the wiki asks for a sign-in. It has to let the server of CourseForge through |
| A message about a token or permissions | [Your BookStack](connect-bookstack.md#try-it) explains which permission is missing |
| *This course is being published right now* | It has already been started - by the scheduler, in another window or by an AI app. Wait until that is done |
| It was given up after many tries | Put the cause right and click **Retry**. It goes on where it stopped |
| Diagrams and formulas are shown as text | Your wiki needs a [look](bookstackdev.md) |

> [!NOTE]
> Without a [scheduler](scheduler.md), publishing is done by the open window, and a yellow note says so. Leave the window open until the log says *done*.

## What arrives in BookStack

| In CourseForge | In BookStack |
|---|---|
| Title and description of the course | A book, on the shelf you chose |
| A chapter and its goal | A chapter with a description |
| A written page | A page |
| Tags, including inherited ones | Tags |
| References to other pages | Links |

The scopes, the plans, the briefing and what you told the AI stay in CourseForge. They are notes for the writer, not for the reader.

<details>
<summary>What happens inside</summary>

Every item has a fingerprint of exactly what was sent, separately for each wiki. An item whose fingerprint has not changed is skipped. Moving a page to another chapter, or changing the order, sends the new place and not the text.

Pressing a button writes a **task** down on the server. The scheduler works through it in slices, and every item is recorded before the next one is looked at. Between failed attempts it waits half a minute, one, two, five, ten and then fifteen minutes; after `app.task_max_attempts` (20) it is given up until you press **Retry**. Two tasks for the same course never run at the same time.

The **Settings** tab of a course and the tool `update_course` know only one wiki, because most courses have only one. They change the first destination.

</details>

## From an AI app

`set_publish_targets`, `publish_course` (with `part: "book"` for the book alone), `resolve_links`, `get_publish_status` and `list_unresolved_links`. See the [list of tools](mcp-tools.md#publishing).
