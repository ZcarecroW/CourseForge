---
title: Troubleshooting
nav: Something does not work
description: The problems people really run into, sorted by where they happen, and what to do about each.
for: everyone
toc: 2
---

> [!SHORT]
> Read the message first; CourseForge tries to say what is wrong and what helps. Then look for it on this page. Administrators: **Settings › Installation check** and **Security** name most causes by themselves.

## Writing pages

### Nothing happens when I press the button

Look at the small text below it. Most often, the course has no profile, or the profile has no AI account. Open the course › **Settings** › **Profile**.

### A page turned red

Point at the red dot: the reason is shown there, in the AI company's own words. The most common ones:

| Reason | What to do |
|---|---|
| *credit balance is too low*, *insufficient quota* | Buy credit with your AI company, then **Retry the failed pages** |
| *invalid key*, *401* | The key was deleted or is not complete. Enter a new one in the profile |
| *overloaded*, *rate limit*, *429* | The company is busy, or limits you. CourseForge waits and tries again by itself. If it happens often, lower **Pages generated in parallel** in the profile |
| *cut off by the output limit* | The page got too long for the model. Set **Max tokens** in the profile to 0, or lower the maximum length under **Details** |
| *refused*, *declined* | The model does not want to write about this. Word the page's title and scope more matter-of-factly, or use another model for this page |
| *model not found* | Click **fetch list** in the profile and choose a model from it |

### The connection was lost while a page was being written

Just wait. Many web servers cut a connection after a minute or two, while the AI is still writing. CourseForge goes on, and your browser fetches the finished page as soon as it is there.

If pages fail with this message again and again, your web host ends the program together with the connection. Then have the pages written [in the background](runs.md), which works in short steps.

### "Run in the background" is missing

No [scheduler](scheduler.md) is calling CourseForge, or it has stopped. The pages can still be written in the window. An administrator sees the reason under **Settings › Scheduler**.

### A run does not get any further

Click **Check now** on its card. If it is waiting for a busy provider, it says so and goes on by itself. If it says that the scheduler has stopped, an administrator has to look at the cron job at the web host.

