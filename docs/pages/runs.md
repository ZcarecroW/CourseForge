---
title: Runs and batches
nav: Runs and batches
description: Having a whole course written while the browser is closed - in the background, or in the provider's queue at about half the price.
for: everyone
---

> [!SHORT]
> **In this window** is right for a few pages you want to watch. **In the background** writes everything without you. The **batch queue** does the same within a day, for about half the price. Whatever is finished stays, in all three.

## Three ways to have pages written

| | Who works | Can you close the browser? | Price | What it needs |
|---|---|---|---|---|
| **In this window** | your browser | no | normal | nothing |
| **In the background** | the server | yes | normal | the [[scheduler]] |
| **Batch queue** | the AI company, when it has time | yes | about half | the scheduler, and a provider that has a queue |

The second and the third are called **runs**. A run is written down on the server before anything starts. It survives a closed window, a restart and a night.

::shot running | A run at work. The card stays on the tab Content until you remove it.

## Starting one

On the tab **Content**, choose what to write and press the blue button. Which way it offers depends on your profile:

- normally **Run in the background**,
- **Queue as a batch · half price**, if [the batch switch](profiles.md#the-batch-switch) in the profile is on.

*Or write them now, in this tab* stands below it, and under that **How much will this use?**, which [measures it first](#knowing-beforehand-what-it-will-use).

> [!NOTE]
> **There is only one button, "Generate"?** Then no scheduler is calling CourseForge, so nobody could work on a run. The pages are written in this window instead. An administrator can [set up the scheduler](scheduler.md) in five minutes.

## What happens in the background

Once a minute the scheduler wakes CourseForge up. It plans a chapter if it has no plan yet, writes one page after another, stores each as soon as it is finished, and stops when its time is up. The next minute it carries on. If the server cuts it off in between, nothing is lost but the page it was at, and that one is written again.

**Several at once.** An administrator can allow several workers ([Settings › Scheduler](settings.md)). Each takes a chapter of its own, because the pages of a chapter are written in order. Too many workers do not make it faster: the provider then refuses requests.

**If something goes wrong:**

- **The provider is busy or limits you.** The run waits and tries again, longer each time. That costs no money and does not count as a failure.
- **A page fails**, because an answer was lost, for example. It is tried up to three times.
- **It cannot work**, because the key is wrong or the model refuses. Then it is not tried again. The page turns red and says why.

## Batch runs: half price, within a day

Anthropic, OpenAI, Google, OpenRouter and Groq sell unused capacity: you hand in all pages at once and get them back within 24 hours, often much sooner, for about half the price.

<div class="steps">

1. **Preparing.** If chapters have no plan yet, the scheduler makes the plans first. The card counts them.
2. **Handed in.** CourseForge sends all pages, in several parts if there are many.
3. **Waiting.** The scheduler asks from time to time how far it has got. **Check now** on the card asks at once.
4. **Collected.** Finished pages are stored as they arrive. A page you have written in another way in the meantime is not overwritten.
5. **Checked**, on the quality level Thorough, in a second run.

</div>

What you should know:

- **All pages are written at the same time**, so no page can read the one before it. The [[chapter plan|chapter plans]] keep them apart instead. For the very best result, have the course written in the background.
- **A single page you rewrite is written at once**, never in the queue. So is the outline.
- **Leave the scheduler running.** Providers keep the results only for a while - Google throws away what is not finished after 48 hours.

<details>
<summary>Which provider has a queue, and its limits</summary>

| Provider | Unfinished work ends | Results can be fetched for | Notes |
|---|---|---|---|
| **Anthropic** | after 24 hours, not billed | 29 days | |
| **OpenAI** | after 24 hours | 30 days | |
| **Google Gemini** | **after 48 hours, and then nothing is returned** | about six weeks | needs billing switched on |
| **OpenRouter** | after 24 hours | 30 days | takes part of a batch if only some models can be queued |
| **Groq** and some other gateways | after 24 hours, Groq up to 7 days | 30 days | CourseForge asks the gateway, with your key, whether it has one |
| **Mistral**, programs on your own computer | - | - | no queue CourseForge can use |

The switch in the profile stores `:batch` at the end of the model's name, as in `claude-sonnet-5-6:batch`. That is CourseForge's own mark; it is removed before the request is sent.

</details>

## Stopping a run

**Stop this run** on its card. Finished pages stay, the others are simply not written.

- **In the background** it stops at once.
- **In a queue** it stops as soon as the provider confirms it. What the provider had finished by then is still collected - and billed.

A course can be deleted while a batch is on its way; CourseForge then stops the batch at the provider first. A profile or an AI account cannot, because its key is needed to fetch the pages.

## Knowing beforehand what it will use

Choose what to write, and click **How much will this use?** under the button. CourseForge puts the real instructions together, measures them and tells you how many [[token|tokens]] the AI would read and write, how many chapters are planned first, and how many web searches that takes. Nothing is sent to the AI, so asking is free.

It cannot name a price, because it does not know what your account pays. [What it costs](costs.md) has examples in dollars. Afterwards, **Settings › Tokens used** shows the real figures. AI apps ask with `estimate_run`.

## Old runs

A finished run stays as a line on the tab **Content** until you remove it. Records are deleted by themselves after a time that is set under **Settings › Batch and runs**.

## From an AI app

`estimate_run`, `start_run`, `list_runs`, `get_run`, `poll_run`, `cancel_run`, `delete_run` and `scheduler_status`. These are the tools that spend money. If an app does not need them, do not give them to it when you [connect it](mcp.md). See the [list of tools](mcp-tools.md#generation-runs).

## What it does not do

- Show a page while it is being written, word by word. A page appears when it is complete.
- AWS Bedrock, Google Vertex AI and Azure have no account type of their own. A [LiteLLM proxy](providers.md#the-presets) in front of them works.
