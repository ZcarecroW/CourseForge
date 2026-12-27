---
title: The scheduler
description: One small setting at your web host that lets CourseForge go on writing and publishing after you have closed the browser.
for: administrator
---

> [!SHORT]
> A website sleeps while nobody visits it. The scheduler is an alarm clock: once a minute, your web host opens one address of CourseForge, and CourseForge goes on with whatever is waiting. Setting it up is copying one line. It takes five minutes, once.

## What it is good for

| Without a scheduler | With one |
|---|---|
| Pages are written only while a window is open | They are written in the background |
| Publishing goes on only while a window is open | You can close the computer |
| The [[batch queue]] at half price cannot be used | It can |
| You look for new versions yourself | CourseForge looks every day, and installs them at night if you want |

CourseForge works without it. But it is much more pleasant with it.

## Setting it up

<div class="steps">

1. **Get the address.** In CourseForge, open **Settings**, then **Scheduler**. Beside the token, click **Generate**. An address appears that looks like this:

   ```text
   https://your-website.com/cron.php?token=…
   ```

2. **Give it to your web host.** Sign in to your hosting company's website and look for **Cron jobs**, **Scheduled tasks** or a similar name. It is often under *Tools*, *Advanced* or *Websites*. Create a new one:

   - what: open an address, sometimes called *URL*, *HTTP request* or *wget*. Paste the address from step 1.
   - how often: **every minute**. If your host does not allow that, take the shortest time offered; five minutes work too, only more slowly.

3. **Check it.** Wait two minutes and reload the page in CourseForge. The box now says how long ago the last call was. If it says *just now*, you are done.

</div>

> [!TIP]
> Your host asks for a command instead of an address? Then use this one, with the path that CourseForge shows in the same box:
>
> ```bash
> php /path/to/courseforge/tools/cron.php --quiet
> ```

The address contains a secret. Whoever knows it can wake CourseForge up, though nothing more. If it gets into the wrong hands, click **Generate** again and enter the new address at your host.

## If it does not work

| What you see | What to do |
|---|---|
| *The scheduler has never run* | Compare the address at your host with the one in CourseForge, letter by letter. Hosting companies' forms sometimes cut off long addresses |
| It ran for a while, and then no more | Look at the cron job at your host. Some hosts switch a job off after a number of errors, or when the hosting package changes |
| Your host reports *404* | The token is wrong. CourseForge gives everybody without the right token the same answer: there is nothing here |
| Your host sends you an e-mail every minute | Switch off notifications for this job there |

## Faster

**Settings › Scheduler** has the number of **workers**: how many pages are written at the same time. Two are roughly twice as fast as one. Raise it slowly, because AI companies refuse new accounts that ask too much at once. More than eight are not possible.

<details>
<summary>What happens in one call</summary>

1. Work whose worker has died is given back, so that it can be done again.
2. Finished batches are collected from the AI companies.
3. Courses are published, then pages are written, until the time for this call is up.
4. Only when nothing else is waiting is an update considered, because it replaces the very files that are running.

Every page is stored as soon as it is finished, so a host that cuts a call short costs at most one page's work. A call that finds all workers busy ends at once; calling every minute never does any harm. Every six hours the [security check](security.md) is repeated.

`cron.php` answers 404 to everybody without the token, also when no token has been generated. The token may be sent as the header `X-Cron-Token` instead of in the address. On the command line, use `tools/cron.php`, which needs no token; `cron.php` itself refuses to run there.

`php tools/diagnose.php` says whether the scheduler is running, as does **Settings › Installation check**. All settings are listed in the [reference](settings.md#scheduler).

</details>
