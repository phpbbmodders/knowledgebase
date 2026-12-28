<?php

/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @copyright (c) 2017, Sheer
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\knowledgebase\controller;

use phpbb\auth\auth;
use phpbb\cache\driver\driver_interface as cache;
use phpbb\config\config;
use phpbb\controller\helper;
use phpbb\db\driver\driver_interface;
use phpbb\language\language;
use phpbb\log\log;
use phpbb\notification\manager;
use phpbb\pagination;
use phpbb\request\request_interface;
use phpbb\template\template;
use phpbb\user;
use RuntimeException;
use phpbbmodders\knowledgebase\inc\functions_kb;
use phpbbmodders\knowledgebase\search\kb_search_backend_factory;
use phpbbmodders\knowledgebase\textformatter\article_text;

class approve
{
	/** @var driver_interface */
	protected driver_interface $db;

	/** @var config */
	protected config $config;

	/** @var helper */
	protected helper $helper;

	/** @var language */
	protected language $language;

	/** @var auth */
	protected auth $auth;

	/** @var request_interface */
	protected request_interface $request;

	/** @var template */
	protected template $template;

	/** @var user */
	protected user $user;

	/** @var cache */
	protected cache $cache;

	/** @var log */
	protected log $log;

	/** @var manager */
	protected manager $notification_manager;

	/** @var pagination */
	protected pagination $pagination;

	/** @var functions_kb */
	protected functions_kb $kb;

	/** @var article_text */
	protected article_text $article_text;

	/** @var kb_search_backend_factory */
	protected kb_search_backend_factory $search_factory;

	/** @var string */
	protected string $phpbb_root_path;

	/** @var string */
	protected string $php_ext;

	/** @var string */
	protected string $articles_table;

	/**
	 * Constructor
	 *
	 * @param driver_interface          $db
	 * @param config                    $config
	 * @param helper                    $helper
	 * @param language                  $language
	 * @param auth                      $auth
	 * @param request_interface         $request
	 * @param template                  $template
	 * @param user                      $user
	 * @param cache                     $cache
	 * @param log                       $log
	 * @param manager                   $notification_manager
	 * @param pagination                $pagination
	 * @param functions_kb              $kb
	 * @param article_text              $article_text
	 * @param kb_search_backend_factory $search_factory
	 * @param string                    $phpbb_root_path
	 * @param string                    $php_ext
	 * @param string                    $articles_table
	 */
	public function __construct(
		driver_interface $db, config $config, helper $helper, language $language, auth $auth,
		request_interface $request, template $template, user $user, cache $cache, log $log,
		manager $notification_manager, pagination $pagination, functions_kb $kb, article_text $article_text, kb_search_backend_factory $search_factory,
		string $phpbb_root_path, string $php_ext, string $articles_table
	)
	{
		$this->db = $db;
		$this->config = $config;
		$this->helper = $helper;
		$this->language = $language;
		$this->auth = $auth;
		$this->request = $request;
		$this->template = $template;
		$this->user = $user;
		$this->cache = $cache;
		$this->log = $log;
		$this->notification_manager = $notification_manager;
		$this->pagination = $pagination;
		$this->kb = $kb;
		$this->article_text = $article_text;
		$this->search_factory = $search_factory;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->php_ext = $php_ext;
		$this->articles_table = $articles_table;
	}

	/**
	 * "Administration" moderation queue: the articles across every
	 * category the current user moderates, by default those that need
	 * attention (new, reviewed, or with a pending revision) and
	 * otherwise whatever the "Display options" select asks for, with an inline per-row action
	 * select that submits to the existing approve_article() endpoint -
	 * this method only ever renders the listing, it never duplicates
	 * the do_assign()/do_review()/etc. action handling above.
	 *
	 * @return \Symfony\Component\HttpFoundation\Response
	 */
	public function queue(): \Symfony\Component\HttpFoundation\Response
	{
		add_form_key('kb_approve');

		$moderatable = $this->kb->get_moderatable_categories();
		if (!$this->auth->acl_get('a_manage_kb') && empty($moderatable))
		{
			trigger_error($this->language->lang('NOT_AUTHORISED'));
		}

		$start = $this->request->variable('start', 0);
		$per_page = $this->config['kb_articles_per_page'] ?: 10;

		// A moderator sees an article here if they moderate its primary
		// category OR any category it's cross-listed into (Phase 2) -
		// matching how direct moderation access already works via
		// acl_kb_get_any() across every one of the article's categories.
		$sql_where = $this->auth->acl_get('a_manage_kb') ? '' : ('AND (' . $this->db->sql_in_set('article_category_id', $moderatable) . '
			OR article_id IN (SELECT article_id FROM ' . $this->kb->get_article_categories_table() . ' WHERE ' . $this->db->sql_in_set('category_id', $moderatable) . '))');

		// A draft was never submitted - it has nothing for a moderator to
		// act on and stays private to its author, regardless of the
		// show-all toggle below.
		$sql_where .= ' AND status <> ' . functions_kb::STATUS_DRAFT;

		// One "Display options" choice picks what the queue lists (phpbb.com's
		// Administration page does the same): by default only articles that
		// need attention (new, reviewed, or carrying a pending revision),
		// everything, redirects, inactive articles, or one team's articles
		// with or without the active ones. The old show_all=1 parameter is
		// still honoured so existing links keep working.
		$display = self::resolve_queue_display(
			$this->request->variable('filter', ''),
			$this->request->variable('show_all', false)
		);
		$needs_attention = '(status IN (' . functions_kb::STATUS_NEW . ', ' . functions_kb::STATUS_REVIEWED . ')
			OR article_id IN (SELECT article_id FROM ' . $this->kb->get_revisions_table() . '))';

