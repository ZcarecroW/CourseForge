---
title: Links between pages
nav: Links between pages
description: The AI notes where one page refers to another, and CourseForge turns these notes into real links when you publish.
for: everyone
---

> [!SHORT]
> *"As you saw in Mixing and kneading"* is more useful when you can click it. Switch on **Auto links**, and the AI notes such references while it writes. When you publish, they become links by themselves.

## Switching it on

Course › **Details** › **Auto links**, before the pages are written. **Auto links per page** says roughly how many there should be.

## How it works

While a page is written, the page it refers to may not exist in your wiki yet. So the AI only writes down the title:

```markdown
Knead until the dough passes the windowpane test (🔗 Mixing and kneading).
```

When you publish, CourseForge looks up where that page is and turns the note into a link. No AI is needed for that, so it costs nothing. If the course goes to two wikis, each gets links to its own pages.

You can write such notes yourself. The title should be exactly right, but small differences are forgiven.

## Are all links working?

At the top right of a course, two numbers beside a chain say how many of the references work. On the tab **Publish**, **Resolve auto links** tries again without publishing everything.

| What the note refers to | What your readers see |
|---|---|
| a page that is published | a link, with the page's real title |
| a page that is not published yet | the note, until the next time you publish |
| nothing CourseForge can find | the title in brackets, as plain text. The log mentions it |
| the page itself | plain text |

If you rename a page, CourseForge finds it by its new title the next time - or, if the title is very different, turns the note into plain text rather than linking to the wrong place.

<details>
<summary>How a title is matched</summary>

1. exactly as written;
2. ignoring capitals, punctuation and spaces;
3. as the beginning of a title, if only one begins that way: `(🔗 Mixing)` finds *Mixing and kneading*;
4. the closest title, if it is close enough.

Notes inside program code are never touched. The page you see in CourseForge always keeps the note; only the published copy contains the link. So publishing can be repeated as often as you like.

</details>

## From an AI app

`resolve_links` does what the button does, and `list_unresolved_links` lists the notes that lead nowhere, with the closest title for each.
