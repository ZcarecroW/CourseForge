---
title: Settings
nav: Settings
description: What an administrator can change, which settings are worth a look, and the complete list with every default.
for: administrator
toc: 2
---

> [!SHORT]
> You do not have to change anything here to use CourseForge. Two things are worth doing once: set up the **Scheduler**, and look at the **Installation check**. The rest is for special cases.

::shot settings | Settings: the groups on the left, and an explanation beside every setting.

Nothing is saved until you click **Save changes** - with three exceptions that ask first and then act at once: a new token for the scheduler, deleting a stored secret, and resetting everything. A setting you have changed is marked, and **Reset to default** gives it back. **Find a setting** at the top left searches all of them.

## Worth a look

| Setting | Why |
|---|---|
| **Scheduler** › **Cron token** | Lets pages be written and published with the browser closed. See [The scheduler](scheduler.md) |
| **Installation check** | Lists everything that is not as it should be on this server, in plain words |
| **PHP on this host** | Raises limits of your web host that are too low for long pages. See [Installation](installation.md#php-limits-set-up-php) |
| **Course defaults** | What new courses are normally made of, how long pages are, and which [quality level](quality-levels.md) they start with |
| **Updates** › **Install them automatically** | New versions at night, by themselves. See [Updates](updates.md) |
| **General** › **Public address** | Only if CourseForge shows a wrong address, for example behind a proxy |

## Handle with care

- **Parallel workers** (Scheduler): how many pages are written at the same time in the background, from 1 to 8. If you raise it too far, the AI company refuses requests, and the course takes longer rather than less time.
- **AI request timeout** (Timeouts): 1,800 seconds. A long page from a thinking model takes minutes. Below 600, pages are lost that were nearly finished.
- **Worker lease** (Scheduler): how long a worker may be silent before its page is given to somebody else. A worker that is waiting for the AI reports in all the time, so there is rarely a reason to change it.
- **Allowed browser origins** (MCP): empty is right, unless you use an AI app that runs in a browser and tells you which address to enter here.
- **Debug mode** (General): shows technical details in error messages. Switch it on only while you are looking for a problem.

**Reset every setting**, under **Start again** at the very bottom, puts all of them back to how they were delivered. Courses, profiles, tags and accounts are not affected.

## Where the settings are stored

What CourseForge comes with is in `config/defaults.json` and is replaced by every update. What *you* have changed is in `data/config.json`, and no update touches it. So you keep your decisions, and get better defaults for everything else.

Two settings are secrets: the cron token and the GitHub token. They are never shown again after they have been saved, and they cannot be saved until the [security check](security.md) has passed.

## From an AI app

`list_settings`, `set_settings` and `reset_setting` reach every setting by the name in the list below, for administrators only. `generate_cron_token` and `get_cron_url` are for the scheduler.

## Every setting

There are [[count:settings]] settings in [[count:setting-groups]] groups.

::settings
