---
title: Accounts
description: Letting people in, what users and administrators may do, helping somebody who has forgotten their password, and what happens when somebody leaves.
for: administrator
---

> [!SHORT]
> The first person to set up CourseForge is its administrator. An administrator lets others in, preferably with an **invite**, so that everybody chooses their own password. Everybody sees only their own courses; administrators see all.

::shot accounts | Accounts: who can sign in, and what each account owns.

## Letting somebody in

Open **Accounts**. There are two ways:

| | How it works | When |
|---|---|---|
| **Invite somebody** | You get a code and send it to that person. They click **I have an invite code** on the sign-in screen and choose their own name and password. | Nearly always. You never see their password. |
| **Add an account** | You choose the name, and CourseForge makes a password. You see it once and pass it on. They have to choose their own when they sign in for the first time. | When you sit next to each other |

::shot invite | An invite. The code is shown once, when you create it.

An invite is good for one account, for two days, unless you choose otherwise. If you expect a group, raise **Good for**: the same code then lets in as many people. If a code has gone to the wrong person, **Revoke** makes it worthless at once.

## Two kinds of account

| | User | Administrator |
|---|---|---|
| Make and publish courses of their own | yes | yes |
| Make profiles, tags and connections of their own | yes | yes |
| See and change the courses of others | no | yes |
| Accounts and invites | no | yes |
| Settings, prompts, security, updates | no | yes |

Have two administrators if you can. If the only one forgets the password, somebody has to work [on the server itself](#if-nobody-can-get-in-any-more).

Everybody uses their own profiles, with their own AI key. If an administrator opens somebody else's course and has a page written, the owner's key pays for it.

## Helping somebody

- **Password forgotten**: click the key beside their name and set a new one. They choose their own the next time they sign in, and are signed out everywhere else.
- **Locked out** after five wrong passwords: wait fifteen minutes. The numbers are under **Settings › Security**.
- **Somebody should not get in for a while**: click the crossed-out eye. The account and its work stay. It takes effect at once, also for AI apps they have connected.

## When somebody leaves

Click the bin beside the name. CourseForge shows what the account owns and asks what should happen to it:

- **Hand the work to somebody else.** Courses, profiles and tags get a new owner. Nothing is published again, and nothing is lost. Connected AI apps stop working.
- **Delete the work as well.** Everything is gone from CourseForge, for good. What is already in a wiki stays there. You have to type the user name to confirm.

You cannot delete, disable or demote yourself, or the last administrator.

## Handing a course to somebody else

There is no button for a single course. An administrator can do it from a [connected AI app](mcp.md), with the tool `transfer_course`: *"Transfer the course 'Baking bread at home' to maria."*

| | What happens |
|---|---|
| Chapters, pages, tags, history | move along |
| The profile | does not, because it contains a key. What it had decided about the pages is kept in the course. The new owner chooses a profile of their own |
| The book in the wiki | stays as it is. To publish again, the new owner's profile needs a wiki with the same name |

A course that is being written at the moment cannot be handed over. Wait, or stop the run.

## If nobody can get in any more

If every administrator password is lost, somebody with access to the server's files can start the accounts afresh: delete all rows of the table `users` in the database `data/app.sqlite`. CourseForge then shows its first screen again and writes a new code into `INVITE-CODE.txt`. The courses are still there. Create the administrator with the **same user name** as before, and they belong to it again.

<details>
<summary>What CourseForge does to keep accounts safe</summary>

- **The first code** exists only in the file on the server; the database holds a hash of it. The file is deleted when it is used, and once there is an account, the first screen never comes back by itself.
- **Passwords** have at least ten characters and are stored as hashes. Changing one ends every other session of that account.
- **Sign-in is slowed down** per account and per address. A locked account can still be reached from the address its owner used last, so that nobody can lock you out by typing wrong passwords. An unknown name and a wrong password take the same time to refuse.
- **Roles are read on every request**, not once at sign-in. Whoever is demoted, disabled or deleted notices with the next click, and so do their connected apps.
- **What you may not see** is reported as *not found*, not as *forbidden*. Whether course 47 exists is nobody else's business.
- **A log** keeps the last 5,000 administrative acts: who, what, when, from where. It names a changed setting, never its value. It is read with the tool `get_audit_log`.

In the browser, an administrator's own profiles, tags and connections are not mixed with those of others. In an AI app, `list_profiles` and `list_tags` show an administrator everybody's, each with its owner.

</details>

## From an AI app

`list_users`, `create_user`, `update_user`, `delete_user`, `issue_invite`, `revoke_invite`, `transfer_course` and `get_audit_log`, for administrators only. See the [list of tools](mcp-tools.md#administration).
