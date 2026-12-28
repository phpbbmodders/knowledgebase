# Extension-specific table names

Status: implemented 12/20/2026.

Raised by Stoker on phpBB.com, 12/18/2026 (private message, in reply to
[this post](https://www.phpbb.com/community/viewtopic.php?p=16153615#p16153615)):
the extension should use its own table names instead of the `kb_*` names
that `kinerity/knowledgebase` also uses. The shared names added a lot of
complexity to installing, and the Extension Customisations Team may not
accept an extension that drops another extension's tables.

## Why the names were shared

This extension is a fork of AlexSheer's `sheer/knowledgebase` (2017), which
named its tables `kb_articles`, `kb_categories` and so on. Keeping those names
let a board that ran Sheer's package switch over with its data left in place.
`kinerity/knowledgebase` happens to use `kb_articles` and `kb_categories`
too, with different columns. So enabling this extension on a Kailey's Knowledge Base board
had to copy Kailey's tables aside and drop them first, refuse while
Kailey's Knowledge Base was enabled, keep Kailey's migration records so that enabling
Kailey's Knowledge Base again could not drop this extension's tables, and warn admins never
to enable Kailey's Knowledge Base again.

## New names

Prefix `pmkb_` (phpBB Modders knowledge base) in place of `kb_`, `art_` in
place of `article_` in the longest names, and plain `wordlist`/`wordmatch`
for the search tables.

| Old | New | Length | Auto-increment |
| --- | --- | ---: | --- |
| `kb_articles` | `pmkb_articles` | 13 | yes |
| `kb_categories` | `pmkb_categories` | 15 | yes |
| `kb_log` | `pmkb_log` | 8 | yes |
| `kb_options` | `pmkb_options` | 12 | yes |
| `kb_groups` | `pmkb_groups` | 11 | no |
| `kb_users` | `pmkb_users` | 10 | no |
| `kb_attachments` | `pmkb_attachments` | 16 | yes |
| `kb_search_results` | `pmkb_search_results` | 19 | no |
| `kb_src_wrdmtch` | `pmkb_wordmatch` | 14 | no |
| `kb_src_wrdlist` | `pmkb_wordlist` | 13 | yes |
| `kb_fields` | `pmkb_fields` | 11 | yes |
| `kb_field_values` | `pmkb_field_values` | 17 | yes |
| `kb_article_revisions` | `pmkb_art_revisions` | 18 | no |
| `kb_article_categories` | `pmkb_art_categories` | 19 | no |
| `kb_article_co_authors` | `pmkb_art_co_authors` | 19 | no |
| `kb_article_draft_edits` | `pmkb_art_draft_edits` | 20 | no |
| `kb_article_field_values` | `pmkb_art_field_values` | 21 | no |

Two limits shaped them, both checked by `tests/kb_legacy_tables_test.php`:

- **Length.** phpBB caps the table prefix at 6 characters on Oracle
  (`install/helper/database.php`), for a 30-character name limit, and an
  auto-increment column adds a `<table>_seq` sequence. So a name stays within
  24 characters after the prefix, 20 with an auto-increment column. phpBB is
  dropping Oracle and this extension does not support it; the limit is kept
  because it costs nothing.
- **phpBB 4.0 short names.** phpBB 4.0 starts every index name with a
  10-character short form of the table name
  (`\phpbb\db\doctrine\table_helper::generate_shortname()`). `pmkb_src_wrdlist`
  and `pmkb_src_wrdmtch` both shortened to `pmkbsrcwrd`, which is why the
  search tables became `pmkb_wordlist` (`pmkbwrdlst`) and `pmkb_wordmatch`
  (`pmkbwrdmtc`).

## How boards get them

- **New boards** get the `pmkb_*` tables from the start. Kailey's `kb_*`
  tables, if any, are never touched.
- **Boards with the old tables** (Sheer's package, or an earlier build of this
  extension) keep using the `kb_*` names through every migration, then have
  them moved at the end.

The pieces:

- `inc/legacy_tables.php` holds the old and new names, the move, and a frozen
  copy of every table's schema as the migrations up to `version_2_0_33` leave
  it (`SCHEMA`). The test rebuilds that schema from the migrations and compares.
- Migration `legacy_tables_detect` runs before every other one. When the board
  has this extension's `kb_articles` (one without Kailey's
  `article_poster_id` column), it sets the `kb_legacy_tables` setting.
- Every migration names its tables through `inc/migration_table_names.php`
  (`$this->kb_table('pmkb_articles')`), which gives the old name while that
  setting is on and the new one otherwise. So the existing schema steps still
  upgrade a Sheer board's tables one by one.
- Migration `legacy_tables_moved` runs after every other one. On a flagged
  board it moves one table per step, then removes the setting:
  1. Create the new table from `SCHEMA` with phpBB's own database tools, so
     its indexes and auto-increment are what the tools make on that database
     and phpBB version.
  2. Copy every row with its id (`INSERT … SELECT`; on MSSQL with
     `IDENTITY_INSERT` on).
  3. On PostgreSQL, move the id sequence past the highest copied id (MySQL,
     MariaDB, SQLite and MSSQL do this themselves).
  4. Re-create the full-text indexes the MySQL and PostgreSQL search backends
     had added to `kb_articles`, so search keeps working.
  5. Count the rows in both tables, and drop the old one only when they match;
     otherwise stop with an error and keep both.

  A step cut off by a time limit is redone from the start when the extension
  is enabled again: the half-made new table is dropped, since the old one
  still has everything.

Two phpBB behaviours shaped the move's code, both found on test boards:

- The move is a plain `custom` step that checks the setting itself, not one
  wrapped in an `if` step. phpBB's migrator does not hand an `if` step's
  saved state back to it (3.3 and 4.0), so a wrapped move would start over on
  every step and never finish.
- On phpBB 4.0 the database tools (Doctrine) open a second connection. On
  SQLite a read through phpBB's own connection can keep the file locked after
  its result is freed, and the tools' next `DROP TABLE` then fails with
  "database is locked". So on 4.0 every query of the move goes through the
  tools' connection.

Copying at the end, rather than renaming each table at the start, avoids
renaming indexes, sequences and constraints by hand on every database: their
names contain the table name, and phpBB finds them by those names.

## Kailey's Knowledge Base

Kailey's tables are now only read. The import still copies
them to `kb_kinerity_*` working tables, which the import converts and marks
row by row as before, but no longer drops them. The import no longer removes
Kailey's permissions, ACP modules, settings, notification types or
extensions-list entry either: the admin removes Kailey's Knowledge Base with its own
**Delete data** once the import is checked (see
`docs/upgrading-from-kinerity.md`). Enabling still refuses while Kailey's Knowledge Base is
enabled, because both use the `/kb` web address.

The import itself has since moved to an ACP page; see the
[completed plan](archive/archive1.md#import-from-kaileys-knowledge-base-in-the-acp-completed-12282026).

## Existing migrations

The edits to existing migrations change only how they name their tables. They
come from Sheer's package and this extension's DEV builds; none has been
released in the Extensions Database under this name. Whether the Extension
Customisations Team accepts that is still **to check** before release.
