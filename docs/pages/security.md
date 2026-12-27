---
title: Security
description: Why CourseForge checks its own server before it stores a key, what to do when the check does not pass, and everything that protects your installation.
for: administrator
---

> [!SHORT]
> CourseForge stores keys that cost money if somebody steals them. So it first checks whether its private files can be reached from outside, and takes no key until they cannot. On most web hosts the check passes by itself. If it does not, the screen shows what to paste where.

::shot security-check | The check has passed.

1. The result.
2. Repeats the check, for example after you have changed something on the server.
3. What CourseForge has found out about this server.

## What the results mean

| The screen says | What it means | What to do |
|---|---|---|
| **This server keeps its private files private** | Everything is fine. Keys may be stored | Nothing |
| **This server hands out its private files** | Anybody who guesses the address can read your files | Follow the instructions below, then **Check again**. If keys were already stored, create new ones with your AI company and in BookStack |
| **The verdict could not be taken** | The server cannot reach its own address. Some web hosts do not allow it | Enter the right address under **Settings › General › Public address**, and check again |
| **Nobody has checked yet** | The check has not run so far | Click **Check again** |

As long as the check has not passed, fields for keys are grey and marked in red, and a banner stands at the top of every screen. Everything else works. Keys that are already stored go on working too.

The check is repeated every six hours if there is a [[scheduler]], because a server can be changed later.

## If it does not pass

Every web server needs to be told that some folders are not for the public. The kind called **Apache** or **LiteSpeed**, which most hosting companies use, reads that from files CourseForge brings along. Others do not.

<div class="steps">

1. Open **Security** and scroll down to the instructions. CourseForge has recognised the server and shows the right text for it. If it is wrong - behind a proxy, for example - choose another one above it.
2. Send that text to your web host's support, with the sentence: *"Please add this to the configuration of my website."* Or do it yourself, if you have access.
3. Click **Check again**.

</div>

