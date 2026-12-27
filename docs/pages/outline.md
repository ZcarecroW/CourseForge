---
title: The outline
nav: The outline (Structure)
description: Designing the chapters and pages of a course, changing them, and what happens to pages that are already written.
for: everyone
---

> [!SHORT]
> The outline is the table of contents of your course. The AI proposes it, and you change it like any text. Pages that keep their title keep their text. This is the cheapest moment to improve a course: a line you delete here is a page nobody has to write.

Open the course and go to the tab **Structure**.

::shot outline | The outline of a course with five chapters.

1. The outline as text. One line is one chapter or page.
2. What it looks like as a course: chapters, pages, and under each page what it teaches. Pages that are *new*, *moved* or about to be *removed* are marked.
3. **Apply** makes your changes real. Until you press it, nothing happens to the course.
4. **Course prompt**: your description. **Design a new outline** starts again from it.
5. **Request changes**: tell the AI what should be different.

## Designing and revising

**Generate structure**, or later **Design a new outline**, sends your description to the best AI model of your profile. On most [quality levels](quality-levels.md) it first looks up what is current about the subject, so this can take a few minutes.

- **If no page has text yet**, the new outline is there at once, with its chapters and pages.
- **If the new outline would remove a page that has text**, nothing is changed. The outline waits in the editor, and CourseForge asks about these pages first.

**Request changes** keeps the outline and changes only what you say: *"merge chapters 4 and 5"*, *"a chapter on hygiene before the first recipe"*, *"fewer and longer pages"*.

**Have you changed the outline yourself and not applied it yet?** The AI does not see that, and its answer would replace your changes. So CourseForge asks first. Click **Cancel** and then **Apply**, and your changes count.

If somebody - or a connected AI app - has changed the outline while the AI was still working, the answer is not simply written over it. You find it in the editor and decide.

## Changing it yourself

```text
# Baking bread at home {{Baking, Beginners}}

From your first simple loaf to a sourdough you can rely on.

1. Your first loaf
   Bake a simple white loaf from start to finish.
   1. The recipe at a glance
      amounts; the timetable of the day; what the dough should look like
   2. Mixing and kneading {{Technique}}
      the order of the ingredients; kneading by hand; the windowpane test
2. Sourdough
   Make a starter, keep it alive, and bake with it.
   1. A starter in seven days
      the plan for each day; smell and bubbles; when it is ready
```

| The line | is |
|---|---|
| `# …` | the title of the book. There is exactly one. |
| Text below the title | the description your readers see on the first page of the book |
| `1. …` at the left edge | a chapter |
| Text indented below a chapter | the goal of the chapter: what readers can do afterwards |
| `1. …` indented below a chapter | a page |
| Text indented a little **more** than the page | the [[scope]]: what this page teaches |
| `{{Tag, Tag}}` | [tags](tags.md) for the book, the chapter or the page |

The numbers do not have to be right; CourseForge counts again. Bullets instead of numbers, `1)` instead of `1.` and stray blank lines are understood as well.

> [!TIP]
> A page title that looks like a whole sentence - long, with a full stop - is taken for a description. Put it in bold, `**Is bread healthy? What studies say.**`, and it is a title.

## Applying: what happens to written pages

CourseForge recognises chapters and pages **by their titles**.

| What you change | What happens |
|---|---|
| Move a page, even into another chapter | It keeps its text, its tags and its place in the wiki |
| Rename a **chapter** | It is recognised by its pages and stays the same chapter |
| Rename a **page** | It counts as a new page, and the old one is removed. To keep the text, rename it on the tab **Content** instead |
| Delete a page without text | It is gone |
| Delete a page **with** text | CourseForge names it and asks before it is deleted |

If something had already been published, CourseForge shows you the pages that are still in your wiki, with their links. It never deletes anything there.

If the outline was changed somewhere else since you began - in a second window, or by an AI app - **Apply** says so and changes nothing yet. You then choose: apply yours, load the other one, or go on editing.

An answer of the AI that is not an outline changes nothing at all.

## Scopes: how pages stay out of each other's way

The line under a page is the most important one in the outline. It names what **this page and no other** teaches:

```text
2. Your first loaf
   3. Letting the dough rise
      first rise; shaping; second rise; the finger test
   4. Baking and cooling
      preheating; steam; the knock test; why bread has to cool
```

Every page is written by an AI that knows the scopes of all the others. So the page about rising does not explain the knock test; it leaves it to the next page and points there.

A new outline comes with scopes. If some are missing - because you added pages by hand - click **Plan missing scopes** on the right. That is one request for the whole course.

Good scopes are short lists of things, separated by semicolons, not sentences.

## Tags in the outline

`{{Baking, Beginners}}` behind a title adds tags. They count whether you or the AI wrote them. Whether the AI may invent tags of its own is decided on the tab **Settings** of the course. See [Tags](tags.md).

## From an AI app

| Tool | What it does |
|---|---|
| `get_structure_brief` | Hands out the instructions for designing the outline, so that the app does it itself |
| `preview_structure` | Shows how a text is understood and, with a `course_id`, what applying it would create, keep and delete |
| `apply_structure` | Applies an outline. Refuses to delete written pages unless that is confirmed |
| `generate_structure` | Has the course's own AI model design or revise the outline. Costs money |
| `plan_page_scopes` | Plans missing scopes. Costs money |

See the [list of tools](mcp-tools.md#outlines).
