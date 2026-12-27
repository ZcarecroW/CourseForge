---
title: Better-looking pages
nav: Better-looking pages (BookStackDev)
description: Make your BookStack show diagrams, formulas, coloured program code and videos - with one line of text that you paste in once.
for: everyone
---

> [!SHORT]
> BookStack alone shows a diagram as a block of code, and a formula as a row of characters. **BookStackDev** teaches it to show them properly. You make a *look* in CourseForge and paste one line into BookStack. It takes five minutes, once.

::shot bookstack-page | The same page with a look: the diagram is a diagram.

Do your courses consist of text, tables and lists only? Then you do not need this.

## Set it up

<div class="steps">

1. **Make a look.** Open **BookStackDev** in the menu and click **New look**. Give it a name, such as that of your wiki. Everything is set sensibly already. Click **Save**.

2. **Say which wiki may use it.** Go to the tab **Link & wikis** and switch your BookStack on under **Your BookStack instances**. For a wiki that is not in your profile, type its address on the right.

3. **Copy the line** with **Copy the line**.

4. **Paste it into BookStack.** As an administrator there: **Settings**, then **Customization**, then the field **Custom HTML head content**. Save.

</div>

::shot look-line | The one line, and the wikis that may use it.

Open a page with a diagram and reload it. That is all. New versions of CourseForge bring their improvements by themselves; the line stays the same.

> [!NOTE]
> Is nothing different? Check that your wiki is switched on in step 2, with exactly the address you see in the browser. A wiki that is not on the list gets nothing.

## What it can do

::shot look | Each feature is a card with a switch.

| Feature | What your readers get |
|---|---|
| **Code blocks** | Program code in colour, with line numbers and a button to copy it |
| **Mermaid diagrams** | Flowcharts, timelines, mind maps and charts, drawn from text |
| **MathJax formulas** | Mathematics as in a textbook |
| **Light and dark toggle** | A button for reading in the dark |
| **Page styling** | Larger or softer text, a background picture |
| **Link embeds** | A link to a video on a line of its own becomes the video |
| **Audio player** | A link to an `.mp3` or `.m4a` file becomes a player |
| **External links** | Links to other websites are marked and open in a new tab |
| **Markdown editor** | A line break stays a line break in BookStack's own editor |

Switch off what you do not want. Your wiki only loads what is switched on.

One look can serve several wikis, and each wiki can have its own.

## Is that safe?

The line loads a script from *your* CourseForge into *your* wiki. CourseForge gives it only to the wikis on the list, and to nobody else. If the line has ended up somewhere it should not be, **Regenerate the link** makes a new one, and the old one stops working.

The programs that draw diagrams, formulas and code are loaded by your readers' browsers from public servers (CDNs), as on many websites. If that is not allowed in your house, an administrator can point the look to copies of your own.

<details>
<summary>For administrators: how it is served</summary>

```html
<script src="https://your-install/bs.php?k=<key>" crossorigin="anonymous"></script>
```

`bs.php` puts the settings of the look in front of a small loader, which fetches its modules through the same address. `crossorigin="anonymous"` makes the browser say which wiki is asking; any origin that is not on the list gets a 403 that names it. So the key is not a secret - it is in the head of every page of the wiki - and the list is what protects the line.

`bs.php` is the third public PHP file beside `api/index.php` and `cron.php`. The server configurations under [Security](security.md) already let it through. Its files carry a version in their address that changes with every release, so wikis pick up an update at once.

The libraries come in the versions current at this release: Shiki 4, highlight.js 11, Mermaid 12, MathJax 4, Font Awesome 7. Mermaid is held to the layout of version 11, so that published diagrams do not suddenly change their size. The addresses of the modules are under the advanced fields of each card.

**Conventions**, the third tab, compares the look with the prompts of every profile that publishes to such a wiki. The AI is told, for example, to write formulas between `\(` and `\)`. If you change that in the look, the tab shows which prompt no longer fits and offers the wording that would.

</details>

## From an AI app

In the group **Profiles**: `list_bookstackdev_profiles`, `create_bookstackdev_profile`, `update_bookstackdev_profile`, `rotate_bookstackdev_link`, `check_bookstackdev_conventions` and more. See the [list of tools](mcp-tools.md#profiles).
