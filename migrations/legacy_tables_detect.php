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
 * Marks a board that has this extension's tables under their old kb_* names,
 * from sheer/knowledgebase or an earlier build of this extension. Runs before
 * every other migration of this extension, so on such a board they all keep
 * working on the kb_* tables until legacy_tables_moved, the last one, moves
 * them to the pmkb_* names. On any other board it changes nothing.
 */
class legacy_tables_detect extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbb\db\migration\data\v310\dev'];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'detect']]],
		];
	}

	public function revert_data()
	{
		return [
			['custom', [[$this, 'forget']]],
		];
	}

	public function detect()
	{
		if ((new legacy_tables($this->db, $this->db_tools, $this->table_prefix))->present())
		{
			$this->config->set(legacy_tables::LEGACY_FLAG, 1);
		}
	}

	public function forget()
	{
		if (isset($this->config[legacy_tables::LEGACY_FLAG]))
		{
			$this->config->delete(legacy_tables::LEGACY_FLAG);
		}
	}
}
