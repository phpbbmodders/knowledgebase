# Deferred kinerity import (and sheer takeover)

Status: design, waiting for approval. No code has been written.

Raised by Stoker on phpBB.com, 12/17/2026
([post](https://www.phpbb.com/community/viewtopic.php?p=16153315#p16153315)):
the import should not be forced when the extension is enabled, and should be
possible in steps. This plan was posted in
[reply](https://www.phpbb.com/community/viewtopic.php?p=16153615#p16153615)
for comments.

## What happens now

Enabling the extension on a board that ran `kinerity/knowledgebase` does all
of this in one go, inside phpBB's migrations:

1. `kinerity_tables_set_aside` copies kinerity's `kb_articles`,
   `kb_categories` and `kb_article_category` into `kb_kinerity_*` backup
   tables, counts the rows, and only then drops the originals. This has to
   happen first: both extensions use the same table names.
2. The extension's own migrations create its fresh tables.
3. `version_2_0_32` converts categories (200 per step) and articles (500 per
   step) from the backup tables, gives kinerity's permission settings to every
   imported category, then removes kinerity's permissions, ACP modules,
   settings, notification types and extensions-list entry.
4. `version_2_0_33` copies kinerity's introduction text and switches it on.

The conversion already resumes after a time-out (each backup row records its
new id in `kb_new_id`) and never converts a row twice. What the admin cannot
do is skip it, delay it, or enable the extension when the conversion fails.

### Boards that ran sheer/knowledgebase

Boards that ran AlexSheer's original `sheer/knowledgebase` (or sutrus's 3.3
update of it) are not imported at all. That package and this extension use
the same tables with the same columns, so the data stays where it is and is
used as it is. On enable:

1. The earlier migrations see the original's tables and settings and skip what
   the original already did; the later ones add what is new.
2. `version_2_0_20` copies the uploaded files from
   `ext/sheer/knowledgebase/files/` to `store/phpbbmodders_knowledgebase/files/`,
   then renames the original's ACP modules, search backend setting and
   notification types to this extension's names.

There is no conversion to defer: there is nothing to skip, and nothing to
choose. The only step that can block enabling is the file copy, when a file
cannot be copied; that stays (section 7).

## Goal

- Enabling sets kinerity's data aside and gives a working, empty knowledge
  base. Nothing is converted yet.
- The admin then chooses, in the ACP, to **import** the data or **discard** it.
- The import runs in batches the admin can watch, or in the background.
- Boards that already ran the current import see no change.

## Design

### 1. Enabling: set aside only

- `kinerity_tables_set_aside` stays as it is.
- Before kinerity's permissions are removed, copy each group's and user's
  kinerity permission setting (set directly or through a role) into a new
  backup table, `kb_kinerity_permissions` (holder type, holder id, kinerity
  option name, Yes/Never). Today the import reads these from phpBB's ACL
  tables at conversion time; once the import is deferred, they have to be
  kept somewhere that survives kinerity's cleanup.
- Copy kinerity's introduction text into the extension's introduction, switched
  **off** (it is switched on only when the import finishes).
- Do the kinerity cleanup at enable time as now: permissions, ACP modules,
  settings, notification types, extensions-list entry. Nothing on the board
  still points at kinerity after enabling.
- Set `kb_kinerity_import` = `pending` when backup tables hold rows to convert.

Boards have already run `version_2_0_32`, so its effect on them must not
change. The plan:

- New migration `version_2_0_34`, depending on `version_2_0_33`: on boards
  where `version_2_0_32` already converted everything, set
  `kb_kinerity_import` = `done` and do nothing else.
- `version_2_0_32`'s convert steps are changed to do nothing when the board
  has not run them yet (a fresh install skips them through a guard on
  `kb_kinerity_import`). This is the only edit to an existing migration, and
  it is safe: a migration that already ran is never run again, and a fresh
  board reaches it before any data exists. **To check:** that phpBB does not
  record an earlier partial run of `version_2_0_32` as done; a board that
  timed out half-way through today's import must finish through the new ACP
  page, not lose the rest.

### 2. ACP: Import page

A new mode in the existing ACP (**Extensions → Knowledge Base → Import**),
shown only when `kb_kinerity_import` is `pending` or `running`.

It shows:

- How many categories and articles are waiting, and how many are done.
- **Import now**: runs batches through page reloads, with a progress line,
  the way phpBB's own "create search index" page works. Leaving the page
  stops it; coming back carries on.
- **Import in the background**: sets `kb_kinerity_import` = `running` and
  lets the cron task below do it.
- **Discard**: asks for confirmation, then drops the `kb_kinerity_*` tables
  and sets `kb_kinerity_import` = `discarded`. Cannot be undone; the
  confirmation says so.

All three buttons use a form key and need `a_manage_kb`. Each action is
written to the admin log.

When the last batch finishes, `finish()` runs: counters, permissions from
`kb_kinerity_permissions`, introduction switched on, then
`kb_kinerity_import` = `done`. The page then says to build the search index.

### 3. Cron task (optional runner)

A `cron.task` service (`\phpbb\cron\task\base`):

- `is_runnable()`: only when `kb_kinerity_import` = `running`.
- `should_run()`: at most every 60 seconds, from a `kb_kinerity_import_last_run`
  setting, so busy boards don't run it on every page view.
- `run()`: one category or article batch, under phpBB's cron lock so two
  requests never run it at once. The existing `claim()` step also protects
  against duplicates.

On a board without a system cron, phpBB runs cron tasks only when someone
visits a page, so a quiet board imports slowly. The ACP page says this.

### 4. While the import is running

Half-imported categories would be visible to readers. Options:

- **A.** New categories are created hidden, and the import shows them all
  when it finishes.
- **B.** Leave them visible; the ACP page warns the admin.

Recommendation: **A**, if the category table already has a usable visibility
setting; otherwise **B**, to avoid a schema change for a one-time task.

### 5. Purging the extension

- Backup tables are kept on purge, as now, so the data is never lost by
  accident.
- `kb_kinerity_permissions` is kept with them.
- Enabling again finds them and sets `kb_kinerity_import` = `pending`, so the
  admin can import again.

### 6. Documentation

- Rewrite `docs/upgrading-from-kinerity.md`: enable, then go to the Import
  page. The command-line advice for large boards changes to "use
  **Import in the background** with a system cron", or a new CLI command if
  one is added (see open questions).
- Language strings for the new ACP page in every shipped language.

### 7. sheer/knowledgebase boards

No change. The takeover stays part of enabling: the tables are shared, so the
data cannot be set aside and offered later, and the renames are a few quick
updates.

Decided 12/17/2026: a file that cannot be copied still **stops enabling and
tells the admin**, as now. The error names the files (up to ten) and both
folders, and nothing in the database has been changed yet. The admin fixes the
folder permissions and enables again. Stopping means nobody sees articles with
missing attachments.

### 8. Tests

- Enable on a kinerity board: backup tables made, own tables empty, kinerity
  cleanup done, status `pending`.
- Import through the ACP batches: same result as today's import tests.
- Import through the cron task, including two runs at once.
- Discard: tables gone, status `discarded`, page hidden.
- Board that already ran `version_2_0_32`: status `done`, no page, no data
  changed.
- Board that timed out part-way through `version_2_0_32`: rest finishes from
  the ACP page, nothing twice.
- Purge and enable again: import offered again.
- sheer/knowledgebase board: takeover as today, and a file that cannot be
  copied still stops enabling with an error that names it.
- Every supported database (SQLite, MySQL, MariaDB, PostgreSQL, MSSQL) on
  phpBB 3.3.

## Open questions

1. Hidden or visible categories during the import (section 4).
2. Should there also be a CLI command (`kb:import-kinerity`) for very large
   boards? It would reuse the same batch code.
3. Is the background (cron) runner worth having at all, or is the ACP page
   enough? Dropping it removes section 3 and its tests.
