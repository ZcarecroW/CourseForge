---
title: Your first course
nav: Your first course
description: From an empty CourseForge to a published course, one screen at a time, with a picture of each.
for: everyone
---

> [!SHORT]
> Six steps: say who writes, describe the course, approve the outline, have the pages written, read them, publish. Your part takes about half an hour. The writing itself runs without you.

This page assumes that CourseForge is installed and that you can sign in. If you are the first person here, somebody - perhaps you - has to [install it](installation.md) first.

The first time you sign in, a guided tour explains every screen. You can skip it and start it again at any time with **Guided tour**, at the bottom left.

## 1. Say who writes

CourseForge does not contain an AI. It uses one of yours, and it has to know which. That answer, together with a few others, is saved as a [[profile]]. You make one profile and use it for all your courses.

If a colleague has already made one for you, go on to step 2.

Open **Profiles** in the menu on the left and click **New profile**. Then, on the first tab, **Accounts**:

::shot ai-account | The AI account in a profile.

1. Click **Add** in the part called **AI accounts**.
2. Click the provider's name to choose another one, for example OpenAI or Google.
3. Paste your [[API key]]. How to get one is explained in [Your AI account](ai-account.md).
4. Click **Check this endpoint**. CourseForge asks the provider whether the key works.

Then open the second tab, **Models & output**:

::shot models | Which AI model does what.

1. The model for the **course outline**. It is used only a few times per course, so take the best one you have.
2. The model for the **course pages**. It does most of the work, and most of the cost comes from here.
3. **fetch list** loads the names of the models you can use. Click into the field and pick one.
4. Leave this off for your first course. It is a [cheaper but slower way](runs.md) to write.
5. Click **Save**.

> [!TIP]
> The key field is grey and will not take your key? Then the server has not passed its [security check](security.md) yet. CourseForge does not store a key where a stranger might read it. An administrator can fix this under **Security**.

Publishing needs a second entry in the profile, for your wiki. You can add it now or in step 6: [Your BookStack](connect-bookstack.md).

## 2. Describe the course

Open **Courses** and click **New course**.

::shot new-course | The more precisely you describe the course, the better it fits.

1. **What should it teach, to whom, and how far?** This is the most important sentence of the whole course.
2. A name, if you like. Otherwise it is taken from the outline.
3. The profile from step 1.
4. How much effort goes into it. **Balanced** is right for most courses; [Quality levels](quality-levels.md) explains the others.
5. Click **Create course**.

Some descriptions that work well, and why:

| Description | What makes it good |
|---|---|
| *Excel for people in our accounts department who already enter figures but have never written a formula. Up to pivot tables.* | Says what they can already do, and where it ends |
| *First aid at work, for first aiders in an office who took their course a while ago. Short pages to look things up.* | Says how it will be used |
| *Spanish for a two-week holiday: ordering, asking the way and being polite, without grammar tables.* | Says what to leave out |

*"Excel"* or *"a course about health"* also gives you a course, but probably not the one you had in mind.

## 3. Approve the outline

Your course opens on the tab **Structure**. It is still empty.

::shot design | On the right, the AI designs the outline from your description.

1. Your description is here again, and you can still improve it.
2. Click **Generate structure** and wait. The AI looks up what is current about the subject and then writes the [[outline]]. That takes one to five minutes.

Then you see the whole course at a glance:

::shot outline | The outline: as text on the left, as chapters and pages in the middle.

1. The outline as text. You can change it like any text: rename a page, delete a line, move a chapter.
2. The same outline as your readers will find it. The small line under a page says what this page teaches, and no other.
3. When you have changed the text, click **Apply**. Until then, your changes are only on the left.
4. **Design a new outline** starts again from your description.
5. Or tell the AI what to change, in your own words: *"Put the chapter on sourdough last and add a page about gluten-free bread."*

Take your time here. Changing the outline costs next to nothing; having pages written twice does. Ask yourself: *Is something missing? Is something in there that my readers do not need? Is the order right?*

## 4. Have the pages written

Open the tab **Content**. All pages are listed on the left, each with a dot: grey means *not written yet*.

::shot write | The list of pages, and below it the buttons that start the writing.

1. Shows all pages, or only some of them, such as those not written yet.
2. This page has not been written yet.
3. What to write. **Write all missing pages** is the right choice now.
4. **Run in the background**: the server writes, and you can close the browser.
5. Or watch: the pages are written while this window stays open.

> [!NOTE]
> No button that says **Run in the background**? Then your CourseForge has no [scheduler](scheduler.md) yet, and there is one button that writes the pages while the window stays open. That works just as well; only leave the window open until it is done.

Would you like to see how the AI writes before it writes everything? Choose **Write the next N pages** and set the number to 2.

::shot running | How far it has got. This card is still there if you close the browser and come back tomorrow.

A page takes between half a minute and a few minutes. If one fails - because the provider is overloaded, for example - its dot turns red. Choose **Retry the failed pages** and start again.

## 5. Read and improve

Click a page in the list to read it.

::shot content | A finished page: as text and as your readers will see it.

1. The list of pages. Click one to open it.
2. Where you started the writing.
3. The text of the page. You can change everything; `#`, `**` and `-` are [formatting marks](glossary.md#markdown).
4. The page as your readers will see it.
5. Saves your changes.
6. The panel for this page: its elements, its tags, and **context**.

You do not have to change a page yourself. Open **context** on the right and tell the AI what you want:

::shot rewrite | Have a page rewritten in your own words.

1. What this page teaches, from the outline.
2. Facts the AI cannot know, or should not get wrong. They count more than what it believes.
3. What should be different next time.
4. Writes the page again, with your wishes.
5. Has the AI compare the page with the facts it researched and correct mistakes.

> [!IMPORTANT]
> Read the pages before you publish them, above all numbers, names, dosages, laws and prices. An AI writes a mistake as confidently as a fact.

## 6. Publish

Open the tab **Publish**.

::shot publish | Everything about publishing on one screen.

1. **Publish everything** sends the course to your wiki.
2. A wiki the course goes to. The switch takes it out for a while without forgetting it.
3. The log says what has been done, step by step.

If there is no wiki yet, click **Add destination**, choose one from your profile, and click **Save destinations**. The choice is empty when the profile has none: [Your BookStack](connect-bookstack.md) shows how to add one.

After a minute or two your course is a book in your wiki:

::shot bookstack | The course in BookStack: a book with its chapters.

Changed something later? Click **Publish everything** again. Only what is new or different is sent, and links from outside keep working.

## And now?

- Something specific in mind? [How do I…?](how-to.md) has the short answers.
- Show diagrams, formulas and program code properly in your wiki: [Better-looking pages](bookstackdev.md).
- Let colleagues in: [Accounts](accounts.md).
- Write courses from Claude, Codex or another AI app, without paying for each page: [Working from an AI app](mcp.md).
