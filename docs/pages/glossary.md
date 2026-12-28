---
title: The words, explained
nav: Words explained
description: Every special word these pages and the application use, in plain language, with an example.
for: everyone
---

> [!SHORT]
> You do not have to learn these words first. Wherever one of them is underlined with dots in these pages, point at it - or tap it - and it explains itself. This is the whole list.

## The course

### Course

One book in the making: what it should teach, its outline, its pages and where it is published. Everything you do in CourseForge happens inside a course.

On the **Courses** screen, one card is one course.

### Course prompt

The sentence or two that tell the AI what the course should teach, to whom, and how far it should go. The more precise it is, the better the course.

*"Spanish for a two-week holiday: ordering, asking the way and being polite, without grammar tables."*

### Outline

The table of contents of the course: chapters, and the pages in each chapter. The AI drafts it, you correct it, and only then are pages written.

It is plain text with numbers, so you can change it like any text. See [The outline](outline.md).

### Apply

The button that turns the text of the outline into real chapters and pages. Until you press it, nothing in the course changes.

### Scope

One line under each page of the outline that says what this page teaches, and no other page. It is what keeps two pages from explaining the same thing.

### Chapter plan

A short plan the AI makes for a chapter before it writes the pages: which facts, examples and sections belong to which page.

You never have to look at one. But it is the cheapest place to correct a course, because no page has been paid for yet.

### Course briefing

What the AI found out about your subject on the web before designing the course: what is current, what has changed, which advice is outdated.

### Quality level

One choice per course that decides how much effort and money go into research, planning and checking: Lean, Balanced or Thorough. See [Quality levels](quality-levels.md).

### Element

A building block a page can have: a summary, exercises, a table, a diagram, flashcards. You switch each one on or off, for the whole course or for one page.

### Content details

All the switches and numbers that say what a page is made of and how long it is. They live on the **Details** tab.

### Tag

A label on a book, chapter or page, such as *beginner* or *recipe*. BookStack shows it and can search for it.

## The AI

### AI model

The program that does the writing, such as Claude, GPT or Gemini. Models differ in how well they write and in what they cost.

### Provider

The company that runs an AI model and bills you for using it: Anthropic (Claude), OpenAI (GPT), Google (Gemini) and many others.

### AI account

The entry in CourseForge that says which provider to use and with which key. It is part of a profile. See [Your AI account](ai-account.md).

### API key

A long secret password that lets CourseForge use the AI in your name, and on your bill. You create it on the provider's website and paste it into CourseForge once.

Treat it like the number of your credit card: anybody who has it can spend your money.

### API

The door through which one program uses another. You never see it; you only need to know that "API access" is what CourseForge needs from an AI provider and from BookStack.

### Token

The unit AI providers count and bill in: a piece of a word. A page of 2,000 words is roughly 3,000 tokens.

Reading a token is cheap, writing one costs about five times as much. See [What it costs](costs.md).

### Prompt

The instructions sent to the AI. CourseForge writes them for you; you only fill in what your course is about.

### Web search

The AI looks something up on the internet while it works, instead of relying on what it remembers. Most providers charge about a cent for each search.

### Batch queue

A slower, cheaper lane some AI providers offer: you hand in all pages at once, get them back within a day, and pay about half.

## Writing and publishing

### Run

Pages being written by the server in the background, while you do something else. You can close the browser; the run carries on. See [Runs](runs.md).

### Profile

A saved set of answers to "who writes, in which language, and where does it go?". You make one once and use it for many courses. See [Profiles](profiles.md).

### BookStack

A free program for running your own website of books, a bit like a private Wikipedia. CourseForge publishes finished courses into it. See [Your BookStack](connect-bookstack.md).

### Wiki

A website made of pages people can read and edit together. In these pages it always means a BookStack.

### Destination

One wiki that a course is published to. A course can have several, for example one for staff and one for customers.

### Publish

Copying the finished pages into your wiki, where your readers see them. You can publish again at any time; only what has changed is sent.

### Shelf

BookStack's way of grouping books, like a shelf in a library. A published course becomes one book, and you can choose its shelf.

### Look

A set of extras that makes a wiki show coloured code, diagrams and formulas. You switch it on with one line of text. See [Better-looking pages](bookstackdev.md).

### Auto link

A reference from one page of the course to another ("as you saw in *Mixing and kneading*") that turns into a real, clickable link when the course is published.

### Markdown

A simple way to format text with ordinary characters: `**bold**` for bold, `##` for a heading, `-` for a list. Pages are stored this way.

You can ignore it: beside the text, the editor shows the page as your readers will see it. It becomes useful when you [take a course along](export.md), because a great many programs can read it.

### Export

Downloading a course as files to your own computer, to read it in another program or to keep a copy. See [Taking a course with you](export.md).

### ZIP

One file with several others packed into it. Your computer unpacks it: in Windows with a right click and **Extract All…**, on a Mac with a double click.

## The server

### Self-hosted

The program runs on a web server you rent or own, not at a company that offers it as a service. Your courses, your keys and your readers stay with you.

### Web host

The company that rents you space for a website. CourseForge runs on most ordinary ones.

### PHP

The programming language CourseForge is written in. Your web host has to offer it in version 8.5 or newer; you do not have to know anything about it.

### Scheduler

A clock on the server that wakes CourseForge up once a minute. It is what lets writing and publishing go on after you have closed the browser. See [The scheduler](scheduler.md).

### Cron

What most web hosts call their scheduler. If your host offers "cron jobs" or "scheduled tasks", that is it.

### Administrator

The person who runs this installation of CourseForge. Administrators see five more entries in the menu: Accounts, Settings, Prompts, Updates and Security.

### Invite code

A code that lets somebody create an account. The very first one is written into a file on the server, so that only the person who installed CourseForge can use it.

### MCP

A common language that lets AI apps such as Claude or Codex use other programs. Through it, an AI app can write your courses for you. See [Working from an AI app](mcp.md).

### Connection

The permission you give one AI app to work in your CourseForge. You decide what it may do and can take it back at any time.
