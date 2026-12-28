---
title: Questions and answers
nav: Questions and answers
description: Short answers to what people ask before and after they start.
for: everyone
---

> [!SHORT]
> The questions we hear most, answered in a few sentences each. If something does not work, [Troubleshooting](troubleshooting.md) is the better place to look.

## Before you start

### Do I need to know how to program?

No. Making courses needs no technical knowledge at all. Installing CourseForge on a web server does need somebody who has set up a website before; it takes about an hour, once.

### Can I try it without a server?

Yes, on your own computer, if somebody shows you how: [Trying it on your own machine](installation.md#trying-it-on-your-own-machine). There is no public demo.

### Which languages can it write in?

Any language your AI model knows, including those that are not written in Latin letters. You set it in the profile. The menus of CourseForge itself are in English.

### Is the result any good?

Better than you may expect, and not perfect. A strong model with a precise course prompt writes pages that a professional would be happy to start from. They still need a reader who knows the subject. The quality level [Thorough](quality-levels.md) checks facts by itself, but it does not replace you.

### Will it make things up?

It can. CourseForge reduces it: it looks things up before writing, gives every page the facts it found, and can check pages against them. But no AI is free of mistakes. Read numbers, names, laws, dosages and safety advice with particular care.

### Who owns the texts?

Under the terms of the large AI companies, you do. Whether a text written by an AI is protected by copyright differs from country to country. If that matters to you, ask a lawyer rather than a program.

### What happens to my data?

Your courses are on your own server. What the AI needs in order to write - the course prompt, the outline, the text of neighbouring pages - goes to the AI company you chose. The large companies state that they do not train their models on what comes in through a paid API; free allowances are often treated differently, so check the terms of yours. Do not put personal data or secrets into a course prompt.

If nothing may leave your house, use a [model on your own computer](providers.md#the-presets).

### What does it cost?

The program is free. The AI costs a few dollars per course, or nothing extra if you use an AI app you already pay for. See [What it costs](costs.md).

## Making a course

### How long does it take?

The outline: one to five minutes. A page: half a minute to a few minutes, and several are written at once. A course of 30 pages is usually finished within the hour. In the [[batch queue]] it can take up to a day.

### Can I close the browser while it writes?

Yes, if you started with **Run in the background**. If you chose **write them now, in this tab**, the window has to stay open. In both cases, everything that is finished is kept.

### Can I write a page myself?

Yes. Open it and type. You can mix: some pages by you, others by the AI. It never overwrites a page unless you tell it to.

### Can it use my own documents?

Not as files. But you can paste text: facts for a single page under **context** in the page's panel, and what matters for the whole course into the **course briefing** on the tab **Details**.

### Can it make pictures?

It draws diagrams: flowcharts, timelines, mind maps, charts. It does not make photos or illustrations. You can add those in BookStack, or in the page with an ordinary picture link.

### The outline is not what I wanted

Do not repair it line by line. Improve the description - who is it for, what do they already know, where does it end? - and click **Design a new outline**. If it is nearly right, say what is missing under **Request changes**.

### Two pages explain the same thing

Open **Details**, then **Repeated passages**. CourseForge compares all pages with each other, shows you both places, and can shorten one of them.

### I deleted a page by mistake

A page that is taken out of the outline is deleted with its text, and CourseForge asks before it does that. If it had been published, the text is still in your wiki. Otherwise your administrator may have a [backup](updates.md).

## Publishing

### Do my readers need an account?

Not in CourseForge; they never see it. In BookStack you decide: open to everybody, or only for people who sign in.

### Can I publish somewhere other than BookStack?

Publishing goes to BookStack. But you can take every course along as Markdown files on the tab **Export**, for Typora, Obsidian, VS Code, GitHub, Notion and many others, with or without a wiki. See [Taking a course with you](export.md). And BookStack itself can export a book as PDF or as a web page.

### Can I read a course offline?

Yes. Open the course, go to **Export**, choose the program you read in and download the files. See [Taking a course with you](export.md).

### Can I change a published course?

Yes, whenever you like. Change the page, click **Publish everything**, and only what is different is sent. Links to the pages stay the same.

### What happens if I edit in BookStack?

Your change stays until CourseForge sends that page the next time; then it is overwritten. Decide on one place for changes.

### Does CourseForge delete pages in BookStack?

Never. If you take a page out of the course, it tells you that the page is still in the wiki and gives you the link.

## Working together

### Can several people use it?

Yes. An administrator [invites them](accounts.md). Everybody has their own courses and profiles; administrators see all of them.

### Can two people work on the same course?

A course belongs to one account. Administrators can open and change every course, everybody else only their own. An administrator can also [hand a course over](accounts.md#handing-a-course-to-somebody-else).

### Can colleagues use my AI key without seeing it?

A key is never shown to anybody, not even to you. But it belongs to your profile, and only you - and administrators - can use your profile. For colleagues, make a separate key with its own limit.

## Looking after it

### How do I get a new version?

An administrator sees it under **Updates** and installs it with one click, or lets it [happen by itself at night](updates.md). Your courses stay as they are, and there is a way back.

### Is it safe?

CourseForge checks its own server and refuses to store keys until its private files are out of reach. Passwords are stored in a form nobody can read. Still, install updates when they appear. The details are under [Security](security.md).

### Where can I ask or report something?

On [GitHub](https://github.com/ZcarecroW/CourseForge/issues). Never paste keys or passwords there; everybody can read it.