In the [batch queue](runs.md#batch-runs-half-price-within-a-day), several hours without a change are normal.

### "This page is already being written"

A run, another window or a connected AI app is working on it. Wait until it is finished. If something broke off, the page becomes free again after three minutes.

### "There are two versions of this page now"

The page was written again while you were changing it - by a run, an AI app or in a second window. Nothing is lost: your text is in the editor, the other one is stored. If you need parts of both, choose **Go on editing**, copy your text into a document of your own, and then load the other version.

### "Stopped: page after page failed for the same reason"

Whatever stopped these pages would have stopped all the others as well, so CourseForge did not even try them. The reason stands behind it; it is usually the key, the credit or the model. Put it right, and choose **Write all missing pages** again.

### Pages repeat each other

**Details › Repeated passages** finds the places and shortens them. For the future: choose a [quality level](quality-levels.md) that plans the chapters, set a lower maximum length, and check that every page in the outline has a line saying what it teaches (**Plan missing scopes**).

### A page ignores what I told it

Write facts about one page under **Extra context for this page**, and facts about the whole course into the **course briefing**. Both count more than what the AI believes. Then have the page rewritten; pages do not change by themselves.

### The facts are out of date

Choose a quality level with research, renew the course briefing, and have the page rewritten. Research needs an AI account that can search the web: Anthropic, OpenAI, Google or OpenRouter.

### The temperature has no effect

Claude, Gemini and the thinking models of OpenAI do not take it any more. That is normal.

## The outline

### CourseForge wants to delete pages

You have renamed or removed them in the outline. Click **Cancel** and put the old title back. To rename a page and keep its text, do it on the tab **Content**.

### A page is taken for a description

Its title looks like a sentence. Put it in bold: `1. **What is yeast? And what does it do.**`

### The new outline is in the editor but not applied

It would have removed pages that have text, or somebody changed the outline in the meantime. Read it, change what you want to keep, and click **Apply**.

## Publishing

### There is no wiki to choose from

The course's profile has none. Add it under **Profiles › Accounts**, as shown in [Your BookStack](connect-bookstack.md#put-it-into-courseforge).

### Publishing fails

The card of the wiki quotes the message. [Your BookStack](connect-bookstack.md#try-it) and [Publishing](publishing.md#when-it-does-not-work) explain the usual ones. CourseForge tries again by itself, longer apart each time; **Retry** starts at once.

### There are two books now

The destination was removed and added again, so CourseForge had forgotten its first book. Delete one of them in BookStack. To pause a wiki, use its switch.

### Somebody changed a page in BookStack

CourseForge does not notice, and overwrites it the next time it sends that page. If you want your version back now, tick **Force overwrite** and publish.

### Diagrams, formulas and code look raw

BookStack needs a [look](bookstackdev.md) for that. If you have one: is the wiki switched on in it, with exactly the address the browser shows?

### Typora does not open the exported file

*The file is too large to render in Typora* means that it is larger than 2 MB. On the tab **Export**, choose **Typora** instead of **One single file**: the course then comes in files Typora can handle. See [Taking a course with you](export.md#in-typora).

### Formulas show dollar signs in Typora

Typora has them switched off at first. **File** › **Preferences** › **Markdown** › **Inline Math**, then restart Typora.

### A link is only text

The page it leads to is not published yet, or has another title. Publish everything; the log names what it could not find. See [Links between pages](auto-links.md).

## Signing in, keys and security

### "Your session has ended"

For safety, you are signed out after eight hours without doing anything; an administrator can change that time. Enter your password, and you go on where you were. What you had not saved yet is still there.

### I have forgotten my password

An administrator sets a new one. If you are the only administrator: [If nobody can get in any more](accounts.md#if-nobody-can-get-in-any-more).

### "Too many failed attempts"

Wait fifteen minutes.

### The fields for keys are grey

The server has not passed its security check. An administrator opens **Security** and follows the instructions.

### The security check says "could not be taken"

The server cannot reach its own address. Enter the right one under **Settings › General › Public address**. If your web host does not allow a server to call itself, make sure by hand that `https://your-address/data/app.sqlite` gives an error, and accept the risk at the bottom of the screen.

### The security check says "hands out its private files"

Put the server right first, as described there. Then create new keys with your AI company and in BookStack, and enter them: the old ones may have been read.

## Installing and updating

### The page stays white

Nearly always an old PHP version. CourseForge needs 8.5.13 or newer. Web hosts often leave old websites on an old PHP; you can change it for each address.

### "The server is not configured correctly"

`config/defaults.json` is missing. Copy all files of the release again.

### The first screen cannot write the code

Allow PHP to write to the folder `data` (permissions 775), and reload.

### I have lost the first code

Open the file again; the screen says where it is. If the file is gone as well: delete the open row in the table `invites` of `data/app.sqlite` and reload the page. A new code is written.

### The check for updates fails with 403

GitHub answers only 60 questions an hour for all websites on your server together. The screen says when it will answer again. A GitHub token under **Settings › Updates** raises the limit.

### An update was undone

The log under **Updates** says which test failed. The version before is running again, unchanged. Common causes: the web server may not write to some of the files, or the space ran out.

### After an update something looks wrong

Reload the page with `Ctrl` `F5`.

## AI apps

### Every request is refused (401)

The key is not complete, or the connection was revoked. On some Apache servers the key gets lost on the way; make sure that the file `.htaccess` was copied along, or use the address that contains the key.

### Claude cannot reach CourseForge

A custom connector is called from the internet, not from your computer. So CourseForge has to be on a public address with https. An installation on your own computer or in a company network can be used with Claude Code instead.

### The app stops in the middle of a long course

That is its own limit. Start a new chat and say *"Go on with the course …"*. Everything written so far is stored. Best have it write one chapter per chat.

### The app does not see all tools

The connection is limited to certain groups, or your account is not an administrator. Rights cannot be added later; create a new connection.

## Special cases

### A model on my own computer forgets half of the instructions

Ollama cuts long instructions off without saying so. Raise `OLLAMA_CONTEXT_LENGTH` there. Other programs have a similar setting.

### Gemini answers "ACCESS_TOKEN_TYPE_UNSUPPORTED"

Google has two kinds of keys, and not every one works everywhere. Create another one, or use Gemini through OpenRouter. See [AI providers](providers.md#google-gemini).

### A Gemini batch came back empty

Google throws away what is not finished after 48 hours. Hand the pages in again, in smaller portions.

### A stopped batch stays open

The company has to confirm first, and what it has finished is still collected. At OpenRouter some batches cannot be stopped at all; the run closes when the pages are back.

### Diagrams do not appear in Safari

They need Safari 17.4 or newer.

## Still no answer?

Ask on [GitHub](https://github.com/ZcarecroW/CourseForge/issues). Say what you did, what you expected and what happened, with the message word for word, and your version, which stands at the bottom left. Leave out keys and passwords.
