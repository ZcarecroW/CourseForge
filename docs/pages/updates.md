---
title: Updates
description: Installing a new version with one click, letting it happen by itself at night, going back if you have to, and making backups.
for: administrator
---

> [!SHORT]
> When a new version is out, **Updates** shows it with a list of what has changed, and one click installs it. Your courses, settings and accounts are not touched. CourseForge makes a copy of the old version first, tests the new one, and puts the old one back by itself if something is wrong.

::shot updates | A new version is available.

## Installing a new version

<div class="steps">

1. Open **Updates**. If nothing is shown, click **Check now**.
2. Read what has changed.
3. Click **Install**. It takes a minute or two. Leave the window open; if the connection breaks all the same, the server finishes on its own, and the screen finds out how it ended.
4. Reload the page.

</div>

Is the button grey? Further down, **Before an update can run** lists every condition and which one is not met. Usually it is the first two of these:

| Condition | What to do |
|---|---|
| PHP may write to the installation | The web server needs permission to change CourseForge's files. Your web host's support knows how, or [update by hand](#updating-by-hand) |
| There is room for the download and a backup | About 60 MB have to be free. Delete something, or enlarge the package |
| PHP can open a zip archive | Switch on the extension `zip` in the PHP settings of your web host |
| No generation run is in flight | Only a hint. Pages that are being written are written again afterwards |

## Letting it happen by itself

**Settings › Updates**:

- **Check for updates automatically** looks once a day, so that this screen is up to date.
- **Install them automatically** installs a new version at the time you choose; 5 in the morning is the default. It is off until you switch it on.

Both need the [[scheduler]]. If a course is being written at that time, the update waits up to two hours. If you have gone back from a version, that version is not installed again by itself.

## Going back

If a new version causes trouble, click **Restore the previous version** at the bottom of the screen. The two most recent copies are kept; you can choose how many under **Settings**. Doing it twice goes back two versions.

What you have written since stays, because courses are never part of an update.

## Backups

The copy that an update makes contains the **program**, not your courses. For those, make your own:

- Copy the folder `data` from the server to a safe place, regularly. It holds everything: courses, accounts, profiles and settings.
- Better still, have your web host do it every night. Most offer that.
- Treat the copy like a key. It contains your AI keys and the tokens for your wikis in readable form.

To restore it, put the folder back.

## Updating by hand

For servers where CourseForge may not change its own files:

1. Copy the folder `data` to a safe place.
2. Download the [latest version](https://github.com/ZcarecroW/CourseForge/releases/latest) and unpack it on your computer.
3. Upload everything to the server and replace the files there - **except the folder `data`**, which must stay as it is.
4. Open CourseForge. It adapts its database by itself.

> [!IMPORTANT]
> **Coming from 5.4 to 5.5.2, and your web host uses `open_basedir`?** Then these versions refuse to install an update from the browser, although everything is in order. Let the scheduler do it instead - switch on **Install them automatically** and wait until the next morning, or open the cron address yourself - or update by hand, once. From 5.6 on, it works again.

<details>
<summary>What happens during an update</summary>

1. **Download** from GitHub, and from nowhere else, straight to a file.
2. **Compare** with the checksum, if the release has one. A wrong checksum always ends the update.
3. **Unpack** into `data/updates/`, checking every file name first.
4. **Look inside**: is it CourseForge, is it newer, and does it run with this server's PHP? If it needs a newer PHP than the server has, nothing is changed.
5. **Back up** every file that will be replaced into one zip file under `data/backups/`.
6. **Replace** file by file, each through a temporary name, so that a break leaves whole files.
7. **Test**: every new PHP file is parsed, the settings are read, the database is opened, and the version is checked. Then a fresh PHP process starts the new version and adapts the database. Hosts that do not allow PHP to start programs skip this last test, and the log says so.
8. **Go back** if any of it fails. The history then says *rolled back*, and why.

The folder `data`, `INVITE-CODE.txt`, `.git` and `.github` are never touched.

GitHub allows 60 questions an hour from one address, which all websites on a shared server have in common. If it refuses, the screen says when it will answer again. A GitHub token under **Settings › Updates** raises the limit.

</details>

## From the command line

```bash
php tools/update.php --status      # what is installed, what is available, and the conditions
php tools/update.php --check       # ask GitHub now
php tools/update.php --install     # install the newest version
php tools/update.php --rollback    # go back to the one before
```

This also works when the website itself no longer answers. Coming from version 4 or older? See [Coming from an older version](upgrading.md).

## From an AI app

`check_for_update`, `get_update_status`, `install_update`, `rollback_update` and `get_update_history`, for administrators only.
