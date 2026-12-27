---
title: Profiles
description: A profile holds the AI accounts, wikis, models, language and house style a course is written with. You set it up once and use it for many courses.
for: everyone
---

> [!SHORT]
> A profile answers one question: who writes the course, in which language and style, and where can it be published? Make one and use it for all your courses. A second one is worth it as soon as something should be different, such as the language.

Open **Profiles** in the menu and click **New profile**. A profile has four tabs. For your first course you need only the first two.

| Tab | What you decide there |
|---|---|
| **Accounts** | Which AI company writes, and which wikis a course can go to |
| **Models & output** | Which AI model does what, the language, and how many pages are written at a time |
| **Content defaults** | What a page is normally made of, for every course with this profile |
| **Prompts** | The exact wording of the instructions to the AI. Nobody has to touch these |

Several courses can share a profile. Change the profile, and it changes for all of them - except where a course has decided something for itself.

## Accounts

### AI accounts

::shot ai-account | One AI account, at Anthropic.

1. Adds another account. You can have several, for example one for the outline and a cheaper one for the pages.
2. The company the AI comes from.
3. The key. How to get one: [Your AI account](ai-account.md).
4. Asks the company whether the key works, which models it may use, and whether it can use the [[batch queue]].

A stored key shows as `•••••••• stored`. It never travels back to the browser, not even to yours. Leave the field empty, and the stored one stays. Only if you choose another company does the field ask for a new key, because the old one belongs to the company it came from.

<details>
<summary>The kinds of account in detail</summary>

| Kind | What it needs |
|---|---|
| **OpenAI** | An OpenAI API key. The list of models is sorted out for you, because OpenAI's own mixes chat models with those for audio and search. |
| **Anthropic API** | A key that begins with `sk-ant-`. |
| **Google Gemini** (beta) | A Gemini API key. See [the note about Google's keys](providers.md#google-gemini). |
| **OpenRouter** | One key for the models of every company. Their names carry the company in front, as in `anthropic/claude-opus-5.6`. |
| **A preset** | A gateway that speaks the same language as OpenAI: Groq, DeepSeek, Together, Fireworks, xAI, Mistral, Cerebras, DeepInfra, Nebius, Moonshot, Z.ai, a LiteLLM proxy, or a program on your own computer - Ollama, LM Studio, vLLM, llama.cpp. The address is filled in; the local ones need no key. |
| **Custom OpenAI-compatible endpoint** | Any address you type. CourseForge finds out what it can do without spending anything. |

A key is kept only for the address it was entered for. Change the address, and the key has to be entered again, so that nobody can redirect a key to a server of their own by editing the field beside it.

</details>

> [!NOTE]
> Are the key fields grey, with a red mark? Then the server has not passed its [security check](security.md) yet.

### BookStack instances

::shot bookstack-account | One wiki. Add one entry for each BookStack you publish to.

1. Adds another wiki.
2. Its address.
3. The Token ID, and
4. the Token Secret. [Your BookStack](connect-bookstack.md) shows how to create them.
5. A [[look]] for this wiki, if you have made one.

A course chooses which of these wikis it goes to, and it can choose several - for example one to try things out and the real one. See [Publishing](publishing.md).

## Models & output

::shot models | Two models: one for the outline, one for the pages.

1. **Course outline**: designs the course, researches it and plans its chapters. A handful of requests per course, so use the best model you have.
2. **Course pages**: writes every page. Nearly all the money goes here. A good middle-class model is usually the right choice.
3. Loads the names of the models your key may use. You can also type a name.
4. Has the pages written in the provider's queue: within a day, at about half the price.
5. Nothing is stored until you press **Save**. If somebody changed the profile elsewhere since you opened it, CourseForge asks which version counts.

### The batch switch

It is offered for the pages only, and it is grey - with the reason under it - when your account cannot do it. Rewriting a single page is always done at once, whatever this says. What happens in the queue is explained under [Runs and batches](runs.md#batch-runs-half-price-within-a-day).

### Temperature and Max tokens

Leave both as they are. **Temperature** makes a model more or less adventurous; Claude, Gemini and the thinking models of OpenAI ignore it, and CourseForge does not send it to them. **Max tokens** limits the length of one answer; 0 leaves it to the provider. A page that hits the limit is reported as cut off and not stored.

### Language and pace

- **Course language**: what every course with this profile is written in. Pick one or type any language.
- **Pages generated in parallel**: how many pages this window writes at the same time. More is faster, but a new AI account may refuse too many at once. In the background, the [scheduler's setting](scheduler.md) counts instead.
- **Correct the punctuation of a generated page**: sets quotation marks, apostrophes and dashes the way your language does. See [Punctuation](typography.md).

## Content defaults

The house style: *learning objectives on, no diagrams, 2,000 words at most, written for nurses*. Everything here can still be decided differently in a course, a chapter or a page. What you leave alone follows the settings of the installation, and keeps following them.

It is the same list as on the **Details** tab of a course. See [Content details](content-details.md). The [quality level](quality-levels.md) for new courses can be chosen here too.

## Prompts

Every instruction CourseForge sends to an AI can be read and changed here, for this profile only. That is for people who know what they are doing; the shipped wording has been tested. A field that is emptied on purpose sends nothing, which is how a block of instructions is switched off. See [The prompt library](prompt-library.md).

## When a second profile is worth it

- **Another language.** The language belongs to the profile.
- **Trying things out**: a cheap model, and no wiki.
- **Large courses that can wait**: the same, with the batch switch on.
- **Another department**: its own wiki, and its own key with its own budget.

A course changes its profile on its **Settings** tab. Pages that are already written stay as they are.

## Deleting a profile

A profile that still has pages in a provider's queue cannot be deleted, because its key is needed to fetch them. The same goes for the AI account: it stays until its last batch is collected. Stop the run or let it finish first.

Courses that used the profile stay, and need another one before the AI can write in them again.

## From an AI app

Everything on this screen has a tool, among them `create_profile`, `add_ai_account`, `set_model_slot` and `set_profile_details`. Keys can be replaced that way, but never read. See the [list of tools](mcp-tools.md#profiles).
