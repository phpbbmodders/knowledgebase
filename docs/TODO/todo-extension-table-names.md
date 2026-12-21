# Extension-specific table names

Status: design, agreed 12/20/2026. No code has been written.

Raised by Stoker on phpBB.com, 12/18/2026 (private message, in reply to
[this post](https://www.phpbb.com/community/viewtopic.php?p=16153615#p16153615)):
the extension should use its own table names instead of the `kb_*` names
that `kinerity/knowledgebase` also uses. The shared names add a lot of
complexity to installing, and the Extension Customisations Team may not
accept an extension that drops another extension's tables.

## Why the names are shared now

This extension is a fork of AlexSheer's `sheer/knowledgebase` (2017), which
named its tables `kb_articles`, `kb_categories` and so on. Keeping those names
let a board that ran Sheer's package switch over with its data left in place.
`kinerity/knowledgebase` happens to use `kb_articles` and `kb_categories`
too, with different columns.

Everything below exists only because of that clash:

- `kinerity_tables_set_aside` copies kinerity's tables to `kb_kinerity_*`
  backups and drops the originals before `version_1_0_0` can create its own.
- `ext.php` refuses to enable while kinerity is enabled.
- kinerity's migration records are kept after the import, so that enabling
  kinerity again cannot run its first migration and then drop this
  extension's tables while reverting it.
- `docs/upgrading-from-kinerity.md` has to warn never to enable kinerity again.
- The [deferred import design](todo-deferred-kinerity-import.md) had to start
  by setting kinerity's tables aside.

## Goal

- Every table this extension owns has a name no other known extension uses.
- kinerity's tables are only ever read, never copied, changed or dropped.
- Boards that already have this extension's `kb_*` tables, or Sheer's, keep
  all their data, ids included.

## New names

Prefix `pmkb_` (phpBB Modders knowledge base) in place of `kb_`, and `art_`
in place of `article_` in the longest names.

### Length limit

phpBB caps the board's table prefix at 6 characters on Oracle, because it
assumes Oracle's 30-character limit on names (`install/helper/database.php`,
same in 3.3.x and 4.0). On Oracle, a table with an auto-increment column also
gets a `<table>_seq` sequence (`db/tools/tools.php` in 3.3.x,
`db/tools/doctrine.php` in 4.0) and, in 3.3.x, a `t_<table>` trigger. So
the part of a table name after the board prefix can be at most:

- **24 characters** for any table;
- **20 characters** for a table with an auto-increment column.

MySQL (64) and PostgreSQL (63) are not the limit. Index names are not
affected: phpBB shortens a long index name itself by stripping the table
prefix and then the table name, so only the index key itself must stay
within 30 characters, and no index key changes here.

Today's longest name, `kb_article_field_values`, is 23 characters, so adding
a prefix without shortening it would break Oracle.

| Now | New | Length | Auto-increment | Limit |
| --- | --- | ---: | --- | ---: |
| `kb_articles` | `pmkb_articles` | 13 | yes | 20 |
| `kb_categories` | `pmkb_categories` | 15 | yes | 20 |
| `kb_log` | `pmkb_log` | 8 | yes | 20 |
| `kb_options` | `pmkb_options` | 12 | yes | 20 |
| `kb_groups` | `pmkb_groups` | 11 | no | 24 |
| `kb_users` | `pmkb_users` | 10 | no | 24 |
| `kb_attachments` | `pmkb_attachments` | 16 | yes | 20 |
| `kb_search_results` | `pmkb_search_results` | 19 | no | 24 |
| `kb_src_wrdmtch` | `pmkb_src_wrdmtch` | 16 | no | 24 |
| `kb_src_wrdlist` | `pmkb_src_wrdlist` | 16 | yes | 20 |
| `kb_fields` | `pmkb_fields` | 11 | yes | 20 |
| `kb_field_values` | `pmkb_field_values` | 17 | yes | 20 |
| `kb_article_revisions` | `pmkb_art_revisions` | 18 | no | 24 |
| `kb_article_categories` | `pmkb_art_categories` | 19 | no | 24 |
| `kb_article_co_authors` | `pmkb_art_co_authors` | 19 | no | 24 |
| `kb_article_draft_edits` | `pmkb_art_draft_edits` | 20 | no | 24 |
| `kb_article_field_values` | `pmkb_art_field_values` | 21 | no | 24 |

The `kb_kinerity_*` backup tables are not renamed. New boards no longer get
them; only boards that already ran the current import have them (see the
[deferred import design](todo-deferred-kinerity-import.md)).

## Design

### 1. Code

- `config/tables.yml` holds the new names. Everything that goes through the
  `%tables.*%` parameters follows without changes.
- `inc/kinerity_import.php` and the tests build some table names by hand
  (`$table_prefix . 'kb_articles'` and the like). Those move to the new names
  or to the table parameters.

### 2. Migrations

Two ways were considered:

- **A. Replace the migration history** with one base migration that creates
  the final schema under the new names. Rejected: a board on Sheer's last
  release, or on an older DEV build of this extension, still needs each
  schema step since then, and that is exactly what the existing migrations do.
- **B. Keep the migrations, change only the table names in them.** Chosen.

For B:

- A new migration, `legacy_tables_moved`, depending only on
  `\phpbb\db\migration\data\v310\dev`, copies this extension's (or Sheer's)
  `kb_*` tables to the `pmkb_*` names, whatever schema version they are at,
  then drops the old ones. On a board without them it does nothing.
