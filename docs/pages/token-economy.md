---
title: Tokens and caching
for: technical
description: What a page knows about the rest of the course, why that keeps pages from repeating each other, and how CourseForge keeps the prompt small and cached.
---

> [!SHORT]
> Why the pages of a course do not repeat each other, and why it does not cost more: every page is told what all the others teach, and the AI company charges only a fraction for what it has already read. If you only want to know what a course costs, read [What it costs](costs.md).

A page is written in a request of its own, so it knows about the rest of the course exactly what its prompt tells it. Two goals pull against each other here: a page should know enough about the others **not to repeat them**, and every page pays for whatever it is told. Since 5.3 CourseForge gets both.

## What a page is told

**What every page owns.** The outline carries a [scope](outline.md#scopes-how-pages-stay-out-of-each-others-way) under every page, and the page prompt carries the **course map**: every chapter, and every page numbered `chapter.page` with its title and scope.

```text
1. Foundations
   1.1 What a model learns - Supervised and unsupervised learning; features and labels
   1.2 Setting up the toolkit - Python 3.14 with uv; NumPy, pandas and scikit-learn
2. Your first models
   2.1 Linear regression - The hypothesis; least squares; reading coefficients
   2.2 Gradient descent - The loss surface; the update rule; learning rate
```

The model writing 2.1 can see that the update rule belongs to 2.2 and leave it there, naming that page instead of teaching it. The scopes are planned once, together, when the outline is designed - the one moment anything sees the whole course at once.

**Its own chapter.** The chapter's goal goes with every page of that chapter, and only that chapter's.

**The plan of its chapter.** On every [quality level](quality-levels.md) but *As in 5.5*, a chapter is planned before it is written, and every page of it is sent the plan: which sections, examples and facts are whose.

**What its neighbours actually say.** When pages of the same chapter are already written, the brief lists them with their section headings, read from the stored text. Plans drift; headings show where. They cost one line per heading, no extra request, and only the same chapter is shown - which is where overlap happens. With **Write on from the earlier pages** on, a page gets the full text of the pages before it instead. That sounds expensive and is not: each page only adds to the end of what the previous request already had cached, and a cached token costs a tenth or a twentieth of a fresh one. A batch submits every page at once, so it has no written neighbours and relies on the map and the plan.

## Ordered for the cache

Providers cache the **beginning** of a prompt: if a request starts with exactly the same bytes as a recent one, that prefix is read back at a fraction of the price. So CourseForge puts everything shared first, byte-identical for every page that shares it, and everything that differs last.

::diagram prompt-cache | The shared part comes first and is identical from page to page; only the short brief at the end is paid in full.

| Provider | What CourseForge sends |
|---|---|
| **Anthropic** | A cache breakpoint behind the course map, the chapter with its plan, the system text, and the last of the earlier pages. A request sent once - an outline, a scope plan - gets none, because a cache write costs a quarter more and would never be read. Batches use the one-hour cache. |
| **OpenAI** (gpt-5.6 and later) | An explicit cache point behind each shared part and `prompt_cache_options.mode: explicit`, so only the shared part is written - these models bill cache writes. Plus `prompt_cache_key`, which keeps a course's pages where its cache is warm. Earlier models: the key, and the shared part first. |
| **Google Gemini** | The shared parts open the system instruction, which is what implicit caching keys on (4,096 tokens minimum on current models). |
| **OpenRouter** | `cache_control` markers for Claude, Gemini and Qwen upstreams, and `prompt_cache_key` for every model. |
| **Everything else** | The shared part first, in one system message - the order any automatic prefix cache needs. |

> [!IMPORTANT]
> If you edit the prompt library, keep anything that differs from page to page in `page_user`, never in the shared segments or in `page_system`. One changed byte early in a prompt is a cache miss for everything after it. See [The prompt library](prompt-library.md#how-a-page-prompt-is-assembled).

## The numbers

Measured on a course of 20 chapters × 7 pages with six-hundred-word chapter descriptions, all pages written, building every page's prompt with the old code and the new:

| Per page | 5.2 | 5.3 |
|---|---:|---:|
| Prompt size | 138,832 characters (about 35,000 tokens) | 47,464 characters (about 12,000 tokens) |
| Identical for every page of the course or chapter | the system text, and only when no page had tags | 35,727 characters |
| Building the prompt | 18 ms, 10 MB peak | 7 ms, 6 MB peak |

That is **two thirds less input before any cache**, and with Anthropic's cache reading the shared part at a tenth of the price or less - a twentieth on Claude Opus 5.5 and Sonnet 5.5 - a little over **nine tenths less billed input** on a live run. Building a prompt also stopped reading the text of every page of the course, which a batch used to do once per page.

5.2's single cache breakpoint sat on a part of the prompt that differed for every page as soon as pages had tags, so it paid the cache-write premium on every page and was never read back. That is the kind of mistake the byte-identical-prefix rule exists to prevent.

## Where the money goes

On a cached live run, input is the small part. What costs is output, and most of that is the page itself - so these are the levers, strongest first:

1. **The length of a page.** Half the words is close to half the price.
2. **The model.** A course on Sonnet costs about half of one on Opus.
3. **Searching.** A provider bills a search apart from tokens, and what it finds is read as input. Researching twenty chapter plans finds more than having two hundred pages search, for a fraction.
4. **Thinking effort.** It changes the thinking, hardly the length of the page.

**Settings › Tokens used** on a course shows what its requests really used, as the provider counted them: briefing, outline, chapter plans, pages and checks apart, how much came from the cache, and what a finished page took on average.

## Over MCP: a chapter at a time

A client writing a whole course in one conversation has a problem no cache solves: a hundred pages do not fit its context. It summarises what is behind it and carries on - and the researched facts and the course map are among what is summarised away.

So `get_chapter_brief` hands out a chapter: everything its pages need, once. The next chapter brings everything again and needs nothing from the last one, so it can be given to a fresh context or a subagent. That is also less to send than a brief per page: for 140 pages, a little over half. See [Connect an AI client](mcp.md#two-ways-to-write-a-course).

`get_page_brief` is for a single page. Its shared parts come with ids, and a client that passes them back as `known_context` is not sent the same text again - except for the researched facts, which always come along.

## Practical advice

- **Plan scopes.** A course with scopes writes better pages *and* the scopes are what make the map useful. **Plan missing scopes** on the Structure tab fills them in for an older outline in one request.
- **Write in chapter order** when writing live, so later pages see their neighbours' headings.
- **Choose the quality level per course**, not per habit: Lean for a first draft, Thorough where being wrong is expensive.
- **Use the batch queue** for whole courses you can wait a day for: about half price on top of caching where the provider caches batch requests.
- **Keep the research briefing short.** It rides in the shared part of every page (cached, but not free).
- **Research live on Claude when a page searches a lot.** Live pages use the search tool that filters results before the model reads them; queued pages use the basic one, at half the price per token.
- **Estimate first.** From an AI app, `estimate_run` measures the real prompts and reports tokens before anything is spent.
