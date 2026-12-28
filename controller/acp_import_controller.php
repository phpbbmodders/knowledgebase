<?php
/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\knowledgebase\controller;

use phpbb\exception\exception_interface;
use phpbb\extension\manager;
use phpbb\language\language;
use phpbb\log\log;
use phpbb\request\request_interface;
use phpbb\template\template;
use phpbb\user;
use phpbbmodders\knowledgebase\ext;
use phpbbmodders\knowledgebase\inc\kinerity_import;
use phpbbmodders\knowledgebase\inc\kinerity_import_run;

/**
 * The ACP's Import page: starts the import of the kinerity/knowledgebase
 * extension's data, runs it over as many page loads as it needs, and says
 * what is left to do afterwards.
 */
class acp_import_controller
{
	/** Form token and link hash name */
	private const FORM_KEY = 'kb_acp_import';

	protected kinerity_import_run $import;
	protected manager $ext_manager;
	protected language $language;
	protected log $log;
	protected request_interface $request;
	protected template $template;
	protected user $user;
	protected string $admin_url;
	protected string $u_action = '';

	/**
	 * @param kinerity_import_run $import
	 * @param manager             $ext_manager
	 * @param language            $language
	 * @param log                 $log
	 * @param request_interface   $request
	 * @param template            $template
	 * @param user                $user
	 * @param string              $php_ext
	 */
	public function __construct(kinerity_import_run $import, manager $ext_manager, language $language, log $log, request_interface $request, template $template, user $user, string $php_ext)
	{
		$this->import = $import;
		$this->ext_manager = $ext_manager;
		$this->language = $language;
		$this->log = $log;
		$this->request = $request;
		$this->template = $template;
		$this->user = $user;
		$this->admin_url = 'index.' . $php_ext;
	}

	/**
	 * @param string $u_action This page's address
	 * @return void
	 */
	public function set_page_url(string $u_action): void
	{
		$this->u_action = $u_action;
	}

	/**
	 * Do what was asked for and show the page.
	 *
	 * @return void
	 */
	public function handle(): void
	{
		add_form_key(self::FORM_KEY);

		if ($this->request->is_set_post('hide'))
		{
			$this->hide();
		}

		$working = false;
		if ($this->request->is_set_post('start') || $this->request->is_set_post('continue'))
		{
			$this->check(check_form_key(self::FORM_KEY));
			$working = $this->work($this->request->is_set_post('start'));
		}
		else if ($this->request->variable('action', '') === 'continue')
		{
			$this->check(check_link_hash($this->request->variable('hash', ''), self::FORM_KEY));
			$working = $this->work(false);
		}

		$this->show($working);
	}

	/**
	 * Start the import or carry on with it for a few seconds; the page then
	 * reloads itself until everything is imported.
	 *
	 * @param bool $start Whether the admin asked to start it
	 * @return bool Whether there is more to do
	 */
	private function work(bool $start): bool
	{
		if ($this->ext_manager->is_enabled(ext::KINERITY_EXTENSION))
		{
			$this->stop_with($this->language->lang('KB_IMPORT_KINERITY_ENABLED'));
		}

		try
		{
			if ($start && $this->import->start())
			{
				$this->log('LOG_KB_IMPORT_STARTED');
			}
			if ($this->import->work())
			{
				$progress = $this->import->progress();
				$this->log('LOG_KB_IMPORT_FINISHED', [$progress['categories']['done'], $progress['articles']['done']]);
			}
		}
		catch (exception_interface $e)
		{
			$this->stop_with($this->language->lang_array($e->getMessage(), $e->get_parameters()));
		}

		if (!$this->import->is_running())
		{
			return false;
		}
		meta_refresh(1, $this->u_action . '&amp;action=continue&amp;hash=' . generate_link_hash(self::FORM_KEY));

		return true;
	}

