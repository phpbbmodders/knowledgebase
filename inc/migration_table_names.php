<?php
/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\knowledgebase\inc;

/**
 * Table names for this extension's migrations.
 *
 * A board that already has this extension's tables under their old kb_*
 * names (from sheer/knowledgebase or an earlier build of this extension)
 * keeps using those names until migration legacy_tables_moved moves them;
 * every other board gets the pmkb_* names from the start. See
 * legacy_tables::name().
 */
trait migration_table_names
{
	/**
	 * @param string $name The table's pmkb_* name, without the board's prefix
	 * @return string The full table name to use on this board now
	 */
	protected function kb_table(string $name): string
	{
		return legacy_tables::name($this->config, $this->table_prefix, $name);
	}
}
