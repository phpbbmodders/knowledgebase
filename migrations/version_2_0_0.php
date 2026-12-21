<?php

/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @copyright (c) 2022, sutrus
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\knowledgebase\migrations;

class version_2_0_0 extends \phpbb\db\migration\migration
{
	use \phpbbmodders\knowledgebase\inc\migration_table_names;

	public static function depends_on()
	{
		return [
			'\phpbbmodders\knowledgebase\migrations\version_1_0_7',
		];
	}

	public function effectively_installed()
	{
		// kb_version stays in the config on purpose: this check reads it, so a
		// board that already ran the original sheer/knowledgebase package skips
		// the steps that package did (see version_2_0_20 and
		// docs/upgrading-from-original.md).
		return
			(isset($this->config['kb_version']) &&
				version_compare($this->config['kb_version'], '2.0.0', '>='));
	}

	public function update_schema()
	{
		// Read config data from db
		$sql = 'SELECT config_name, config_value FROM ' . $this->kb_table('pmkb_config');
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$this->config[$row['config_name']] = $row['config_value'];
		}
		// MSSQL refuses to start a transaction while a result is still open
		$this->db->sql_freeresult($result);

		// Drop table
		return [
			'drop_tables' => [
				$this->kb_table('pmkb_config'),
			],
		];
	}

	public function update_data()
	{
		return [
			// Add config data to config table
			['config.add', ['kb_font_icon', 'book']],

			// Create config from pmkb_config table
			['config.add', ['kb_allow_attachments', $this->config['allow_attachments']]],
			['config.add', ['kb_allow_thumbnail', $this->config['thumbnail']]],
			['config.add', ['kb_anounce', $this->config['anounce']]],
			['config.add', ['kb_articles_per_page', $this->config['articles_per_page']]],
			['config_text.add', ['kb_extensions', $this->config['extensions']]],
			['config.add', ['kb_forum_id', $this->config['forum_id']]],
			['config_text.add', ['kb_forum_prefix', '']],
			['config_text.add', ['kb_topic_prefix', '']],
			['config.add', ['kb_max_attachments', $this->config['max_attachments']]],
			['config.add', ['kb_max_filesize', $this->config['max_filesize']]],
			['config.add', ['kb_sort_type', $this->config['sort_type']]],

			// Update search method
			['config.add', ['kb_num_articles', '0']],
			['config.update', ['kb_search_type', 'phpbbmodders\\knowledgebase\\search\\backend\\' . $this->config['kb_search_type']]],

			// Update configs
			['config.remove', ['knowledge_base_version']],
			['config.add', ['kb_version', '2.0.0']],
		];
	}
}
