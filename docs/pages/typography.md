---
title: Punctuation
description: Quotation marks, apostrophes, dashes and spaces are set the way your language does it - by itself for new pages, and with a button for finished ones.
for: everyone
---

> [!SHORT]
> AIs often get quotation marks and dashes wrong, especially in languages other than English. CourseForge corrects them before a page is stored. It costs nothing, and program code is left alone.

## What it does

| Language | The AI writes | CourseForge stores |
|---|---|---|
| German | `„Wort"`, `Wort—Wort` | `„Wort“`, `Wort – Wort` |
| French | `"mot"`, `mot ;` | `« mot »`, `mot ;` with narrow spaces |
| Spanish, Italian, Greek | `"parola"` | `«parola»` |
| Polish, Hungarian | `"słowo"` | `„słowo”` |
| Czech, Slovak | `"slovo"` | `„slovo“` |
| Russian, Ukrainian | `"слово"` | `«слово»` |
| Swedish, Finnish | `"ord"` | `”ord”` |
| English and all others | `"word"`, `don't`, `'90s` | `“word”`, `don’t`, `’90s` |
| every language | `...`, `a - b`, `1990-2000`, `5"` | `…`, `a – b`, `1990–2000`, `5″` |
| every language | two spaces, a space before a comma, several blank lines | one space, none, one |

The language is the one in your [profile](profiles.md#language-and-pace).

## Correcting a finished course

Course › **Settings** › **Punctuation**. CourseForge first tells you what it would change - *"12 of 41 pages"* - and does it only when you agree.

A single chapter or page has the same button on the tab **Content**.

Corrected pages differ from the ones in your wiki, so they are marked as changed until you publish again.

## Switching it off

**Profiles** › your profile › **Models & output** › **Correct the punctuation of a generated page**. An administrator can decide it for everybody under **Settings**.

## What it never touches

Program code, links, addresses, formulas, HTML, tables' separator rows, lines drawn with hyphens, flashcard gaps and references to other pages. A curly quotation mark inside a piece of code would not be prettier; it would be a mistake.

Applying it twice changes nothing more.

<details>
<summary>How it decides</summary>

It reads a quotation mark the way a reader does: first by its position, because a mark that touches a word on one side has said which side it is on; then by its depth, so that a quotation inside a quotation gets the inner marks; and only then by what it looks like. One missing mark can confuse its own paragraph and nothing after it.

Titles in the outline are left alone while the AI writes, because pages are recognised by their titles.

A table only works when the row under its head is made of hyphens. If an AI or a pasted text draws that row with dashes, `| – | – |`, CourseForge shows and publishes it as `| --- | --- |`.

</details>

## From an AI app

`fix_typography` with a `course_id`, and if you like a `chapter_id` or `page_id`, a `language`, or `preview` to see first what would change.
