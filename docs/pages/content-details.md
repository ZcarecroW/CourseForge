---
title: Content details
nav: What a page contains (Details)
description: Exercises, summaries, tables, diagrams, flashcards, and how long a page is - switched on or off for a whole course, a chapter or a single page.
for: everyone
---

> [!SHORT]
> The tab **Details** is where you decide what every page of the course is made of. Leave a switch alone, and it follows the profile. Whatever you decide applies to pages written **from now on**; finished pages stay as they are.

Open the course and go to the tab **Details**. At the top, the [quality level](quality-levels.md) decides how much effort goes into the course. Below it:

::shot elements | On the left what a page contains, on the right how much of it.

## The three-way switch

| Position | What it means |
|---|---|
| **↳ on** or **↳ off** | It follows the level above, which is the profile, and currently that means on - or off |
| **On** | Always on here, whatever the profile says |
| **Off** | Always off here |

The numbers on the right work the same way: a grey number is inherited, a dark one is yours, and the ✕ beside it takes yours back.

**Reset this level** takes back everything you decided here, except the quality level.

## For one chapter or one page

Go to the tab **Content**, click the chapter or page, and choose **details** on the right. It is the same list, for this one alone. Typical uses: a chapter that is only exercises, or the one page that needs a long table.

At the bottom of the tab **Details**, **Decided below the course** lists every chapter and page that deviates, and takes the deviation back with one click.

## The elements

::elements

If you switch an element off, the AI is told not to use it. That is not the same as saying nothing: models have habits, and many add a summary to everything unless they are asked not to.

**Anki cloze cards** are flashcards with a gap: *"Bread is baked at {{c1::230 °C}}."* They stand at the end of a page, and you can copy them into the free learning program [Anki](https://apps.ankiweb.net/).

## The values

::values

**The length is the most important number here.** It decides most of the price, because writing is what AI companies charge for. It also decides how much pages repeat each other: a page with a small topic and 3,000 words to fill takes from its neighbours. If a course feels long-winded, set a lower maximum.

If you decide only one of the two lengths, the other follows it, so that the two never contradict each other.

## Who decides, in the end

::diagram inheritance | The nearest decision wins.

| Level | Where | For what |
|---|---|---|
| **Installation** | **Settings › Course defaults**, by an administrator | What is normal for everybody here |
| **Quality level** | the course's **Details** tab | Research, planning, checking and length, in one choice |
| **Profile** | **Profiles › Content defaults** | A house style for several courses |
| **Course** | the course's **Details** tab | This course |
| **Chapter** | tab **Content**, panel on the right | This chapter |
| **Page** | the same | This page |

Only deviations are stored. So if an administrator changes the normal case, every course follows that has not decided differently - also the ones that already exist.

## For administrators and developers

**Settings › Course defaults** shows the same list without a third position, because there is nothing above it to follow.

A new element or value of your own is one entry under `details` in `config/defaults.json`, together with the two prompt slots that are sent when it is on and when it is off. The screens and the tools for AI apps pick it up by themselves.

| Tool | What it does |
|---|---|
| `get_detail_catalogue` | Every element and value, with its default |
| `get_details` | What applies to a course, chapter or page, and who decided it |
| `set_details`, `reset_details` | Decide, or follow again: `1` for on, `-1` for off, `0` for follow |
| `list_detail_overrides` | Every chapter and page that deviates |
| `set_profile_details` | The same for a profile |
