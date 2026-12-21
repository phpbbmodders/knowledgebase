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
 * Imports a board's kinerity/knowledgebase data, which migration
 * kinerity_tables_set_aside copied into kb_kinerity_* working tables:
 * categories with their permissions, then articles, a batch per step. phpBB
 * runs the steps one after another (in the ACP, all in one page load), and
 * each finished batch is kept, so an import cut off by a time limit carries
 * on where it stopped when the extension is enabled again. Then article
 * counts and board-wide permissions. kinerity itself is left installed, for
 * the admin to remove with Delete data. On a board that never ran kinerity
 * it changes nothing. See docs/upgrading-from-kinerity.md.
 */
class version_2_0_32 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbbmodders\knowledgebase\migrations\version_2_0_31'];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'import_categories']]],
			['custom', [[$this, 'import_articles']]],
			['custom', [[$this, 'finish_import']]],
			['config.update', ['kb_version', '2.0.32']],
		];
	}

	public function revert_data()
	{
		return [
			['custom', [[$this, 'reset_import_markers']]],
			['config.update', ['kb_version', '2.0.31']],
		];
	}

	/**
	 * @param mixed $state
	 * @return array|true
	 */
	public function import_categories($state)
	{
		return $this->importer()->import_categories($state);
	}

	/**
	 * @param mixed $state
	 * @return array|true
	 */
	public function import_articles($state)
	{
		return $this->importer()->import_articles($state);
	}

	public function finish_import()
	{
		$this->importer()->finish();
	}

	public function reset_import_markers()
	{
		$this->importer()->reset_import_markers();
	}

	/**
	 * @return kinerity_import
	 */
	protected function importer()
	{
		return new kinerity_import($this->db, $this->db_tools, $this->table_prefix, (string) ($this->config['default_lang'] ?? 'en'), $this->config);
	}
}
