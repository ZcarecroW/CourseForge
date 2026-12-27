---
title: Your AI account
nav: Your AI account
description: Where the AI comes from, how to get a key from Anthropic, OpenAI, Google or OpenRouter, how to set a spending limit, and where to put the key.
for: everyone
---

> [!SHORT]
> CourseForge brings no AI of its own. You either buy a small amount of credit from an AI company and paste its key into CourseForge, or you connect an AI app you already pay for. Five dollars are enough to try it.

## Two ways

| | **A key from an AI company** | **An AI app you already have** |
|---|---|---|
| How it works | CourseForge writes by itself, whenever you press the button | You tell the app - Claude or Codex, for example - to write the course, and it does so in CourseForge |
| What it costs | what is actually written, usually [a few dollars per course](costs.md) | nothing on top of your subscription |
| Can you close the browser? | yes | the app has to stay open |
| Good for | most people, and for teams | people with a Claude, ChatGPT or Google subscription who like to work in the app |
| Go on with | this page | [Working from an AI app](mcp.md) |

You can use both, even for the same course.

## Is my subscription not enough?

That is the most common surprise. A subscription such as Claude Pro or ChatGPT Plus pays for the **app**. A program like CourseForge comes in through another door, the [[API]], and that is billed separately.

There are two ways around it:

- **Some subscriptions include API credit every month.** You have to claim it once, in the billing settings. As of December 2026: [Claude Max, Ultra and Team](https://platform.claude.com/docs/en/about-claude/api-credits-for-subscribers), [ChatGPT Pro and Business](https://help.openai.com/en/articles/20001626-api-credits-benefit-for-eligible-chatgpt-subscriptions) and [Google AI Pro and Ultra](https://aistudio.google.com/docs/google-ai-plans). With it, you create a key as described below and pay nothing extra until the credit is used up.
- **Any other subscription** can still be used through the app itself: the right-hand column above.

## Which company?

If you have no preference, take **Anthropic** with Claude Opus for the outline and Claude Sonnet for the pages. That is what CourseForge has been tested with most, and it can look things up on the web.

| Company | Its AI | Good to know |
|---|---|---|
| **Anthropic** | Claude | Searches the web. Half-price queue. |
| **OpenAI** | GPT | Searches the web. Half-price queue. |
| **Google** | Gemini | Searches the web. A free allowance to try it - but what you send for free, [Google may read and use](https://aistudio.google.com/docs/terms); with billing switched on, it says it does not. Marked *beta* in CourseForge. |
| **OpenRouter** | nearly all of them | One key for every model, so you can compare. Takes a small fee when you buy credit. |

Sixteen more, and models on your own computer, are listed under [AI providers](providers.md).

## Get a key

The steps are the same everywhere: open an account, pay in a small amount, create a key, copy it. The key is shown **only once**, so paste it into CourseForge right away.

<div class="steps">

1. **Anthropic (Claude).** Sign in at [platform.claude.com](https://platform.claude.com/). Buy credit under [Billing](https://platform.claude.com/spending/billing); the smallest amount is 5 dollars. Then open [API keys](https://platform.claude.com/keys/api-keys) and click **Create key**. If you are asked how you want to connect, choose **Somewhere else**. The key begins with `sk-ant-`.

2. **OpenAI (GPT).** Sign in at [platform.openai.com](https://platform.openai.com/) - this is not the ChatGPT website. Buy credit under *Billing*; the smallest amount is 5 dollars. Then open *API keys* and create one. The key begins with `sk-`.

3. **Google (Gemini).** Sign in at [aistudio.google.com](https://aistudio.google.com/) and open *API keys*. New users find a key there already; otherwise click **Create API key**. The free allowance is enough for trying it out. For whole courses, set up billing on the same page.

4. **OpenRouter.** Sign in at [openrouter.ai](https://openrouter.ai/), buy credit, and create a key under *Keys*. You can give the key its own limit, which is a good idea.

</div>

## Set a limit

A key can spend money without asking you. Two settings make sure that there are no surprises:

- **Pay in only what you are willing to spend**, and leave automatic top-up switched off. When the credit is used up, writing stops, and nothing is lost: pay in again and choose **Retry the failed pages**.
- **Set a monthly limit** where the company offers one.

## Put the key into CourseForge

Open **Profiles**, choose your profile or make a **New profile**, and stay on the tab **Accounts**.

::shot ai-account | AI accounts in a profile.

1. **Add** a new account.
2. Choose the company here.
3. Paste the key. CourseForge stores it and never shows it again, not even to you.
4. **Check this endpoint** asks the company whether the key works.

This is the list that opens at number 2:

::shot providers | The four large ones are at the top, the others below. You can search.

Then choose the models on the tab **Models & output**, as shown in [Your first course](quick-start.md#1-say-who-writes), and click **Save**.

## If it does not work

| What you see | What it means | What to do |
|---|---|---|
| The key field is grey, with a red mark | The server has not passed its security check | An administrator opens **Security** and follows the instructions there |
| *401*, *invalid key*, *authentication* | The key is wrong or was deleted | Copy it again, completely, or create a new one |
| *credit balance is too low*, *insufficient quota*, *402* | The credit is used up, or was never paid in | Buy credit in the company's billing settings |
| *429*, *rate limit*, *overloaded* | Too many requests at once, or the company is busy | Wait; CourseForge tries again by itself. New accounts start with low limits that grow |
| *model not found* | Your account may not use this model, or its name is misspelt | Click **fetch list** and pick one from the list |

## Keep the key safe

Whoever has the key can spend your money. Do not send it by e-mail or chat, and do not write it into a course. If you believe somebody has seen it, delete it on the company's website and create a new one; that takes a minute, and your courses are not affected.
