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
 * Adds the ACP page that imports the kinerity/knowledgebase extension's data.
 * The page is only listed while there is something to import or to report
 * (the kinerity_import::STATE_CONFIG setting is not 0).
 */
class version_2_0_35 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbbmodders\knowledgebase\migrations\version_2_0_34'];
	}

	public function update_data()
	{
		return [
			['module.add', ['acp', 'KNOWLEDGE_BASE', [
				'module_basename' => '\phpbbmodders\knowledgebase\acp\import_module',
				'module_langname' => 'ACP_LIBRARY_IMPORT',
				'module_mode'     => 'import',
				'module_auth'     => 'ext_phpbbmodders/knowledgebase && acl_a_board && acl_a_manage_kb && cfg_' . kinerity_import::STATE_CONFIG,
			]]],
			// version_2_0_33 switches the introduction on where it finds
			// working tables; while the import waits, the page is still empty
			['if', [
				(int) ($this->config[kinerity_import::STATE_CONFIG] ?? 0) === kinerity_import::STATE_WAITING,
				['config.update', ['kb_intro_enabled', 0]],
			]],
			['config.update', ['kb_version', '2.0.35']],
		];
	}

	public function revert_data()
	{
		return [
			['config.update', ['kb_version', '2.0.34']],
		];
	}
}