**Can your host not do this?** Then there is a way that works on every server: put the folder `data` [outside the public part](#the-safest-arrangement) of the website.

### Accepting the risk

If you have made sure in another way that nobody can reach the files - by typing `https://your-website.com/data/app.sqlite` into a browser and getting an error, for example - you can take the responsibility at the bottom of the screen. You type in a code that is shown there. It is recorded with your name, and you can take it back.

## What you can do yourself

- **Use https.** Without it, passwords and keys travel readable through the network. Every web host offers it, usually for free.
- **Install updates** when they appear. See [Updates](updates.md).
- **Keep PHP up to date.** See [below](#the-php-floor). It is a setting at your web host, often one click.
- **Give your AI key a limit.** Then even the worst case has a price. See [Set a limit](ai-account.md#set-a-limit).
- **Give every person an account of their own**, and close it when they leave.
- **Treat backups like keys.** The folder `data` contains your AI keys in readable form.

The rest of this page is for whoever runs the server.

## The safest arrangement

Everything worth protecting is in `data/`: the database with all password hashes and, in plain text, every AI key and wiki token. Point CourseForge at a folder that the web server does not serve at all, and there is nothing left to refuse:

```apache
SetEnv COURSEFORGE_DATA_DIR /var/lib/courseforge
```

```nginx
fastcgi_param COURSEFORGE_DATA_DIR /var/lib/courseforge;
```

The command line needs it too: `COURSEFORGE_DATA_DIR=/var/lib/courseforge php tools/cron.php`. Move the existing folder there before you switch. Then only `index.html`, `assets/`, `api/`, `cron.php` and `bs.php` have to be public. The check recognises this arrangement and then asks only for what is still in the public part.

## Serving it somewhere other than Apache

**nginx, Caddy, IIS and PHP's built-in server ignore `.htaccess` entirely.** On those you reproduce the protection yourself. The screen **Security** hands out the text for each, with the folder CourseForge is in already filled in; below it stands for an installation at the top of its own domain. For one in a folder, put that folder in front of every path: `/courseforge/data/` instead of `/data/`.

The shipped rules do five things:

1. route `/api/…` to `api/index.php`, and `/mcp` to `api/mcp.php`;
2. leave `api/mcp.php` alone - it is a second front door with its own authentication;
3. deny all access to `data/`, `config/`, `src/`, `tools/` and `tests/`, and to everything whose name begins with a dot;
4. deny databases, configuration, logs, archives, keys and left-over copies everywhere, by their ending: `*.sqlite`, `*.json`, `*.ini`, `*.txt`, `*.zip`, `*.bak`, `*.pem` and the others in the lists below;
5. re-expose the `Authorization` header, which Apache drops under CGI/FastCGI - without it every MCP request looks unauthenticated.

`.php` is deliberately not on the deny list, because the application is made of PHP files. Routing itself is optional - the app calls `api/index.php?r=<route>` and works with no rewrite rules at all - but the directory and file-type protection is not.

### nginx

```nginx
# Block the private directories outright
location ^~ /data/   { deny all; return 403; }
location ^~ /config/ { deny all; return 403; }
location ^~ /src/    { deny all; return 403; }
location ^~ /tools/  { deny all; return 403; }
location ^~ /tests/  { deny all; return 403; }
location ~ /\.(?!well-known) { deny all; return 403; }

# Block sensitive file types anywhere. .txt is here for INVITE-CODE.txt.
location ~* \.(sqlite|sqlite3|sqlite-wal|sqlite-shm|sqlite-journal|db|db-wal|db-shm|json|md|log|ini|txt|zip|tar|gz|bak|sql|sh|tmp|imported|new|old|orig|save|swp|pem|key|ppk|p12|pfx)$ {
    deny all; return 403;
}

# API front controller. The regex location below matches .php first, so
# api/mcp.php is handed to PHP rather than routed into index.php.
location /api/ {
    try_files $uri /api/index.php$is_args$args;
}

location = /mcp { rewrite ^ /api/mcp.php last; }

location ~ \.php$ {
    include fastcgi_params;
    fastcgi_pass unix:/run/php/php-fpm.sock;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_read_timeout 1800;          # a page generation may take minutes
}
```

### Caddy

```caddy
courseforge.example.com {
    root * /var/www/courseforge

    @privateDirs path /data/* /config/* /src/* /tools/* /tests/* /.git/*
    respond @privateDirs 403

    @privateFiles path *.sqlite *.sqlite3 *.sqlite-wal *.sqlite-shm *.sqlite-journal *.db *.db-wal *.db-shm *.json *.md *.log *.ini *.txt *.zip *.tar *.gz *.bak *.sql *.sh *.tmp *.imported *.new *.old *.orig *.save *.swp *.pem *.key *.ppk *.p12 *.pfx /.htaccess /.user.ini
    respond @privateFiles 403

    rewrite /mcp /api/mcp.php
    php_fastcgi unix//run/php/php-fpm.sock
    file_server
}
```

### IIS

IIS needs a `web.config` that lists the directories as `hiddenSegments` and the endings as forbidden `fileExtensions`. The screen **Security** shows the whole file, ready to copy. IIS does not read `.htaccess`, so nothing is protected until it is there.

### PHP's built-in server

`tools/router-dev.php` refuses the same files the shipped `.htaccess` does. It is meant for trying things out on your own computer, not for serving anybody else.

## The data directory guards itself

The release ships `data/.htaccess`, which denies everything in that directory. Because there are ordinary ways to end up without it - PHP creating a missing directory empty, an update never writing into `data/`, a deploy tool that skips `data/` - CourseForge writes the file itself, from a constant in the code, on the way to opening the database. A file already there is left alone, including one you edited. A missing `data/.htaccess` is therefore reported as a **failure** by the installation check: it can only mean PHP was refused permission to write it.

## The PHP floor

CourseForge needs **PHP 8.5.13 or newer**; every 8.6 qualifies. That is about security, not about features:

- **21 October 2026** - PHP fixed CVE-2026-109618 and CVE-2026-109619 (CVSS 9.2): unauthenticated remote code execution through PHP-FPM, Apache mod_php, php-cgi, FrankenPHP and LiteSpeed, reached while the request is still being parsed - before a line of CourseForge, or of any other application, runs. Fixed in 8.5.12, 8.4.27, 8.3.36 and 8.2.35.
- **19 November 2026** - a further security release whose highest severity was critical (among the issues reported: CVE-2026-129289 in PHP-FPM and CVE-2026-115560 in sessions). Fixed in 8.5.13, 8.4.28, 8.3.37, 8.2.36 and 8.6.0.
- **PHP 8.1** has been end of life since the end of 2025 and received none of the November fixes. **PHP 8.2** reaches end of life on 31 December 2026.

So the patch release matters, not the branch: 8.5.0 to 8.5.12 are as exposed as 8.1. Below the floor, **Settings › Installation check** (and `php tools/diagnose.php`) reports a **failure** that names the vulnerabilities. CourseForge keeps running there on purpose: refusing to start would not protect the server - the attack happens before CourseForge is reached - and would lock you out of the screen that tells you what to do. Updating CourseForge does not close the hole; upgrading PHP on the server does. Ask your host, or choose the PHP version in its control panel. Until then, PHP's own advice for the October issues is `session.upload_progress.enabled = 0` in `php.ini` or the FPM pool (not `.user.ini`), see [php.net](https://www.php.net/archive/2026.php).

The updater reads the floor of a release before it installs it and refuses one that needs a newer PHP than the server runs, so an update never lands on a server it does not support.

## Hardening applied regardless of the server

- **Sessions:** the cookie is `HttpOnly`, `SameSite=Lax`, scoped to the install directory, and `Secure` whenever HTTPS is detected (including behind a proxy that sets `X-Forwarded-Proto`). Strict mode, so a made-up session id is never adopted; the id is renewed on sign-in and on a password change.
- **The check itself** asks for each file at the public address, reads a few kilobytes and looks for something only that file contains, so that a friendly error page is not taken for a leak.
- **Requests:** every non-GET request needs a CSRF token; bodies above 16 MB are refused before they are read.
- **Headers:** every response sends `X-Content-Type-Options: nosniff` and `Cache-Control: no-store`; on Apache also `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin` and a `Content-Security-Policy` of `frame-ancestors 'self'; base-uri 'none'; object-src 'none'; form-action 'self'`. A `script-src` is deliberately not sent: the import map is inline and changes every release, and Vue's runtime template compiler needs `'unsafe-eval'`.
- **Outbound addresses** a profile carries are vetted before they are stored: `http` or `https` only, a host, no credentials in the address, never the cloud metadata range (a local model server on the same machine is allowed). What an address answers is never quoted back verbatim. The HTTP client speaks HTTP and HTTPS only and follows redirects only to HTTPS, only for BookStack.
- **Secrets on profiles** are kept only for the address they were stored against.
- **Host headers:** `Host` is used for the addresses CourseForge hands out only when it looks like a host, and `X-Forwarded-Host` never; behind a rewriting proxy set `app.public_url` and `mcp.public_url`.
- **Throttling:** sign-ins and password changes are throttled per account and per address, in the browser and over MCP.
- **Rendering:** previews are sanitised with DOMPurify with `<style>`, forms and inline `style` attributes forbidden, because the author of the text is a language model and the preview lives in the application's own origin. MathJax runs without the packages that could fetch extensions or create `javascript:` links.
- **MCP:** a bearer token, an `Origin` check against `mcp.allowed_origins`, scopes that only narrow, and connection tokens minted over MCP that die with the connection that minted them.

## Backups

`data/` is the installation: `app.sqlite`, `config.json` and the backups of the program that updates make. Back it up like the secret it is. On a machine shared with others, look at the permissions of `app.sqlite` as well: installations that began with 5.6 create it for the server's account and its group alone (`660`), older ones left that to the machine. `chmod 660 data/app.sqlite` puts it right. The program backups are single zip files on purpose; as folders they would be a second copy of CourseForge that somebody could run.
