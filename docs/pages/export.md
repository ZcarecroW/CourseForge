---
title: Taking a course with you
nav: Export
description: Downloading a course as Markdown files for Typora, Obsidian, VS Code, GitHub or Notion, or as one single file - and how to open them.
for: everyone
---

> [!SHORT]
> Open the course, go to the tab **Export**, choose the program you want to read in, and click **Download**. You get the course as files on your own computer. No BookStack needed.

A course does not have to live in a wiki. You can read it offline, hand it to somebody, keep a copy, or put it into the notes app you use anyway. The files are in [Markdown](glossary.md#markdown), which a great many programs can read.

::shot export | The tab Export.

1. **Where will you read it?** The most important choice: every program takes something different.
2. **What you get.** Every file and its size, before you download anything. The arrow beside a file downloads that one alone.
3. **Download the ZIP** gives you all of them at once.

## Step by step

<div class="steps">

1. Open the course and click the tab **Export**.
2. Choose your program.
3. Click **Download the ZIP**. A ZIP is one file with all the others packed into it.
4. Unpack it: in Windows with a right click and **Extract All…**, on a Mac with a double click.
5. Open the result in your program, as described below.

</div>

## Why it asks for the program

A course is a book. A hundred pages are easily two megabytes of text, and hardly any program was made to show that in one piece. Some become slow, some refuse. So CourseForge divides the course the way a reader would: at its chapters, and if a chapter is still too much, between two pages. Text, tables and code are never torn apart.

| Program | What you get |
|---|---|
| **Typora** | One file per chapter. A chapter that would make Typora slow comes in two or more, called *(1/2)* and *(2/2)* |
| **Obsidian** | One note per page, in a folder for each chapter, with the page's tags |
| **VS Code** | One file per chapter, up to 1 MB |
| **GitHub** | One file per chapter, up to 500 KB, and a `README` that leads to them |
| **Notion** | One file per page, so that each becomes a page |
| **Another app** | You decide: one file per chapter or per page, and how large it may get |
| **One single file** | Everything in one, however large. Good for passing on or for turning into something else |

## Opening the files

### In Typora

**File** › **Open Folder…** and choose the unpacked folder. The files are listed on the left; start with the one that begins with `00`. Hold `Ctrl` (on a Mac `⌘`) and click to follow a link.

> [!TIP]
> Formulas look like `$x^2$` instead of being drawn? Switch them on once: **File** › **Preferences** › **Markdown** › **Inline Math**, and restart Typora.

### In Obsidian

Move the unpacked folder into your vault, or choose **Open folder as vault**. Every page is a note, and the links between them work as they are.

### In VS Code

**File** › **Open Folder…**, then open a file and press `Ctrl` `Shift` `V` (on a Mac `⌘` `⇧` `V`) to see it formatted.

### In GitHub

Open your repository, **Add file** › **Upload files**, and drop everything from the unpacked folder in. The `README` is shown on the front page and leads to the chapters.

### In Notion

Do not unpack anything. **Settings** › **Import** › **ZIP**, and choose the file as it is. Notion makes a page out of every file. It does not take over every link, so use its own list of pages to get around.

## What goes into the files

Further down on the same tab. Everything is set to what suits most people, so you need not touch any of it.

::shot export-options | What goes into the files.

| Setting | What it does |
|---|---|
| **One file holds** | A chapter, which is good for reading on, or a page, which is good for looking up and linking |
| **Largest file** | How large a file may get. The number beside it suits the program; change it if you know better |
| **Table of contents** | A list of all chapters and pages at the start, each a link to its place |
| **Descriptions** | The introductions of the course and of its chapters |
| **Numbers in front of the titles** | *3.2 Kneading* instead of *Kneading* |

**Formulas, code and diagrams count for more than their size** when you choose Typora, because they are what makes it slow. A chapter full of formulas is therefore divided earlier than one with plain text.

## How the headings are arranged

Markdown has six levels of headings, and a course needs some of them for itself. So everything inside a page moves down until it fits below the page's title:

| | One single file | A file per chapter | A file per page |
|---|---|---|---|
| The course | level 1 | in the file `00` | in the file `00` |
| A chapter | level 2 | level 1 | the folder |
| A page | level 3 | level 2 | level 1 |
| Sections inside a page | levels 4 to 6 | levels 3 to 6 | levels 2 to 6 |

If a page has more levels than are left, the deepest ones become a line in bold. Nothing is lost, and the outline in your program shows course, chapter, page and section where they belong.

## Good to know

**Links between pages work.** Where a page refers to another one, the file has a link that leads to it, also into another file. For that, the files have to stay together under the names they have.

**Pages without text are left out.** The tab tells you how many. Write them, export again.

**An export is a copy.** What you change in the files does not come back to CourseForge, and what you change in CourseForge is not in the files until you export again.

**Pictures from the web stay on the web.** They are shown as long as you are online.

**Your notes stay behind.** The scopes, the plans, the briefing and what you told the AI are not in the files. Neither are tags, except for Obsidian.

## When it does not work

| What you see | What to do |
|---|---|
| *The file is too large to render in Typora* | You chose **One single file** or a very large size. Choose **Typora**, and the course is divided |
| Typora is slow with one of the files | Make **Largest file** smaller, 150 for example, and download again |
| Formulas are shown with dollar signs | Your program has them switched off. For Typora see [above](#in-typora) |
| *This server cannot make ZIP files* | Download the files one at a time, or take **One single file**. An administrator can switch on PHP's extension *zip* |
| A link leads nowhere | A file was renamed or moved. Unpack the ZIP once more |

<details>
<summary>What happens inside</summary>

Files are made when you click, from the text as it is stored; nothing is kept on the server. The pages are looked at first and the files laid out, because a link can only be written once it is known where its target ended up.

On the way out, `\( … \)` becomes `$ … $`, other dollar signs get a backslash so that prices do not turn into formulas, headings move, references become links, and footnotes and link references get names of their own where several pages share a file. A code block a page forgot to close is closed.

A chapter is divided into as few files as the limit allows, and those are made about equally large. A page that is over the limit by itself is divided between its sections. The limit for Typora is 300 KB, with 500 bytes added for every formula and code block and 3,000 for every diagram. That comes from measuring Typora 1.14: up to there a typed letter takes about 40 milliseconds; in a file of 200 KB with 700 formulas it takes 130, and Typora falls behind. Files over 2 MB it does not open at all.

</details>

## From an AI app

`export_course` returns the list of files, and with `file` the text of one of them. An app that can write files on your computer, such as Claude Code or Codex, can put the whole course into a folder: *"Export the course 'Baking bread at home' for Obsidian into my vault."* See the [list of tools](mcp-tools.md).