- `version_1_0_0` depends on `legacy_tables_moved` instead of
  `kinerity_tables_set_aside`.
- Every existing migration uses the `pmkb_*` names. The `effectively_installed()`
  checks that recognise Sheer's tables check the new names, which exist by then.
- `kinerity_tables_set_aside` becomes a migration that does nothing. It stays
  as a class so boards that already ran it keep a valid record.

How it plays out:

- **New board:** `legacy_tables_moved` does nothing; the migrations create
  `pmkb_*` tables. If kinerity's `kb_*` tables are there, they are not touched.
- **Board that ran Sheer's package:** `legacy_tables_moved` moves the tables,
  then the remaining migrations upgrade them as they do now.
- **Board on a DEV build of this extension:** all older migrations are
  already recorded, so only `legacy_tables_moved` runs and moves the tables.

Recognising "this extension's or Sheer's" `kb_*` tables must never pick up
kinerity's. kinerity's `kb_articles` has `article_poster_id` and its
`kb_categories` has `category_description` (the check `kinerity_import` uses
today); ours have neither. The move needs both: the table exists **and** it
does not have kinerity's column.

The edits to existing migrations change only table-name strings. Those
migrations come from Sheer's package and this extension's DEV builds; none
has been released in the Extensions Database under this name. This is the
same kind of edit already made when `version_1_0_0` gained the
`kinerity_tables_set_aside` dependency. **To check** with the Extension
Customisations Team before release.

### 3. Copying the tables

phpBB 3.3's database tools cannot rename a table, so the move is create, copy,
check, drop, table by table:

- Create the new table from the old table's current columns and indexes.
- Copy rows in batches, **keeping every id**: categories, articles,
  attachments and per-category permissions refer to each other by id.
- Count the rows in both tables; drop the old table only when they match.
  On a mismatch, stop with an error and leave both tables.
- Resume after a time-out: a table whose copy is complete is skipped, and a
  partly copied table is emptied and copied again.

Keeping ids in auto-increment columns needs per-database care:

- PostgreSQL and Oracle: after the copy, set the new table's sequence past
  the highest copied id. PostgreSQL also leaves the old table's sequence
  behind; `kinerity_import::drop_leftover_sequence()` already handles that
  case and can be reused.
- MSSQL: `SET IDENTITY_INSERT ... ON` around the insert.
- MySQL, MariaDB, SQLite: the next id follows the highest copied one by
  itself. **To check** in the tests.

The `store/phpbbmodders_knowledgebase/files/` folder and file names don't
change, so attachments need no work.

### 4. kinerity

- kinerity's tables are read in place by the import and never changed. The
  `kb_kinerity_*` backups are no longer created.
- The import itself moves to the ACP, as in the
  [deferred import design](todo-deferred-kinerity-import.md), which is
  updated for this plan.
- **Still shared:** the `/kb` web address (this extension mirrors its
  `/knowledgebase` pages at `/kb`, and kinerity uses `/kb`). Refusing to enable
  while kinerity is enabled stays for that reason. See open question 1.
- **To check:** that none of this extension's `kb_*` settings in the
  `config` table has the same name as one of kinerity's.

### 5. Documentation

- `docs/upgrading-from-kinerity.md`: rewritten with the deferred import.
- The release notes say the tables were renamed, so admins running their own
  SQL against `kb_*` tables know.

### 6. Tests

- A unit test that checks every name in `config/tables.yml` against the
  24/20-character limits, so a later table cannot break Oracle.
- New board with kinerity's tables present: `pmkb_*` created, kinerity's
  tables unchanged, row for row.
- Board that ran Sheer's package: tables moved, ids kept, next new article
  and category get ids above the copied ones.
- Board on the current DEV build: same.
- Time-out part-way through the move: enabling again finishes it, nothing
  copied twice.
- Every supported database (SQLite, MySQL, MariaDB, PostgreSQL, MSSQL) on
  phpBB 3.3, and on 4.0 when 4.0 support is tested.

## Open questions

1. The `/kb` address: keep refusing to enable while kinerity is enabled, or
   drop the `/kb` mirror so both can be enabled at once? Dropping it breaks
   any existing links to `/kb` pages.
2. Prefix: `pmkb_` is the working name; it can change until code is written,
   as long as the table above stays within the limits.
