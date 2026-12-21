# TODO

Project-wide overview of unfinished/planned work. Detailed plans live
under [`docs/TODO/`](TODO/).

## Active

- [Extension-specific table names](TODO/todo-extension-table-names.md):
  `pmkb_*` tables in place of the `kb_*` names Kailey's Knowledge Base also uses; existing
  `kb_*` and Sheer tables are moved with their ids, and the tables of Kailey's Knowledge Base are
  only read. Implemented; still to check whether the Extension Customisations
  Team accepts the edited old migrations.
- [Deferred import from Kailey's Knowledge Base](TODO/todo-deferred-kinerity-import.md): enabling
  leaves the data of Kailey's Knowledge Base untouched; the admin imports it later from the ACP,
  in batches or in the background, then purges Kailey's Knowledge Base. Design, no code yet;
  builds on the table rename.

## Archived Reviews

Completed plans and closed reviews are summarised in the [archive](TODO/archive/README.md),
including the [forum search integration](TODO/archive/archive1.md#forum-search-integration-completed-10142026) and the
[styling and tab shape work](TODO/archive/archive1.md#styling-design-and-tab-shape-completed-10132026)
(the [illustrated guide](TODO/archive/styling/README.md) stays current).