	/**
	 * Take the page off the menu, once the admin has confirmed it.
	 *
	 * @return void
	 */
	private function hide(): void
	{
		$questions = [
			kinerity_import::STATE_WAITING  => 'KB_IMPORT_DISMISS_CONFIRM',
			kinerity_import::STATE_RUNNING  => 'KB_IMPORT_STOP_CONFIRM',
			kinerity_import::STATE_FINISHED => 'KB_IMPORT_HIDE_CONFIRM',
		];
		$state = $this->import->state();

		if (!confirm_box(true))
		{
			confirm_box(false, $this->language->lang($questions[$state] ?? 'KB_IMPORT_HIDE_CONFIRM'), build_hidden_fields(['hide' => 1]));
			return;
		}

		try
		{
			$this->import->hide();
		}
		catch (exception_interface $e)
		{
			$this->stop_with($this->language->lang_array($e->getMessage(), $e->get_parameters()));
		}
		$this->log($state === kinerity_import::STATE_RUNNING ? 'LOG_KB_IMPORT_STOPPED' : 'LOG_KB_IMPORT_HIDDEN');

		// This page is no longer there to go back to
		trigger_error($this->language->lang('KB_IMPORT_HIDDEN') . adm_back_link(append_sid($this->admin_url, 'i=-phpbbmodders-knowledgebase-acp-config_module&amp;mode=settings')));
	}

	/**
	 * @param bool $working Whether the page reloads itself to carry on
	 * @return void
	 */
	private function show(bool $working): void
	{
		$state = $this->import->state();
		$progress = $this->import->progress();
		$total = $progress['categories']['total'] + $progress['articles']['total'];
		$done = $progress['categories']['done'] + $progress['articles']['done'];

		$this->template->assign_vars([
			'S_KB_IMPORT_WAITING'  => $state === kinerity_import::STATE_WAITING,
			'S_KB_IMPORT_RUNNING'  => $state === kinerity_import::STATE_RUNNING,
			'S_KB_IMPORT_FINISHED' => $state === kinerity_import::STATE_FINISHED,
			'S_KB_IMPORT_WORKING'  => $working,
			'S_KB_IMPORT_NO_DATA'  => $state === kinerity_import::STATE_WAITING && !$this->import->has_data(),
			'S_KINERITY_ENABLED'   => $this->ext_manager->is_enabled(ext::KINERITY_EXTENSION),

			'KB_IMPORT_CATEGORIES'       => $progress['categories']['total'],
			'KB_IMPORT_CATEGORIES_DONE'  => $progress['categories']['done'],
			'KB_IMPORT_ARTICLES'         => $progress['articles']['total'],
			'KB_IMPORT_ARTICLES_DONE'    => $progress['articles']['done'],
			'KB_IMPORT_PERCENT'          => $total ? (int) floor($done * 100 / $total) : 100,

			'U_ACTION'            => $this->u_action,
			'U_KB_IMPORT_SEARCH'  => append_sid($this->admin_url, 'i=-phpbbmodders-knowledgebase-acp-search_module&amp;mode=index'),
			'U_KB_IMPORT_MANAGE'  => append_sid($this->admin_url, 'i=-phpbbmodders-knowledgebase-acp-manage_module&amp;mode=manage'),
			'U_KB_IMPORT_EXTENSIONS' => append_sid($this->admin_url, 'i=acp_extensions&amp;mode=main'),
		]);
	}

	/**
	 * Refuse a request without this page's token.
	 *
	 * @param bool $valid
	 * @return void
	 */
	private function check(bool $valid): void
	{
		if (!$valid)
		{
			$this->stop_with($this->language->lang('FORM_INVALID'));
		}
	}

	/**
	 * @param string $message
	 * @return void
	 */
	private function stop_with(string $message): void
	{
		trigger_error($message . adm_back_link($this->u_action), E_USER_WARNING);
	}

	/**
	 * @param string $entry  Language key
	 * @param array  $params
	 * @return void
	 */
	private function log(string $entry, array $params = []): void
	{
		$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, $entry, false, $params);
	}
}
