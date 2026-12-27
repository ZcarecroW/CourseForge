---
title: Writing pages
nav: Writing pages (Content)
description: Having pages written, reading them, changing them yourself, and telling the AI what should be different.
for: everyone
---

> [!SHORT]
> On the tab **Content** you have the pages written, read them, and improve them - by typing, or by telling the AI what you want. Nothing that is already written is replaced unless you say so.

::shot content | The tab Content, with a page open.

1. **The pages.** Click one to open it.
2. **The writing** is started down here.
3. **The text.** Type into it as in any editor.
4. **The page as your readers see it**, with tables, diagrams and formulas. **edit**, **split** and **preview** above it choose what is shown.
5. **Save**, or `Ctrl` `S`. If you leave without saving, CourseForge asks. The AI works from what is saved, so save before you have a page rewritten or checked.
6. **The panel for this page**: its elements, its tags, and everything about having it rewritten.

If you click a chapter instead of a page, you can change its title and goal, publish it alone, or correct its punctuation.

## The coloured dots

| Dot | The page |
|---|---|
| <span class="dot dot--grey"></span>grey | is not written yet |
| <span class="dot dot--violet"></span>violet, slowly pulsing | is waiting in a run |
| <span class="dot dot--orange"></span>orange, pulsing | is being written right now |
| <span class="dot dot--blue"></span>blue | is written |
| <span class="dot dot--green"></span>green | is published and up to date |
| <span class="dot dot--orange"></span>orange | has changed since it was published |
| <span class="dot dot--red"></span>red | could not be written. Point at it to see why |

The list can be reduced to one kind, for example to everything **Not written yet**. A small chain beside a page means that it refers to other pages.

## Having pages written

::shot write | Below the list: what to write, and how.

1. Which pages the list shows.
2. A page that is not written yet.
3. **What to write**: all missing pages, only the next few, the failed ones, or everything once more.
4. **In the background**: the server writes, and you can close the browser.
5. **In this window**: you watch, and the window stays open.
6. **How much will this use?** says what it would take, before anything is written. Asking costs nothing.

In the background, or at half the price in a provider's queue, is what [Runs and batches](runs.md) explains. For two or three pages, this window is the simplest way.

On most quality levels, a chapter is [planned](quality-levels.md#what-the-parts-do) before its first page is written. The first page of each chapter therefore takes longer, and the pages of a chapter are written one after another, because each one continues the one before.

A page that is being written, or is waiting in a run, cannot be started a second time. That also holds when two windows, or two people, try it at once.

## Steering one page

Click the page and choose **context** on the right:

::shot rewrite | What the AI is told about this page alone.

1. **What this page alone teaches**: its [[scope]], the line under its title in the outline.
2. **Extra context for this page**: facts it has to respect. They count more than what the AI believes. *"We use fresh yeast." "The deadline is 30 days, not 14."* They are saved with the page and used every time it is written.
3. **Feedback for a rewrite**: what should be different this time. *"Shorter introduction." "The second example is wrong: …"*
4. **Rewrite this page**. The AI gets the old text, your feedback and everything it knows about the course. If the feedback is empty, it writes the page from scratch.
5. **Check this page** compares it with the facts CourseForge researched and with the pages before it. Single passages are corrected, the rest stays word for word, and every change is listed with its reason.

Under **details** you can give this page other elements or another length than the rest of the course. See [Content details](content-details.md).

## Writing and changing pages yourself

You can write any page yourself; the AI does not mind. Useful to know:

- **Two versions of a page.** Sometimes a page is written elsewhere while you are changing it: by a run, a connected AI app, or in a second window. Then CourseForge says **There are two versions of this page now**, and nothing is lost: your text is still in the editor, the other one is stored. Choose **Save mine over it**, **Load the other version**, or **Go on editing** and decide later.
- `#`, `**`, `-` and `|` are [formatting marks](glossary.md#markdown). The right-hand side shows what they do.
- `(🔗 Mixing and kneading)` becomes a link to the page with that title when you publish. See [Links between pages](auto-links.md).
- `Ctrl` `F` finds text, `Ctrl` `Z` takes a change back.

## The preview

It shows the page the way BookStack will show it once it has a [look](bookstackdev.md):

- **Program code** in colour, in 232 languages. A block can be copied, numbered and wrapped.
- **Diagrams** are drawn while you type. If one contains a mistake, you see which line it is in.
- **Formulas** are written between `\(` and `\)`, or between `$$` on lines of their own. A single `$` stays a dollar sign.

In the divided view both sides scroll together. The button with the two arrows switches that off.

<details>
<summary>How the language of a code block is recognised</summary>

AIs do not always say which language a code block is in, or they say the wrong one. CourseForge then reads the block and works it out, for the preview and the editor alike. It rather says nothing than guesses: a language is used only when it is clearly ahead of all others. Program output, a list of folders or a line of prose stays plain.

| The block says | What it takes to overrule it |
|---|---|
| nothing | a clear winner |
| `text`, `plain`, `none` | a strong winner, because the author may have meant it |
| a language | a very strong one |

A language that was worked out is marked **auto** in the head of the block. Point at it to see what happened.

</details>

## What the AI knows about a page

Every page is written in a request of its own. So that it fits into the course, that request contains:

- all chapters and pages with their scopes,
- the goal and the plan of its chapter, with the facts to teach from,
- the pages before it in the chapter,
- what the briefing found out about the subject,
- the elements and the length you chose,
- your extra context, and your feedback for a rewrite.

Why this is cheaper than it sounds is explained under [Tokens and caching](token-economy.md).

## Other small things

- **The number of words** stands below the text. Chinese and Japanese are counted by character.
- **Punctuation**: quotation marks and dashes are set the way your language does before a page is stored. The button in the panel does the same for a page you wrote yourself. See [Punctuation](typography.md).
- **Publish just this page**, in the panel, sends it to every wiki of the course.
