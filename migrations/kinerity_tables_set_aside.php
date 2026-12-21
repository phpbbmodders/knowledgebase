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

use phpbbmodders\knowledgebase\inc\kinerity_import;

/**
 * Copies the kinerity/knowledgebase extension's tables to kb_kinerity_*
 * working tables, which version_2_0_32 converts into this extension's
 * tables. kinerity's own tables are left as they are. On any other board it
 * changes nothing.
 */
class kinerity_tables_set_aside extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbb\db\migration\data\v310\dev'];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'set_aside']]],
		];
	}

	/**
	 * The working tables are kept when this extension is purged: kinerity may
	 * already have been removed, and then they hold the only copy of its data.
	 */
	public function set_aside()
	{
		(new kinerity_import($this->db, $this->db_tools, $this->table_prefix, (string) ($this->config['default_lang'] ?? 'en')))->set_aside();
	}
}
