# Deferred import from Kailey's Knowledge Base (and sheer takeover)

Status: design, updated 12/20/2026 after the
[extension-specific table names](todo-extension-table-names.md) were
implemented. The ACP import itself has no code yet.

Raised by Stoker on phpBB.com, 12/17/2026
([post](https://www.phpbb.com/community/viewtopic.php?p=16153315#p16153315)):
the import should not be forced when the extension is enabled, and should be
possible in steps. The first version of this plan was posted in
[reply](https://www.phpbb.com/community/viewtopic.php?p=16153615#p16153615);
Stoker liked the import part and asked for the table rename, which makes the
plan simpler: Kailey's tables no longer have to be moved out of the way.

## What happens now

Since the table rename, enabling the extension on a board that ran
`kinerity/knowledgebase` does this in one go, inside phpBB's migrations:

1. `kinerity_tables_set_aside` copies Kailey's `kb_articles`,
   `kb_categories` and `kb_article_category` into `kb_kinerity_*` working
   tables and counts the rows. Kailey's own tables are left as they are.
2. The extension's own migrations create its `pmkb_*` tables.
3. `version_2_0_32` converts categories (200 per step) and articles (500 per
   step) from the working tables and gives Kailey's board-wide permission
   settings to every imported category. Kailey's permissions, ACP modules,
   settings, notification types and extensions-list entry are left for
   Kailey's own **Delete data**.
4. `version_2_0_33` copies Kailey's introduction text and switches it on.

The conversion resumes after a time-out (each working-table row records its
new id in `kb_new_id`) and never converts a row twice. What the admin cannot
do is skip it, delay it, or enable the extension when the conversion fails.

## Goal

- Enabling gives a working, empty knowledge base and does not touch
  Kailey's data at all.
- The admin then chooses, in the ACP, to **import** Kailey's data or
  **dismiss** the offer.
- The import runs in batches the admin can watch, or in the background.
- Kailey's tables, permissions, modules and settings are removed by
  Kailey's own **Delete data** in Manage extensions, not by this extension.
- Boards that already ran the current import see no change.

## Design

### 1. Enabling

With the [table rename](todo-extension-table-names.md) done, this
extension's tables no longer clash with Kailey's and Kailey's Knowledge Base is no longer
cleaned up by this extension. What is left for enabling:

- stop copying Kailey's tables to `kb_kinerity_*` working tables (the map
  below replaces them);
- still refuse while Kailey's Knowledge Base is enabled, because both use the `/kb` web
  address;
- sets `kb_kinerity_import` = `pending` when there is Kailey's Knowledge Base data to import:
  Kailey's own tables (recognised by `article_poster_id` and
  `category_description`, as now), or `kb_kinerity_*` backup tables left by a
  board that started the current import and did not finish it.

Kailey's permission settings stay in phpBB's permission tables, because
Kailey's Knowledge Base is only disabled, not purged. The import reads them from there, so
the `kb_kinerity_permissions` backup table from the first version of this plan
is no longer needed.

Boards have already run `version_2_0_32`, so its effect on them must not
change:

- New migration `version_2_0_34`, depending on `version_2_0_33`: on boards
  where `version_2_0_32` already converted everything, set
  `kb_kinerity_import` = `done` and do nothing else.
- `version_2_0_32` and `version_2_0_33` do nothing on a board that has not run
  them yet. A migration that already ran is never run again, so this only
  changes new boards. **To check:** that phpBB does not record an earlier
  partial run of `version_2_0_32` as done; a board that timed out half-way
  through today's import must finish through the new ACP page, not lose the
  rest.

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
- **Dismiss**: asks for confirmation, then sets `kb_kinerity_import` =
  `dismissed` and hides the page. Nothing is deleted; Kailey's tables stay
  until the admin purges Kailey's Knowledge Base.

All three buttons use a form key and need `a_manage_kb`. Each action is
written to the admin log.

Imported rows get new ids, so the import needs to know which Kailey's Knowledge Base rows it
has already done. Kailey's tables are not changed, so this extension keeps
its own map, `pmkb_kinerity_map` (source table, Kailey's Knowledge Base id, new id). It
replaces the `kb_new_id` column of the backup tables, gives the same
resume-without-duplicates behaviour, and records old and new ids for anyone
who wants to redirect old links. Boards that resume from `kb_kinerity_*`
backup tables keep using `kb_new_id`.

When the last batch finishes, `finish()` runs: counters, Kailey's
permission settings given to every imported category, Kailey's
introduction text copied and switched on, then `kb_kinerity_import` = `done`.
The page then says to build the search index, check the result, and purge
Kailey's Knowledge Base under **Customise → Manage extensions** with **Delete data**.

### 3. Cron task (optional runner)

A `cron.task` service (`\phpbb\cron\task\base`):

- `is_runnable()`: only when `kb_kinerity_import` = `running`.
- `should_run()`: at most every 60 seconds, from a `kb_kinerity_import_last_run`
  setting, so busy boards don't run it on every page view.
- `run()`: one category or article batch, under phpBB's cron lock so two
  requests never run it at once. The map table also protects against
  duplicates.

On a board without a system cron, phpBB runs cron tasks only when someone
visits a page, so a quiet board imports slowly. The ACP page says this.

### 4. While the import is running

Half-imported categories would be visible to readers. Options:

- **A.** New categories are created hidden, and the import shows them all
  when it finishes.
- **B.** Leave them visible; the ACP page warns the admin.

Recommendation: **A**, if the category table already has a usable visibility
setting; otherwise **B**, to avoid a schema change for a one-time task.

### 5. Purging

- Purging this extension drops its own `pmkb_*` tables, the map included, and
  never touches Kailey's tables. Enabling again offers the import again.
- `kb_kinerity_*` backup tables on boards that have them are kept on purge,
  as now: they may hold the only copy of the Kailey's Knowledge Base data.
- Purging Kailey's Knowledge Base first means there is nothing left to import. The upgrade
  guide says to purge Kailey's Knowledge Base only after checking the import.
- Kailey's tables and registration are already left untouched since the
  table rename, so its own purge removes them cleanly.

### 6. Documentation

- Update `docs/upgrading-from-kinerity.md` (already rewritten for the table
  rename: Kailey's Knowledge Base untouched, purge it after checking) for the Import page. The advice for large boards changes to
  "use **Import in the background** with a system cron", or a CLI command if
  one is added (see open questions).
- Language strings for the new ACP page in every shipped language.

### 7. sheer/knowledgebase boards

Boards that ran AlexSheer's original `sheer/knowledgebase` (or sutrus's 3.3
update of it) are not imported: the data is the same format. The takeover
stays part of enabling and stays automatic:

1. The migrations skip what the original already did and add what is new,
   still on the `kb_*` tables.
2. `legacy_tables_moved`, the last migration, moves those tables to the new
   `pmkb_*` names, ids kept (see the rename plan).
3. Before that, `version_2_0_20` copies the uploaded files from
   `ext/sheer/knowledgebase/files/` to `store/phpbbmodders_knowledgebase/files/`,
   then renames the original's ACP modules, search backend setting and
   notification types to this extension's names.

Decided 12/17/2026: a file that cannot be copied still **stops enabling and
tells the admin**, as now. The error names the files (up to ten) and both
folders, and nothing in the database has been changed yet. The admin fixes the
folder permissions and enables again. Stopping means nobody sees articles with
missing attachments.

### 8. Tests

- Enable on a board with Kailey's Knowledge Base disabled: Kailey's tables unchanged row
  for row, own tables empty, status `pending`.
- Import through the ACP batches: same result as today's import tests, and
  Kailey's tables still unchanged afterwards.
- Import through the cron task, including two runs at once.
- Dismiss: page hidden, status `dismissed`, nothing deleted.
- Purge Kailey's Knowledge Base after the import: Kailey's own purge succeeds and this
  extension keeps working.
- Board that already ran `version_2_0_32`: status `done`, no page, no data
  changed.
- Board that timed out part-way through `version_2_0_32`: the rest finishes
  from the ACP page from the backup tables, nothing twice.
- Purge this extension and enable again: import offered again.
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
