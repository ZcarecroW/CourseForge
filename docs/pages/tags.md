---
title: Tags
description: Labels for courses, chapters and pages, which BookStack shows and can search for.
for: everyone
---

> [!SHORT]
> Tags are labels such as *beginner*, *recipe* or *2026*. Your readers see them in BookStack and can click them to find everything else with the same tag. You put them on yourself, or let the AI suggest them.

::shot tags | All tags of your courses, with how often each is used.

## Putting a tag on something

- **The whole course**: course › **Settings** › **Course tags**.
- **A chapter or page**: tab **Content** › click it › **tags** on the right.
- **Several at once, in the outline**: `{{Baking, Beginners}}` behind a title.

A tag can have a **value** as well: name *Level*, value *beginner*. BookStack then shows `Level: beginner`.

## Passing a tag down

Click the arrow on a tag to have it **inherited**: a tag on the course then also counts for every chapter and page, and a tag on a chapter for all its pages. That is useful for whatever is true of everything below, such as the subject, the audience or the edition.

## Letting the AI suggest tags

Switch on **AI tagging** in the course's **Settings**. The next time the AI designs or revises the outline, it suggests tags, which are shown in violet.

- **A tag you do not like** can be switched off with a click. It stays switched off, even if the AI suggests it again.
- **The tag pool** is a list the AI may choose from. Tick **Use only tags from this pool** if it must not invent others; CourseForge makes sure of it.

Tags *you* write into the outline count in any case, also with AI tagging switched off.

## What a tag may be called

Anything without commas, semicolons and curly brackets. The outline uses these to separate tags.

## The list of all tags

Under **Tags** in the menu you can rename a tag everywhere at once, change its value, or delete it from all courses. Afterwards the pages that carry it are marked as changed. Publish them again, and your wiki knows about it too.

## From an AI app

`list_tags`, `create_tag`, `update_tag`, `delete_tag`, `get_course_tags`, `attach_tag`, `detach_tag` and `set_tag_link`. See the [list of tools](mcp-tools.md#tags).
