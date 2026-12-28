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

class import_module
{
	public string $page_title;
	public string $tpl_name;
	public string $u_action;

	/**
	 * Import ACP module
	 *
	 * @param string $id   The module ID
	 * @param string $mode The module mode
	 * @throws \Exception
	 */
	public function main(string $id, string $mode): void
	{
		global $phpbb_container;

		/** @var \phpbb\language\language $language */
		$language = $phpbb_container->get('language');
		$language->add_lang('acp_knowledgebase', 'phpbbmodders/knowledgebase');

		$this->tpl_name = 'acp_knowledgebase_import';
		$this->page_title = $language->lang('KNOWLEDGE_BASE') . ' &bull; ' . $language->lang('ACP_LIBRARY_IMPORT');

		$controller = $phpbb_container->get('phpbbmodders.knowledgebase.controller.acp_import');
		$controller->set_page_url($this->u_action);
		$controller->handle();
	}
}