		switch ($display['view'])
		{
			case 'redirect':
				$sql_where .= ' AND is_redirect = 1';
				break;

			case 'inactive':
				$sql_where .= ' AND status = ' . functions_kb::STATUS_INACTIVE;
				break;

			case 'team':
				$sql_where .= ' AND assigned_team_id = ' . $display['team_id'];
				if (!$display['include_active'])
				{
					$sql_where .= ' AND ' . $needs_attention;
				}
				break;

			case 'all':
				break;

			default:
				$sql_where .= ' AND ' . $needs_attention;
		}

		$sql = 'SELECT COUNT(article_id) AS article_count
			FROM ' . $this->articles_table . '
			WHERE 1=1 ' . $sql_where;
		$result = $this->db->sql_query($sql);
		$article_count = (int) $this->db->sql_fetchfield('article_count');
		$this->db->sql_freeresult($result);

		$pagination_ary = [];
		if ($display['value'] !== '')
		{
			$pagination_ary['filter'] = $display['value'];
		}
		$pagination_url = $this->helper->route('phpbbmodders_knowledgebase_queue', $pagination_ary);
		if ($article_count)
		{
			$this->pagination->generate_template_pagination($pagination_url, 'pagination', 'start', $article_count, $per_page, $start);
		}

		$sql = 'SELECT *
			FROM ' . $this->articles_table . '
			WHERE 1=1 ' . $sql_where . '
			ORDER BY article_date DESC';
		$result = $this->db->sql_query_limit($sql, $per_page, $start);
		$art_rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		$author_colours = $this->kb->get_author_colours_bulk($art_rows);
		$edit_flags = $this->kb->get_article_edit_flags_bulk(array_column($art_rows, 'article_id'));
		$is_own_article_map = $this->kb->is_article_author_bulk($art_rows);

		// Same options for every unassigned row below - computed once
		// rather than re-querying the team group list per row.
		$team_options = $this->get_team_options(0);
		$review_required = $this->is_review_required();
		$is_blocked = false;

