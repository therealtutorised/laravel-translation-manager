Laravel Translation Manager
=============================

Easy management of translations in Laravel.

About this fork
---------------

This repository is a fork of [highsolutions/laravel-translation-manager](https://github.com/highsolutions/laravel-translation-manager), started from its v1.5.0. We change it for our own use. The original package is never changed from here, and we don't open pull requests against it.

The sections below "Working on this fork" are the original package's documentation.

Working on this fork
--------------------

### Which code is whose

| Name | What it is |
|------|------------|
| `master` (`origin/master`) | Our version. The default branch. |
| `upstream/master` | The original package. Read-only. |

### Set up your clone

```bash
git clone git@github.com:therealtutorised/laravel-translation-manager.git
cd laravel-translation-manager
git remote add upstream https://github.com/highsolutions/laravel-translation-manager.git
git remote set-url --push upstream DISABLED
gh repo set-default therealtutorised/laravel-translation-manager
```

- `set-url --push upstream DISABLED` makes a push to the original impossible.
- `gh repo set-default` makes `gh pr create` open pull requests in this repository.

### Make a change

```bash
git switch master
git pull origin master
git switch -c feature/my-change
# work, commit
git switch master
git merge feature/my-change
git push origin master
```

Small changes can be committed on `master` directly. A pull request is optional: open one when you want a review.

### If you open a pull request, check its target

Because this is a fork, GitHub's website starts every new pull request with the original repository as the base. Before you click "Create pull request", set:

- **base repository:** `therealtutorised/laravel-translation-manager`
- **base:** `master`

`gh pr create` picks the right repository once `gh repo set-default` has been run.

### See what we changed

```bash
git fetch upstream
git diff upstream/master...master
```

### Take changes from the original

```bash
git fetch upstream
git switch -c chore/merge-upstream master
git merge upstream/master
# fix conflicts, run the tests
git switch master
git merge chore/merge-upstream
git push origin master
```

Don't use GitHub's "Sync fork" button: it merges on GitHub, where conflicts can't be fixed and tests can't be run first.

### Run the tests

The tests run in Orchestra Testbench against a MySQL database.

```bash
composer install
mysql -e "CREATE DATABASE translation_manager_test"
vendor/bin/phpunit
```

`phpunit.xml.dist` holds the default database settings (`root` without a password on `127.0.0.1`). For another login, copy it to `phpunit.xml` and change the `DB_*` values there; `phpunit.xml` is ignored by git.

### This repository is public

Anyone can read the code, commits and pull requests, and they stay readable after deletion. Never push secrets, API keys, real user data, texts copied from our applications, or internal host names. Settings belong in the `.env` and config of the application that installs the package.

### Licence

MIT, as in the original. Keep `LICENSE` and its copyright lines.

![Laravel-Translation-Manager by HighSolutions](https://raw.githubusercontent.com/highsolutions/laravel-translation-manager/master/intro.jpg)

Installation
------------

The package is not on Packagist. Add this repository and the package to your Laravel webapp's `composer.json` file:

```javascript
    "repositories": [
        { "type": "vcs", "url": "https://github.com/therealtutorised/laravel-translation-manager" }
    ],
    "require": {
        "tutorised/laravel-translation-manager": "^2.0"
    }
```

Run `composer update tutorised/laravel-translation-manager` to install the package. It needs PHP 8.3 and Laravel 12 or 13. The service provider is registered automatically.

Switch the tool on in the `.env` of the server where texts are edited, and run the migrations there:

```bash
    TRANSLATION_MANAGER_ENABLED=true
```

```bash
    php artisan migrate
```

Where the tool is off (the default), its pages don't exist, its tables are not created and lang files are not checked or written. The package brings its own migrations; they are not published.

To change the configuration, views or the page's own texts, publish them:

```bash
    php artisan vendor:publish --provider="HighSolutions\TranslationManager\ManagerServiceProvider"
```

Workflow
------------

The lang files stay the truth. The tool keeps a copy of every text in the database and remembers which texts were changed in the browser and are not in version control yet.

    - Import: the first import reads all lang files into the database
    - Edit a text in the browser: it is written into its lang file at once, and only that line changes. Key order, comments, indents and quote styles of the file stay as they are
    - Commit the changed lang files from that server to version control
    - Deploy: a deploy resets the lang files. On the next request the tool writes the texts that are not committed yet back into them

There is no Publish or Export step.

### Statuses

| Status      | Meaning                                                                                   |
|-------------|-------------------------------------------------------------------------------------------|
| `saved`     | The same as the lang file and version control                                             |
| `published` | Written to the lang file on this server, waiting for a commit                             |
| `conflict`  | The lang file holds a third text, usually a developer's change. Nothing is overwritten until a person decides |
| `deleted`   | An admin deleted the key. The row is kept, out of sight, so the key stays deleted after a deploy and can be restored |
| `purged`    | An admin deleted a deleted key for good while version control still held it. The row has no text and goes when the removal is committed |

### What happens after a deploy

Before every request the tool compares each lang file's modification time, size and inode with what it saw last. For a changed file it compares every key with its row:

| Row         | Text in the file                           | Result                                                    |
|-------------|--------------------------------------------|-----------------------------------------------------------|
| none        | any                                        | Stored as `saved`                                         |
| `saved`     | another text, or the key is gone           | The file wins: the row takes the text or is deleted       |
| `published` | the row's text                             | `saved`: version control now holds it                     |
| `published` | the text from before the edit              | The row's text is written back into the file              |
| `published` | an older text that the tool wrote          | That version was committed; the row's text is written back |
| `published` | anything else                              | `conflict`                                                |
| `conflict`  | the row's text, or the text from before the edit | Handled like `published` again                      |
| `deleted`   | the key is back, with any text             | The key is removed from the file again                    |
| `deleted`   | a deploy brought the file without the key  | The removal is in version control; the row stays for a restore |
| `deleted`, removal in version control | a deploy brings the key with a text the tool never wrote | A developer added the key again: stored as `saved` |
| `purged`    | the key is back, with any text             | The key is removed from the file again                    |
| `purged`    | a deploy brought the file without the key  | The row is deleted                                        |

Every change is recorded in the `tm_changes` table: who, when, the old and the new text.

When a file can't be read or written (a permission on the server, a syntax error), it stays as the deploy left it and the reason goes to the log. The tool then tries that file again before a request, at most once a minute, until it works. Until then admins see the file's name at the top of every page of the tool, and "Waiting for a commit" marks each change that is not in its file.

### Getting the texts to version control

Texts reach other servers only when someone copies the lang files from this server to version control. The tool helps in three ways:

    - Admins see the number of changes that wait for a commit in the top bar of every page, and the date of the oldest one on the front page
    - The page "Waiting for a commit" checks its files when it opens, so what it lists is in the files at that moment. A change that could not be written is marked "Not written to the file"
    - An application can show the same number beside its own link to the tool: `app(\HighSolutions\TranslationManager\Service::class)->waitingSummary()` gives `count` and `oldest` (a date, or null)

### Conflicts

Anyone who may edit the text settles a conflict (`POST translations/resolve/{file}` with `name=locale|key` and `keep=file` or `keep=tool`):

    - Keep the file's text: the row follows the file again, or is removed when the file has no such key
    - Keep the tool's text, or send a new one as `value`: it is written over the file, and the file's text becomes the text before the change

### Deleting keys

An admin deletes a key with the button at the end of its row (`POST translations/delete/{file}` with `key`):

    - The key's line is removed from the lang file of every language at once. A comment above the line stays; an array that the key leaves empty goes with it
    - Pages whose code still uses the key show the key in place of a text. The tool can't tell whether code uses a key
    - Version control holds the key until someone commits the lang files, so the tool removes it again after every deploy that brings it back. The page "Waiting for a commit" lists such keys. Once the removal is committed, a key of that name in a later deploy is a developer's new key and stays
    - A text can't be saved for a deleted key, and a deleted key can't be added again; it is restored

The page `translations/deleted` lists the deleted keys with the texts they had. Restore (`POST translations/undelete/{file}` with `key`) writes the texts back into the lang files: a text that version control still has is `saved` again, any other is `published`. A restored key lands where a new key would: at the end of its array in the source language, after the same neighbour in the others. A key stays restorable after its removal is committed.

Delete for good (`POST translations/purge/{file}` with `key`) takes a deleted key off that page; it can't be restored after that. The change log keeps the texts it had. Where version control still holds the key, a row with the status `purged` and no text stays until a deploy brings the file without the key, so the key doesn't come back in between. Until then the key can't be added again, and "Waiting for a commit" lists it.

### Order of keys

A file lists its keys in natural order by default: by name, with numbers read as numbers, so `task_2` comes before `task_10`. Capital letters come before small ones. An admin can put a file's keys in another order by hand: on the file's page, drag a row by the handle in front of its key (`POST translations/order/{file}` with `key` and `after`, the key it now follows; no `after` puts it first).

    - The order is saved at once and is the same for everyone. Translators see it and can't change it
    - It is kept only in the database (`tm_key_order`). The lang files keep their own key order, nothing waits for a commit, and the change log doesn't record it. A deploy and the check of the lang files leave it alone
    - The file's page and the search (inside each file) show the saved order. A file nobody has ordered stays in natural order
    - In an ordered file, a key that is added or that a deploy brings goes last; several such keys are in natural order among themselves. A deleted key leaves the list; restored, it is back beside the same neighbour
    - Rows can be moved only while the page shows all keys of the file in the saved order: not with a filter, the key filter box or a sort by a column header. A click on a column header still sorts the rows for the moment, and a third click shows the saved order again
    - The first column ("#") shows each key's order number: its place in its file, from 1. Everyone sees the same number for a key, on the file's page and in the search, also when a filter shows only some of the keys (the numbers then have gaps). A translator who sees only part of a file sees gaps too. The numbers follow the order: moving, adding or deleting a key changes the numbers of the keys after it. They are counted on each page load and stored nowhere. A click on "#" on the file's page shows the saved order again

"Restore the default order" on the file's page (`DELETE translations/order/{file}`) removes the file's saved order, so its keys are in natural order again.

### Access

Admins are your application's users. A gate decides who they are; define it in your application, for example in `AppServiceProvider::boot()`:

```php
    Gate::define('translation-manager.admin', fn ($user) => $user->is_admin);
```

Admins can do everything. Translators are not users of your application: they have accounts of the tool's own (`tm_accounts`), which admins create on the page `translations/translators`, and they sign in at `translations/login` through a session guard the package registers (`translation-manager`). So nothing in your application changes for them, and they can't sign in to it.

Each account has a grant (`tm_grants`): the languages it edits, the content groups it edits, and a reference language to read beside the source. A translator sees only those, and can't import, delete, restore or order keys, or manage accounts. With `Accept: application/json` the translators routes (`GET`, `POST translations/translators`, `PUT`, `DELETE translations/translators/{account}`) answer in JSON.

A signed-in translator comes first: the same browser session may also hold one of your users, for example while the translator looks at the site as a sample user. The change log stores whether each change was made by an application user or a translator account. People with no session get the tool's sign-in page; `app_login_url` links admins from there to your own. Set `browse_view` to show translators a view of yours in the top bar.

Content groups sort texts by where they appear. A key belongs to the first group that lists it under its file in `keys`, else to the first group whose `files` pattern matches its file, else to `default_content_group`:

```php
    'content_groups' => [
        'teacher' => ['label' => 'Teacher', 'files' => ['teacher_*'], 'keys' => ['messages' => ['save', 'menu.*']]],
    ],
    'default_content_group' => 'common',
```

### Checks on every save

Texts often reach pages unescaped, so every save is checked, and a text that fails is refused, never stripped:

    - Tags: br, b, strong, i, em, u, span, a, h3, p
    - Attributes: class and style only with a value the source text of that key already has; on links href (https:, mailto: or a relative path), target="_blank" and rel. No event attributes
    - Translators also keep the source text's tags and links (line breaks may differ), its placeholders (:name), the number of its {...} template words, and its plural ranges ({0}, [2,*])

### Find mode

Finding a text's key from a page: admins and translators switch find mode on in the tool's top bar ("Find texts on pages"). It is a switch in their own session; nobody else is affected.

    - While it is on, every text from the lang files that the application shows that person ends in a hidden code naming its key: six supplementary variation selectors (U+E0100..U+E01EF), which browsers draw as nothing and which don't change how Arabic or Urdu letters join. The application's own translator is wrapped for those requests only
    - `find.missing_keys` (off by default): a text that is missing in the page's language is shown as its key; with this on, that key carries its code too, so the missing text can be opened and written. Only keys of the application's own lang files get one, and never keys of the `validation` file: Laravel's validator tells a missing message by getting the key itself back. `Lang::has()` answers as it does without find mode. Before switching it on, look for code of your own that tells a missing text by comparing it with its key (`__($key) === $key`): it would take the coded key for a text, and should ask `Lang::has()` instead
    - HTML pages get a small bar and a script. Alt+click on a text, or "Pick" and a plain click, opens that text in a side panel: the tool's own page in a frame, with the same access rules and checks as the grid. "This page" lists every text the page shows now. "Keys" shows each text's key in its place
    - A key that was deleted in the tool is shown on pages as itself, and with `find.missing_keys` on it can be clicked like any missing text. The panel then tells an admin the key's name, that it was deleted in the tool, and links to the page "Deleted keys", where it is restored; the link opens in the tool's tab. A key deleted for good is named without the link, for as long as the tool still holds its marker. A translator is told neither: for them a deleted key is counted among the texts that can't be shown, like a code that names no key
    - A save in the panel shows on the page: a plain text is swapped where it stands. A single-page application can set `window.translationToolFind = function (saved) { ... }` to do it itself; it gets `{ key, locale, value, code }`, returns `false` when it shows another language, and may return a promise. A text built from parts, or held somewhere the page doesn't redraw, needs a reload, and the panel says so
    - A single-page application that loads its texts over a route of its own adds the codes there: `if ($mode = FindMode::active()) { $texts = app(Marker::class)->markAll($texts, $mode === FindMode::KEYS); }`, with full keys (`file.key`) as the array keys. `app(Marker::class)->addMissing($texts, $allKeys)` then adds the keys that language has no text for, each as itself with its code, whatever `find.missing_keys` says; `$allKeys` is every key of the lang files, in any language
    - `find.skip_content_groups`: texts of these content groups get no code. Use it for texts the application cuts into letters or compares with what a person types
    - `find.skip_except`: request paths where the skipped groups get codes after all (`*` wildcards, no leading slash). List only pages that show those texts and do nothing else with them; everywhere else they stay plain. It counts for page loads (GET) only
    - `find.skip_except_keys`: keys of the skipped groups that get codes after all, on every page and every request: lang file => key patterns with `*` wildcards, like a content group's `keys`, for example `['exam' => ['next', 'help_*']]`. List only texts the application shows and does nothing else with, such as a button or an instruction among test texts. Check each key in the code first: a pattern by name alone can match a text that is cut or compared
    - `find.except`: request paths where find mode stays off (`*` wildcards, no leading slash). List every path that makes a file, such as a spreadsheet or a PDF, or the file carries the codes. A download made in find mode is logged as a warning, so a missed path shows up
    - Outgoing mail has its codes removed, and a job that the sync queue runs inside the request gets the application's own translator (`dispatchSync()` raises no queue events and is not covered)
    - The cache is left alone. If a find-mode request puts a text with a code into it, that entry is removed at once and a warning is logged, so nobody else is served it
    - Saves remove codes, so a text copied from a page can be pasted into the tool
    - The tool's pages send `Content-Security-Policy: frame-ancestors 'self'`: only pages of the same site can frame them
    - To give the bar a place in your own layout, add an empty element with the id `tm-find-slot`; without one it sits at the bottom left. A fixed element of yours can follow the panel with `right: var(--tm-find-right, 0)` and `left: var(--tm-find-left, 0)`
    - Alt+click is taken by the window manager on some Linux desktops; "Pick" does the same with a plain click
    - A spot with no code of its own, such as a name from the database, opens the text that follows it in the same part of the page: a text with markup of its own has its code after its last element, and the two can't be told apart
    - Not covered: text that code cuts or shortens may lose its code; a browser alert, a PDF or a file made in find mode on a path not listed in `find.except` shows or holds the codes; a translated text that a find-mode request writes into the database is stored with its code

### Tabs

The tool and the application each keep one browser tab, so going back and forth opens no pile of tabs.

    - A page of the tool names its tab `translation-tool`, unless the tab already has a name or the page is in the side panel
    - Link to the tool from your application with `target="translation-tool"` and without `rel="noopener"`: the link comes back to the tool's tab, and opens one only when none is open. A tab opened with `noopener` can't be found by its name again, so such a link opens another tab on every click
    - The admins' link to the application (`back_url`) opens in the tab named `translation-site`. Give the application's tab that name where a person leaves for the tool, for example `onclick="window.name = window.name || 'translation-site'"` on the link, and they come back to the same tab. Open a view for translators (`browse_view`) with the same target
    - A `back_url` on another host opens a new tab with `noopener`, as before
    - A tab that is used again loads the link's page, so the page it showed is gone. A tab the person opened by hand, from a bookmark or a typed address, is found by its name only if it is related to the tab with the link; otherwise the first click opens one more tab
    - The side panel's link to a text's file opens in the tool's tab too

### AI button

With `ai.key` set (`ANTHROPIC_API_KEY`), the grid gets an AI button on each language column and each row. It fills only missing texts, those with a source text and no text in the lang file or the tool, within the person's languages and content groups. Existing texts are never sent or changed.

    - The texts go to the Anthropic Messages API (`ai.model`, default `claude-opus-5-5`), at most `ai.batch` per request; the page repeats the request until none are left
    - Every result goes through the translator checks above, also for admins. A text that fails is not written and is listed on the page
    - Results are written into the lang files at once, like an edit, with an AI mark. The change log records them as `ai` under the person who ran it
    - Confirm keeps an AI text as it is and clears the mark (`POST translations/confirm/{file}` with `names[]=locale|key`); editing it clears the mark too. The filter "AI texts not confirmed" lists the rest, and the waiting-for-a-commit list marks them
    - Spending caps: `ai.budget.day` and `ai.budget.month` in US dollars (default 5 and 20, null for none). Each answer's cost is worked out from its token counts and `ai.prices`, and added up in `storage_path` for the whole application. When a cap is used up, the button refuses until the next day or month; the last request may go over by one batch
    - Bind your own `HighSolutions\TranslationManager\Ai\TranslationProvider` to use another service

### Spreadsheet

People who would rather work in Excel or Google Sheets download the texts as an `.xlsx` file, fill it in and upload it. Admins and translators both can, each within what they may see and edit. Nothing is saved before the person has checked a preview.

    - Download (`GET translations/sheet`): "Download spreadsheet" on a file page and on the search page gives the rows that match the page's filters; the front page has "Download all texts as a spreadsheet". The file is named after what it holds and the day: `translations_{file}_{date}.xlsx` for a lang file, `translations_search_{date}.xlsx` for a search and `translations_all_{date}.xlsx` for every text. The key filter of a file page works in the browser only and does not narrow the download
    - The file has one row per key: File, Key, then a column per language the person has chosen to show, the source language first. A language's header starts with its code (`fi (source)`, `de`). The source language, and for a translator every language outside the grant, is grey and locked. The lock has no password and Google Sheets drops it: it stops accidents, and the upload does not rely on it
    - Every cell is a text cell, so a text that starts with `=` is no formula and `007` stays as typed. A hidden sheet, `tool-data`, repeats the texts as they were at the download; it tells an upload which cells were changed, and decides nothing about access
    - Upload (`POST translations/sheet` with the file as `sheet`): "Upload spreadsheet" beside each download button. A file can be uploaded from any of those pages, whatever page it was downloaded from. The file is read and kept, and the answer is the preview (`GET translations/sheet/{token}`)
    - Cells are matched by the File and Key on their row, so rows can be sorted, filtered or deleted. A column that is no language of the application, such as one for notes, is skipped. Only `.xlsx` is read
    - Only cells that were changed in the file count: a cell that holds the tool's text, or that still holds the downloaded text while the tool's text has moved on, is left alone. An empty cell never removes a text, and a row with an unknown key adds none
    - When the cell and the tool's text both changed after the download, the preview shows both and the person chooses, per row or for all such rows at once. A row without a choice keeps the tool's text. In a file without the hidden sheet every cell that differs is such a row
    - Never saved: the source language, a text outside the person's languages or content groups, a deleted key, a cell that holds a formula or an error value such as `#REF!`, a text with an open conflict (settle it in the tool first) and a text that fails the translator checks above. Those checks hold for an admin's upload too, since someone else may have filled in the file. The preview lists each with the reason, and the rest is still saved
    - Save (`POST translations/sheet/{token}`): the cells are sorted again against the tool's texts as they are then, so an edit made in the tool after the preview is not overwritten. Only rows the preview listed are saved: a cell that has become a plain change since then, because its conflict was settled say, waits for another look, and the upload stays kept for it. The texts are written into the lang files like edits in the grid, with the person who uploaded the file in the change log. The result page says what was saved and what was not
    - A kept upload is a file in `storage_path`. It belongs to the person who uploaded it, and is removed by the save or after an hour
    - Limits, in `sheet`: `max_kb` for the uploaded file, `max_unzipped_kb` for its size unpacked (an `.xlsx` file is a zip) and `max_rows` for the rows of a sheet. A download of more keys than `max_rows` is refused, so that no file is made that can't be uploaded: open a file or use the filters. A sheet is read up to its first 200 columns. PHP's own `upload_max_filesize` (2 MB unless changed) and `post_max_size` must allow `max_kb` as well
    - Memory: a file is built and read in memory. As a measure, 3,600 keys in 8 languages took about 75 MB to download and about 55 MB to read back. Lower `max_rows` where PHP's `memory_limit` leaves less room than the keys and languages of the application need
    - Excel can change characters as someone types, such as three dots to `…` or straight quotes to curly ones. Such a cell is a change like any other, unless the checks refuse it

### Audio

An application whose pages play recorded audio, a clip per language, can show its clips in the tool: people hear a clip, replace it, download it, and admins delete it. The tool knows nothing about where the files are. The application names a class that implements `HighSolutions\TranslationManager\Audio\AudioSource` in the `audio.source` setting; without one the audio pages do not exist.

    - The audio page (`GET translations/audio`) lists the application's folders. A chosen folder shows its clips, one row each and one column per language. Each cell has play, change, download and delete. An upload (`POST translations/audio` with `folder`, `clip`, `locale` and the file as `audio`) replaces the file at once; only mp3 is taken, up to `audio.max_kb`. PHP's own `upload_max_filesize` and `post_max_size` must allow that size too
    - Who: admins do everything. A translator account needs the "Audio" group, ticked on the translators page, and then changes clips in its own languages. Only admins delete a file (`DELETE translations/audio`), since nothing keeps a copy of it. The group is stored with the account's content groups as `@audio`, so no content group may have that name
    - A clip can be a version of another clip (`Clip::$versionOf`): it is listed under that clip, and marked "Differs" in the languages where its file is not the same. With the box "An upload also replaces the clip's versions" ticked, one upload goes to the clip and its versions
    - The versions are folded under their clip. The clip's row has a button that opens them and says how many there are, and it tells when a folded version differs or lacks a file. The box "Show the clips' versions" opens them all, and the browser keeps that choice. While the clips that are not in use are hidden, a version in use under such a clip is a row of its own
    - An upload that would replace a version's own recording asks first
    - A version is labelled "Version". The application can give its own word and a sentence for the label (`Clip::$kind`, `Clip::$kindTitle`), in the language of the page
    - Text: a clip whose text is in a lang file (`Clip::$file` and `$key`) shows that text in every language and links to it, for people who may see the key. A clip with a text of the application's own (`Clip::$texts`) shows it as it is; it is not edited here
    - Beside the texts: on a file's page, the search page, a text's own page and the side panel, a cell whose key has a clip shows the clip's buttons under the text (`AudioSource::forKeys()`). They follow the same rights. A box above the grid hides them, and the browser keeps the choice
    - Labels, each from what the application says about a clip. "Not used": nothing plays it (`$used`). "Not in any test": something plays it, but nobody can get to what plays it (`$reachable`); the folder menu marks a folder where that holds for every clip (`unreachableFolders()`). "Fixed name": no part of the application's data names the file, so the tool can't tell whether a page plays it (`$fixed`). A box hides the clips that are not in use
    - A warning for admins when the application can no longer vouch for the "Not in any test" label (`reachabilityStale()`), for example because the code that decides who can open what has changed since the label was last checked. An application without such a check answers false
    - Missing files: an empty cell is quiet. A cell is marked "Missing" only where the application says the clip ought to have a file (`Clip::$missing`); the column's header counts them, and a box shows only the clips that lack one. The application decides what is expected, since it knows which clips belong together
    - Languages: the column of a language in which the folder has no file, and none is missing, is hidden. A box above the table names the hidden languages and shows their columns, so the first file of a new language can still be put. A folder without any file shows every column
    - The change log records an upload as `audio`, a delete as `audio_del` and a marking as moved as `audio_moved`, under the person, with the folder and the clip
    - Moving the files to another server: the tool changes files on the server it runs on and moves nothing. The admin page "Audio waiting to be moved" (`GET translations/audio/waiting`) lists the files changed or deleted in the tool since they were last marked as moved, gives the changed files as a zip and both lists as text files, and shows the `audio.move_hint` text, for example the copy command. "Download this folder as a zip" on the audio page gives a whole folder as it is now, in every language, for a server whose files differ in ways that list can't know
    - `AudioSource::path()` tells where a clip's file is, as every server lays the files out. The tool refuses a place that is not a plain relative path before it names a zip entry or a line of a file list
    - The folder and the clip come back from the browser as plain text. The tool checks them against the source's own lists before every change; the source must never build a path from a name it did not list itself

Usage
------

The page is at `http://yourdomain.com/translations` (the `route.prefix` setting; pick another prefix when barryvdh/laravel-translation-manager is installed too, since it uses the same one). It brings its own scripts and styles (jQuery 3.7, Bootstrap 3.4, X-editable 1.5, tablesorter 2.31; see `resources/assets/README.md`), served by the package, so nothing loads from a CDN and an update needs no `vendor:publish`. Its own texts are in English, Finnish (`fi`) and Swedish (`sv`, also under `se`). The pages are in English until a person picks another language in the top bar or on the sign-in page; see the `page_language` setting.

    - Menu: files by content group, with readable names from `file_labels`. A file whose keys sit in several groups shows up under each, with only that group's keys; admins find keys no group claims under "Other files"
    - Grid: one row per key with its full name (`file.key`), one column per language; the source language first, then the translator's reference language. Click a text to edit it; under it is who changed it last and when
    - Filters: status, missing texts, AI texts not confirmed, edited by, content group; search across all files by key, by text or by the full key as a page shows it. A search result names the content group of its key. The search words, and what the key filter of a file matches, are marked in the grid (browsers with the CSS Custom Highlight API)
    - Live search: the search and the filters show their results while you type or choose, without a reload of the page. The search starts at two characters, after a short pause in the typing (0.3 s in the box of the search page, 0.6 s in the box of the top bar, which works on every page); Enter searches at once, one character too. The address of the page follows, so a reload or a copied link shows the same results. Each pause sends one request to the server. Without JavaScript the forms work as before, with the "Apply" button
    - Conflicts: the file's text and the tool's text side by side, with "keep the file text" and "keep this text"
    - Spreadsheet: download the texts a page lists as an `.xlsx` file, and upload a filled-in one. See "Spreadsheet" above
    - Audio: where the application names its audio clips, a page to hear and replace them per language, and the same buttons beside the texts. See "Audio" above
    - One text: every language, the conflict if any, and its history
    - Change log of every edit, and for admins the list of texts waiting for a commit, by lang file, with their number in the top bar, and the translators' accounts and grants
    - Right-to-left languages (`ar`, `fa`, `he`, `ur`) are edited right to left
    - Language of the pages: everyone picks the language of the tool's own texts in the top bar, and on the sign-in page before signing in. The browser keeps the choice for a year. It changes nothing in the application: its pages keep their language, and so do the source language and the languages the tool lists

Configuration
-------------

| Setting name        | Description                                                                 | Default value                                  |
|---------------------|-----------------------------------------------------------------------------|------------------------------------------------|
| enabled             | Switch the tool on                                                          | env('TRANSLATION_MANAGER_ENABLED', false)      |
| connection          | Database connection for the tool's tables                                   | env('TRANSLATION_MANAGER_CONNECTION'), the default connection |
| app                 | Name of the application, stored on every row. Applications that share the tables see only their own rows | env('TRANSLATION_MANAGER_APP', 'app') |
| source_locale       | The language texts are written in first. New keys in other languages are placed as in this language's file | env('TRANSLATION_MANAGER_SOURCE_LOCALE'), the application's locale |
| storage_path        | Folder for the tool's own files. It must survive deploys                    | storage_path('app/translation-manager')        |
| user_name_attribute | Attribute of the signed-in user that the change log stores as the name      | 'name'                                         |
| timezone            | Time zone of the dates and times on the tool's pages, for example 'Europe/Helsinki'. The database keeps the application's time | env('TRANSLATION_MANAGER_TIMEZONE'), the application's time zone |
| page_language       | The language of the tool's own pages: `default` (used until a person picks one; null uses the language the application set for the request) and `choices` (the languages offered, code => the name in the menu). List the codes the application uses, for example `se` in place of `sv`: its own texts on these pages (the `browse_view`, its error pages) follow the choice | default 'en', choices en, fi, sv |
| file_labels         | Readable names for lang files in the menu, by file name                     | []                                             |
| back_url            | A link to the application in the top bar, for admins; opens in the application's tab, see "Tabs". Null hides it | null                              |
| logout_url          | The application's logout URL for admins, sent as a POST with the CSRF token. Translators log out of the tool. Null hides the button | null |
| app_login_url       | The application's sign-in page, linked from the tool's sign-in page for admins. Null hides the link | null                     |
| browse_view         | A view of the application shown to translators in the top bar. Null shows nothing | null                                     |
| route               | Route declaration (prefix, namespace, middlewares etc.). Leave `auth` out: the tool has its own sign-in page | ['prefix' => 'translations', 'namespace' => 'HighSolutions\TranslationManager', 'middleware' => ['web']] |
| exclude_groups      | Exclude specific file groups (like validation, pagination, routes etc.)     | []                                             |
| exclude_langs       | Exclude specific langs and directories (like vendor and en, etc.)           | ['vendor']                                     |
| content_groups      | Named sets of texts, by file pattern or by key list per file. See "Access" | []                                             |
| default_content_group | The group of every key no content group claims. Null: admins only        | null                                           |
| sheet               | Limits for an uploaded spreadsheet: `max_kb` (the file), `max_unzipped_kb` (the file unpacked) and `max_rows` (rows of a sheet, and keys of a download). See "Spreadsheet" | max_kb 5120, max_unzipped_kb 30720, max_rows 20000 |
| audio               | The audio pages: `source` (a class of the application that implements `Audio\AudioSource`; null switches them off), `max_kb` (the largest upload) and `move_hint` (a text on the page "Audio waiting to be moved" that tells how the files are moved). See "Audio" | source null, max_kb 10240, move_hint null |
| ai                  | The AI button: `key`, `model`, `timeout`, `batch`, `context` (lines about the application for the prompt), `context_locale` (a language shown beside the source), `language_names` (locale code => name), `budget` (dollars per `day` and `month`), `prices` (the model's dollars per million tokens). See "AI button" | key env('ANTHROPIC_API_KEY'), model env('TRANSLATION_MANAGER_AI_MODEL', 'claude-opus-5-5') |

The web server's user needs write access to the lang files and their folders.

Commands
---------

### Import command

The import command checks every lang file against the database with the rules above. Run it once after installing; after that the check before each request keeps the database current.

```bash
    php artisan translation-tool:import
```

### Clean command

The clean command deletes keys that were added in the browser and never got a text.

```bash
    php artisan translation-tool:clean
```

### Reset command

The reset command deletes this application's rows, so you can start fresh with a new import. Commit the lang files first: after a reset the tool no longer knows which texts were waiting for a commit, and the next deploy would not restore them. The order admins gave the keys by hand is kept: it can't be read back from the lang files. The button "Restore the default order" on a file's page removes it.

```bash
    php artisan translation-tool:reset
```

Changelog
---------

4.8.0
* Audio: an application whose pages play recorded clips, one file per language, can show them in the tool. A new page lists the clips folder by folder with a column per language, and each cell has play, change, download and delete. Only mp3 files are taken. See "Audio" above
* The application names its clips through a class that implements `Audio\AudioSource` (new setting `audio.source`). Without one the audio pages do not exist and nothing else changes
* Admins do everything on the audio page. A translator account needs the new "Audio" group, ticked on the translators page, and changes clips in its own languages. Only admins delete a file
* A clip can be a version of another: it is listed under that clip and marked where its file differs, and one upload can go to a clip and its versions
* A clip shows the text it says: the text of its lang key, with a link to it, or a text of the application's own
* A text's clip has its buttons beside the text, on a file's page, the search page, a text's own page and the side panel. A box above the grid hides them
* The audio page labels a clip that nothing plays ("Not used"), one that something plays but nobody can get to ("Not in any test"), and a file that no part of the application's data names ("Fixed name"). The folder menu marks a folder in which nobody can get to any clip. A box hides the clips that are not in use
* Admins get a warning on the audio page when the application says it can no longer vouch for the "Not in any test" label
* Only the cells where the application expects a file are marked "Missing". A column counts them, and a box shows only the clips that lack a file. The other empty cells are quiet
* The column of a language in which a folder has no audio is hidden until a box above the table asks for it
* A new admin page, "Audio waiting to be moved", lists the files changed or deleted in the tool since they were last marked as moved to another server, with the changed files as a zip and both lists as text files. The tool moves nothing itself; the new setting `audio.move_hint` holds the text that tells how
* Admins download a whole audio folder as a zip, in every language
* The change log records audio changes: `audio`, `audio_del` and `audio_moved`
* No migration. New setting: `audio` (`source`, `max_kb`, `move_hint`)

4.7.1
* The change log page leaves out the lines the tool writes by itself after a deploy (a text written back, a text that reached version control, a deleted key removed again), like the history of a text does. The box "Show also what the tool did by itself" beside the filters lists them again, and the "Older" and "Newest" links keep the choice. Before, one such line per deploy and waiting text buried the edits. A conflict the tool finds and a key a deploy brings back are still listed: they need a look

4.7.0
* The search starts while you type. In the box of the search page the results change after a short pause in the typing, from two characters on. The box of the top bar does the same on every page: the page gives way to the search results, and Back returns to it. Its pause is twice as long, so fewer searches run on the way to a word. Enter still searches at once
* The filters of the search page and of a file's page (status, missing texts, AI texts, edited by, content group) show their results as soon as one is chosen. The "Apply" button is gone where JavaScript runs. On a file's page the key filter keeps its text over the new rows
* While results load, the old ones dim. An answer that is not a result page (a sign-in page, an error) is loaded as a page, as before. A search asked for while an edit box is open waits until the box closes. While a form of the page holds something unsaved (new keys, a chosen spreadsheet), the box of the top bar searches on Enter only
* The page "Waiting for a commit" has a new layout. Each change shows the text version control holds above the text of now, and the changed words are marked; in a word that changed only a little (a quote mark, an ending), the changed letters are marked. Before, the two texts stood side by side in columns whose widths differed from file to file
* Every file on that page has the same columns, the page keeps a readable width in a wide window, and the files are grouped by language
* A summary at the top of that page tells how many texts in how many files wait, and lists the files with a link to each. "Copy the file list" copies the file names, one per line
* A box on that page filters the list by key or by file name. While it hides some texts, a file's count reads "1/3" and its language tells how many of its texts show
* A text that version control does not have yet is labelled "New text"
* The history on a text's page can be narrowed to one language with the menu above it. The page then lists the newest 200 changes of that language. Before, the changes of every shown language were listed together
* The history of a text leaves out the lines the tool writes by itself after a deploy (a text written back, a text that reached version control, a deleted key removed again) until the reader asks for them. The link above the list says how many there are. Before, one such line per deploy and waiting text buried the edits, and read as texts going missing. The change log page still lists every line
* Plainer names for those lines, in en, fi and sv: "Saved for good" (was "In version control"), "Put back in the file after a site update" (was "Written back after a deploy") and "Removed from the file again after a site update" (was "Removed again after a deploy")
* The line of a deleted key whose removal a deploy brought reads "Removal saved for good". Before, it had the name of a text that reached version control, with an empty new text, like a text that had been emptied. The lines already in the log get the new name too: the stored action is still `committed`, and `Change::labelKey()` picks the label
* New setting `timezone` (`TRANSLATION_MANAGER_TIMEZONE`): the time zone of the dates and times on the tool's pages. Without it they are in the application's time zone, as before. `Service::time()` formats a time that way
* Find mode: new setting `find.skip_except_keys` lists keys of the skipped content groups that get their codes after all, on every page. A button or an instruction among test texts can now be opened from the page, while the texts the application cuts or compares stay plain
* One tab for the tool and one for the application: a page of the tool names its tab `translation-tool`, the admins' link to the application (`back_url`) opens in the tab named `translation-site`, and the side panel's link to a file opens in the tool's tab. They no longer open a new tab on every click. See "Tabs" above for the links in your application
* Find mode: when an admin clicks a key that was deleted in the tool, the panel names the key, says it was deleted and links to "Deleted keys". Before, it said the text was not known to the tool yet. Translators see no change
* No migration. New settings: `timezone` and `find.skip_except_keys`
* Everyone picks the language of the tool's own pages: a menu in the top bar, named after the language in use, and a row of languages on the sign-in page. The browser keeps the choice for a year
* The pages are in English until a language is picked. Before, they were in the language the application had set for the request, and in a language the tool has no texts for they showed keys in place of texts. To keep the old behaviour, set `page_language.default` to null
* New setting `page_language` (`default`, `choices`). An application that calls Swedish `se` lists that code in `choices` in place of `sv`
* A request to the AI button that is not valid is answered with the tool's own text. With that, no page of the tool takes a message from the application's `validation` lang file

4.6.0
* A lang file that could not be read or written after a deploy is tried again before a request, at most once a minute, until it works. Before, it was tried again only when the file changed or an admin pressed "Check all files for changes", so a text could stay out of its file with no sign of it
* Admins see the files that failed at the top of every page of the tool
* The page "Waiting for a commit" checks its files when it opens, and marks each change that is not written to its file. Before, it listed such a change as written
* Admins see the number of changes that wait for a commit in the top bar of every page, and the date of the oldest one on the front page. `Service::waitingSummary()` gives both to an application
* The failed files are kept in `failures.json` in the tool's storage folder. No migration

4.5.1
* Dates on the tool's pages read day first: `dd-mm-yyyy hh:mm` under a text in the grid, on "Waiting for a commit", on the deleted keys page and in the change log. Before, they read `yyyy-mm-dd hh:mm`. The name of a spreadsheet download keeps `yyyy-mm-dd`, so the files sort by date

4.5.0
* Spreadsheet download: "Download spreadsheet" on a file page and on the search page gives the rows that match the filters as an `.xlsx` file for Excel or Google Sheets, and the front page has "Download all texts as a spreadsheet". A person gets the keys and languages the grid shows them, no more. See "Spreadsheet" above
* Spreadsheet upload: "Upload spreadsheet" reads a filled-in file and shows a preview; nothing is saved before the person confirms it. Only the cells that were changed in the file are saved. Where the tool's text changed too, the person chooses which text stays. The save writes only rows the preview listed
* An upload never saves the source language, a text outside the person's languages or content groups, a deleted key, a formula, an error value or a text with an open conflict, never removes a text and never adds a key. Every uploaded text passes the translator checks, an admin's too; a refused text is listed with the reason and the rest is saved
* New routes `GET /sheet`, `POST /sheet`, `GET /sheet/{token}` and `POST /sheet/{token}`; the download, the upload and the save are throttled. New setting `sheet` (`max_kb`, `max_unzipped_kb`, `max_rows`). No migration
* Requires `phpoffice/phpspreadsheet` `^3.0`, which needs the PHP extensions `zip`, `gd`, `fileinfo` and the XML ones. Uploads wait for their confirm as files under `storage_path`, for at most an hour
* `Saver::saveMany()` takes a `strict` argument that holds an admin's texts to the translator checks. `Finder::texts()` reads the texts of a page as plain strings
* Keys are listed in natural order by default, on the file's page and in the search: by name, with numbers read as numbers, so `task_2` comes before `task_10`. Before, they were listed by their characters (`task_1`, `task_10`, `task_2`)
* Admins put a file's keys in an order by hand: on the file's page a row is dragged by the handle in front of its key, and the order is saved at once. Everyone sees the same order, on the file's page and in the search; translators can't change it
* The order is kept only in the database. The lang files, the texts waiting for a commit and the change log are not touched, and a deploy leaves the order alone
* In an ordered file a new key goes last, also one that a deploy brings. A deleted key leaves the order, and a restored one is back beside the same neighbour. A file nobody has ordered stays in natural order
* Rows can be moved only while the page shows every key of the file in the saved order. A third click on a column header now returns the rows to the order of the page, in every grid
* A new first column "#" shows each key's order number in its file, from 1, on the file's page and in the search. It is the same for everyone and follows the order of the keys; a click on it shows the saved order again
* "Restore the default order" on the file's page removes the file's saved order. `translation-tool:reset` keeps the saved orders
* New table `tm_key_order`: run `php artisan migrate` when upgrading. New routes `POST /order/{file}` and `DELETE /order/{file}` (admins)
* New bundled file: SortableJS 1.15.7
* A search result names the content group of its key, in small print under the key, so the list shows where each text appears. Someone who sees one content group only gets no label

4.4.0
* Admins delete a key with a button at the end of its row, in a file's grid and in the search. The key leaves the lang file of every language at once; a comment above its line stays. Pages whose code still uses the key show the key in place of a text
* A deleted key stays deleted across deploys: while version control still holds it, the tool removes it from the file again after each deploy, and "Waiting for a commit" lists it
* New page "Deleted keys" (`GET /deleted`, admins): the deleted keys with the texts they had, and a button that restores a key with its texts
* "Delete for good" on that page removes a deleted key from it; such a key can't be restored. A key that version control still holds stays deleted across deploys all the same
* New routes `POST /delete/{file}`, `POST /undelete/{file}` and `POST /purge/{file}`. New statuses `deleted` and `purged` in `tm_translations`, hidden from every query by a global scope (`Translation::withDeleted()`, `onlyDeleted()`); no migration. New change log actions `delete`, `undelete`, `purge` and `remove`
* `LangWriter::apply()` and `LangFiles::write()` take `null` as a text to remove a key. `LangFiles::localesOf()` lists the languages a file exists in
* A save or "Add keys" for a deleted key is refused with its own text, and the AI button skips such keys. `translation-tool:reset` also clears deleted keys

4.3.1
* The edit box is bigger: 8 rows, and 640 pixels wide where the window has room (300 in the side panel, as before). Its width rule lost to x-editable's own, so the box was about 200 pixels wide
* A drag that starts in the edit box and ends outside it, such as selecting the text or resizing the box, no longer closes the box. A click outside still does
* The edit box opens below the text when there is no room above it

4.3.0
* Everyone chooses which languages the pages show, in the "Languages" menu of the top bar: admins among all languages, translators among the languages of their grant. The file grid, the search, the list of a page's texts and the single-text view show only those columns, and the change log only their changes; the filters on texts (search by text, status, edited by, AI, missing) and the AI buttons follow them. Any language can be hidden, the source language too
* A hidden language hides no key: a key is listed when any language the person may see has it. The start page's conflict count and a list filtered to conflicts still cover every language. The AI button still fills from the source text, and saves are still checked against it
* The choice is kept in a cookie (`translation_tool_languages`) for a year, per person, so it holds for one browser. It can only hide languages, never show one the person has no right to
* New route `POST /languages`. `Finder::find()` and `count()` take the list of every language the person may see as a second argument

4.2.2
* The translators page keeps its columns under their headers when a browser extension, such as a password manager, adds its own elements to the table. The username and password fields ask LastPass, 1Password and Bitwarden not to fill them
* The name and username labels on the translators page say what each is for

4.2.1
* The translators page has its own error texts for a refused account (username characters, username in use, password length), so they no longer depend on the application's `validation` lang file. The username label names the allowed characters
* A refused save says why in the page's language (en, fi, sv; English elsewhere): the translator checks, empty texts, bad keys and server problems, which now say who has to act. `LangFileException::text()` gives that text; `getMessage()` stays English for the log
* A save, AI run or conflict choice made after the session ended says so and asks to sign in again, in place of "CSRF token mismatch."; other failed requests show the tool's own text, not the server's
* "Check all files" names the files it could not read or write, on the page, in the JSON answer (`failed`) and in the `translation-tool:import` command. `Importer::failed()` lists them
* The search, the filters and the sign-in form have their own texts for a refused value; the search fields stop at 200 characters

4.2.0
* The grid marks what a search matched, in keys and texts, and what the key filter of a file matched. The key filter ignores accents, like the search
* The admins' link to the application (`back_url`) opens a new tab

4.1.0
* Find mode: a session switch for admins and translators. Texts on the application's pages end in a hidden code that names their key; Alt+click opens a text in a side panel beside the page, "This page" lists a page's texts and "Keys" shows keys in place of texts. See "Find mode" above
* A missing text's key can carry a code as well (`find.missing_keys`), so it can be opened from the page
* New settings `find.missing_keys`, `find.skip_content_groups`, `find.skip_except` and `find.except`
* Saves remove key codes; the tool's pages send `frame-ancestors 'self'`; outgoing mail has key codes removed
* In the single-text view inside the side panel, a save no longer opens the next language's editor

4.0.0
* Breaking: the package's own names change from `translation-manager` to `translation-tool`, so it can be installed next to barryvdh/laravel-translation-manager, which uses the same ones: the config file and key (`config/translation-tool.php`; rename your file), the container binding, the view and translation namespaces (`translation-tool::`) and the commands (`translation-tool:import`, `:clean`, `:reset`). Route names, the guard, the admin gate and the tables keep their names
* `Importer::importChanged(deploy: false)`: for an application whose lang files are also rewritten by another tool on the server. Call it after such a rewrite, so the tool doesn't take it for a deploy and mark its texts committed
* Set `route.prefix` to something other than `translations` when both packages are installed

3.0.0
* Translator accounts of the tool's own (`tm_accounts`), with a sign-in page at `/login` and a session guard `translation-manager`; translators are no longer users of the application
* The `translation-manager.translator` gate is gone; grants belong to accounts (`tm_grants.account_id`), and old grants are removed by the migration
* The grants page becomes the translators page (`/translators`): create, edit and remove accounts with their grants
* The change log and the "edited by" filters tell application users from translator accounts (`user_type`, `changed_by_type`)
* The default route middleware is `web` only; people with no session get the sign-in page
* New settings `app_login_url` and `browse_view`; `back_url` shows to admins only
* Upgrading: the migration removes old grants (they named application users); give translators accounts on the translators page. `auth` in `route.middleware` is ignored

2.1.0
* AI button: fills missing texts with machine translations, checked and written at once with an AI mark; Confirm clears the mark
* Spending caps per day and per month for the AI button
* New setting `ai`; new routes `/ai/{file}` (only with a key) and `/confirm/{file}`; new change log actions `ai` and `confirm`
* Requires `illuminate/http` and `guzzlehttp/guzzle`

2.0.0 (not released yet)
* Fork of highsolutions/laravel-translation-manager 1.5.0, composer name `tutorised/laravel-translation-manager`
* Requires PHP 8.3 and Laravel 12 or 13
* Removed: live editing (`transEditable`, the custom translator and its service provider), the missing-translation listener, the Find, Clone and Suffix commands, and the Find, Clean and Reset buttons on the page
* Clean and Reset stay as Artisan commands
* Removed settings: `basic_lang`, `highlight_locale_marked`, `live_translation_enabled`, `popup_placement`
* Removed routes: `/clean`, `/find`, `/custom-update`
* `symfony/finder` is no longer required
* Test setup with Orchestra Testbench
* New tables `tm_translations`, `tm_changes` and `tm_grants`; `ltm_translations` is no longer used
* A save writes the text into its lang file at once and changes only that line (`nikic/php-parser`)
* Import follows fixed rules instead of the `--replace` option, and runs in batches
* Texts that are not committed yet are written back after a deploy, before the next request
* Change log of every edit
* New settings: `enabled`, `connection`, `app`, `source_locale`, `storage_path`, `user_name_attribute`
* Removed: Publish and Export (the buttons, the `/publish` route, the `translations:export` command) and the `sort_keys` setting
* Access by two gates (admin, translator) and per-translator grants of languages and content groups; the `permissions` setting is gone
* Every save is checked for allowed markup, and a translator's text for the source text's tags, placeholders and plural ranges
* Conflicts are settled on the page: keep the file's text or the tool's
* New page: content-group menu, search across files, filters, single-text view with history, change log, waiting-for-a-commit list, grants page, texts in English, Finnish and Swedish
* Scripts and styles ship with the package (jQuery 3.7.1, Bootstrap 3.4.1, X-editable 1.5.1, tablesorter 2.31.3) instead of CDNs
* New settings: `content_groups`, `default_content_group`, `file_labels`, `back_url`, `logout_url`
* Removed: deleting keys (the `/delete` route and the `delete_enabled` setting); the lang files keep every key

1.5.0
* Support Laravel 13.x

1.4.0
* Support Laravel 12.x

1.3.0
* Support Laravel 11.x

1.2.0
* Support Laravel 9.x and 10.x

1.1.0
* Support Laravel 7.x and 8.x

1.0.0
* Support Laravel 6.0

0.6.0
* No STRICT_MODE needed anymore

0.5.1
* Fix searching translations

0.5.0
* Change the views path

0.4.7
* remove closures in config file

0.4.5
* Laravel 5.6 support

0.4.4
* Fix translation title popup

0.4.3
* New configurations (popup placement and basic language)
* Update documentation about necessary JS scripts

0.4.0

* New commands: clone and suffix
* Improve export command

0.3.7

* New configuration option to exclude langs

0.3.6

* Support auto-discovery and Laravel 5.5

0.3.0

* Support for subdirectories
* Support for array translations
* New design
* Permission management
* Translations for view
* Live editing

0.2.0

* Barryvdh version of package

Credits
-------

This package was originally created by [Barry vd. Heuvel](https://github.com/barryvdh) and is available here: [laravel-feed](https://github.com/barryvdh/laravel-translation-manager).

It was then developed by [HighSolutions](http://highsolutions.pl), software house from Poland in love in Laravel. This fork starts from their version 1.5.0.
