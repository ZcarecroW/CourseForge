---
title: Your BookStack
nav: Your BookStack
description: What BookStack is, how to get one, and how to give CourseForge permission to publish into it - with every click.
for: everyone
---

> [!SHORT]
> BookStack is the free program that shows your finished courses to your readers. CourseForge needs three things to publish into it: its address, and an ID and a secret that you create in BookStack once.

## What BookStack is

[BookStack](https://www.bookstackapp.com/) is a website for reading and writing books, a little like a Wikipedia of your own. It sorts everything into **shelves**, **books**, **chapters** and **pages**, has a search, and lets you decide who may read what.

CourseForge is the workshop where a course is made. BookStack is the library where people read it.

::shot bookstack | A course that CourseForge has published: one book, five chapters.

Your readers never see CourseForge, and they need no account there.

## Getting one

**Your organisation may already have one.** Ask whoever looks after your website or your internal documentation.

If not, there are three ways, from easy to technical:

- **Let somebody host it.** Several hosting companies offer BookStack ready to use; search for *BookStack hosting*.
- **Many hosting packages install it with a click**, from a list called *Apps*, *Installatron* or *Softaculous*.
- **Install it yourself**, on the same server as CourseForge or on another one. The [BookStack instructions](https://www.bookstackapp.com/docs/admin/installation/) explain how. Besides PHP it needs a MySQL or MariaDB database, which nearly every hosting package includes.

You can also begin without one. Write the course now and publish it when the BookStack is ready.

## Give CourseForge permission

This happens in **BookStack**, not in CourseForge. You need an account there that may create books.

<div class="steps">

1. **Open your account settings.** Click your name at the top right, then **My Account**, then **Access & Security** on the left.

2. **Create a token.** Find the part called **API Tokens** and click **Create Token**. Give it a name you will recognise, such as *CourseForge*. The expiry date is optional; after it, CourseForge can no longer publish. Click **Save**.

3. **Copy both values.** BookStack now shows a **Token ID** and a **Token Secret**. The secret is shown only this once, so leave the window open until you have pasted it.

</div>

> [!TIP]
> No part called *API Tokens*? Then your account is not allowed to use this. An administrator of the BookStack switches it on under **Settings › Roles**: open your role and tick **Access system API**.

For a wiki with many readers, it is cleaner to create a user of its own for this, called *CourseForge* for example. Its name then appears as the author of the pages. It needs a role that may:

- **access the system API**,
- **create and edit** books, chapters and pages,
- **edit** shelves, if the book is to stand on one.

It does not have to be an administrator, and it does not need permission to delete anything: CourseForge never deletes in your wiki.

## Put it into CourseForge

Open **Profiles**, choose your profile, and stay on the tab **Accounts**.

::shot bookstack-account | The BookStack part of a profile.

1. Click **Add**.
2. The address of your BookStack, as you see it in the browser: `https://wiki.example.com`.
3. The **Token ID**.
4. The **Token Secret**.
5. An optional extra: a [[look]] that shows diagrams and program code nicely. You can choose it later.

Give the entry a name, so that you can tell several wikis apart, and click **Save** at the top.

## Try it

Open a course and go to the tab **Publish**. Click **Add destination** and choose your wiki. Then click **fetch list** beside *Shelf*.

- **You can pick one of your shelves**, or none if there are none: the connection works. Click **Save destinations**.
- **An error appears** instead: look it up here.

| What you see | What to do |
|---|---|
| *The owner of the used API token does not have permission* | The user in BookStack may not use the API. Tick **Access system API** for the role |
| *No matching API token was found*, *the secret provided is incorrect* | The Token ID or the secret is not complete. Create a new token and paste both again |
| *Could not resolve host*, *not found* | The address is misspelt. Copy it from the browser's address bar, up to the end of the domain |
| It takes a long time, then *timed out* | A firewall is in between. The server of CourseForge must be able to reach the server of BookStack |
| *certificate* | The wiki's https certificate is out of date or was made by yourself. The [troubleshooting page](troubleshooting.md) has the details |

## Good to know

- **Publishing again updates** the same book. Nothing is created twice.
- **Changes made by hand in BookStack** are overwritten the next time that page is sent. Change pages in CourseForge, or in BookStack, but not both.
- **Deleting stays with you.** If you remove a page from a course, CourseForge tells you that it is still in the wiki and gives you the link.
- **Several wikis** are no problem: add each one here, and choose in every course where it goes.