		foreach ($art_rows as $art_row)
		{
			$art_id = (int) $art_row['article_id'];
			$status = (int) $art_row['status'];
			$category_info = $this->kb->get_cat_info((int) $art_row['article_category_id']);
			// A revision survives deactivation - a moderator pulling a live
			// article offline over a contentious edit still needs to see
			// and act on it, not just get "Reactivate".
			$has_revision = in_array($status, [functions_kb::STATUS_ACTIVE, functions_kb::STATUS_INACTIVE], true) && !empty($edit_flags[$art_id]['revision']);
			$assigned_team_id = (int) $art_row['assigned_team_id'];
			$effective_team_id = $assigned_team_id ?: (int) ($category_info['default_team_id'] ?? 0);
			$next_step = self::next_step($status, $review_required, $effective_team_id, $team_options !== '');
			$is_blocked = $is_blocked || $next_step === 'KB_NO_TEAM';

			$this->template->assign_block_vars('art_row', [
				'ID'                     => $art_id,
				'ARTICLE_TITLE'          => $art_row['article_title'],
				'U_ARTICLE'              => $this->helper->route('phpbbmodders_knowledgebase_article', ['k' => $art_id]),
				'CATEGORY'               => $category_info['category_name'] ?? '',
				'ARTICLE_AUTHOR'         => $this->kb->get_author_display($art_row, $author_colours),
				'ARTICLE_DATE'           => $this->user->format_date($art_row['article_date']),
				'S_ACTION'               => $this->helper->route('phpbbmodders_knowledgebase_approve', ['id' => $art_id]),
				'S_STATUS_NEW'           => $status === functions_kb::STATUS_NEW,
				'S_STATUS_REVIEWED'      => $status === functions_kb::STATUS_REVIEWED,
				'S_STATUS_ACTIVE'        => $status === functions_kb::STATUS_ACTIVE,
				'S_STATUS_INACTIVE'      => $status === functions_kb::STATUS_INACTIVE,
				'S_HAS_REVISION'         => $has_revision,
				'STATUS'                 => $status,
				'S_HAS_DRAFT_EDIT'       => !empty($edit_flags[$art_id]['draft']) && (!empty($is_own_article_map[$art_id]) || $this->auth->acl_get('a_manage_kb') || $this->kb->acl_kb_get_any($this->kb->get_article_categories($art_id), 'kb_m_edit')),
				// Whether an explicit per-article team is set - controls
				// the "Assign" button, independent of the category's
				// default team below.
				'S_IS_ASSIGNED'          => (bool) $assigned_team_id,
				// Whether the article can actually be reviewed right now
				// (explicit assignment, or the category's default team) -
				// controls the "Mark Reviewed" option. No separate
				// moderator check needed: every row reaching this loop
				// already passed the $moderatable/a_manage_kb scoping in
				// this method's own SQL WHERE above, the same kb_m_approve
				// check do_review()'s $is_moderator uses.
				'S_CAN_REVIEW'           => $status === functions_kb::STATUS_NEW && $effective_team_id,
				'S_CAN_APPROVE'          => self::can_approve($status, $review_required),
				// The missing team is said once above the list, not on every row
				'NEXT_STEP'              => $next_step && $next_step !== 'KB_NO_TEAM' ? $this->language->lang($next_step) : '',
				'U_TOPIC'                => $art_row['topic_id'] ? append_sid("{$this->phpbb_root_path}viewtopic." . $this->php_ext, 'f=' . $this->config['kb_forum_id'] . '&amp;t=' . $art_row['topic_id']) : '',
				'TEAM_OPTIONS'           => $team_options,
			]);
		}

		$this->template->assign_vars([
			'TOTAL_ITEMS'            => $this->language->lang('TOTAL_ITEMS', $article_count),
			'CURRENT_PAGE_NUMBER'    => $this->pagination->get_on_page($per_page, $start),
			'S_KNOWLEDGEBASE'        => true,
			'S_NO_TEAM'              => $is_blocked,
			'S_ACTION'               => $this->helper->route('phpbbmodders_knowledgebase_queue'),
			'S_FILTER_ALL'           => $display['value'] === 'all',
			'S_FILTER_REDIRECT'      => $display['value'] === 'redirect',
			'S_FILTER_INACTIVE'      => $display['value'] === 'inactive',
			'TEAM_FILTER_OPTIONS'    => $this->get_team_filter_options($display['value']),
			'S_FILTER_ACTIVE'        => $display['value'] !== '',
			'U_RESET_FILTER'         => $this->helper->route('phpbbmodders_knowledgebase_queue'),
		]);

		$this->template->assign_block_vars('navlinks', [
			'FORUM_NAME'   => $this->language->lang('LIBRARY'),
			'U_VIEW_FORUM' => $this->helper->route('phpbbmodders_knowledgebase_index'),
		]);

		$this->kb->assign_nav_tabs_vars('admin');

