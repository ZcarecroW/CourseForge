---
title: What it costs
nav: What it costs
description: What you pay for, what a course of 30 pages costs at each quality level, and how to pay less - or nothing.
for: everyone
---

> [!SHORT]
> CourseForge and BookStack are free. You pay for web space and for the AI. A course of 30 pages usually costs between 2 and 12 US dollars in AI fees, depending on the quality level and the model - and next to nothing with a small model.

## What you pay for

| | Cost | Who gets it |
|---|---|---|
| **CourseForge** | free | nobody. It is [open source](https://github.com/ZcarecroW/CourseForge) |
| **BookStack** | free | nobody, unless you have it hosted for you |
| **Web space** | what your hosting package costs, often a few euros a month | your web host. Both programs usually fit into a package you already have |
| **The AI** | what is written, as shown below | the AI company you choose |

## How AI companies bill

They count [[token|tokens]]: pieces of words. A page of 2,000 words is roughly 3,000 tokens. What the AI **reads** is cheap; what it **writes** costs about five times as much. So the length of the pages decides most of the price.

Looking something up on the web is billed separately, usually about one cent a search.

## An example: 30 pages

A course of six chapters with five pages each, in US dollars:

| The pages are written by | Lean<br>1,500 words a page | Balanced<br>2,500 words a page | Thorough<br>4,000 words a page |
|---|---:|---:|---:|
| **Claude Opus 5.6**, the best quality | about 3 | about 6 | about 12 |
| **Claude Sonnet 5.6**, a good middle | about 2 | about 4 | about 8 |
| The same, through the [[batch queue]] | under 2 | about 3 | under 6 |
| **Claude Haiku 5.5**, small and fast, for everything | 0.15 | 0.60 | about 1 |

<details>
<summary>How this was calculated</summary>

Prices per million tokens, read and written, as of December 2026: Opus 5.6 4 and 20 dollars, Sonnet 5.6 2 and 10, Haiku 5.5 0.10 and 0.50. Web searches 10 dollars per thousand. In the first three rows, Opus researches and plans the course.

Assumed: 1.5 tokens per word; 800, 1,500 and 2,500 tokens of thinking for each page; one course briefing with 6 searches; one plan per chapter, with 6 searches on Balanced and 12 on Thorough; one check of every page on Thorough; the shared part of the instructions read from the provider's cache.

These are calculated figures, not a quote. Your course will differ, above all in the length of its pages. Models of other companies in the same class cost about the same: GPT-6.2 Sol is priced like Sonnet, GPT-6 Luna like Haiku.

</details>

Prices change. The current ones: [Anthropic](https://platform.claude.com/docs/en/about-claude/pricing), [OpenAI](https://openai.com/api/pricing/), [Google](https://ai.google.dev/gemini-api/docs/pricing), [OpenRouter](https://openrouter.ai/models).

## Before you start: how much will it be?

On the tab **Content**, choose what to write and click **How much will this use?** under the button. You see how many tokens these pages would take, before anything is sent or billed:

::shot estimate | Asked for the pages that are still missing in a course. Nothing has been written yet.

The table above gives you a feeling for what that is in money.

## What a course has really used

Open the course, then **Settings**, then **Tokens used**:

::shot usage | Every request CourseForge made for this course, as counted by the provider.

The amount in dollars is on your provider's website, usually under *Usage* or *Cost*.

## How to pay less

Sorted by how much it helps:

1. **Use an AI app you already pay for.** Claude, Codex and others can [write the course in CourseForge](mcp.md) as part of their subscription. CourseForge then spends nothing.
2. **Claim included credit.** Some subscriptions come with [API credit every month](ai-account.md#is-my-subscription-not-enough).
3. **Shorter pages.** Half the words is nearly half the price - and often the better course.
4. **A cheaper model for the pages.** Keep the best one for the outline; it is used only a few times.
5. **The batch queue.** Half the price for the pages, if you can wait up to a day. See [Runs and batches](runs.md).
6. **Correct the outline first.** A page you delete from the outline before it is written costs nothing.
7. **Start with two pages.** Choose **Write the next N pages** and look at the result before you have the other forty written.

## No surprises

- Nothing is written, and nothing is billed, until you press a button. **How much will this use?** tells you the size of it first.
- Pay in only what you are willing to spend, and leave automatic top-up switched off. See [Set a limit](ai-account.md#set-a-limit).
- A page that failed is tried again only a few times, never endlessly. And if one page after another fails for the same reason, such as a wrong key, the writing stops.
- **Stop** works at any time. Pages that are finished stay.
- Publishing, editing, tags, searching for repetitions and correcting the punctuation cost nothing. No AI is involved.
