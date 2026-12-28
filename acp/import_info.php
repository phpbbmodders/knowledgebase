<?php
/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\knowledgebase\acp;

use phpbbmodders\knowledgebase\inc\kinerity_import;

class import_info
{
	public function module(): array
	{
		return [
			'filename' => '\phpbbmodders\knowledgebase\acp\import_module',
			'version'  => '1.0.0',
			'title'    => 'ACP_LIBRARY_IMPORT',
			'modes'    => [
				'import' => [
					'title' => 'ACP_LIBRARY_IMPORT',
					'auth'  => 'ext_phpbbmodders/knowledgebase && acl_a_board && acl_a_manage_kb && cfg_' . kinerity_import::STATE_CONFIG,
					'cat'   => ['ACP_KNOWLEDGE_BASE'],
				],
			],
		];
	}
}
