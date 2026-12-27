---
title: Installation
nav: Installing CourseForge
description: Putting CourseForge on your web space step by step - what you need, which files go where, the first account, and the three things to do afterwards.
for: administrator
---

> [!SHORT]
> Download a zip file, copy its content to your web space, open the address, type in a code. No database has to be created and no program installed. If you have ever put a website online, you can do this in half an hour; if not, ask somebody who has.

## What you need

- **Web space with PHP 8.5 or newer**, as most hosting companies offer. You choose the [[PHP]] version in your web host's customer area. 8.5.13 is the oldest that is [safe](security.md#the-php-floor).
- **A way to copy files there**: the file manager of your web host, or a program such as FileZilla.
- **An address** for it, for example `courses.your-website.com` or `your-website.com/courses`, with **https**.

<details>
<summary>The exact requirements</summary>

| | Needed | Notes |
|---|---|---|
| **PHP** | 8.5.13 or newer, or any 8.6 | An older PHP is reported by the installation check. |
| **PHP extensions** | cURL, PDO SQLite, mbstring, json, session | Nearly every web host has them switched on. |
| **Web server** | any that runs PHP | Apache and LiteSpeed work as they are. nginx, Caddy and IIS need [a few lines of configuration](security.md#serving-it-somewhere-other-than-apache). |
| **Network** | outgoing https | To your AI provider and your BookStack. |
| **Browser** | Chrome or Edge 89, Firefox 108, Safari 16.4 or newer | Diagrams in the preview need Safari 17.4. |
| **Space** | about 60 MB, plus your courses | An update needs as much again while it runs. |

Optional: something that calls an address every minute ([the scheduler](scheduler.md)), the extension `zip` for installing updates with a click, and `proc_open`, with which an update can test the new version in a process of its own.

There is no Composer, no npm and no build step. Deploying CourseForge is copying files.

</details>

## Step by step

<div class="steps">

1. **Download.** Open the [latest version on GitHub](https://github.com/ZcarecroW/CourseForge/releases/latest) and click **Source code (zip)** at the bottom. Unpack the file on your computer. It contains one folder, and in it a file `index.html` and folders such as `api` and `assets`.

2. **Copy.** Create a folder on your web space, such as `courses`, and copy the **content** of the unpacked folder into it. Files whose name begins with a dot, such as `.htaccess`, have to come along; some programs hide them.

3. **Allow writing.** CourseForge stores everything in the folder `data`. On most web hosts that works at once. If CourseForge says that it cannot write there, set the permissions of `data` to 775 in your file manager.

4. **Open the address** in your browser. This screen appears:

</div>

::shot setup | The first screen. Only somebody who can read files on the server gets past it.

1. CourseForge has written a code into a file on your web space, `INVITE-CODE.txt`, and shows where it is. Open that file.
2. Type the code in, or copy it.
3. Choose a user name. It cannot be changed later.
4. Choose a password with at least ten characters, and keep it well. Nobody can reset it for you while you are the only administrator.
5. **Create account and start.** You are signed in, and the file with the code is deleted.

> [!TIP]
> **Why a code in a file?** A new installation has no accounts, so whoever comes first could take it over. Programs search the internet for exactly that. Only you can read files on your web space, so only you can begin.

## The three things to do next

A guided tour begins by itself and shows you around. Then:

<div class="steps">

1. **The security check.** Open **Security**. On most web hosts it says at once that private files stay private. If not, it tells you what to do. Before that, no key can be stored. See [Security](security.md).
2. **The scheduler.** It lets CourseForge write and publish while your browser is closed. Setting it up is copying one address: [The scheduler](scheduler.md).
3. **The first profile**, with your [AI account](ai-account.md) and your [BookStack](connect-bookstack.md). Then you are ready for [your first course](quick-start.md).

</div>

## If something goes wrong

| What you see | What to do |
|---|---|
| A white page, or *500 Internal Server Error* | Nearly always an old PHP version. Choose 8.5 or newer in your web host's customer area, for exactly this address |
| *The server is not configured correctly* | Files are missing. Copy everything again, above all the folder `config` |
| *Cannot write* | Set the permissions of the folder `data` to 775 |
| A list of files instead of the first screen | The address points to the wrong folder. It has to be the one that contains `index.html` |
| The code is not accepted | It is six groups of four characters. Capitals and hyphens do not matter. Reload the page, and compare it with the file once more |

More under [Troubleshooting](troubleshooting.md). **Settings › Installation check** also names what is missing.

## PHP limits: Set up PHP

Web hosts limit how long a program may run and how much memory it gets. These limits are made for blogs, not for writing courses. **Settings › PHP on this host** measures them and raises the ones that are too low, by writing a small file called `.user.ini`. It does so by itself the first time an administrator signs in.

Where your web host does not allow it, the screen says *host decides*. CourseForge copes with that in most cases: if a connection is cut off while a page is being written, the server goes on, and your browser fetches the finished page a moment later. For long courses, [the background](runs.md) is the better way in any case.

<details>
<summary>Which limits, and why</summary>

Every number is a minimum. What is already higher is left alone.

| Directive | At least | Why |
|---|---|---|
| `memory_limit` | 256M | A course, its pages and an update archive are held at once. |
| `max_execution_time` | 300 | Writing a page, publishing a book and installing an update take longer than a minute. |
| `default_socket_timeout` | 300 | A model can take minutes to answer. |
| `max_input_time` | 300 | How long PHP spends reading a request. |
| `post_max_size` | 32M | A finished page, its outline and its tags arrive in one request. |
| `upload_max_filesize` | 32M | Restoring a backup means uploading an archive. |
| `max_input_vars` | 5000 | A course with hundreds of pages sends many fields. |
| `display_errors` | Off | An error page that prints a path tells a stranger where the database is. |
| `log_errors` | On | What is not shown still has to go somewhere. |
| `output_buffering` | Off | A long answer in a buffer is held in memory twice. |

`.user.ini` is read by CGI, FastCGI and FPM. Under **mod_php** it is ignored; CourseForge then shows the `php_value` lines for `.htaccess` and leaves adding them to you, because one wrong line there takes the whole site down. What you have written outside the marked block is never touched.

The web server has a limit of its own: `fastcgi_read_timeout` on nginx, a proxy's timeout, a setting in the hosting panel. Where a server not only cuts the connection but ends PHP with it, pages can only be written in the background.

</details>

## Keep the data directory out of the web root

For whoever looks after the server: the folder `data` holds every password hash and, in readable form, every key. CourseForge protects it, but the arrangement that is safe on every server is to put it where the web server does not serve anything. How to do that is described under [Security](security.md#the-safest-arrangement). The first code is then written into that folder too.

## Trying it on your own machine

PHP's built-in server is enough to evaluate CourseForge on a laptop:

```bash
cd courseforge
php -S 127.0.0.1:8080 -t . tools/router-dev.php
```

Then open `http://127.0.0.1:8080/`. PHP has to be installed on your computer for that; on Windows, download it from [php.net](https://www.php.net/downloads). `tools/router-dev.php` refuses the same private files a real server does. It is meant for trying things out, not for serving CourseForge to anybody else.

To keep the database away from the code while you try things, point the data directory elsewhere:

```bash
COURSEFORGE_DATA_DIR=/tmp/cf-data php -S 127.0.0.1:8080 -t . tools/router-dev.php
```

## Where things live

| Path | What it is | Who writes it |
|---|---|---|
| `index.html`, `assets/` | The single-page application and its vendored libraries | the release |
| `api/index.php` | The JSON API the browser talks to | the release |
| `api/mcp.php` | The MCP endpoint AI clients connect to | the release |
| `cron.php` | The scheduler endpoint a control-panel cron calls | the release |
| `bs.php` | Serves BookStackDev looks to your wikis | the release |
| `config/defaults.json` | Shipped settings, content details and the whole prompt library | the release, replaced by every update |
| `src/` | The PHP application | the release |
| `tools/` | Command-line helpers: `diagnose.php`, `cron.php`, `update.php` | the release |
| `data/` | `app.sqlite`, `config.json` (your overrides), backups, staged updates | this installation, never an update |

Updates replace everything except `data/`, `INVITE-CODE.txt`, `.git` and `.github`. See [Updates](updates.md).

## Upgrading an existing installation

From any 5.x, use **Updates** or `php tools/update.php --install`. The database adapts itself. Coming from 4.x, 3.x or 2.x? See [Coming from an older version](upgrading.md).
