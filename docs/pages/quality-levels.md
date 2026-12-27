---
title: Quality levels
description: One choice for how much a course spends on research, planning and checking - what you get for it, what it costs, and which one to take.
for: everyone
---

> [!SHORT]
> **Balanced** is right for most courses. Take **Lean** for short pages and drafts, and **Thorough** where mistakes are expensive or the subject changes quickly. You can switch at any time; finished pages stay as they are.

::shot quality | The four levels, on the tab Details of a course. The dialog for a new course asks the same.

## Which one?

| Your course | Level |
|---|---|
| A first draft, to see whether the idea works | **Lean** |
| Short pages to look things up | **Lean** |
| Staff training, school, hobby, most manuals | **Balanced** |
| Software, law, medicine, tax: anything that was different two years ago | **Thorough** |
| Anything where a wrong number does harm | **Thorough**, and somebody who knows the subject reads it |
| A course from before version 5.6 that should go on exactly as before | **As in 5.5** |

## What each level does

| | As in 5.5 | Lean | **Balanced** | Thorough |
|---|---|---|---|---|
| Looks up what is current before designing the course | - | yes | yes | yes |
| Plans each chapter before writing it | - | yes | yes | yes |
| Looks up the details for each chapter | - | - | yes, about 6 searches | yes, about 12 searches |
| Every page reads the pages before it | - | - | yes | yes |
| Checks each finished page against the facts | - | - | - | yes |
| Shortens what an earlier page already explains | - | - | - | yes |
| Words per page | 3,000 - 15,000 | 1,000 - 2,000 | 1,500 - 3,500 | 2,500 - 5,500 |
| Cost | | about a quarter less | about a third more | at least twice as much |

The cost is compared with the same course at 3,000 words per page and without research. [What it costs](costs.md) has examples in dollars.

New courses begin with **Balanced**. Courses made before version 5.6 are on **As in 5.5**, which adds nothing, until you choose something else: an update should not make a course more expensive without asking.

## Changing it

- In the dialog for a **New course**.
- On the tab **Details**, at any time.
- In the **profile**, for every new course that uses it.
- For everybody: **Settings › Course defaults**, by an administrator.

If you have decided something yourself - a page length, for example - your decision counts, not the level's. The tab **Details** lists what you decided, so that you can see why a level does not change it.

## What the parts do

**The course briefing** finds out what is true about the subject today, once, before the outline is made. See [Research](research.md).

**The chapter plan** divides a chapter between its pages before the first one is written: which sections, examples and facts belong to which page, and what a page may take as known. From Balanced on, the plan is researched and contains exact names, numbers and short examples. That matters more than it sounds. An AI that is only told *that* something has changed often still writes it the old way; given the details, it gets it right.

**Reading the pages before it** lets a page continue where the last one stopped, with the same words and examples. That is why the pages of a chapter are written one after another.

**The check** compares a finished page with the researched facts and with the earlier pages. It replaces single passages and leaves the rest word for word. You find every change, with its reason, on the tab **Content** under **context**.

## Reading and correcting the plans

::shot plans | The chapter plans, further down on the tab Details.

You never have to go there; plans are made by themselves. But a plan is the cheapest place to improve a course, because no page has been paid for yet. **Read and edit** opens it:

::shot plan | The plan of one chapter. Change it like any text, or say what should be different and have it rewritten.

If you change the outline after a plan was made, the plan stays in use, and the list says that the pages have changed. **Again** makes a new one. It asks first, because the new plan replaces the old one, including what you changed in it.

## Finding repetitions

**Repeated passages**, at the bottom of the tab **Details**, compares every page with every other one. No AI is involved, so it costs nothing, and it works in any language.

What it finds are candidates: a page may repeat something on purpose. **Compare** shows both passages side by side. **Correct** has the later page shortened.

## In the batch queue

In a provider's [queue](runs.md#batch-runs-half-price-within-a-day) all pages are written at the same time, so no page can read the one before it. The chapter plans keep them apart instead; missing ones are made before the batch is handed in. The checks of a Thorough course follow in a second run.

For the best result, have the course written in the background. For a large course on a small budget, use the queue.

## From an AI app

A connected app gets the same: the assignment to research, then the plan of a chapter, then its pages. It searches and writes on its own subscription, so no level costs anything on the server. `create_course` takes a `quality_level`, `set_details` changes it, and `find_overlaps` finds repetitions. See [Working from an AI app](mcp.md).
