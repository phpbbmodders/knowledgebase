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
 * On a board with the kinerity/knowledgebase extension's data, offers to
 * import it: the admin starts that on the ACP's Import page. kinerity's
 * tables are left as they are. On any other board it changes nothing.
 * Earlier builds copied the tables to the kb_kinerity_* working tables here,
 * hence the name; starting the import does that now.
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
			['custom', [[$this, 'offer_import']]],
		];
	}

	/**
	 * The working tables are kept when this extension is purged: kinerity may
	 * already have been removed, and then they hold the only copy of its data.
	 */
	public function revert_data()
	{
		return [
			['config.remove', [kinerity_import::STATE_CONFIG]],
		];
	}

	public function offer_import()
	{
		if ((new kinerity_import($this->db, $this->db_tools, $this->table_prefix))->has_data())
		{
			$this->config->set(kinerity_import::STATE_CONFIG, kinerity_import::STATE_WAITING);
		}
	}
}
