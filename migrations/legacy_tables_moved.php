<?php
/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\knowledgebase\migrations;

use phpbbmodders\knowledgebase\inc\legacy_tables;

/**
 * Moves this extension's tables from their old kb_* names to the pmkb_*
 * names, on a board that legacy_tables_detect marked: each table is copied
 * with every id, the rows are counted, and only then is the old table
 * dropped. One table per step, so a move cut off by a time limit carries on
 * when the extension is enabled again. On any other board it changes nothing.
 */
class legacy_tables_moved extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return [
			'\phpbbmodders\knowledgebase\migrations\legacy_tables_detect',
			'\phpbbmodders\knowledgebase\migrations\version_2_0_33',
		];
	}

	public function update_data()
	{
		return [
			// Not inside an 'if': phpBB's migrator does not hand an 'if' step's
			// saved state back to it, so a move resumed that way would start
			// over on every step and never finish
			['custom', [[$this, 'move_tables']]],
			['if', [
				!empty($this->config[legacy_tables::LEGACY_FLAG]),
				['config.remove', [legacy_tables::LEGACY_FLAG]],
			]],
		];
	}

	/**
	 * Move the next old table, on a board legacy_tables_detect marked.
	 *
	 * @param mixed $state What the last step returned: false or 0 at the start, then the tables done
	 * @return array|true|null The tables done so far, true when all are, null on an unmarked board
	 */
	public function move_tables($state)
	{
		if (empty($this->config[legacy_tables::LEGACY_FLAG]))
		{
			return null;
		}

		return (new legacy_tables($this->db, $this->db_tools, $this->table_prefix))->move($state);
	}
}
