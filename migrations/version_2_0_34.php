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

/**
 * Adds the "Require review before approval" setting, switched on: a new
 * article then has to be marked reviewed before it can be approved, as it
 * always had to be.
 */
class version_2_0_34 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbbmodders\knowledgebase\migrations\version_2_0_33'];
	}

	public function effectively_installed()
	{
		return isset($this->config['kb_require_review']);
	}

	public function update_data()
	{
		return [
			['config.add', ['kb_require_review', 1]],
			['config.update', ['kb_version', '2.0.34']],
		];
	}

	public function revert_data()
	{
		return [
			['config.update', ['kb_version', '2.0.33']],
		];
	}
}
