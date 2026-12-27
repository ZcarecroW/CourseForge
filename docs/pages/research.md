---
title: Research
nav: Research
description: How CourseForge finds out what is true today, and passes it on to the outline and to every page.
for: everyone
---

> [!SHORT]
> An AI knows the world as it was when it was trained. So CourseForge has it look things up first, once for the whole course, and gives what it found to every page. You can read, correct or write these facts yourself.

## Three places to look things up

| | What it finds | When |
|---|---|---|
| **The course briefing** | What is current, what has changed, what is outdated | once, before the outline |
| **The chapter plans** | The exact names, numbers and examples the pages need | once per chapter |
| **A search on every page** | Whatever this page wants to know | on every page |

Your [quality level](quality-levels.md) decides which of them are used. No level uses the third: for a whole course it is the most expensive way to find the least. Switch **Search on every page** on for the one page that needs it, under [details](content-details.md#for-one-chapter-or-one-page). That page then ends with a list of its sources.

## The course briefing

::shot briefing | The briefing of a course, on the tab Details.

It is a short text: headings, a few points each, and the sources. The outline is designed from it, and every page reads it.

**You can change it.** What stands there counts more than what the AI believes. So this is also the place for facts of your own: *"Our opening hours are …", "Since May, form 27b has replaced form 27."*

Three ways to get one:

- **By itself**, before the outline is made, on every level except *As in 5.5*.
- **Research now**, or **Research again**, on the tab **Details**.
- **Write it yourself**, or paste it.

It needs an AI account that can search the web: Anthropic, OpenAI, Google or OpenRouter.

### How old is it?

The briefing always shows when it was made. It does not expire by itself, because only you know how quickly your subject changes. For a course about software, renew it when you go back to it after some months, and then have the pages that are affected written again.

### How long may it be?

12,000 characters, about four pages. It travels with every page, so a long briefing makes every page a little more expensive.

## Is what it finds always right?

It is right more often than what the AI remembers, but the internet contains nonsense too. Open one or two of the sources. If one is unreliable, delete what came from it before the pages are written.

## Limits

- Searching costs about a cent per search with most providers. The number is limited; **Searches per page** and the levels set it.
- A page in the batch queue of OpenAI or OpenRouter cannot search. CourseForge does not ask it to, and a run says so before it starts. Claude can.
- Models on your own computer cannot search. Write the briefing yourself, or let a connected AI app do it.

## From an AI app

`get_research_brief` hands out the assignment, the app searches with its own tools, and `store_research` stores what it found. That costs nothing on the server.

The order matters, because an outline built on outdated facts cannot be repaired page by page. `get_next_step` therefore says `needs_research` until something is stored. An app that cannot search says so and goes on without.

<details>
<summary>For administrators: the prompts and the setting behind it</summary>

The briefing reaches the AI through the prompt slot `research_block` in the group **Course structure**, either as `{{research_block}}`, with its date and a sentence around it, or as `{{research_findings}}` for wording of your own. It opens every request, ahead of the list of all pages. The slot **Researched facts – rules for the outline** says what an outline has to do with it. A course without a briefing sends nothing.

How many searches a course is researched with, if nothing else decides it, is `app.research_default_searches` under **Settings › General**; 8 as shipped.

</details>