		return $this->helper->render('@phpbbmodders_knowledgebase/kb_queue_body.html', $this->language->lang('LIBRARY') . ' &raquo; ' . $this->language->lang('KB_TAB_ADMINISTRATION'));
	}

	/**
	 * @return \Symfony\Component\HttpFoundation\Response
	 */
	public function approve_article(): \Symfony\Component\HttpFoundation\Response
	{
		if ($this->user->data['user_id'] == ANONYMOUS)
		{
			login_box('', $this->language->lang('LOGIN_EXPLAIN_APPROVE'));
		}

		$art_id = $this->request->variable('id', 0);
		$action = $this->request->variable('action', '');

		$kb_article_info = $this->kb->get_kb_article_info($art_id);
		$kb_category_info = $this->kb->get_cat_info($kb_article_info['article_category_id']);
		$status = (int) $kb_article_info['status'];

		// A draft was never submitted - not even reachable by a moderator
		// navigating here directly, same as it's excluded from the queue.
		if ($status === functions_kb::STATUS_DRAFT)
		{
			trigger_error('ARTICLE_NO_EXISTS');
		}
		$effective_team_id = $this->kb->get_effective_team_id((int) $kb_article_info['assigned_team_id'], (int) $kb_article_info['article_category_id']);

		$is_moderator = $this->user->data['user_type'] == USER_FOUNDER ||
			$this->auth->acl_get('a_manage_kb') ||
			$this->kb->acl_kb_get_any($this->kb->get_article_categories($art_id), 'kb_m_approve');

		// The page shows unapproved articles and pending revisions in full,
		// so only moderators and the team reviewing the article may open it
		if (!$is_moderator && !($effective_team_id && $this->kb->is_team_member([$effective_team_id])))
		{
			trigger_error('NOT_AUTHORISED');
		}

		// Actions submitted from the Administration queue's own row form
		// (deactivate/reactivate/review) should return there, not to the
		// category page - the moderator is working through a list, not
		// looking at one article's page.
		$redirect = $this->request->variable('redirect_queue', false)
			? $this->helper->route('phpbbmodders_knowledgebase_queue')
			: $this->helper->route('phpbbmodders_knowledgebase_category', ['id' => $kb_article_info['article_category_id']]);

		add_form_key('kb_approve');

		if ($action)
		{
			if (!check_form_key('kb_approve'))
			{
				trigger_error('FORM_INVALID');
			}

			if (!$is_moderator && $action != 'review')
			{
				trigger_error('RULES_KB_APPROVE_MOD_CANNOT');
			}

			// Approve/deny message the author (see notification\method\pm) -
			// the moderator must either write a reason or explicitly skip
			// messaging them, no silent default either way.
			$reason = '';
			if (in_array($action, ['approve', 'deny'], true))
			{
				$reason = $this->request->variable('reason', '', true);
				$skip_message = $this->request->variable('skip_message', false);

				if ($reason === '' && !$skip_message)
				{
					// The compact queue-row form has no reason/skip fields
					// at all, so this is also what a queue-submitted
					// approve/deny hits - point them at the article's own
					// approve page, the only place those fields exist.
					$article_url = $this->helper->route('phpbbmodders_knowledgebase_approve', ['id' => $art_id]);
					trigger_error(sprintf($this->language->lang('KB_REASON_REQUIRED'), '<a href="' . $article_url . '">', '</a>'), E_USER_WARNING);
				}
			}

			switch ($action)
			{
				case 'assign':
					$this->do_assign($art_id, $status, $redirect);
				break;

				case 'review':
					$this->do_review($art_id, $status, $effective_team_id, $is_moderator, $redirect);
				break;

				case 'approve':
					$this->do_approve($art_id, $status, $kb_article_info, $kb_category_info, $redirect, $reason);
				break;

				case 'deny':
					$this->do_deny($art_id, $status, $kb_article_info, $kb_category_info, $redirect, $reason);
				break;

				case 'deactivate':
					$this->do_set_active($art_id, $status, functions_kb::STATUS_ACTIVE, functions_kb::STATUS_INACTIVE, $redirect);
				break;

				case 'reactivate':
					$this->do_set_active($art_id, $status, functions_kb::STATUS_INACTIVE, functions_kb::STATUS_ACTIVE, $redirect);
				break;

				case 'approve_revision':
					$this->do_approve_revision($art_id, $status, $kb_article_info, $redirect);
				break;

				case 'reject_revision':
					$this->do_reject_revision($art_id, $status, $redirect);
				break;
			}

			// assign/review are the only actions that reach here instead of
			// exiting via redirect()/trigger_error() above - re-read what
			// they just changed so the page rendered below reflects it
			// immediately (e.g. the "Mark Reviewed" button appearing right
			// after assigning a team, without a manual reload) instead of
			// showing the pre-action snapshot fetched at the top of this
			// method.
			if (in_array($action, ['assign', 'review'], true))
			{
				$kb_article_info = $this->kb->get_kb_article_info($art_id);
				$status = (int) $kb_article_info['status'];
				$effective_team_id = $this->kb->get_effective_team_id((int) $kb_article_info['assigned_team_id'], (int) $kb_article_info['article_category_id']);
			}
		}

		$has_revision = in_array($status, [functions_kb::STATUS_ACTIVE, functions_kb::STATUS_INACTIVE], true) && $this->kb->article_has_pending_revision($art_id);
		$revision = $has_revision ? $this->kb->get_article_revision($art_id) : null;
		$team_options = $this->get_team_options((int) $kb_article_info['assigned_team_id']);
		$review_required = $this->is_review_required();
		$next_step = $is_moderator ? self::next_step($status, $review_required, $effective_team_id, $team_options !== '') : '';

		$this->template->assign_vars([
			'ARTICLE_AUTHOR'        => $this->kb->get_author_display($kb_article_info),
			'ARTICLE_TITLE'         => $kb_article_info['article_title'],
			'U_ARTICLE'             => $this->helper->route('phpbbmodders_knowledgebase_article', ['k' => $art_id]),
			'ARTICLE_DESCRIPTION'   => $kb_article_info['article_description'],
			'ARTICLE_CATEGORY'      => $kb_category_info['category_name'],
			'S_STATUS_NEW'          => $status === functions_kb::STATUS_NEW,
			'S_STATUS_REVIEWED'     => $status === functions_kb::STATUS_REVIEWED,
			'S_STATUS_ACTIVE'       => $status === functions_kb::STATUS_ACTIVE,
			'S_STATUS_INACTIVE'     => $status === functions_kb::STATUS_INACTIVE,
			'S_HAS_REVISION'        => $has_revision,
			// The moderator must see what they're actually approving,
			// not just the currently-live title/description above - and
			// what it's replacing, so the two can be compared on this
			// page directly instead of needing the changelog topic.
			'CURRENT_TEXT'          => $has_revision ? $this->article_text->display($kb_article_info['article_body'], $kb_article_info['bbcode_uid'], !empty($kb_article_info['article_markdown'])) : '',
			'REVISION_TITLE'        => $revision ? $revision['article_title'] : '',
			'REVISION_DESCRIPTION'  => $revision ? $revision['article_description'] : '',
			'REVISION_TEXT'         => $revision ? $this->article_text->display($revision['article_body'], $revision['bbcode_uid'], !empty($revision['article_markdown'])) : '',
			'S_IS_MODERATOR'        => $is_moderator,
			'S_IS_ASSIGNED'         => (bool) $kb_article_info['assigned_team_id'],
			'S_CAN_REVIEW'          => $status === functions_kb::STATUS_NEW && $effective_team_id &&
				($is_moderator || $this->kb->is_team_member([$effective_team_id])),
			'S_TEAM_OPTIONS'        => $team_options,
			'S_CAN_APPROVE'         => $is_moderator && self::can_approve($status, $review_required),
			'NEXT_STEP'             => $next_step ? $this->language->lang($next_step) : '',
			// Approve and deny both message the author - show the reason
			// field whenever either button is available.
			'S_SHOW_REASON_FIELD'   => $is_moderator && in_array($status, [functions_kb::STATUS_NEW, functions_kb::STATUS_REVIEWED], true),
			'S_ACTION'              => $this->helper->route('phpbbmodders_knowledgebase_approve', ['id' => $art_id]),
			'U_TOPIC'               => $kb_article_info['topic_id'] ? append_sid("{$this->phpbb_root_path}viewtopic." . $this->php_ext, 'f=' . $this->config['kb_forum_id'] . '&amp;t=' . $kb_article_info['topic_id']) : '',
			'S_KNOWLEDGEBASE'       => true,
		]);

		$this->template->assign_block_vars('navlinks', [
			'FORUM_NAME'   => $this->language->lang('LIBRARY'),
			'U_VIEW_FORUM' => $this->helper->route('phpbbmodders_knowledgebase_index'),
		]);
		$this->template->assign_block_vars('navlinks', [
			'FORUM_NAME'   => $this->language->lang('KB_TAB_ADMINISTRATION'),
			'U_VIEW_FORUM' => $this->helper->route('phpbbmodders_knowledgebase_queue'),
		]);

		$this->kb->assign_nav_tabs_vars('admin', (int) $kb_article_info['article_category_id']);

		return $this->helper->render('@phpbbmodders_knowledgebase/kb_approve_body.html', ($this->language->lang('LIBRARY') . ' &raquo; ' . $this->language->lang('APPROVE')));
	}

	/**
	 * @param int    $art_id
	 * @param int    $status
	 * @param string $redirect Where redirect_queue sends the moderator back
	 *                         to - unused otherwise, since the caller falls
	 *                         through and re-renders this article's own page.
	 * @return void
	 */
	protected function do_assign(int $art_id, int $status, string $redirect): void
	{
		if ($status !== functions_kb::STATUS_NEW)
		{
			return;
		}

		$team_id = $this->request->variable('team_id', 0);
		if (!in_array($team_id, $this->kb->get_kb_team_groups(), true))
		{
			trigger_error('NO_SUCH_TEAM', E_USER_WARNING);
		}

		$sql = 'UPDATE ' . $this->articles_table . ' SET assigned_team_id = ' . $team_id . ' WHERE article_id = ' . $art_id;
		$this->db->sql_query($sql);

		// Working through the Administration queue: go straight back to the
		// list, same as do_set_active() below - assigning from the article's
		// own page instead falls through and re-renders it (see the
		// assign/review refresh right after the switch below).
		if ($this->request->variable('redirect_queue', false))
		{
			redirect($redirect);
		}
	}

	/**
	 * @param int  $art_id
	 * @param int  $status
	 * @param int  $effective_team_id The article's own assigned_team_id,
	 *             or its category's default_team_id when unset - see
	 *             functions_kb::get_effective_team_id().
	 * @param bool   $is_moderator
	 * @param string $redirect Where redirect_queue sends the moderator back
	 *                         to - unused otherwise, since the caller falls
	 *                         through and re-renders this article's own page.
	 * @return void
	 */
	protected function do_review(int $art_id, int $status, int $effective_team_id, bool $is_moderator, string $redirect): void
	{
		if ($status !== functions_kb::STATUS_NEW || !$effective_team_id)
		{
			return;
		}

		if (!$is_moderator && !$this->kb->is_team_member([$effective_team_id]))
		{
			trigger_error('RULES_KB_APPROVE_MOD_CANNOT');
		}

		$sql = 'UPDATE ' . $this->articles_table . ' SET status = ' . functions_kb::STATUS_REVIEWED . ' WHERE article_id = ' . $art_id;
		$this->db->sql_query($sql);

		// Working through the Administration queue: go straight back to the
		// list, same as do_assign()/do_set_active() - reviewing from the
		// article's own page instead falls through and re-renders it.
		if ($this->request->variable('redirect_queue', false))
		{
			redirect($redirect);
		}
	}

	/**
	 * @param int    $art_id
	 * @param int    $status
	 * @param array  $kb_article_info
	 * @param array  $kb_category_info
	 * @param string $redirect
	 * @param string $reason Empty means the moderator explicitly skipped messaging the author.
	 * @return void
	 */
	protected function do_approve(int $art_id, int $status, array $kb_article_info, array $kb_category_info, string $redirect, string $reason = ''): void
	{
		if (!self::can_approve($status, $this->is_review_required()))
		{
			return;
		}

		include_once($this->phpbb_root_path . 'includes/functions_posting.' . $this->php_ext);

		try
		{
			$kb_search = $this->search_factory->get_active();
		}
		catch (RuntimeException $e)
		{
			if (str_starts_with($e->getMessage(), 'No service found'))
			{
				trigger_error('NO_SUCH_SEARCH_MODULE');
			}
			else
			{
				throw $e;
			}
		}

		$sql = 'UPDATE ' . $this->articles_table . ' SET status = ' . functions_kb::STATUS_ACTIVE . ', approved = 1 WHERE article_id = ' . $art_id;
		$this->db->sql_query($sql);

		if (isset($kb_search))
		{
			$this->cache->purge();
			$kb_search->index('add', $art_id, $kb_article_info['article_body'], $kb_article_info['article_title'], $kb_article_info['article_description'], (int) $kb_article_info['author_id']);
		}

		if (!empty($this->config['kb_forum_id']) && $this->config['kb_anounce'])
		{
			$this->kb->submit_article($kb_article_info['article_category_id'], $this->config['kb_forum_id'], $kb_article_info['article_title'], $kb_article_info['article_description'], $kb_article_info['author'], $kb_category_info['category_name'], $art_id);
		}

		$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_LIBRARY_APPROVED_ARTICLE', time(), [$kb_article_info['article_title'], $kb_category_info['category_name'], $kb_article_info['author']]);

		$this->delete_need_approval_notification($art_id);
		$this->send_author_notification($art_id, $kb_article_info, 'phpbbmodders.knowledgebase.notification.type.approve', $reason);

		meta_refresh(2, $redirect);
		trigger_error('ARTICLE_APPROVED_SUCESS');
	}

	/**
	 * @param int    $art_id
	 * @param int    $status
	 * @param array  $kb_article_info
	 * @param array  $kb_category_info
	 * @param string $redirect
	 * @param string $reason Empty means the moderator explicitly skipped messaging the author.
	 * @return void
	 */
	protected function do_deny(int $art_id, int $status, array $kb_article_info, array $kb_category_info, string $redirect, string $reason = ''): void
	{
		if (!in_array($status, [functions_kb::STATUS_NEW, functions_kb::STATUS_REVIEWED], true))
		{
			return;
		}

		// Reuse the same cleanup a manual delete already does (attachments,
		// category counts, cross-listings, field values, pending
		// revisions) rather than a bare row delete that leaves those
		// behind.
		$this->kb->kb_delete_article($art_id, $kb_article_info['article_title']);

		$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_LIBRARY_REJECTED_ARTICLE', time(), [$kb_article_info['article_title'], $kb_category_info['category_name'], $kb_article_info['author']]);

		$this->delete_need_approval_notification($art_id);
		$this->send_author_notification($art_id, $kb_article_info, 'phpbbmodders.knowledgebase.notification.type.disapprove', $reason);

		meta_refresh(2, $redirect);
		trigger_error('ARTICLE_DISAPPROVED_SUCESS');
	}

	/**
	 * @param int    $art_id
	 * @param int    $status
	 * @param int    $from_status
	 * @param int    $to_status
	 * @param string $redirect
	 * @return void
	 */
	protected function do_set_active(int $art_id, int $status, int $from_status, int $to_status, string $redirect): void
	{
		if ($status !== $from_status)
		{
			return;
		}

		$approved = $to_status === functions_kb::STATUS_ACTIVE ? 1 : 0;
		$sql = 'UPDATE ' . $this->articles_table . ' SET status = ' . $to_status . ', approved = ' . $approved . ' WHERE article_id = ' . $art_id;
		$this->db->sql_query($sql);
		$this->cache->destroy('sql', $this->articles_table);

		// Working through the Administration queue: go straight back to
		// the list rather than the classic 2-second confirmation page -
		// there's only one place to go, not a choice between two links.
		if ($this->request->variable('redirect_queue', false))
		{
			redirect($redirect);
		}

		meta_refresh(2, $redirect);
		trigger_error($to_status === functions_kb::STATUS_ACTIVE ? 'ARTICLE_REACTIVATED' : 'ARTICLE_DEACTIVATED');
	}

	/**
	 * @param int    $art_id
	 * @param int    $status
	 * @param array  $kb_article_info
	 * @param string $redirect
	 * @return void
	 */
	protected function do_approve_revision(int $art_id, int $status, array $kb_article_info, string $redirect): void
	{
		// Deliberately allowed on a deactivated article too - the revision
		// content is approved/rejected independently of the reactivate
		// decision, which the moderator still makes separately below.
		if (!in_array($status, [functions_kb::STATUS_ACTIVE, functions_kb::STATUS_INACTIVE], true))
		{
			return;
		}

		$revision = $this->kb->get_article_revision($art_id);
		if (!$revision)
		{
			return;
		}

		$sql_data = [
			'article_title'       => $revision['article_title'],
			'article_description' => $revision['article_description'],
			'article_body'        => $revision['article_body'],
			'bbcode_uid'          => $revision['bbcode_uid'],
			'article_markdown'    => (int) !empty($revision['article_markdown']),
			'redirect_url'        => $revision['redirect_url'] ?? '',
			'edit_date'           => time(),
		];

		$sql = 'UPDATE ' . $this->articles_table . '
			SET ' . $this->db->sql_build_array('UPDATE', $sql_data) . '
			WHERE article_id = ' . $art_id;
		$this->db->sql_query($sql);

		$this->kb->delete_article_revision($art_id);

		try
		{
			$kb_search = $this->search_factory->get_active();
			$kb_search->index('edit', $art_id, $revision['article_body'], $revision['article_title'], $revision['article_description'], (int) $kb_article_info['author_id']);
		}
		catch (RuntimeException $e)
		{
			if (!str_starts_with($e->getMessage(), 'No service found'))
			{
				throw $e;
			}
		}

		$this->cache->destroy('sql', $this->articles_table);

		meta_refresh(2, $redirect);
		trigger_error('ARTICLE_REVISION_APPROVED');
	}

	/**
	 * @param int    $art_id
	 * @param int    $status
	 * @param string $redirect
	 * @return void
	 */
	protected function do_reject_revision(int $art_id, int $status, string $redirect): void
	{
		if (!in_array($status, [functions_kb::STATUS_ACTIVE, functions_kb::STATUS_INACTIVE], true))
		{
			return;
		}

		$this->kb->delete_article_revision($art_id);

		meta_refresh(2, $redirect);
		trigger_error('ARTICLE_REVISION_REJECTED');
	}

	/**
	 * Remove the moderators' "article awaiting approval" notifications for one
	 * article. The notification manager matches on item ids only, so this must
	 * be given the article id itself - not the article's data fields, whose
	 * values (author id, title, category id) would be treated as item ids.
	 *
	 * @param int $art_id
	 * @return void
	 */
	protected function delete_need_approval_notification(int $art_id): void
	{
		$this->notification_manager->delete_notifications('phpbbmodders.knowledgebase.notification.type.need_approval', $art_id);
	}

	/**
	 * @param int    $art_id
	 * @param array  $kb_article_info
	 * @param string $notification_type
	 * @param string $reason Empty means the moderator explicitly skipped messaging the author (see notification\method\pm).
	 * @return void
	 */
	protected function send_author_notification(int $art_id, array $kb_article_info, string $notification_type, string $reason = ''): void
	{
		$this->notification_manager->add_notifications($notification_type, [
			'author_id'   => $kb_article_info['author_id'],
			'author_type' => $kb_article_info['author_type'],
			'title'       => $kb_article_info['article_title'],
			'moderator'   => $this->user->data['user_id'],
			'item_id'     => $art_id,
			'reason'      => $reason,
		]);
	}

	/**
	 * @param int $selected_team_id
	 * @return string
	 */
	protected function get_team_options(int $selected_team_id): string
	{
		$options = '';
		foreach ($this->kb->get_kb_team_group_names() as $group_id => $group_name)
		{
			$options .= '<option value="' . $group_id . '"' . ($group_id === $selected_team_id ? ' selected="selected"' : '') . '>' . $group_name . '</option>';
		}
		return $options;
	}

	/**
	 * @return bool Whether a new article must be marked reviewed before it can be approved
	 */
	protected function is_review_required(): bool
	{
		return (bool) ($this->config['kb_require_review'] ?? 1);
	}

	/**
	 * Whether a moderator can approve an article now.
	 *
	 * @param int  $status          The article's status
	 * @param bool $review_required The "Require review before approval" setting
	 * @return bool
	 */
	public static function can_approve(int $status, bool $review_required): bool
	{
		return $status === functions_kb::STATUS_REVIEWED || ($status === functions_kb::STATUS_NEW && !$review_required);
	}

	/**
	 * What a moderator has to do before a new article can be approved.
	 *
	 * @param int  $status            The article's status
	 * @param bool $review_required   The "Require review before approval" setting
	 * @param int  $effective_team_id The team that reviews the article, 0 for none
	 * @param bool $has_teams         Whether the board has a team to assign it to
	 * @return string Language key, empty when nothing has to be done first
	 */
	public static function next_step(int $status, bool $review_required, int $effective_team_id, bool $has_teams): string
	{
		if ($status !== functions_kb::STATUS_NEW || !$review_required)
		{
			return '';
		}

		if ($effective_team_id)
		{
			return 'KB_NEXT_STEP_REVIEW';
		}

		return $has_teams ? 'KB_NEXT_STEP_ASSIGN' : 'KB_NO_TEAM';
	}

	/**
	 * Resolve the queue's "Display options" request into what to list.
	 *
	 * The select's values are '' (needs attention, the default), 'all',
	 * 'redirect', 'inactive', 'team_<id>' (one team's articles that need
	 * attention) and 'team_<id>_all' (that team's articles including active
	 * ones). The older show_all=1 parameter widens '' to 'all' and
	 * 'team_<id>' to 'team_<id>_all'. Anything else falls back to the
	 * default.
	 *
	 * @param string $filter   The requested filter value
	 * @param bool   $show_all The legacy show_all flag
	 * @return array{view: string, team_id: int, include_active: bool, value: string}
	 *               view is attention|all|redirect|inactive|team; value is
	 *               the canonical select value to mark as selected and to
	 *               carry through pagination
	 */
	public static function resolve_queue_display(string $filter, bool $show_all = false): array
	{
		$display = ['view' => 'attention', 'team_id' => 0, 'include_active' => false, 'value' => ''];

		if ($filter === 'all' || ($filter === '' && $show_all))
		{
			return ['view' => 'all', 'team_id' => 0, 'include_active' => true, 'value' => 'all'];
		}

		if ($filter === 'redirect' || $filter === 'inactive')
		{
			return ['view' => $filter, 'team_id' => 0, 'include_active' => true, 'value' => $filter];
		}

		if (preg_match('/^team_([1-9][0-9]*)(_all)?$/', $filter, $matches))
		{
			$include_active = !empty($matches[2]) || $show_all;
			return [
				'view'           => 'team',
				'team_id'        => (int) $matches[1],
				'include_active' => $include_active,
				'value'          => 'team_' . $matches[1] . ($include_active ? '_all' : ''),
			];
		}

		return $display;
	}

	/**
	 * The queue's team entries for the "Display options" select: for each
	 * team, one choice for what is assigned to it and needs attention and
	 * one that also includes active articles and redirects. The values are
	 * prefixed (team_<id>, team_<id>_all) so a single <select> can mix
	 * them with the non-team choices.
	 *
	 * @param string $selected_value The canonical value currently selected
	 * @return string
	 */
	protected function get_team_filter_options(string $selected_value): string
	{
		$options = '';
		foreach ($this->kb->get_kb_team_group_names() as $group_id => $group_name)
		{
			$assigned = 'team_' . $group_id;
			$including_active = $assigned . '_all';
			$options .= '<option value="' . $assigned . '"' . ($selected_value === $assigned ? ' selected="selected"' : '') . '>' . $this->language->lang('KB_DISPLAY_TEAM_ASSIGNED', $group_name) . '</option>';
			$options .= '<option value="' . $including_active . '"' . ($selected_value === $including_active ? ' selected="selected"' : '') . '>' . $this->language->lang('KB_DISPLAY_TEAM_INCLUDING_ACTIVE') . '</option>';
		}
		return $options;
	}
}
