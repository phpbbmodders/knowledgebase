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

use Exception;
use phpbb\auth\auth;
use phpbb\cache\driver\driver_interface as cache_interface;
use phpbb\config\config;
use phpbb\config\db_text;
use phpbb\controller\helper;
use phpbb\db\driver\driver_interface;
use phpbb\di\service_collection;
use phpbb\extension\manager;
use phpbb\group\helper as group_helper;
use phpbb\language\language;
use phpbb\log\log;
use phpbb\notification\manager as notification_manager;
use phpbb\pagination;
use phpbb\request\request_interface;
use phpbb\template\template;
use phpbb\user;
use RuntimeException;
use phpbbmodders\knowledgebase\inc\alternative_styles;
use phpbbmodders\knowledgebase\inc\feed;
use phpbbmodders\knowledgebase\inc\field\kb_field_type_factory;
use phpbbmodders\knowledgebase\inc\icon;
use phpbbmodders\knowledgebase\inc\functions_kb;
use phpbbmodders\knowledgebase\inc\intro;
use phpbbmodders\knowledgebase\inc\upload_directory;
use phpbbmodders\knowledgebase\search\kb_search_backend_factory;

class acp_controller
{
	protected const STATE_SEARCH_TYPE = 0;
	protected const STATE_ACTION = 1;
	protected const STATE_POST_COUNTER = 2;

	/** @var driver_interface */
	protected driver_interface $db;

	/** @var config */
	protected config $config;

	/** @var db_text */
	protected db_text $config_text;

	/** @var helper */
	protected helper $helper;

	/** @var manager */
	protected manager $ext_manager;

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

	/** @var cache_interface */
	protected cache_interface $cache;

	/** @var group_helper */
	protected group_helper $group_helper;

	/** @var pagination */
	protected pagination $pagination;

	/** @var log */
	protected log $log;

	/** @var functions_kb */
	protected functions_kb $kb;

	/** @var service_collection */
	protected service_collection $search_collection;

	/** @var kb_search_backend_factory */
	protected kb_search_backend_factory $search_factory;

	/** @var kb_field_type_factory */
	protected kb_field_type_factory $field_factory;

	/** @var string */
	protected string $phpbb_root_path;

	/** @var string */
	protected string $php_ext;

	/** @var string */
	protected string $articles_table;

	/** @var string */
	protected string $categories_table;

	/** @var string */
	protected string $logs_table;

	/** @var string */
	protected string $attachments_table;

	/** @var string */
	protected string $options_table;

	/** @var string */
	protected string $kb_users_table;

	/** @var string */
	protected string $kb_groups_table;

	/** @var notification_manager */
	protected notification_manager $notification_manager;

	/** @var alternative_styles */
	protected alternative_styles $alt_styles;

	/** @var string */
	protected string $upload_dir;

	/** @var string */
	protected string $u_action;

	/**
	 * Constructor
	 *
	 * @param driver_interface          $db
	 * @param config                    $config
	 * @param db_text                   $config_text
	 * @param helper                    $helper
	 * @param manager                   $ext_manager
	 * @param language                  $language
	 * @param auth                      $auth
	 * @param request_interface         $request
	 * @param template                  $template
	 * @param user                      $user
	 * @param cache_interface           $cache
	 * @param group_helper              $group_helper
	 * @param pagination                $pagination
	 * @param log                       $log
	 * @param functions_kb              $kb
	 * @param service_collection        $search_collection
	 * @param kb_search_backend_factory $search_factory
	 * @param kb_field_type_factory     $field_factory
	 * @param string                    $phpbb_root_path
	 * @param string                    $php_ext
	 * @param string                    $articles_table
	 * @param string                    $categories_table
	 * @param string                    $logs_table
	 * @param string                    $attachments_table
	 * @param string                    $options_table
	 * @param string                    $kb_users_table
	 * @param string                    $kb_groups_table
	 * @param alternative_styles        $alt_styles
	 * @param notification_manager      $notification_manager
	 */
	/** @var intro|null The index introduction text; optional so older callers still build */
	protected intro|null $intro;

	public function __construct(
		driver_interface $db, config $config, db_text $config_text, helper $helper, manager $ext_manager,
		language $language, auth $auth, request_interface $request, template $template, user $user,
		cache_interface $cache, group_helper $group_helper, pagination $pagination, log $log, functions_kb $kb,
		service_collection $search_collection, kb_search_backend_factory $search_factory,
		kb_field_type_factory $field_factory,
		string $phpbb_root_path, string $php_ext, string $articles_table, string $categories_table,
		string $logs_table, string $attachments_table, string $options_table, string $kb_users_table,
		string $kb_groups_table, alternative_styles $alt_styles, notification_manager $notification_manager,
		intro|null $intro = null
	)
	{
		$this->notification_manager = $notification_manager;
		$this->intro = $intro;
		$this->db = $db;
		$this->config = $config;
		$this->config_text = $config_text;
		$this->helper = $helper;
		$this->ext_manager = $ext_manager;
		$this->language = $language;
		$this->auth = $auth;
		$this->request = $request;
		$this->template = $template;
		$this->user = $user;
		$this->cache = $cache;
		$this->group_helper = $group_helper;
		$this->pagination = $pagination;
		$this->log = $log;
		$this->kb = $kb;
		$this->search_collection = $search_collection;
		$this->search_factory = $search_factory;
		$this->field_factory = $field_factory;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->php_ext = $php_ext;
		$this->articles_table = $articles_table;
		$this->categories_table = $categories_table;
		$this->logs_table = $logs_table;
		$this->attachments_table = $attachments_table;
		$this->options_table = $options_table;
		$this->kb_users_table = $kb_users_table;
		$this->kb_groups_table = $kb_groups_table;
		$this->alt_styles = $alt_styles;

		$this->upload_dir = upload_directory::path($this->phpbb_root_path);
	}


	/** Settings management functions
	 *
	 * @return void
	 * @access public
	 */
	public function settings(): void
	{
		$form_key = 'phpbbmodders/knowledgebase';
		add_form_key($form_key);
		if ($this->request->is_set_post('submit'))
		{
			if (!check_form_key($form_key))
			{
				trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}

			$this->set_settings();

			$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_LIBRARY_CONFIG', time());
			meta_refresh(2, $this->u_action);
			trigger_error($this->language->lang('CONFIG_UPDATED') . adm_back_link($this->u_action));
		}

		// Check upload directory: made again here in case something removed it since the extension was enabled
		$dirIsWritable = false;
		if (upload_directory::ensure($this->phpbb_root_path))
		{
			if (is_writable($this->upload_dir))
			{
				$tempFile = tempnam($this->upload_dir, 'tmp');
				if ($tempFile !== false)
				{
					$res = file_put_contents($tempFile, 'test');
					$dirIsWritable = $res !== false;
					unlink($tempFile);
				}
			}
		}

		$max_filesize = get_formatted_filesize($this->config['kb_max_filesize'], false, ['mb', 'kb', 'b']);
		$identifier = $max_filesize['si_identifier'];
		$max_filesize = $max_filesize['value'];

		$team_groups = $this->kb->get_kb_team_groups();
		$contact_group_id = (int) $this->config['kb_contact_group'];
		$contact_group_options = '<option value="0"' . ($contact_group_id ? '' : ' selected="selected"') . '>' . $this->language->lang('KB_NONE_DISABLED') . '</option>';
		$sql = 'SELECT group_id, group_name
			FROM ' . GROUPS_TABLE . '
			ORDER BY group_name';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$group_name = $this->group_helper->get_name($row['group_name']);
			$this->template->assign_block_vars('team_group', [
				'GROUP_ID'   => $row['group_id'],
				'GROUP_NAME' => $group_name,
				'S_CHECKED'  => in_array((int) $row['group_id'], $team_groups, true),
			]);
			$contact_group_options .= '<option value="' . (int) $row['group_id'] . '"' . ((int) $row['group_id'] === $contact_group_id ? ' selected="selected"' : '') . '>' . utf8_htmlspecialchars($group_name) . '</option>';
		}
		$this->db->sql_freeresult($result);

		// Announcements are on exactly when a forum is chosen. A board that kept a
		// forum while switching them off reads as "None" here, matching what it does.
		$announce_forum_id = $this->config['kb_anounce'] ? (int) $this->config['kb_forum_id'] : 0;

		$this->template->assign_vars([
			'S_NOT_WRITABLE'           => !$dirIsWritable,
			'S_EXT_GROUP_SIZE_OPTIONS' => $this->get_size_unit_options($identifier),
			'MAX_ATTACHMENTS'          => $this->config['kb_max_attachments'],
			'EXTGROUP_FILESIZE'        => $max_filesize,
			'ADVANCED_FORM'            => $announce_forum_id ? '' : 'none',
			'HIERARCHICAL_INDEX_ON'    => $this->config['kb_hierarchical_index'] ? 'checked="checked"' : '',
			'INTRO_ON'                 => $this->intro && $this->intro->is_enabled() ? 'checked="checked"' : '',
			'INTRO_TEXT'               => $this->intro ? $this->intro->for_edit() : '',
			'INTRO_MARKDOWN_ON'        => $this->intro && $this->intro->is_markdown() ? 'checked="checked"' : '',
			'ALT_STYLE_ON'             => $this->config['kb_alt_style_enabled'] ? 'checked="checked"' : '',
			'ALT_STYLE_DISPLAY'        => $this->config['kb_alt_style_enabled'] ? '' : 'none',
			'S_ALT_STYLE_OPTIONS'      => $this->alternative_style_options((string) $this->config['kb_alt_style']),
			'ALT_STYLE_MISSING'        => $this->config['kb_alt_style_enabled'] ? utf8_htmlspecialchars($this->alt_styles->missing_choice()) : '',
			'ALT_STYLE_DIRECTORY'      => $this->alt_styles->custom_directory_label(),
			'S_FEED_FORMAT_OPTIONS'    => $this->feed_format_options(),
			'PER_PAGE'                 => $this->config['kb_articles_per_page'] ?? 10,
			'DESCRIPTION_MAX_LENGTH'   => $this->kb->get_description_max_length(),
			'DESCRIPTION_COLUMN_LENGTH' => functions_kb::DESCRIPTION_COLUMN_LENGTH,
			'S_YES_ATTACH'             => (bool) $this->config['kb_allow_attachments'],
			'S_YES_THUMBNAIL'          => (bool) $this->config['kb_allow_thumbnail'],
			// make_forum_select() never offers a "none" choice on its
			// own - without prepending one, "leave unset to disable"
			// (the help text under both fields) was never actually
			// possible once any forum had been selected.
			'S_FORUM_POST'             => '<option value="0"' . (!$announce_forum_id ? ' selected="selected"' : '') . '>' . $this->language->lang('KB_NONE_DISABLED') . '</option>' . make_forum_select($announce_forum_id, 0, true, true, false),
			'S_CHANGELOG_FORUM_POST'   => '<option value="0"' . (!$this->config['kb_changelog_forum_id'] ? ' selected="selected"' : '') . '>' . $this->language->lang('KB_NONE_DISABLED') . '</option>' . make_forum_select($this->config['kb_changelog_forum_id'], 0, true, true, false),
			'S_CONTACT_GROUP_OPTIONS'  => $contact_group_options,
			'REQUIRE_REVIEW_ON'        => ($this->config['kb_require_review'] ?? 1) ? 'checked="checked"' : '',
			'S_FORUM_PREFIX'           => $this->config_text->get('kb_forum_prefix'),
			'S_TOPIC_PREFIX'           => $this->config_text->get('kb_topic_prefix'),
			'S_FORCIBLY'               => $this->config['kb_sort_type'] == 0,
			'S_ALPHABET'               => $this->config['kb_sort_type'] == -1,
			'S_SELECTABLE'             => $this->config['kb_sort_type'] == 1,
			'KB_FONT_ICON'             => $this->config['kb_font_icon'],
			'S_ACTION'                 => $this->u_action,
		]);
	}

	/**
	 * The options of the recent changes feed format select, the stored choice selected.
	 *
	 * @return string HTML option elements
	 */
	protected function feed_format_options(): string
	{
		$current = $this->config['kb_feed_format'] ?? feed::BOTH;
		$current = feed::is_valid_setting($current) ? $current : feed::BOTH;

		$options = '';
		foreach ([feed::BOTH => 'KB_FEED_FORMAT_BOTH', feed::RSS => 'KB_FEED_FORMAT_RSS', feed::ATOM => 'KB_FEED_FORMAT_ATOM'] as $value => $label)
		{
			$options .= '<option value="' . $value . '"' . ($current === $value ? ' selected="selected"' : '') . '>' . $this->language->lang($label) . '</option>';
		}

		return $options;
	}

	/** Get the unit choices for the maximum file size
	 *
	 * phpBB's own size_select_options() returns HTML in 3.3 and an array in 4.0.
	 *
	 * @param string $selected The unit to select: b, kb or mb
	 * @return string HTML options
	 * @access protected
	 */
	protected function get_size_unit_options(string $selected): string
	{
		$options = '';
		foreach (['b' => 'BYTES', 'kb' => 'KIB', 'mb' => 'MIB'] as $value => $label)
		{
			$options .= '<option value="' . $value . '"' . ($selected === $value ? ' selected="selected"' : '') . '>' . $this->language->lang($label) . '</option>';
		}

		return $options;
	}

	/** Get the submitted maximum file size in bytes
	 *
	 * The form shows a size such as 1.5 MiB, so the number can have decimals.
	 *
	 * @return int
	 * @access protected
	 */
	protected function get_submitted_max_filesize(): int
	{
		$unit_bytes = ['b' => 1, 'kb' => 1024, 'mb' => 1048576];
		$unit = $this->request->variable('size_select', 'b');

		$bytes = round($this->request->variable('max_filesize', 0.0) * ($unit_bytes[$unit] ?? 1));

		// PHP 8.5 warns about numbers too large for an integer
		return (int) max(0, min($bytes, 2 ** 53));
	}

	/** Set the options a user can configure
	 *
	 * @return void
	 * @access protected
	 */
	protected function set_settings(): void
	{
		// Validate font icon field characters
		$kb_font_icon = $this->request->variable('kb_font_icon', '');
		if (!empty($kb_font_icon) && !preg_match('/^[a-z0-9-]+$/', $kb_font_icon))
		{
			trigger_error($this->language->lang('KB_FONT_ICON_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}

		$this->validate_alternative_style();

		$feed_format = $this->request->variable('feed_format', '');
		if (!feed::is_valid_setting($feed_format))
		{
			trigger_error($this->language->lang('KB_FEED_FORMAT_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}

		// Max file size
		$max_filesize = $this->get_submitted_max_filesize();

		// Save config value
		$this->config->set('kb_font_icon', $kb_font_icon);

		$this->config->set('kb_hierarchical_index', $this->request->variable('hierarchical_index', 0) ? 1 : 0);
		if ($this->intro)
		{
			$this->intro->save(
				(bool) $this->request->variable('intro_enabled', 0),
				utf8_normalize_nfc($this->request->variable('intro_text', '', true)),
				(bool) $this->request->variable('intro_markdown', 0)
			);
		}
		$this->config->set('kb_feed_format', $feed_format);
		$this->save_alternative_style();
		$this->save_announcement_forum();
		$this->config->set('kb_changelog_forum_id', $this->request->variable('changelog_forum_id', 0));
		$this->config_text->set('kb_forum_prefix', utf8_normalize_nfc($this->request->variable('forum_prefix', '', true)));
		$this->config_text->set('kb_topic_prefix', utf8_normalize_nfc($this->request->variable('topic_prefix', '', true)));
		$this->config->set('kb_articles_per_page', max(1, $this->request->variable('articles_per_page', 15)));
		$this->config->set('kb_description_max_length', $this->valid_description_max_length($this->request->variable('description_max_length', functions_kb::DESCRIPTION_COLUMN_LENGTH)));
		$this->config->set('kb_sort_type', $this->request->variable('sort_type', 0));
		$this->config->set('kb_allow_attachments', $this->request->variable('allow_attachments', 0));
		$this->config->set('kb_allow_thumbnail', $this->request->variable('thumbnail', 0));
		$this->config->set('kb_max_attachments', $this->request->variable('max_attachments', 2));
		$this->config->set('kb_max_filesize', $max_filesize, 0);

		$team_groups = array_map('intval', $this->request->variable('team_groups', [0]));
		$this->config_text->set('kb_team_groups', json_encode($team_groups));
		$this->config->set('kb_require_review', $this->request->variable('require_review', 0) ? 1 : 0);

		$this->config->set('kb_contact_group', $this->valid_contact_group($this->request->variable('contact_group', 0)));
	}

	/**
	 * Save the forum new articles are announced in.
	 *
	 * Choosing a forum switches announcements on and "None" switches them off,
	 * so the two settings can never disagree (before, an enabled checkbox with
	 * no forum made the posting page report a configuration warning).
	 */
	protected function save_announcement_forum(): void
	{
		$forum_id = max(0, (int) $this->request->variable('forum_id', 0));

		$this->config->set('kb_forum_id', $forum_id);
		$this->config->set('kb_anounce', $forum_id ? 1 : 0);
	}

	/**
	 * The options of the alternative stylesheet dropdown, in two groups.
	 *
	 * Bundled stylesheets are named by a language string (KB_ALT_STYLE_<SLUG>)
	 * or, without one, by their file name; custom ones by their file name.
	 *
	 * @param string $selected The remembered choice, "bundled:<slug>" or "custom:<file>"
	 * @return string The <optgroup> markup, every label escaped
	 */
	protected function alternative_style_options(string $selected): string
	{
		$groups = [];
		foreach ($this->alt_styles->bundled() as $slug)
		{
			$key = 'KB_ALT_STYLE_' . strtoupper($slug);
			$label = $this->language->is_set($key) ? $this->language->lang($key) : $slug;
			$groups['KB_ALT_STYLE_BUNDLED_GROUP'][alternative_styles::BUNDLED . ':' . $slug] = $label;
		}
		foreach ($this->alt_styles->custom() as $name)
		{
			$groups['KB_ALT_STYLE_CUSTOM_GROUP'][alternative_styles::CUSTOM . ':' . $name] = $name;
		}

		$html = '';
		foreach ($groups as $group_key => $choices)
		{
			$html .= '<optgroup label="' . utf8_htmlspecialchars($this->language->lang($group_key)) . '">';
			foreach ($choices as $value => $label)
			{
				$html .= '<option value="' . utf8_htmlspecialchars($value) . '"' . ($value === $selected ? ' selected="selected"' : '') . '>'
					. utf8_htmlspecialchars($label) . '</option>';
			}
			$html .= '</optgroup>';
		}

		return $html;
	}

	/**
	 * Refuse a configuration save that switches alternative styling on with a
	 * stylesheet that is not available. Called before anything is saved.
	 *
	 * With alternative styling off the dropdown is not checked: the remembered
	 * choice is kept whatever was submitted (see save_alternative_style()).
	 */
	protected function validate_alternative_style(): void
	{
		if ($this->request->variable('alt_style_enabled', 0)
			&& !$this->alt_styles->is_available($this->request->variable('alt_style', '')))
		{
			trigger_error($this->language->lang('KB_ALT_STYLE_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}
	}

	/**
	 * Save the alternative styling switch and the chosen stylesheet.
	 *
	 * The choice is remembered while the switch is off, so turning it back on
	 * restores it. A submitted choice that is not available never replaces the
	 * remembered one.
	 */
	protected function save_alternative_style(): void
	{
		$this->config->set('kb_alt_style_enabled', $this->request->variable('alt_style_enabled', 0) ? 1 : 0);

		$choice = $this->request->variable('alt_style', '');
		if ($this->alt_styles->is_available($choice))
		{
			$this->config->set('kb_alt_style', $choice);
		}
	}

	/**
	 * A submitted description length limit, kept between 1 and the width of
	 * the article_description column it has to fit in.
	 *
	 * @param int $length
	 * @return int
	 */
	protected function valid_description_max_length(int $length): int
	{
		return max(1, min(functions_kb::DESCRIPTION_COLUMN_LENGTH, $length));
	}

	/**
	 * A submitted contact group id, or 0 (none) when it is not an existing
	 * usergroup.
	 *
	 * @param int $group_id
	 * @return int
	 */
	protected function valid_contact_group(int $group_id): int
	{
		if ($group_id <= 0)
		{
			return 0;
		}

		$sql = 'SELECT group_id
			FROM ' . GROUPS_TABLE . '
			WHERE group_id = ' . $group_id;
		$result = $this->db->sql_query($sql);
		$exists = (bool) $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $exists ? $group_id : 0;
	}
	/** END - Settings management functions */

	/**
	 * "Manage Extensions": which of phpBB's core attachment extensions
	 * are allowed for KB uploads - modeled on core's own "Manage
	 * attachment extensions" ACP page (Posting > Attachments): the same
	 * add-a-new-extension form, plus a per-extension on/off toggle in
	 * place of core's own group-reassign/delete columns, since the KB
	 * only ever needs to say yes/no to an existing extension, not move
	 * it to a different group or remove it from the board entirely.
	 * Renaming a group, or deleting an extension outright, stays in
	 * core's own ACP.
	 *
	 * @return void
	 */
	public function extensions(): void
	{
		$form_key = 'kb_extensions';
		add_form_key($form_key);

		if ($this->request->is_set_post('submit'))
		{
			if (!check_form_key($form_key))
			{
				trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}

			$this->set_extensions();

			$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_LIBRARY_CONFIG', time());
			meta_refresh(2, $this->u_action);
			trigger_error($this->language->lang('CONFIG_UPDATED') . adm_back_link($this->u_action));
		}

		$add_extension = '';
		if ($this->request->is_set_post('add_extension_submit'))
		{
			if (!check_form_key($form_key))
			{
				trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}

			$add_extension = $this->add_extension();
		}

		$enabled_by_group = json_decode($this->config_text->get('kb_extensions'), true) ?: [];

		$sql = "SELECT e.extension, COALESCE(g.group_name, 'NOT_ASSIGNED') AS group_name
			FROM " . EXTENSIONS_TABLE . ' e
			LEFT JOIN ' . EXTENSION_GROUPS_TABLE . ' g ON (e.group_id = g.group_id)
			ORDER BY g.group_name, e.extension';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$this->template->assign_block_vars('extension', [
				'EXTENSION'  => $row['extension'],
				'GROUP_NAME' => $row['group_name'] === 'NOT_ASSIGNED' ? $this->language->lang('NOT_ASSIGNED') : ($this->language->is_set('EXT_GROUP_' . $row['group_name']) ? $this->language->lang('EXT_GROUP_' . $row['group_name']) : $row['group_name']),
				// A just-added extension isn't in $enabled_by_group yet
				// (it starts unchecked, same as core's own new extensions
				// - add_extension() doesn't guess whether it should be
				// allowed for KB uploads, the admin still has to say so).
				'S_ENABLED'  => in_array($row['extension'], $enabled_by_group[$row['group_name']] ?? [], true),
			]);
		}
		$this->db->sql_freeresult($result);

		$this->template->assign_vars([
			'S_ACTION'              => $this->u_action,
			'ADD_EXTENSION'         => $add_extension,
			'GROUP_SELECT_OPTIONS'  => $this->get_extension_group_select_options(0),
			'S_CAN_ADD_EXTENSION'   => (bool) $this->auth->acl_get('a_attach'),
		]);
	}

	/**
	 * Adds a new extension to the board's own EXTENSIONS_TABLE - the
	 * same table/action core's own "Manage attachment extensions" page
	 * writes to, so an extension added here is immediately available
	 * on core's page too (and vice versa), not a KB-only copy.
	 *
	 * @return string the extension name typed in, redisplayed on error
	 *                so the admin doesn't have to retype it
	 */
	protected function add_extension(): string
	{
		if (!$this->auth->acl_get('a_attach'))
		{
			trigger_error($this->language->lang('NOT_AUTHORISED') . adm_back_link($this->u_action), E_USER_WARNING);
		}

		$add_extension = strtolower($this->request->variable('add_extension', ''));
		$add_extension_group = $this->request->variable('add_group_select', 0);

		if ($add_extension === '')
		{
			return $add_extension;
		}

		$sql = 'SELECT extension_id
			FROM ' . EXTENSIONS_TABLE . "
			WHERE extension = '" . $this->db->sql_escape($add_extension) . "'";
		$result = $this->db->sql_query($sql);
		$exists = (bool) $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if ($exists)
		{
			trigger_error(sprintf($this->language->lang('EXTENSION_EXIST'), $add_extension) . adm_back_link($this->u_action), E_USER_WARNING);
		}

		if ($add_extension_group !== 0)
		{
			$sql = 'SELECT group_id FROM ' . EXTENSION_GROUPS_TABLE . '
				WHERE group_id = ' . (int) $add_extension_group;
			$result = $this->db->sql_query($sql);
			$group_exists = (bool) $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			if (!$group_exists)
			{
				trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}
		}

		$sql_ary = [
			'group_id' => $add_extension_group,
			'extension' => $add_extension,
		];
		$this->db->sql_query('INSERT INTO ' . EXTENSIONS_TABLE . ' ' . $this->db->sql_build_array('INSERT', $sql_ary));
		$this->cache->destroy('_extensions');
		$this->cache->destroy('_kb_extension');

		$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_ATTACH_EXT_ADD', false, [$add_extension]);

		return '';
	}

	/**
	 * Same group list/ordering as core's own group_select() - "Not
	 * assigned" (group_id 0) always last, everything else alphabetical.
	 *
	 * @param int $selected_group_id
	 * @return string
	 */
	protected function get_extension_group_select_options(int $selected_group_id): string
	{
		$sql = 'SELECT group_id, group_name
			FROM ' . EXTENSION_GROUPS_TABLE . '
			ORDER BY group_name';
		$result = $this->db->sql_query($sql);

		$options = '';
		while ($row = $this->db->sql_fetchrow($result))
		{
			$group_name = $this->language->is_set('EXT_GROUP_' . $row['group_name']) ? $this->language->lang('EXT_GROUP_' . $row['group_name']) : $row['group_name'];
			$options .= '<option value="' . (int) $row['group_id'] . '"' . ((int) $row['group_id'] === $selected_group_id ? ' selected="selected"' : '') . '>' . $group_name . '</option>';
		}
		$this->db->sql_freeresult($result);

		$options .= '<option value="0"' . ($selected_group_id === 0 ? ' selected="selected"' : '') . '>' . $this->language->lang('NOT_ASSIGNED') . '</option>';

		return $options;
	}

	/**
	 * @return void
	 */
	protected function set_extensions(): void
	{
		// A flat list of every extension the admin left checked, across
		// every group - grouping only matters for how this gets stored
		// below (generate_filter_string() needs it grouped, to label
		// each group in the upload dialog's file-type filter).
		$enabled = $this->request->variable('enabled_extensions', ['']);

		$all_ext = [];
		$sql = "SELECT e.extension, COALESCE(g.group_name, 'NOT_ASSIGNED') AS group_name
			FROM " . EXTENSIONS_TABLE . ' e
			LEFT JOIN ' . EXTENSION_GROUPS_TABLE . ' g ON (e.group_id = g.group_id)';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$all_ext[$row['group_name']][] = $row['extension'];
		}
		$this->db->sql_freeresult($result);

		$extension_list = [];
		foreach ($all_ext as $group_name => $ext_in_group)
		{
			$extension_list[$group_name] = array_values(array_intersect($ext_in_group, $enabled));
		}

		$this->config_text->set('kb_extensions', json_encode($extension_list));
	}


	/** Attachments management functions
	 *
	 * @return void
	 * @access public
	 */
	public function main(): void
	{
		$submit = $this->request->is_set_post('submit');

		$form_key = 'acp_attach';
		add_form_key($form_key);

		if ($submit && !check_form_key($form_key))
		{
			trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}

		if ($submit)
		{
			$delete_files = ($this->request->is_set_post('delete')) ? array_keys($this->request->variable('delete', ['' => 0])) : [];
			if (count($delete_files))
			{
				$attachments_list = $attachments_ids = [];
				$sql = 'SELECT attach_id, physical_filename, thumbnail
					FROM ' . $this->attachments_table . '
					WHERE ' . $this->db->sql_in_set('attach_id', $delete_files);
				$result = $this->db->sql_query($sql);
				while ($attach_row = $this->db->sql_fetchrow($result))
				{
					$attachments_list[] = $attach_row['physical_filename'];
					if ($attach_row['thumbnail'])
					{
						$attachments_list[] = 'thumb_' . $attach_row['physical_filename'];
					}
					$attachments_ids[] = $attach_row['attach_id'];
				}

				foreach ($attachments_list as $attachments)
				{
					unlink($this->upload_dir . $attachments);
				}
				$sql = 'DELETE FROM  ' . $this->attachments_table . '
					WHERE ' . $this->db->sql_in_set('attach_id', $attachments_ids, false, true);
				$this->db->sql_query($sql);
				meta_refresh(2, $this->u_action);
				trigger_error($this->language->lang('FILES_DELETED_SUCCESS') . adm_back_link($this->u_action));
			}
			else
			{
				trigger_error($this->language->lang('NO_FILES_SELECTED') . adm_back_link($this->u_action), E_USER_WARNING);
			}
		}

		$start = $this->request->variable('start', 0);
		// Sort keys
		$sort_days = $this->request->variable('st', 0);
		$sort_key = $this->request->variable('sk', 't');
		$sort_dir = $this->request->variable('sd', 'd');

		// Sorting
		$limit_days = [
			0   => $this->language->lang('ALL_ENTRIES'),
			1   => $this->language->lang('1_DAY'),
			7   => $this->language->lang('7_DAYS'),
			14  => $this->language->lang('2_WEEKS'),
			30  => $this->language->lang('1_MONTH'),
			90  => $this->language->lang('3_MONTHS'),
			180 => $this->language->lang('6_MONTHS'),
			365 => $this->language->lang('1_YEAR'),
		];
		$sort_by_text = [
			'f' => $this->language->lang('FILENAME'),
			't' => $this->language->lang('FILEDATE'),
			's' => $this->language->lang('FILESIZE'),
			'x' => $this->language->lang('EXTENSION'),
			'u' => $this->language->lang('AUTHOR'),
		];
		$sort_by_sql = [
			'f' => 'a.real_filename',
			't' => 'a.filetime',
			's' => 'a.filesize',
			'x' => 'a.extension',
			'u' => 'u.username',
		];

		$s_limit_days = $s_sort_key = $s_sort_dir = $u_sort_param = '';
		gen_sort_selects($limit_days, $sort_by_text, $sort_days, $sort_key, $sort_dir, $s_limit_days, $s_sort_key, $s_sort_dir, $u_sort_param);

		$min_filetime = ($sort_days) ? (time() - ($sort_days * 86400)) : '';
		$limit_filetime = ($min_filetime) ? ' AND a.filetime >= ' . $min_filetime : '';
		$start = ($sort_days && $this->request->is_set_post('sort')) ? 0 : $start;

		$attachments_per_page = (int) $this->config['topics_per_page'];

		$stats = $this->get_kb_attachment_stats($limit_filetime);
		$num_files = $stats['num_files'];
		$total_size = $stats['upload_dir_size'];

		// If the user is trying to reach the second half of the attachments list, fetch it starting from the end
		$store_reverse = false;
		$sql_limit = $attachments_per_page;

		if ($start > $num_files / 2)
		{
			$store_reverse = true;

			// Select the sort order. Add time sort anchor for non-time sorting cases
			$sql_sort_anchor = ($sort_key != 't') ? ', a.filetime ' . (($sort_dir == 'd') ? 'ASC' : 'DESC') : '';
			$sql_sort_order = $sort_by_sql[$sort_key] . ' ' . (($sort_dir == 'd') ? 'ASC' : 'DESC') . $sql_sort_anchor;
			$sql_limit = $this->pagination->reverse_limit($start, $sql_limit, $num_files);
			$sql_start = $this->pagination->reverse_start($start, $sql_limit, $num_files);
		}
		else
		{
			// Select the sort order. Add time sort anchor for non-time sorting cases
			$sql_sort_anchor = ($sort_key != 't') ? ', a.filetime ' . (($sort_dir == 'd') ? 'DESC' : 'ASC') : '';
			$sql_sort_order = $sort_by_sql[$sort_key] . ' ' . (($sort_dir == 'd') ? 'DESC' : 'ASC') . $sql_sort_anchor;
			$sql_start = $start;
		}

		$attachments_list = [];

		$sql = 'SELECT a.*, u.username, u.user_colour, t.article_title
			FROM ' . $this->attachments_table . ' a
			LEFT JOIN ' . USERS_TABLE . ' u ON (u.user_id = a.poster_id)
			LEFT JOIN ' . $this->articles_table . ' t ON (a.article_id = t.article_id)
			WHERE a.is_orphan = 0 ' . $limit_filetime . '
			ORDER BY ' . $sql_sort_order;

		$result = $this->db->sql_query_limit($sql, $sql_limit, $sql_start);

		$i = ($store_reverse) ? $sql_limit - 1 : 0;

		// Store increment value in a variable to save some conditional calls
		$i_increment = ($store_reverse) ? -1 : 1;
		while ($attach_row = $this->db->sql_fetchrow($result))
		{
			$attachments_list[$i] = $attach_row;
			$i = $i + $i_increment;
		}
		$this->db->sql_freeresult($result);

		$base_url = $this->u_action . '&amp;' . $u_sort_param;

		for ($i = 0, $end = count($attachments_list); $i < $end; $i++)
		{
			$row = $attachments_list[$i];
			$img_src = ($this->kb->check_is_img($row['extension'])) ? '<span class="kb_preview"><img alt="" src="' . $this->helper->route('phpbbmodders_knowledgebase_kb_file', ['id' => $row['attach_id']]) . '"></span>' : '';
			$this->template->assign_block_vars('attachments', [
					'REAL_FILENAME'     => utf8_basename($row['real_filename']),
					'FILETIME'          => $this->user->format_date($row['filetime']),
					'ATTACHMENT_POSTER' => get_username_string('full', $row['poster_id'], $row['username'], $row['user_colour']),
					'U_FILE'            => $this->helper->route('phpbbmodders_knowledgebase_kb_file', ['id' => $row['attach_id']]),
					'ATTACH_ID'         => $row['attach_id'],
					'S_IS_ORPHAN'       => $row['is_orphan'],
					'IMG_SRC'           => $img_src,
					'U_ARTICLE'         => $this->helper->route('phpbbmodders_knowledgebase_article', ['k' => $row['article_id']]),
					'ARTICLE_TITLE'     => $row['article_title'],
					'FILESIZE'          => get_formatted_filesize($row['filesize']),
				]
			);
		}

		$this->pagination->generate_template_pagination($base_url, 'pagination', 'start', $num_files, $attachments_per_page, $start);

		$this->template->assign_vars([
				'L_TITLE'         => $this->language->lang('ATTACHMENTS'),
				'L_TITLE_EXPLAIN' => $this->language->lang('ATTACHMENTS_EXPLAIN'),
				'S_ATTACHMENTS'   => true,
				'TOTAL_FILES'     => $num_files,
				'TOTAL_SIZE'      => get_formatted_filesize($total_size),
				'S_LIMIT_DAYS'    => $s_limit_days,
				'S_SORT_KEY'      => $s_sort_key,
				'S_SORT_DIR'      => $s_sort_dir,
				'S_ACTION'        => $this->u_action,
			]
		);
	}

	/**
	 * Get attachment file count and size of upload directory
	 *
	 * @param string $limit Additional limit for WHERE clause to filter stats by.
	 * @return array Returns array with stats: num_files and upload_dir_size
	 */
	protected function get_kb_attachment_stats(string $limit = ''): array
	{
		$sql = 'SELECT COUNT(a.attach_id) AS num_files, SUM(a.filesize) AS upload_dir_size
			FROM ' . $this->attachments_table . ' a
			WHERE a.is_orphan = 0 ' . $limit;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return [
			'num_files'       => (int) $row['num_files'],
			'upload_dir_size' => (float) $row['upload_dir_size'],
		];
	}

	/**
	 * @return void
	 * @access public
	 */
	public function orphan(): void
	{
		add_form_key('kb_acp_orphan');
		$submit = $this->request->is_set_post('submit');

		if ($submit)
		{
			$this->require_form_key('kb_acp_orphan');
			$delete_files = ($this->request->is_set_post('delete')) ? array_keys($this->request->variable('delete', ['' => 0])) : [];
			$add_files = ($this->request->is_set_post('add')) ? array_keys($this->request->variable('add', ['' => 0])) : [];
			$post_ids = $this->request->variable('post_id', ['' => 0]);

			if (count($delete_files))
			{
				$attachments_list = $attachments_ids = [];

				$sql = 'SELECT attach_id, physical_filename, real_filename, thumbnail
					FROM ' . $this->attachments_table . '
					WHERE ' . $this->db->sql_in_set('attach_id', $delete_files);
				$result = $this->db->sql_query($sql);
				while ($attach_row = $this->db->sql_fetchrow($result))
				{
					$attachments_list[] = $attach_row['physical_filename'];
					if ($attach_row['thumbnail'])
					{
						$attachments_list[] = 'thumb_' . $attach_row['physical_filename'];
					}
					$attachments_ids[] = $attach_row['attach_id'];
					$delete_files[$attach_row['attach_id']] = $attach_row['real_filename'];
				}

				foreach ($attachments_list as $attachments)
				{
					unlink($this->upload_dir . $attachments);
				}
				$sql = 'DELETE FROM  ' . $this->attachments_table . '
					WHERE ' . $this->db->sql_in_set('attach_id', $attachments_ids, false, true);
				$this->db->sql_query($sql);
				meta_refresh(2, $this->u_action);
				trigger_error($this->language->lang('FILES_DELETED_SUCCESS') . adm_back_link($this->u_action));
			}

			$upload_list = [];
			foreach ($add_files as $attach_id)
			{
				if (!isset($delete_files[$attach_id]) && !empty($post_ids[$attach_id]))
				{
					$upload_list[$attach_id] = $post_ids[$attach_id];
				}
			}
			unset($add_files);

			if (count($upload_list))
			{
				$this->template->assign_var('S_UPLOADING_FILES', true);
				$sql = 'SELECT article_id
					FROM ' . $this->articles_table . '
					WHERE ' . $this->db->sql_in_set('article_id', $upload_list);
				$result = $this->db->sql_query($sql);

				$post_info = [];
				while ($row = $this->db->sql_fetchrow($result))
				{
					$post_info[$row['article_id']] = $row;
				}
				$this->db->sql_freeresult($result);

				// Select those attachments we want to change...
				$sql = 'SELECT *
					FROM ' . $this->attachments_table . '
					WHERE ' . $this->db->sql_in_set('attach_id', array_keys($upload_list)) . '
						AND is_orphan = 1';
				$result = $this->db->sql_query($sql);

				while ($row = $this->db->sql_fetchrow($result))
				{
					$post_row = $post_info[$upload_list[$row['attach_id']]] ?? ['article_id' => 0];
					$mess = ($post_row['article_id']) ? sprintf($this->language->lang('POST_ROW_ARTICLE_INFO'), $post_row['article_id']) : '';
					$this->template->assign_block_vars('upload', [
						'FILE_INFO' => sprintf($this->language->lang('UPLOADING_FILE_TO_ARTICLE'), $row['real_filename']) . $mess,
						'S_DENIED'  => !$post_row['article_id'],
						'DENIED'    => $this->language->lang('UPLOAD_DENIED_ARTICLE'),
					]);

					if (!$post_row['article_id'])
					{
						continue;
					}

					// Adjust attachment entry
					$sql_ary = [
						'is_orphan'  => 0,
						'article_id' => $post_row['article_id'],
					];

					$sql = 'UPDATE ' . $this->attachments_table . '
						SET ' . $this->db->sql_build_array('UPDATE', $sql_ary) . '
						WHERE attach_id = ' . (int) $row['attach_id'];
					$this->db->sql_query($sql);
				}

				$this->db->sql_freeresult($result);
			}
		}
		// Just get the files with is_orphan set and older than 3 hours
		$sql = 'SELECT attach_id, real_filename, physical_filename, filesize, filetime, extension
			FROM ' . $this->attachments_table . '
			WHERE is_orphan = 1
				AND filetime < ' . (time() - 3 * 60 * 60) . '
			ORDER BY filetime DESC';
		$result = $this->db->sql_query($sql);

		while ($row = $this->db->sql_fetchrow($result))
		{
			$img_src = ($this->kb->check_is_img($row['extension'])) ? '<span class="kb_preview"><img alt="" src="' . $this->helper->route('phpbbmodders_knowledgebase_kb_file', ['id' => $row['attach_id']]) . '"></span>' : '';

			$this->template->assign_block_vars('orphan', [
					'FILESIZE'          => get_formatted_filesize($row['filesize']),
					'FILETIME'          => $this->user->format_date($row['filetime']),
					'REAL_FILENAME'     => utf8_basename($row['real_filename']),
					'PHYSICAL_FILENAME' => utf8_basename($row['physical_filename']),
					'ATTACH_ID'         => $row['attach_id'],
					'IMG_SRC'           => $img_src,
					'POST_IDS'          => (!empty($post_ids[$row['attach_id']])) ? $post_ids[$row['attach_id']] : '',
					'U_FILE'            => $this->helper->route('phpbbmodders_knowledgebase_kb_file', ['id' => $row['attach_id']]),
				]
			);
		}
		$this->db->sql_freeresult($result);

		$this->template->assign_vars([
				'S_ORPHAN'        => true,
				'L_TITLE'         => $this->language->lang('ACP_ORPHAN_ATTACHMENTS'),
				'L_TITLE_EXPLAIN' => $this->language->lang('ORPHAN_EXPLAIN'),
				'S_ACTION'        => $this->u_action,
			]
		);
	}

	/**
	 * @return void
	 * @access public
	 */
	public function extra_files(): void
	{
		$submit = $this->validate_batch_request('kb_acp_extra_files');

		$batch_size = 500;
		$list = '';
		$files = $bd_files = $delete_list = $unsuccess = [];
		ignore_user_abort(true);
		set_time_limit(0);
		$files_list = $this->cache->get('_kb_prune_attachments'); // Try to get data from cache

		if ($submit)
		{
			if (!$files_list)
			{
				$this->scan($this->upload_dir, $files);

				$sql = 'SELECT attach_id, physical_filename
					FROM ' . $this->attachments_table;
				$result = $this->db->sql_query($sql);
				while ($data = $this->db->sql_fetchrow($result))
				{
					$bd_files[] = $this->upload_dir . $data['physical_filename'];
					$bd_files[] = $this->upload_dir . 'thumb_' . $data['physical_filename'];
				}
				$this->db->sql_freeresult($result);
				$files = array_diff($files, $bd_files);
				$files = array_unique($files);
				array_map('trim', $files);
				sort($files);
				$this->cache->put('_kb_prune_attachments', $files);
			}
			else
			{
				$files = $files_list;
			}

			$count = 0;
			foreach ($files as $del_file)
			{
				if (file_exists($del_file) && !is_dir($del_file))
				{
					if (unlink($del_file))
					{
						$delete_list[] = $del_file;
					}
					else
					{
						$unsuccess[] = $del_file;
					}

					$files = array_diff($files, [$del_file]);

					sort($files);
					$count++;
				}
				if ($count > ($batch_size - 1))
				{
					$this->cache->destroy('_kb_prune_attachments');
					$this->cache->put('_kb_prune_attachments', $files);
					break;
				}
			}

			if (count($delete_list))
			{
				$list .= implode('<br>', $delete_list);
				$exit = false;
			}
			else
			{
				$list = (count($unsuccess)) ? '' : $this->language->lang('PRUNE_ATTACHMENTS_FINISHED');
				$exit = true;
			}

			if (count($unsuccess))
			{
				$list .= $this->language->lang('PRUNE_ATTACHMENTS_FAIL') . '<br>' . implode('<br>', $unsuccess);
			}

			if ($exit)
			{
				$this->cache->destroy('_kb_prune_attachments');
				if ((count($unsuccess)))
				{
					trigger_error($list, E_USER_WARNING);
				}
				else
				{
					trigger_error($list);
				}
			}
			else
			{
				meta_refresh(10, $this->u_action . '&amp;submit=1&amp;continue=1&amp;hash=' . generate_link_hash('kb_acp_extra_files'));
				trigger_error($this->language->lang('PRUNE_ATTACHMENTS_PROGRESS') . '<br>' . $list);
			}
		}

		$this->template->assign_vars([
				'S_PRUNE_ATTACHMENTS' => true,
				'L_TITLE'             => $this->language->lang('ACP_LIBRARY_ATTACHMENTS_EXTRA_FILES'),
				'L_TITLE_EXPLAIN'     => $this->language->lang('PRUNE_ATTACHMENTS_EXPLAIN'),
				'S_ACTION'            => $this->u_action,
			]
		);
	}

	/**
	 * @param $path
	 * @param $res
	 * @return array
	 * @access public
	 */
	public function scan($path, &$res): array
	{
		$mass = scandir($path);
		for ($i = 0; $i <= count($mass) - 1; $i++)
		{
			if ($mass[$i] != '..' && $mass[$i] != '.' && $mass[$i] != 'index.htm' && $mass[$i] != '.htaccess' && $mass[$i] != 'plupload')
			{
				$res[] = $path . $mass[$i];
			}
			if (!str_contains($mass[$i], '.') && is_dir($path . $mass[$i]))
			{
				$this->scan($path . $mass[$i], $res);
			}
		}
		return $res;
	}

	/**
	 * @return void
	 * @access public
	 */
	public function lost_files(): void
	{
		$submit = $this->validate_batch_request('kb_acp_lost_files');
		$batch_size = 500;
		// By id and not by offset: rows are deleted on the way, so an offset
		// would skip some of those that are left
		$last_id = $this->request->variable('last_id', 0);

		if ($submit)
		{
			// Get the batch
			$sql = 'SELECT attach_id, physical_filename
				FROM ' . $this->attachments_table . '
				WHERE attach_id > ' . (int) $last_id . '
				ORDER BY attach_id ASC';
			$result = $this->db->sql_query_limit($sql, $batch_size);
			$batch = $this->db->sql_fetchrowset($result);
			$this->db->sql_freeresult($result);

			if (empty($batch))
			{
				// Nothing to do
				trigger_error('RESYNC_ATTACHMENTS_FINISHED');
			}

			$delete_ids = [];

			foreach ($batch as $row)
			{
				// Does the file still exists?
				$path = $this->upload_dir . $row['physical_filename'];

				if (file_exists($path))
				{
					// Yes, next please!
					continue;
				}

				$delete_ids[] = $row['attach_id'];
			}

			// Run all the queries
			if (!empty($delete_ids))
			{
				$this->db->sql_query('DELETE FROM ' . $this->attachments_table . ' WHERE ' . $this->db->sql_in_set('attach_id', $delete_ids));
			}

			// Next step
			meta_refresh(2, $this->u_action . '&amp;last_id=' . (int) end($batch)['attach_id'] . '&amp;submit=1&amp;continue=1&amp;hash=' . generate_link_hash('kb_acp_lost_files'));
			trigger_error($this->language->lang('RESYNC_ATTACHMENTS_PROGRESS'));
		}

		$this->template->assign_vars([
				'S_PRUNE_ATTACHMENTS' => true,
				'L_TITLE'             => $this->language->lang('ACP_LIBRARY_ATTACHMENTS_LOST_FILES'),
				'L_TITLE_EXPLAIN'     => $this->language->lang('ACP_LIBRARY_ATTACHMENTS_LOST_FILES_EXPLAIN'),
				'S_ACTION'            => $this->u_action,
			]
		);
	}
	/**
	 * END - Attachments management functions
	 */

	/**
	 * @param int $status
	 * @return string
	 */
	protected function get_status_icon(int $status): string
	{
		return match ($status)
		{
			functions_kb::STATUS_ACTIVE => '<i class="' . icon::classes('thumbs-o-up', 'acp-icon-settings') . '" title="' . $this->language->lang('KB_STATUS_ACTIVE') . '"></i>',
			functions_kb::STATUS_REVIEWED => '<i class="' . icon::classes('eye', 'acp-icon-resync') . '" title="' . $this->language->lang('KB_STATUS_REVIEWED') . '"></i>',
			functions_kb::STATUS_INACTIVE => '<i class="' . icon::classes('eye-slash', 'acp-icon-resync') . '" title="' . $this->language->lang('KB_STATUS_INACTIVE') . '"></i>',
			default => '<i class="' . icon::classes('exclamation-triangle', 'acp-icon-resync') . '" aria-hidden="true" title="' . $this->language->lang('KB_STATUS_NEW') . '"></i>',
		};
	}

	/**
	 * Article management functions
	 *
	 * @return void
	 */
	public function show_articles(): void
	{
		$per_page = $this->config['kb_articles_per_page'];

		// Sort keys
		$sort_days = $this->request->variable('st', 0);
		$sort_key = $this->request->variable('sk', 'd');
		$sort_dir = $this->request->variable('sd', 'd');
		$start = $this->request->variable('start', 0);
		$cat_id = $this->request->variable('cat_id', 0);

		// Sorting
		$limit_days = [];
		$sort_by_text = [
			'u' => $this->language->lang('SORT_ARTICLE_TITLE'),
			'd' => $this->language->lang('SORT_DATE'),
			'c' => $this->language->lang('CATEGORY'),
			'e' => $this->language->lang('EDIT_DATE'),
		];
		// display_order is a per-category 1..N sequence - sorting/reordering
		// by it only means anything once the list is scoped to one category,
		// so this choice (and the up/down controls it enables below) only
		// appear once a category filter is actually selected.
		if ($cat_id)
		{
			$sort_by_text['p'] = $this->language->lang('KB_SORT_POSITION');
		}
		$sort_by_sql = [
			'u' => 'article_title',
			'd' => 'article_date',
			'c' => 'article_category_id',
			'e' => 'edit_date',
			'p' => 'display_order',
		];

		$s_limit_days = $s_sort_key = $s_sort_dir = $u_sort_param = '';
		$keywords_param = '';
		gen_sort_selects($limit_days, $sort_by_text, $sort_days, $sort_key, $sort_dir, $s_limit_days, $s_sort_key, $s_sort_dir, $u_sort_param);
		// Sorting
		$sql_sort = (($sort_dir == 'd') ? 'DESC' : 'ASC');
		$order_by = $sort_by_sql[$sort_key] ?? $sort_by_sql['d'];
		$s_can_reorder = $cat_id && $sort_key === 'p';
		$cat_param = $cat_id ? '&amp;cat_id=' . $cat_id : '';

		$sql_where = $cat_id ? ' WHERE article_category_id = ' . $cat_id : '';

		$sql = 'SELECT COUNT(article_id) as article_count
			FROM ' . $this->articles_table . $sql_where;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$article_count = $row['article_count'];
		$this->db->sql_freeresult($result);

		if (empty($per_page))
		{
			$per_page = 10;
		}
		$sql = 'SELECT *
			FROM ' . $this->articles_table . $sql_where . '
			ORDER BY ' . $order_by . ' ' . $sql_sort;
		$result = $this->db->sql_query_limit($sql, $per_page, $start);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		$author_colours = $this->kb->get_author_colours_bulk($rows);

		foreach ($rows as $row)
		{
			$category_data = $this->kb->get_cat_info($row['article_category_id']);
			$this->template->assign_block_vars('articles', [
					'ID'               => $row['article_id'],
					'ARTICLE_TITLE'    => $row['article_title'] . ($row['is_redirect'] ? ' ' . $this->language->lang('KB_REDIRECT_LABEL') : ''),
					'ARTICLE_APPROVED' => $this->get_status_icon((int) $row['status']),
					'CATEGORY_ID'      => $row['article_category_id'],
					'CATEGORY'         => $category_data['category_name'] ?? $this->language->lang('CAT_NO_EXISTS'),
					'U_CATEGORY'       => append_sid("index.{$this->php_ext}", 'i=-phpbbmodders-knowledgebase-acp-manage_module&amp;mode=settings&amp;parent_id=' . $row['article_category_id']),
					'U_ARTICLE'        => $this->helper->route('phpbbmodders_knowledgebase_article', ['k' => $row['article_id']]),
					'U_ARTICLE_EDIT'   => $this->helper->route('phpbbmodders_knowledgebase_posting', ['mode' => 'edit', 'id' => $row['article_category_id'], 'k' => $row['article_id']]),
					'AUTHOR'           => $this->kb->get_author_display($row, $author_colours),
					'TIME'             => $this->user->format_date($row['article_date']),
					'EDIT_TIME'        => ($row['edit_date']) ? $this->user->format_date($row['edit_date']) : 0,
					'U_MOVE'           => $this->u_action . '&amp;action=move&amp;aid=' . $row['article_id'],
					'U_DELETE'         => $this->u_action . '&amp;action=delete&amp;aid=' . $row['article_id'],
					'S_CAN_REORDER'    => $s_can_reorder,
					'U_MOVE_UP'        => $s_can_reorder ? ($this->u_action . '&amp;action=reorder&amp;aid=' . $row['article_id'] . '&amp;direction=up' . $cat_param . '&amp;sk=p&amp;sd=' . $sort_dir . '&amp;start=' . $start . '&amp;hash=' . generate_link_hash('kb_reorder_article')) : '',
					'U_MOVE_DOWN'      => $s_can_reorder ? ($this->u_action . '&amp;action=reorder&amp;aid=' . $row['article_id'] . '&amp;direction=down' . $cat_param . '&amp;sk=p&amp;sd=' . $sort_dir . '&amp;start=' . $start . '&amp;hash=' . generate_link_hash('kb_reorder_article')) : '',
				]
			);
		}

		$pagination_url = $this->u_action . '&amp;' . $u_sort_param . '&amp;' . $keywords_param . $cat_param;
		if ($article_count)
		{
			$this->pagination->generate_template_pagination($pagination_url, 'pagination', 'start', $article_count, $per_page, $start);
		}

		$this->template->assign_vars([
				'S_SORT_KEY'                => $s_sort_key,
				'S_SORT_DIR'                => $s_sort_dir,
				'S_ARTICLES'                => true,
				'S_ACTION'                  => $this->u_action . '&amp;' . $u_sort_param . $keywords_param . '&amp;start=' . $start . $cat_param,
				'S_CATEGORY_FILTER_ACTION'  => $this->u_action,
				'S_CATEGORY_FILTER_OPTIONS' => '<option value="0"' . (!$cat_id ? ' selected="selected"' : '') . '>' . $this->language->lang('ALL_CATS') . '</option>' . $this->kb->make_category_select($cat_id, [], true),
				'S_CATEGORY_FILTERED'       => (bool) $cat_id,
				'TOTAL_ITEMS'               => $this->language->lang('TOTAL_ITEMS', (int) $article_count),
				'PAGE_NUMBER'               => $this->pagination->on_page($article_count, $per_page, $start),
			]
		);
	}

	/**
	 * Swaps an article's position with its neighbour within its own
	 * category - only reachable from show_articles() when the list is
	 * both scoped to one category and sorted by position, since
	 * display_order is meaningless compared across categories.
	 *
	 * @return void
	 */
	public function reorder_article(): void
	{
		$article_id = $this->request->variable('aid', 0);
		$cat_id = $this->request->variable('cat_id', 0);
		$direction = $this->request->variable('direction', '');
		$sort_dir = $this->request->variable('sd', 'd');
		$start = $this->request->variable('start', 0);

		if (!$article_id || !$cat_id || !in_array($direction, ['up', 'down'], true)
			|| !check_link_hash($this->request->variable('hash', ''), 'kb_reorder_article'))
		{
			trigger_error('FORM_INVALID', E_USER_WARNING);
		}

		$this->kb->move_article_by($article_id, $cat_id, $direction);

		redirect($this->u_action . '&amp;cat_id=' . $cat_id . '&amp;sk=p&amp;sd=' . $sort_dir . '&amp;start=' . $start);
	}

	/**
	 * @return void
	 */
	public function move_article(): void
	{
		$article_id = $this->request->variable('aid', 0);
		$submit = $this->request->is_set_post('submit');

		// move to
		$to_id = $this->request->variable('to_id', 0);
		// move from
		$info = $this->kb->get_kb_article_info($article_id);

		add_form_key('kb_acp_articles');
		if ($submit)
		{
			$this->require_form_key('kb_acp_articles');
			if ($to_id === (int) $info['article_category_id'] || !$this->kb->get_cat_info($to_id))
			{
				trigger_error($this->language->lang('NO_DESTINATION_CATEGORY') . adm_back_link($this->u_action . '&amp;action=move&amp;aid=' . $article_id), E_USER_WARNING);
			}
			$this->kb->kb_move_article($article_id, $info['article_title'], $info['article_category_id'], $to_id, $info['display_order']);
			meta_refresh(2, $this->u_action);
			trigger_error($this->language->lang('ARTICLE_MOVED'));
		}

		$this->template->assign_vars([
				'S_MOVE_ART'              => true,
				'S_MOVE_CATEGORY_OPTIONS' => $this->kb->make_category_select(0, [(int) $info['article_category_id']], false),
				'S_ACTION'                => $this->u_action . '&amp;action=move&amp;aid=' . $article_id,
			]
		);
	}

	/**
	 * @return void
	 */
	public function delete_article(): void
	{
		$article_id = $this->request->variable('aid', 0);
		$article = $this->kb->get_kb_article_info($article_id);

		if (confirm_box(true))
		{
			$this->kb->kb_delete_article($article_id, $article['article_title']);
			$this->notification_manager->delete_notifications('phpbbmodders.knowledgebase.notification.type.need_approval', $article_id);

			// Select which method we'll use to obtain the post_id or topic_id information
			try
			{
				$kb_search = $this->search_factory->get_active();
				// remove index
				$author_ids[] = $article['author_id'];
				$article_ids[] = $article_id;
				$kb_search->index_remove($article_ids, $author_ids);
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

			meta_refresh(2, $this->u_action);
			trigger_error($this->language->lang('ARTICLE_DELETED'));
		}
		else
		{
			$s_hidden_fields = build_hidden_fields([
				'aid'    => $article_id,
				'action' => 'delete',
			]);

			confirm_box(false, $this->language->lang('CONFIRM_DELETE_ARTICLE'), $s_hidden_fields);
		}
	}
	/**
	 * END - Article management functions
	 */


	/**
	 * Custom fields management functions
	 */

	/**
	 * @return void
	 */
	public function show_fields(): void
	{
		add_form_key('kb_acp_fields');
		foreach ($this->kb->get_all_fields() as $field)
		{
			$this->template->assign_block_vars('fields', [
				'FIELD_ID'        => $field['field_id'],
				'FIELD_NAME'      => $field['field_name'],
				'FIELD_KEY'       => $field['field_key'],
				'FIELD_TYPE_NAME' => $this->field_factory->get($field['field_type'])->get_type_name(),
				'S_ENABLED'       => (bool) $field['enabled'],
				'S_REQUIRED'      => (bool) $field['field_required'],
				'U_TOGGLE_REQUIRED' => $this->u_action . '&amp;action=toggle_required&amp;field_id=' . $field['field_id'] . '&amp;hash=' . generate_link_hash('kb_field_required_' . $field['field_id']),
				'U_DELETE'        => $this->u_action . '&amp;action=delete_field&amp;field_id=' . $field['field_id'],
				'U_TOGGLE'        => $this->u_action . '&amp;action=toggle_field&amp;field_id=' . $field['field_id'] . '&amp;hash=' . generate_link_hash('kb_field_toggle_' . $field['field_id']),
				'U_EDIT_VALUES'   => $this->u_action . '&amp;action=edit_values&amp;field_id=' . $field['field_id'],
			]);
		}

		$type_options = '';
		foreach ($this->field_factory->get_all() as $class => $name)
		{
			$type_options .= '<option value="' . htmlspecialchars($class) . '">' . htmlspecialchars($name) . '</option>';
		}

		$this->template->assign_vars([
			'S_FIELDS'      => true,
			'TYPE_OPTIONS'  => $type_options,
			'U_ACTION'      => $this->u_action . '&amp;action=add_field',
			'L_TITLE'       => $this->language->lang('ACP_LIBRARY_FIELDS'),
		]);
	}

	/**
	 * @return void
	 */
	public function add_field(): void
	{
		if (!$this->request->is_set_post('submit'))
		{
			$this->show_fields();
			return;
		}

		$this->require_form_key('kb_acp_fields');
		$field_key = $this->request->variable('field_key', '');
		$field_name = utf8_normalize_nfc($this->request->variable('field_name', '', true));
		$field_type = $this->request->variable('field_type', '');

		if (!preg_match('/^[a-z0-9_]+$/', $field_key) || $field_name === '' || !array_key_exists($field_type, $this->field_factory->get_all()))
		{
			trigger_error($this->language->lang('KB_FIELD_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}

		$sql = 'SELECT field_id FROM ' . $this->kb->get_fields_table() . ' WHERE field_key = \'' . $this->db->sql_escape($field_key) . '\'';
		$result = $this->db->sql_query($sql);
		$exists = $this->db->sql_fetchfield('field_id');
		$this->db->sql_freeresult($result);

		if ($exists)
		{
			trigger_error($this->language->lang('KB_FIELD_KEY_TAKEN') . adm_back_link($this->u_action), E_USER_WARNING);
		}

		$sql = 'INSERT INTO ' . $this->kb->get_fields_table() . ' ' . $this->db->sql_build_array('INSERT', [
			'field_key'  => $field_key,
			'field_name' => $field_name,
			'field_type' => $field_type,
			'enabled'    => 1,
			'field_required' => $this->request->variable('field_required', 0) ? 1 : 0,
		]);
		$this->db->sql_query($sql);

		meta_refresh(2, $this->u_action);
		trigger_error($this->language->lang('KB_FIELD_ADDED') . adm_back_link($this->u_action));
	}

	/**
	 * @param int $field_id
	 * @return void
	 */
	public function toggle_field(int $field_id): void
	{
		if (!check_link_hash($this->request->variable('hash', ''), 'kb_field_toggle_' . $field_id))
		{
			trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}
		$field = $this->kb->get_field($field_id);
		if (!$field)
		{
			trigger_error($this->language->lang('KB_FIELD_NOT_FOUND'), E_USER_WARNING);
		}

		$sql = 'UPDATE ' . $this->kb->get_fields_table() . ' SET enabled = ' . ($field['enabled'] ? 0 : 1) . ' WHERE field_id = ' . $field_id;
		$this->db->sql_query($sql);

		meta_refresh(2, $this->u_action);
		trigger_error($this->language->lang('KB_FIELD_UPDATED') . adm_back_link($this->u_action));
	}

	/**
	 * Delete a custom field after confirmation: the field, all its values and
	 * every article's assignment of those values. The articles stay.
	 *
	 * @param int $field_id
	 * @return void
	 */
	public function delete_field(int $field_id): void
	{
		$field = $this->kb->get_field($field_id);
		if (!$field)
		{
			trigger_error($this->language->lang('KB_FIELD_NOT_FOUND') . adm_back_link($this->u_action), E_USER_WARNING);
		}

		if (confirm_box(true))
		{
			$values = $this->kb->get_field_values_table();
			$this->db->sql_transaction('begin');
			$this->db->sql_query('DELETE FROM ' . $this->kb->get_article_field_values_table() . '
				WHERE value_id IN (SELECT value_id FROM ' . $values . ' WHERE field_id = ' . $field_id . ')');
			$this->db->sql_query('DELETE FROM ' . $values . ' WHERE field_id = ' . $field_id);
			$this->db->sql_query('DELETE FROM ' . $this->kb->get_fields_table() . ' WHERE field_id = ' . $field_id);
			$this->db->sql_transaction('commit');

			$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_KB_FIELD_DELETE', time(), [$field['field_name']]);

			meta_refresh(2, $this->u_action);
			trigger_error($this->language->lang('KB_FIELD_DELETED') . adm_back_link($this->u_action));
		}

		$sql = 'SELECT COUNT(value_id) AS value_count
			FROM ' . $this->kb->get_field_values_table() . '
			WHERE field_id = ' . $field_id;
		$result = $this->db->sql_query($sql);
		$value_count = (int) $this->db->sql_fetchfield('value_count');
		$this->db->sql_freeresult($result);

		$sql = 'SELECT COUNT(DISTINCT a.article_id) AS article_count
			FROM ' . $this->kb->get_article_field_values_table() . ' a, ' . $this->kb->get_field_values_table() . ' v
			WHERE a.value_id = v.value_id
				AND v.field_id = ' . $field_id;
		$result = $this->db->sql_query($sql);
		$article_count = (int) $this->db->sql_fetchfield('article_count');
		$this->db->sql_freeresult($result);

		confirm_box(false, $this->language->lang('KB_FIELD_DELETE_CONFIRM', $field['field_name'], $value_count, $article_count), build_hidden_fields([
			'action'   => 'delete_field',
			'field_id' => $field_id,
		]));
	}

	/**
	 * Switch a custom field between required and optional.
	 *
	 * @param int $field_id
	 * @return void
	 */
	public function toggle_required_field(int $field_id): void
	{
		if (!check_link_hash($this->request->variable('hash', ''), 'kb_field_required_' . $field_id))
		{
			trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}
		$field = $this->kb->get_field($field_id);
		if (!$field)
		{
			trigger_error($this->language->lang('KB_FIELD_NOT_FOUND'), E_USER_WARNING);
		}

		$sql = 'UPDATE ' . $this->kb->get_fields_table() . ' SET field_required = ' . ($field['field_required'] ? 0 : 1) . ' WHERE field_id = ' . $field_id;
		$this->db->sql_query($sql);

		meta_refresh(2, $this->u_action);
		trigger_error($this->language->lang('KB_FIELD_UPDATED') . adm_back_link($this->u_action));
	}

	/**
	 * @param int $field_id
	 * @return void
	 */
	public function edit_field_values(int $field_id): void
	{
		add_form_key('kb_acp_fields');
		if ($this->request->is_set_post('submit'))
		{
			$this->require_form_key('kb_acp_fields');
		}
		$field = $this->kb->get_field($field_id);
		if (!$field)
		{
			trigger_error($this->language->lang('KB_FIELD_NOT_FOUND'), E_USER_WARNING);
		}

		if ($this->request->is_set_post('submit'))
		{
			$enabled = $this->request->variable('value_enabled', [0 => 0]);
			$delete = $this->request->variable('value_delete', [0 => 0]);
			$new_value_label = utf8_normalize_nfc($this->request->variable('new_value_label', '', true));

			foreach ($this->kb->get_field_values($field_id) as $value)
			{
				$value_id = (int) $value['value_id'];

				if (!empty($delete[$value_id]))
				{
					$sql = 'DELETE FROM ' . $this->kb->get_field_values_table() . ' WHERE value_id = ' . $value_id;
					$this->db->sql_query($sql);

					$sql = 'DELETE FROM ' . $this->kb->get_article_field_values_table() . ' WHERE value_id = ' . $value_id;
					$this->db->sql_query($sql);

					continue;
				}

				$sql = 'UPDATE ' . $this->kb->get_field_values_table() . '
					SET enabled = ' . (!empty($enabled[$value_id]) ? 1 : 0) . '
					WHERE value_id = ' . $value_id;
				$this->db->sql_query($sql);
			}

			if ($new_value_label !== '')
			{
				$sql = 'SELECT MAX(display_order) AS max_order FROM ' . $this->kb->get_field_values_table() . ' WHERE field_id = ' . $field_id;
				$result = $this->db->sql_query($sql);
				$max_order = (int) $this->db->sql_fetchfield('max_order');
				$this->db->sql_freeresult($result);

				$sql = 'INSERT INTO ' . $this->kb->get_field_values_table() . ' ' . $this->db->sql_build_array('INSERT', [
					'field_id'      => $field_id,
					'value_label'   => $new_value_label,
					'enabled'       => 1,
					'display_order' => $max_order + 1,
				]);
				$this->db->sql_query($sql);
			}

			meta_refresh(2, $this->u_action . '&amp;action=edit_values&amp;field_id=' . $field_id);
			trigger_error($this->language->lang('KB_FIELD_UPDATED') . adm_back_link($this->u_action));
		}

		$this->template->assign_vars([
			'S_FIELD_VALUES' => true,
			'FIELD_NAME'     => $field['field_name'],
			'VALUE_EDITOR'   => $this->field_factory->get($field['field_type'])->render_value_editor($field, $this->kb->get_field_values($field_id)),
			'U_ACTION'       => $this->u_action . '&amp;action=edit_values&amp;field_id=' . $field_id,
			'L_TITLE'        => $this->language->lang('ACP_LIBRARY_FIELDS'),
		]);
	}

	/**
	 * END - Custom fields management functions
	 */


	/**
	 * Log management functions
	 * /**
	 *
	 * @param string $id
	 * @param string $mode
	 * @return void
	 */
	public function log(string $id, string $mode): void
	{
		$start = $this->request->variable('start', 0);
		$deletemark = $this->request->variable('delmarked', false, false, request_interface::POST);
		$deleteall = $this->request->variable('delall', false, false, request_interface::POST);
		$marked = $this->request->variable('mark', [0]);

		// Sort keys
		$sort_days = $this->request->variable('st', 0);
		$sort_key = $this->request->variable('sk', 't');
		$sort_dir = $this->request->variable('sd', 'd');

		// Delete entries if requested and able
		if (($deletemark && count($marked) || $deleteall))
		{
			if (confirm_box(true))
			{
				if ($deleteall)
				{
					$sql = 'DELETE FROM ' . $this->logs_table;
				}
				else
				{
					$sql = 'DELETE FROM ' . $this->logs_table . ' WHERE ' . $this->db->sql_in_set('log_id', $marked);
				}

				$this->db->sql_query($sql);
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CLEAR_KB', time());
			}
			else
			{
				confirm_box(false, $this->language->lang('CONFIRM_OPERATION'), build_hidden_fields([
						'start'     => $start,
						'delmarked' => $deletemark,
						'delall'    => $deleteall,
						'mark'      => $marked,
						'st'        => $sort_days,
						'sk'        => $sort_key,
						'sd'        => $sort_dir,
						'i'         => $id,
						'mode'      => $mode,
					])
				);
			}
		}

		// Sorting
		$limit_days = [
			0   => $this->language->lang('ALL_ENTRIES'), 1 => $this->language->lang('1_DAY'), 7 => $this->language->lang('7_DAYS'),
			14  => $this->language->lang('2_WEEKS'), 30 => $this->language->lang('1_MONTH'), 90 => $this->language->lang('3_MONTHS'),
			180 => $this->language->lang('6_MONTHS'), 365 => $this->language->lang('1_YEAR'),
		];
		$sort_by_text = [
			'u' => $this->language->lang('SORT_USERNAME'),
			't' => $this->language->lang('SORT_DATE'),
			'i' => $this->language->lang('SORT_IP'),
			'o' => $this->language->lang('SORT_ACTION'),
		];
		$sort_by_sql = [
			'u' => 'u.username_clean',
			't' => 'l.log_time',
			'i' => 'l.log_ip',
			'o' => 'l.log_operation',
		];

		$s_limit_days = $s_sort_key = $s_sort_dir = $u_sort_param = '';
		gen_sort_selects($limit_days, $sort_by_text, $sort_days, $sort_key, $sort_dir, $s_limit_days, $s_sort_key, $s_sort_dir, $u_sort_param);

		// Define where and sort sql for use in displaying logs
		$sql_where = ($sort_days) ? (time() - ($sort_days * 86400)) : 0;
		$sql_sort = $sort_by_sql[$sort_key] . ' ' . (($sort_dir == 'd') ? 'DESC' : 'ASC');

		// phpBB steps back one page at a time from a start past the last entry, which never ends for a huge number
		$sql = 'SELECT COUNT(log_id) AS num_entries
			FROM ' . $this->logs_table;
		$result = $this->db->sql_query($sql);
		$start = max(0, min($start, (int) $this->db->sql_fetchfield('num_entries')));
		$this->db->sql_freeresult($result);

		$log_data = [];
		$log_count = 0;
		$start = view_log('admin', $log_data, $log_count, $this->config['topics_per_page'], $start, 0, 0, 0, $sql_where, $sql_sort);

		$base_url = $this->u_action . '&amp;' . $u_sort_param;
		$this->pagination->generate_template_pagination($base_url, 'pagination', 'start', $log_count, $this->config['topics_per_page'], $start);

		foreach ($log_data as $row)
		{
			$this->template->assign_block_vars('log', [
					'USERNAME' => $row['username_full'],
					'IP'       => $row['ip'],
					'DATE'     => $this->user->format_date($row['time']),
					'ACTION'   => $row['action'],
					'ID'       => $row['id'],
				]
			);
		}

		$this->template->assign_vars([
				'U_ACTION'     => $this->u_action . '&amp;start=' . $start,
				'S_LIMIT_DAYS' => $s_limit_days,
				'S_SORT_KEY'   => $s_sort_key,
				'S_SORT_DIR'   => $s_sort_dir,
			]
		);
	}
	/**
	 * END - Log management functions
	 */


	/**
	 * Category management functions
	 */
	/**
	 * Update category data
	 */
	public function update_category_data(&$category_data, $copy_perm_from_id): array
	{
		$errors = [];
		$category_id = '';

		if ($category_data['category_name'] == '')
		{
			$errors[] = $this->language->lang('NO_CAT_NAME');
		}

		if (!empty($category_data['default_team_id']) && !in_array((int) $category_data['default_team_id'], $this->kb->get_kb_team_groups(), true))
		{
			$errors[] = $this->language->lang('NO_SUCH_TEAM');
		}

		$category_data_sql = $category_data;

		if (count($errors))
		{
			return $errors;
		}

		if (!isset($category_data_sql['category_id']))
		{
			// no category_id means we're creating a new category
			unset($category_data_sql['type_action']);

			if ($category_data_sql['parent_id'])
			{
				$sql = 'SELECT left_id, right_id
					FROM ' . $this->categories_table . '
					WHERE category_id = ' . (int) $category_data_sql['parent_id'];
				$result = $this->db->sql_query($sql);
				$row = $this->db->sql_fetchrow($result);
				$this->db->sql_freeresult($result);
				if (!$row)
				{
					trigger_error($this->language->lang('PARENT_NOT_EXIST') . adm_back_link($this->u_action), E_USER_WARNING);
				}

				$sql = 'UPDATE ' . $this->categories_table . '
					SET left_id = left_id + 2, right_id = right_id + 2
					WHERE left_id > ' . (int) $row['right_id'];
				$this->db->sql_query($sql);

				$sql = 'UPDATE ' . $this->categories_table . '
					SET right_id = right_id + 2
					WHERE ' . $row['left_id'] . ' BETWEEN left_id AND right_id';
				$this->db->sql_query($sql);

				$category_data_sql['left_id'] = $row['right_id'];
				$category_data_sql['right_id'] = $row['right_id'] + 1;
			}
			else
			{
				$sql = 'SELECT MAX(right_id) AS right_id
					FROM ' . $this->categories_table;
				$result = $this->db->sql_query($sql);
				$row = $this->db->sql_fetchrow($result);
				$this->db->sql_freeresult($result);

				// MAX() of an empty table is NULL, which MSSQL's driver
				// returns as an empty string
				$category_data_sql['left_id'] = (int) $row['right_id'] + 1;
				$category_data_sql['right_id'] = (int) $row['right_id'] + 2;
			}

			$sql = 'INSERT INTO ' . $this->categories_table . ' ' . $this->db->sql_build_array('INSERT', $category_data_sql);
			$this->db->sql_query($sql);
			$new_category_id = $category_data['category_id'] = $this->db->sql_nextid();
			$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_ADD', time(), [$category_data['category_name']]);
		}
		else
		{
			$row = $this->kb->get_cat_info($category_data_sql['category_id']);

			if ($row['parent_id'] != $category_data_sql['parent_id'])
			{
				if ($row['category_id'] != $category_data_sql['parent_id'])
				{
					$errors = $this->move_category($category_data_sql['category_id'], $category_data_sql['parent_id']);
				}
				else
				{
					$category_data_sql['parent_id'] = $row['parent_id'];
				}

				($category_data_sql['parent_id']) ? $dest = $this->kb->get_cat_info($category_data_sql['parent_id']) : $dest['category_name'] = $this->language->lang('KB_ROOT');
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_CAT_MOVED_TO', time(), [$category_data_sql['category_name'], $dest['category_name']]);
			}

			if (count($errors))
			{
				return $errors;
			}

			unset($category_data_sql['type_action']);

			if ($row['category_name'] != $category_data_sql['category_name'])
			{
				// the category name has changed, clear the parents list of all cats (for safety)
				$sql = 'UPDATE ' . $this->categories_table . "
					SET category_parents = ''";
				$this->db->sql_query($sql);
			}

			// Setting the category id to the category id is not really received well by some dbs. ;)
			$category_id = $category_data_sql['category_id'];
			unset($category_data_sql['category_id']);

			$sql = 'UPDATE ' . $this->categories_table . '
				SET ' . $this->db->sql_build_array('UPDATE', $category_data_sql) . '
				WHERE category_id = ' . (int) $category_id;
			$this->db->sql_query($sql);

			// Add it back
			$category_data['category_id'] = $category_id;
			$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_EDIT', time(), [$category_data['category_name']]);
		}

		if ($copy_perm_from_id)
		{
			$options = $sql_ary = [];

			if (isset($new_category_id))
			{
				$category_id = $new_category_id;
			}
			else
			{
				$sql = 'DELETE FROM ' . $this->kb_groups_table . '
					WHERE category_id = ' . (int) $category_id;
				$this->db->sql_query($sql);
			}

			$sql = 'SELECT group_id, auth_option_id, auth_setting
				FROM ' . $this->kb_groups_table . '
				WHERE category_id = ' . (int) $copy_perm_from_id;
			$result = $this->db->sql_query($sql);
			while ($row = $this->db->sql_fetchrow($result))
			{
				$options[] = $row;
			}
			$this->db->sql_freeresult($result);

			if (count($options))
			{
				foreach ($options as $permission)
				{
					$sql_ary[] = [
						'category_id'    => $category_id,
						'group_id'       => $permission['group_id'],
						'auth_option_id' => $permission['auth_option_id'],
						'auth_setting'   => $permission['auth_setting'],
					];
				}
				$this->db->sql_multi_insert($this->kb_groups_table, $sql_ary);
			}
		}

		return $errors;
	}

	protected function move_category($from_id, $to_id): array
	{
		$moved_ids = $errors = [];

		$moved_cats = $this->kb->get_category_branch($from_id, 'children', 'descending');
		$from_data = $moved_cats[0];
		$diff = count($moved_cats) * 2;

		for ($i = 0; $i < count($moved_cats); $i++)
		{
			$moved_ids[] = $moved_cats[$i]['category_id'];
		}

		// Resync parents
		$sql = 'UPDATE ' . $this->categories_table . '
			SET right_id = right_id - ' . $diff . ", category_parents = ''
			WHERE left_id < " . (int) $from_data['right_id'] . '
				AND right_id > ' . (int) $from_data['right_id'];
		$this->db->sql_query($sql);

		// Resync righthand side of tree
		$sql = 'UPDATE ' . $this->categories_table . '
			SET left_id = left_id - ' . $diff . ', right_id = right_id - ' . $diff . ", category_parents = ''
			WHERE left_id > " . (int) $from_data['right_id'];
		$this->db->sql_query($sql);

		if ($to_id > 0)
		{
			// Retrieve $to_data again, it may have been changed...
			$to_data = $this->kb->get_cat_info($to_id);

			// Resync new parents
			$sql = 'UPDATE ' . $this->categories_table . '
				SET right_id = right_id + ' . $diff . ", category_parents = ''
				WHERE " . $to_data['right_id'] . ' BETWEEN left_id AND right_id
					AND ' . $this->db->sql_in_set('category_id', $moved_ids, true);
			$this->db->sql_query($sql);

			// Resync the righthand side of the tree
			$sql = 'UPDATE ' . $this->categories_table . '
				SET left_id = left_id + ' . $diff . ', right_id = right_id + ' . $diff . ", category_parents = ''
				WHERE left_id > " . (int) $to_data['right_id'] . '
					AND ' . $this->db->sql_in_set('category_id', $moved_ids, true);
			$this->db->sql_query($sql);

			// Resync moved branch
			$to_data['right_id'] += $diff;

			if ($to_data['right_id'] > $from_data['right_id'])
			{
				$diff = '+ ' . ($to_data['right_id'] - $from_data['right_id'] - 1);
			}
			else
			{
				$diff = '- ' . abs($to_data['right_id'] - $from_data['right_id'] - 1);
			}
		}
		else
		{
			$sql = 'SELECT MAX(right_id) AS right_id
				FROM ' . $this->categories_table . '
				WHERE ' . $this->db->sql_in_set('category_id', $moved_ids, true);
			$result = $this->db->sql_query($sql);
			$row = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);

			// (int): MAX() over no rows is NULL, an empty string from MSSQL's driver
			$diff = '+ ' . ((int) $row['right_id'] - (int) $from_data['left_id'] + 1);
		}

		$sql = 'UPDATE ' . $this->categories_table . '
			SET left_id = left_id ' . $diff . ', right_id = right_id ' . $diff . ", category_parents = ''
			WHERE " . $this->db->sql_in_set('category_id', $moved_ids);
		$this->db->sql_query($sql);

		return $errors;
	}

	public function move_category_by($category_row, $action = 'move_up', $steps = 1): string
	{
		$sql = 'SELECT category_id, category_name, left_id, right_id
			FROM ' . $this->categories_table . "
			WHERE parent_id = {$category_row['parent_id']}
				AND " . (($action == 'move_up') ? "right_id < {$category_row['right_id']} ORDER BY right_id DESC" : "left_id > {$category_row['left_id']} ORDER BY left_id ASC");
		$result = $this->db->sql_query_limit($sql, $steps);

		$target = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$target = $row;
		}
		$this->db->sql_freeresult($result);

		if (!count($target))
		{
			return false;
		}

		if ($action == 'move_up')
		{
			$left_id = $target['left_id'];
			$right_id = $category_row['right_id'];

			$diff_up = $category_row['left_id'] - $target['left_id'];
			$diff_down = $category_row['right_id'] + 1 - $category_row['left_id'];

			$move_up_left = $category_row['left_id'];
			$move_up_right = $category_row['right_id'];
		}
		else
		{
			$left_id = $category_row['left_id'];
			$right_id = $target['right_id'];

			$diff_up = $category_row['right_id'] + 1 - $category_row['left_id'];
			$diff_down = $target['right_id'] - $category_row['right_id'];

			$move_up_left = $category_row['right_id'] + 1;
			$move_up_right = $target['right_id'];
		}

		$sql = 'UPDATE ' . $this->categories_table . '
			SET left_id = left_id + CASE
				WHEN left_id BETWEEN ' . $move_up_left . ' AND ' . $move_up_right . ' THEN -' . $diff_up . '
				ELSE ' . $diff_down . '
			END,
			right_id = right_id + CASE
				WHEN right_id BETWEEN ' . $move_up_left . ' AND ' . $move_up_right . ' THEN -' . $diff_up . '
				ELSE ' . $diff_down . "
			END,
			category_parents = ''
			WHERE
				left_id BETWEEN " . $left_id . ' AND ' . $right_id . '
				AND right_id BETWEEN ' . $left_id . ' AND ' . $right_id;
		$this->db->sql_query($sql);
		return $target['category_name'];
	}

	public function sync($cat_id): array
	{
		$errors = [];

		$sql = 'SELECT COUNT(article_category_id) as articles
			FROM ' . $this->articles_table . '
			WHERE article_category_id = ' . (int) $cat_id;
		$result = $this->db->sql_query($sql);
		if ($result)
		{
			$articles = $this->db->sql_fetchfield('articles');
			$this->db->sql_freeresult($result);

			$sql = 'UPDATE ' . $this->categories_table . '
			SET number_articles = ' . $articles . '
			WHERE category_id = ' . (int) $cat_id;
			$this->db->sql_query($sql);
			return [];
		}
		$errors[] = $this->language->lang('CAT_NO_EXISTS');
		return $errors;
	}

	public function delete_category($category_id, $action_posts = 'delete', $action_sub_cats = 'delete', $posts_to_id = 0, $sub_cats_to_id = 0): array
	{
		$category_data = $this->kb->get_cat_info($category_id);
		$errors = [];
		$diff = 0;
		$log_action_posts = $log_action_cats = $posts_to_name = $sub_cats_to_name = '';
		$category_ids = [$category_id];

		if ($action_posts == 'delete')
		{
			$log_action_posts = 'POSTS';
			$errors = array_merge($errors, $this->delete_category_content($category_id));
		}
		else if ($action_posts == 'move')
		{
			if (!$posts_to_id)
			{
				$errors[] = $this->language->lang('NO_DESTINATION_CATEGORY');
			}
			else
			{
				$log_action_posts = 'MOVE_POSTS';

				$sql = 'SELECT category_name
					FROM ' . $this->categories_table . '
					WHERE category_id = ' . (int) $posts_to_id;
				$result = $this->db->sql_query($sql);
				$row = $this->db->sql_fetchrow($result);
				$this->db->sql_freeresult($result);

				if (!$row)
				{
					$errors[] = $this->language->lang('CAT_NO_EXISTS');
				}
				else
				{
					$posts_to_name = $row['category_name'];
					$errors = array_merge($errors, $this->move_category_content($category_id, $posts_to_id));
				}
			}
		}

		if (count($errors))
		{
			return $errors;
		}

		if ($action_sub_cats == 'delete')
		{
			$log_action_cats = 'CATS';
			$rows = $this->kb->get_category_branch($category_id, 'children', 'descending', false);

			foreach ($rows as $row)
			{
				$category_ids[] = $row['category_id'];
				$errors = array_merge($errors, $this->delete_category_content($row['category_id']));
			}

			if (count($errors))
			{
				return $errors;
			}

			$diff = count($category_ids) * 2;

			$sql = 'DELETE FROM ' . $this->categories_table . '
				WHERE ' . $this->db->sql_in_set('category_id', $category_ids);
			$this->db->sql_query($sql);
		}
		else if ($action_sub_cats == 'move')
		{
			if (!$sub_cats_to_id)
			{
				$errors[] = $this->language->lang('NO_DESTINATION_CATEGORY');
			}
			else
			{
				$log_action_cats = 'MOVE_CATS';

				$sql = 'SELECT category_name
					FROM ' . $this->categories_table . '
					WHERE category_id = ' . (int) $sub_cats_to_id;
				$result = $this->db->sql_query($sql);
				$row = $this->db->sql_fetchrow($result);
				$this->db->sql_freeresult($result);

				if (!$row)
				{
					$errors[] = $this->language->lang('CAT_NO_EXISTS');
				}
				else
				{
					$sub_cats_to_name = $row['category_name'];

					$sql = 'SELECT category_id FROM ' . $this->categories_table . '
						WHERE parent_id = ' . $category_id;
					$result = $this->db->sql_query($sql);

					while ($row = $this->db->sql_fetchrow($result))
					{
						$this->move_category($row['category_id'], $sub_cats_to_id);
					}
					$this->db->sql_freeresult($result);

					$category_data = $this->kb->get_cat_info($category_id);

					$sql = 'UPDATE ' . $this->categories_table . '
						SET parent_id = ' . $sub_cats_to_id . '
						WHERE parent_id = ' . $category_id;
					$this->db->sql_query($sql);

					$diff = 2;
					$sql = 'DELETE FROM ' . $this->categories_table . ' WHERE category_id = ' . $category_id;
					$this->db->sql_query($sql);
				}
			}

			if (count($errors))
			{
				return $errors;
			}
		}
		else
		{
			$diff = 2;
			$sql = 'DELETE FROM ' . $this->categories_table . ' WHERE category_id = ' . $category_id;
			$this->db->sql_query($sql);
		}

		// Resync tree
		$sql = 'UPDATE ' . $this->categories_table . '
			SET right_id = right_id - ' . $diff . '
			WHERE left_id < ' . $category_data['right_id'] . ' AND right_id > ' . $category_data['right_id'];
		$this->db->sql_query($sql);

		$sql = 'UPDATE ' . $this->categories_table . '
			SET left_id = left_id - ' . $diff . ', right_id = right_id - ' . $diff . '
			WHERE left_id > ' . $category_data['right_id'];
		$this->db->sql_query($sql);

		$log_action = implode('_', [$log_action_posts, $log_action_cats]);

		switch ($log_action)
		{
			case 'POSTS_MOVE_CATS':
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_DEL_POSTS_MOVE_CATS', time(), [$sub_cats_to_name, $category_data['category_name']]);
			break;

			case '_MOVE_CATS':
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_DEL_MOVE_CATS', time(), [$sub_cats_to_name, $category_data['category_name']]);
			break;

			case 'MOVE_POSTS_':
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_DEL_MOVE_POSTS', time(), [$posts_to_name, $category_data['category_name']]);
			break;

			case 'POSTS_CATS':
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_DEL_POSTS_CATS', time(), [$category_data['category_name']]);
			break;

			case '_CATS':
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_DEL_CAT', time(), [$category_data['category_name']]);
			break;

			case 'POSTS_':
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_DEL_ARTICLES', time(), [$category_data['category_name']]);
			break;

			case 'MOVE_POSTS_MOVE_CATS':
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_DEL_MOVE_POSTS_MOVE_CATS', time(), [$posts_to_name, $sub_cats_to_name, $category_data['category_name']]);
			break;

			case 'MOVE_POSTS_CATS':
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_DEL_MOVE_POSTS_CATS', time(), [$posts_to_name, $category_data['category_name']]);
			break;

			default:
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_CATS_DEL_CAT', time(), [$category_data['category_name']]);
			break;
		}

		// delete permissions and cross-listings, of the deleted subcategories too
		foreach ([$this->kb_users_table, $this->kb_groups_table, $this->kb->get_article_categories_table()] as $table)
		{
			$sql = 'DELETE
				FROM ' . $table . '
				WHERE ' . $this->db->sql_in_set('category_id', array_map('intval', $category_ids));
			$this->db->sql_query($sql);
		}

		return $errors;
	}

	/**
	 * Delete category content
	 *
	 * @param $cat_id
	 * @return array
	 */
	function delete_category_content($cat_id): array
	{
		include_once($this->phpbb_root_path . 'includes/functions_posting.' . $this->php_ext);

		// Each article goes with everything that belongs to it: its topic, files,
		// revision, draft, co-authors and field values
		$articles = $authors = $errors = [];
		$sql = 'SELECT article_id, article_title, author_id
			FROM ' . $this->articles_table . '
			WHERE article_category_id = ' . (int) $cat_id;
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		foreach ($rows as $row)
		{
			$articles[] = (int) $row['article_id'];
			$authors[] = (int) $row['author_id'];
			$this->kb->kb_delete_article($row['article_id'], $row['article_title']);
		}

		// Select which method we'll use to obtain the post_id or topic_id information
		if (!empty($articles))
		{
			$this->notification_manager->delete_notifications('phpbbmodders.knowledgebase.notification.type.need_approval', $articles);

			try
			{
				$kb_search = $this->search_factory->get_active();
				// remove index
				$kb_search->index_remove($articles, array_unique($authors));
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
		}

		return $errors;
	}

	/**
	 * Move category content from one to another category
	 */
	protected function move_category_content($from_id, $to_id): array
	{
		$errors = [];
		// count the number of articles in the sender
		$sql = 'SELECT number_articles
			FROM ' . $this->categories_table . '
			WHERE category_id = ' . (int) $from_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		if (empty($row))
		{
			$errors[] = $this->language->lang('CAT_NO_EXISTS');
			return $errors;
		}
		$this->db->sql_freeresult($result);
		$from_id_articles = $row['number_articles'];
		// and recipient
		$sql = 'SELECT number_articles
			FROM ' . $this->categories_table . '
			WHERE category_id = ' . (int) $to_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		if (empty($row))
		{
			$errors[] = $this->language->lang('CAT_NO_EXISTS');
			return $errors;
		}
		$this->db->sql_freeresult($result);
		$to_id_articles = $row['number_articles'];

		$sql = 'SELECT MAX(display_order) AS ord
			FROM ' . $this->articles_table . '
			WHERE article_category_id = ' . (int) $to_id;
		$result = $this->db->sql_query($sql);
		$order = (int) $this->db->sql_fetchfield('ord');
		$this->db->sql_freeresult($result);

		$sql = 'UPDATE ' . $this->articles_table . ' SET display_order = display_order + ' . $order . '
			WHERE article_category_id = ' . (int) $from_id;
		$this->db->sql_query($sql);

		// change the id of articles
		$sql = 'UPDATE ' . $this->articles_table . '
			SET article_category_id = ' . (int) $to_id . '
			WHERE article_category_id = ' . (int) $from_id;
		$this->db->sql_query($sql);
		// change the number of articles in the receiver
		$to_id_articles = $to_id_articles + $from_id_articles;
		$sql = 'UPDATE ' . $this->categories_table . '
			SET number_articles = ' . $to_id_articles . '
			WHERE category_id = ' . (int) $to_id;
		$this->db->sql_query($sql);

		return [];
	}
	/**
	 * END - Category management functions
	 */

	/**
	 * Permission management functions
	 */
	public function make_array_categoryid(): array
	{
		$category_id = [];
		$sql = 'SELECT category_id
			FROM ' . $this->categories_table;
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$category_id[] = $row['category_id'];
		}
		$this->db->sql_freeresult($result);

		return $category_id;
	}

	/**
	 * @param $mode
	 * @param $user_mode
	 * @param $group_id
	 * @param $category_id
	 * @param $user_id
	 * @return void
	 */
	public function get_mask($mode, $user_mode, $group_id, $category_id, $user_id): void
	{
		$groups = [];

		$view_user_mask = ($mode == 'mask' && $user_mode == 'user');

		if (empty($group_id) && empty($user_id))
		{
			$this->permissions_v_mask($mode, $category_id, $user_id);
			return;
		}

		$types = [
			'u_' => $this->language->lang('ACL_TYPE_U_'),
			'm_' => $this->language->lang('ACL_TYPE_M_'),
		];

		$apply_all_permissions = $this->request->variable('apply_all_permissions', false);
		// Saving permissions changes them, so it needs the form token
		// permissions_module adds to every form on its pages
		if ($apply_all_permissions || $this->request->is_set_post('submit'))
		{
			$this->require_form_key('kb_acp_permissions');
		}

		if (!empty($user_id) && $user_mode != 'group')
		{
			$where = $this->db->sql_in_set('user_id', $user_id, false);
			if ($where == 'user_id = 0')
			{
				$where = 'user_id = 1';
			}
			$sql = 'SELECT user_id, username
				FROM ' . USERS_TABLE . '
				WHERE ' . $where;
			$result = $this->db->sql_query($sql);
			while ($users = $this->db->sql_fetchrow($result))
			{
				$user_name = $users['username'];
				$group_ids[] = $groups[$user_name] = $users['user_id'];
			}
			if (!$user_mode)
			{
				$user_mode = 'user';
			}
		}
		else
		{
			$sql = 'SELECT group_id, group_name
				FROM ' . GROUPS_TABLE . '
				WHERE ' . $this->db->sql_in_set('group_id', $group_id, false);
			$result = $this->db->sql_query($sql);
			while ($group = $this->db->sql_fetchrow($result))
			{
				$group_name = $this->language->is_set('G_' . $group['group_name']) ? $this->language->lang('G_' . $group['group_name']) : $group['group_name'];
				$group_ids[] = $groups[$group_name] = $group['group_id'];
			}
			if (!$user_mode)
			{
				$user_mode = 'group';
			}
		}
		$this->db->sql_freeresult($result);

		$sql = 'SELECT * FROM ' . $this->categories_table . '
			WHERE ' . $this->db->sql_in_set('category_id', $category_id, false);
		$result = $this->db->sql_query($sql);

		$table = ($user_mode == 'user') ? $this->kb_users_table : $this->kb_groups_table;
		$id_field = $user_mode . '_id';

		while ($row = $this->db->sql_fetchrow($result)) // categories
		{
			$cat_id = $row['category_id'];
			$this->template->assign_block_vars('p_mask', [
					'CATEGORY_ID'   => $cat_id,
					'CATEGORY_NAME' => $row['category_name'],
					'S_VIEW'        => $mode == 'mask',
				]
			);

			foreach ($groups as $key => $group_id) // groups
			{
				$this->template->assign_block_vars('p_mask.g_mask', [
						'GROUP_ID'   => $group_id,
						'GROUP_NAME' => $key,
						'PADDING'    => '',
					]
				);

				$options = [];
				foreach ($types as $key => $value)
				{
					$submit = $this->request->variable('submit', [[0]]);
					$inherit = $this->request->variable('inherit', [[0]]);

					$sql = 'SELECT * FROM ' . $this->options_table . '
						WHERE auth_option_id <> 0
							AND auth_option ' . $this->db->sql_like_expression($this->db->get_any_char() . $key . $this->db->get_any_char());
					$res = $this->db->sql_query($sql);

					while ($row = $this->db->sql_fetchrow($res))
					{
						$auth_option = $row['auth_option'];
						$options[$auth_option] = $row['auth_option_id'];
					}
					$this->db->sql_freeresult($res);

					foreach ($options as $name => $option)
					{
						if ($view_user_mask)
						{
							$_options[$name] = $this->permission_trace($group_id, $cat_id, $name);
						}
						else
						{
							$sql1 = 'SELECT auth_setting
								FROM ' . $table . '
								WHERE ' . $id_field . ' = ' . $group_id . '
									AND auth_option_id = ' . $option . '
									AND category_id = ' . $cat_id;
							$result1 = $this->db->sql_query($sql1);
							$auth = $this->db->sql_fetchrow($result1);
							$_options[$name] = $auth['auth_setting'] ?? '';
						}
					}

					$option_settings = $this->request->variable('setting', [[['' => 0]]]);

					// The tab takes one colour when all its permissions are set alike
					$settings = array_unique(array_map('strval', $_options));
					$setting = count($settings) === 1 ? reset($settings) : null;
					$all_yes = $setting === '1';
					$all_no = $setting === '';
					// The read-only view has no "No" column
					$all_never = $setting === '0' || ($all_no && $mode == 'mask');

					$this->template->assign_block_vars('p_mask.g_mask.category', [
							'PERMISSION_TYPE' => $value,
							'S_YES'           => $all_yes,
							'S_NEVER'         => $all_never,
							'S_NO'            => $all_no,
						]
					);

					foreach ($_options as $name => $option)
					{
						$_yes = $_no = $_never = false;

						if (!isset($option) || $option === '')
						{
							// The read-only view has no "No" column. In the form only
							// "No" may be selected, or saving would store "Never"
							$_no = true;
							$_never = $mode == 'mask';
						}
						else if ($option)
						{
							$_yes = true;
						}
						else
						{
							$_never = true;
						}

						$this->template->assign_block_vars('p_mask.g_mask.category.mask', [
								'S_FIELD_NAME' => $name,
								'L_FIELD_NAME' => $this->language->lang($name),
								'S_YES'        => $_yes,
								'S_NO'         => $_no,
								'S_NEVER'      => $_never,
								'U_TRACE'      => ($user_mode == 'user') ? $this->u_action . '&amp;action=trace&amp;user_id=' . $group_id . '&amp;auth=' . $name . '&amp;category_id=' . $cat_id : '',
							]
						);
					}
					unset($_options, $options);
				}
			}
		}
		$this->db->sql_freeresult($result);

		if ($submit)
		{
			foreach ($submit as $key => $value)
			{
				foreach ($value as $second => $val)
				{
					$select[$key][$second] = $option_settings[$key][$second];
				}
			}
			$this->apply_all_permissions($select, $user_mode);
		}

		if ($apply_all_permissions && !empty($inherit))
		{
			foreach ($inherit as $key => $value)
			{
				foreach ($value as $second => $val)
				{
					$select[$key][$second] = $option_settings[$key][$second];
				}
			}
			$this->apply_all_permissions($select, $user_mode);
		}

		$s_hidden_fields = [
			'category_id' => $category_id,
			'group_id'    => $group_ids,
			'user_id'     => $group_ids,
			'p_mode'      => $user_mode,
		];

		$this->template->assign_vars([
				'L_TITLE'               => ($mode == 'mask') ? $this->language->lang('ACP_LIBRARY_PERMISSIONS_MASK') : $this->language->lang('ACL_SET'),
				'L_EXPLAIN'             => '',
				'S_VIEWING_PERMISSIONS' => true,
				'S_VIEWING_MASK'        => ($mode == 'mask'),
				'S_HIDDEN_FIELDS'       => build_hidden_fields($s_hidden_fields),
			]
		);
	}

	public function permissions_v_mask($mode, $category_id, $user_id): array
	{
		$items = $this->retrieve_defined_user_groups('local', $category_id, 'kb_');

		if (empty($category_id))
		{
			$this->template->assign_vars([
					'L_TITLE'           => $this->language->lang('ACL_VIEW'),
					'L_EXPLAIN'         => $this->language->lang('ACL_VIEW_EXPLAIN'),
					'S_SELECT_CATEGORY' => true]
			);
			return [];
		}

		$s_defined_group_options = $items['group_ids_options'];
		$s_defined_user_options = $items['user_ids_options'];
		$s_hidden_fields = compact('category_id', 'user_id');

		$this->template->assign_vars([
				'S_SELECT'                    => true,
				'S_CAN_SELECT_USER'           => true,
				'S_CAN_SELECT_GROUP'          => true,
				'S_ADD_GROUP_OPTIONS'         => group_select_options(false, $items['group_ids'], false),    // Show all groups
				'U_FIND_USERNAME'             => append_sid("{$this->phpbb_root_path}memberlist.$this->php_ext", 'mode=searchuser&amp;form=add_user&amp;field=username&amp;select_single=true'),
				'S_DEFINED_GROUP_OPTIONS'     => $s_defined_group_options,
				'S_DEFINED_USER_OPTIONS'      => $s_defined_user_options,
				'S_KB_PERMISSIONS_ACTION'     => $this->u_action . '&amp;action=settings',
				'S_KB_PERMISSIONS_ACTION_USR' => $this->u_action . '&amp;action=settings&amp;p_mode=user',
				'S_HIDDEN_FIELDS'             => build_hidden_fields($s_hidden_fields),
				'MASK_MODE'                   => $mode == 'mask',
			]
		);
		return $items;
	}

	/**
	 * Get already assigned users/groups
	 */
	protected function retrieve_defined_user_groups($permission_scope, $category_id, $permission_type): array
	{
		$sql_where = '';

		$sql_category_id = ($permission_scope == 'global') ? 'AND a.category_id = 0' : ((count($category_id)) ? 'AND ' . $this->db->sql_in_set('a.category_id', $category_id) : 'AND a.category_id <> 0');

		// Permission options are only able to be a permission set... therefore we will pre-fetch the possible options and also the possible roles
		$option_ids = [];

		$sql = 'SELECT auth_option_id
			FROM ' . $this->options_table . '
			WHERE auth_option ' . $this->db->sql_like_expression($permission_type . $this->db->get_any_char());
		$result = $this->db->sql_query($sql);

		while ($row = $this->db->sql_fetchrow($result))
		{
			$option_ids[] = (int) $row['auth_option_id'];
		}
		$this->db->sql_freeresult($result);

		if (count($option_ids))
		{
			$sql_where = 'AND ' . $this->db->sql_in_set('a.auth_option_id', $option_ids) . ' ';
		}

		// Not ideal, due to the filesort, non-use of indexes, etc.
		$sql = 'SELECT DISTINCT u.user_id, u.username, u.username_clean, u.user_regdate
			FROM ' . USERS_TABLE . ' u, ' . $this->kb_users_table . ' a
			WHERE u.user_id = a.user_id ' .
			$sql_where .
			$sql_category_id . '
			ORDER BY u.username_clean, u.user_regdate ASC';
		$result = $this->db->sql_query($sql);

		$s_defined_user_options = '';
		$defined_user_ids = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$s_defined_user_options .= '<option value="' . $row['user_id'] . '">' . $row['username'] . '</option>';
			$defined_user_ids[] = $row['user_id'];
		}
		$this->db->sql_freeresult($result);

		$sql = 'SELECT DISTINCT g.group_type, g.group_name, g.group_id
			FROM ' . GROUPS_TABLE . ' g, ' . $this->kb_groups_table . ' a
			WHERE g.group_id = a.group_id ' .
			$sql_where .
			$sql_category_id . '
			ORDER BY g.group_type DESC, g.group_name ASC';
		$result = $this->db->sql_query($sql);

		$s_defined_group_options = '';
		$defined_group_ids = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$s_defined_group_options .= '<option' . (($row['group_type'] == GROUP_SPECIAL) ? ' class="sep"' : '') . ' value="' . $row['group_id'] . '">' . (($row['group_type'] == GROUP_SPECIAL) ? $this->language->lang('G_' . $row['group_name']) : $row['group_name']) . '</option>';
			$defined_group_ids[] = $row['group_id'];
		}
		$this->db->sql_freeresult($result);

		return [
			'group_ids'         => $defined_group_ids,
			'group_ids_options' => $s_defined_group_options,
			'user_ids'          => $defined_user_ids,
			'user_ids_options'  => $s_defined_user_options,
		];
	}

	/**
	 * Display a complete trace tree for the selected permission to determine where settings are set/unset
	 */
	public function permission_trace($user_id, $category_id, $permission)
	{
		if ($user_id != $this->user->data['user_id'])
		{
			$userdata = $this->auth->obtain_user_data($user_id);
		}
		else
		{
			$userdata = $this->user->data;
		}

		if (!$userdata)
		{
			trigger_error('NO_USERS', E_USER_ERROR);
		}

		if ($category_id)
		{
			$sql = 'SELECT category_name FROM ' . $this->categories_table . ' WHERE category_id = ' . $category_id;
			$result = $this->db->sql_query($sql, 3600);
			$cat_name = $this->db->sql_fetchfield('category_name');
			$this->db->sql_freeresult($result);
		}

		$this->template->assign_vars([
				'PERMISSION'          => $this->language->lang($permission),
				'PERMISSION_USERNAME' => $userdata['username'],
				'FORUM_NAME'          => $cat_name ?? '',
			]
		);

		$this->template->assign_block_vars('trace', [
				'WHO'          => $this->language->lang('DEFAULT'),
				'INFORMATION'  => $this->language->lang('TRACE_DEFAULT'),
				'S_SETTING_NO' => true,
				'S_TOTAL_NO'   => true,
			]
		);

		$sql = 'SELECT DISTINCT g.group_name, g.group_id, g.group_type
			FROM ' . GROUPS_TABLE . ' g
				LEFT JOIN ' . USER_GROUP_TABLE . ' ug ON (ug.group_id = g.group_id)
			WHERE ug.user_id = ' . (int) $user_id . '
				AND ug.user_pending = 0
				AND NOT (ug.group_leader = 1 AND g.group_skip_auth = 1)
			ORDER BY g.group_type DESC, g.group_id DESC';
		$result = $this->db->sql_query($sql);

		$groups = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$groups[$row['group_id']] = [
				'auth_setting' => ACL_NO,
				'group_name'   => $this->group_helper->get_name($row['group_name']),
			];
		}
		$this->db->sql_freeresult($result);

		$total = ACL_NO;
		$add_key = (($category_id) ? '_LOCAL' : '');

		if (count($groups))
		{
			// Get group auth settings
			$hold_ary = $this->kb_acl_group_raw_data(array_keys($groups), $permission, $category_id);

			foreach ($hold_ary as $group_id => $category_ary)
			{
				$groups[$group_id]['auth_setting'] = $category_ary[$category_id][$permission];
			}
			unset($hold_ary);

			foreach ($groups as $row)
			{
				switch ($row['auth_setting'])
				{
					case ACL_NO:
						$information = $this->language->lang('KB_TRACE_GROUP_NO' . $add_key);
					break;

					case ACL_YES:
						$information = ($total == ACL_YES) ? $this->language->lang('KB_TRACE_GROUP_YES_TOTAL_YES' . $add_key) : (($total == ACL_NEVER) ? $this->language->lang('KB_TRACE_GROUP_YES_TOTAL_NEVER' . $add_key) : $this->language->lang('KB_TRACE_GROUP_YES_TOTAL_NO' . $add_key));
						$total = ($total == ACL_NO) ? ACL_YES : $total;
					break;

					case ACL_NEVER:
						$information = ($total == ACL_YES) ? $this->language->lang('KB_TRACE_GROUP_NEVER_TOTAL_YES' . $add_key) : (($total == ACL_NEVER) ? $this->language->lang('KB_TRACE_GROUP_NEVER_TOTAL_NEVER' . $add_key) : $this->language->lang('KB_TRACE_GROUP_NEVER_TOTAL_NO' . $add_key));
						$total = ACL_NEVER;
					break;
				}

				$this->template->assign_block_vars('trace', [
					'WHO'         => $row['group_name'],
					'INFORMATION' => $information,

					'S_SETTING_NO'    => $row['auth_setting'] == ACL_NO,
					'S_SETTING_YES'   => $row['auth_setting'] == ACL_YES,
					'S_SETTING_NEVER' => $row['auth_setting'] == ACL_NEVER,
					'S_TOTAL_NO'      => $total == ACL_NO,
					'S_TOTAL_YES'     => $total == ACL_YES,
					'S_TOTAL_NEVER'   => $total == ACL_NEVER,
				]);
			}
		}

		// Get user specific permission... globally or for this category
		$hold_ary = $this->kb_acl_user_raw_data($user_id, $permission, $category_id);
		$auth_setting = (!count($hold_ary)) ? ACL_NO : $hold_ary[$user_id][$category_id][$permission];

		switch ($auth_setting)
		{
			case ACL_NO:
				$information = ($total == ACL_NO) ? $this->language->lang('KB_TRACE_USER_NO_TOTAL_NO' . $add_key) : $this->language->lang('KB_TRACE_USER_KEPT' . $add_key);
				$total = ($total == ACL_NO) ? ACL_NEVER : $total;
			break;

			case ACL_YES:
				$information = ($total == ACL_YES) ? $this->language->lang('KB_TRACE_USER_YES_TOTAL_YES' . $add_key) : (($total == ACL_NEVER) ? $this->language->lang('KB_TRACE_USER_YES_TOTAL_NEVER' . $add_key) : $this->language->lang('KB_TRACE_USER_YES_TOTAL_NO' . $add_key));
				$total = ($total == ACL_NO) ? ACL_YES : $total;
			break;

			case ACL_NEVER:
				$information = ($total == ACL_YES) ? $this->language->lang('KB_TRACE_USER_NEVER_TOTAL_YES' . $add_key) : (($total == ACL_NEVER) ? $this->language->lang('KB_TRACE_USER_NEVER_TOTAL_NEVER' . $add_key) : $this->language->lang('KB_TRACE_USER_NEVER_TOTAL_NO' . $add_key));
				$total = ACL_NEVER;
			break;
		}

		$this->template->assign_block_vars('trace', [
			'WHO'         => $userdata['username'],
			'INFORMATION' => $information,

			'S_SETTING_NO'    => $auth_setting == ACL_NO,
			'S_SETTING_YES'   => $auth_setting == ACL_YES,
			'S_SETTING_NEVER' => $auth_setting == ACL_NEVER,
			'S_TOTAL_NO'      => false,
			'S_TOTAL_YES'     => $total == ACL_YES,
			'S_TOTAL_NEVER'   => $total == ACL_NEVER,
		]);

		// Take founder or admin status into account, overwriting the default values
		if ($userdata['user_type'] == USER_FOUNDER || (!empty($this->auth->acl_get_list($userdata['user_id'], 'a_manage_kb'))))
		{
			$information = ($userdata['user_type'] == USER_FOUNDER) ? $this->language->lang('KB_TRACE_USER_FOUNDER') : $this->language->lang('KB_TRACE_USER_ADMIN');
			$this->template->assign_block_vars('trace', [
				'WHO'         => $userdata['username'],
				'INFORMATION' => $information,

				'S_SETTING_NO'    => $auth_setting == ACL_NO,
				'S_SETTING_YES'   => $auth_setting == ACL_YES,
				'S_SETTING_NEVER' => $auth_setting == ACL_NEVER,
				'S_TOTAL_NO'      => false,
				'S_TOTAL_YES'     => true,
				'S_TOTAL_NEVER'   => false,
			]);

			$total = ACL_YES;
		}

		// Total value...
		$this->template->assign_vars([
			'S_RESULT_NO'    => $total == ACL_NO,
			'S_RESULT_YES'   => $total == ACL_YES,
			'S_RESULT_NEVER' => $total == ACL_NEVER,
		]);

		return $total;
	}

	/**
	 * Get raw group based permission settings
	 */
	protected function kb_acl_group_raw_data($group_id = false, $opts = false, $category_id = false): array
	{
		$sql_group = ($group_id !== false) ? ((!is_array($group_id)) ? 'group_id = ' . (int) $group_id : $this->db->sql_in_set('group_id', array_map('intval', $group_id))) : '';
		$sql_category = ($category_id !== false) ? ((!is_array($category_id)) ? 'AND a.category_id = ' . (int) $category_id : 'AND ' . $this->db->sql_in_set('a.category_id', array_map('intval', $category_id))) : '';

		$sql_opts = '';
		$hold_ary = $sql_ary = [];

		if ($opts !== false)
		{
			$this->build_auth_option_statement('ao.auth_option', $opts, $sql_opts);
		}

		// Grab group settings - non-role specific...
		$sql_ary[] = 'SELECT a.group_id, a.category_id, a.auth_setting, a.auth_option_id, ao.auth_option
			FROM ' . $this->kb_groups_table . ' a, ' . $this->options_table . ' ao
			WHERE a.auth_option_id = ao.auth_option_id ' .
			(($sql_group) ? 'AND a.' . $sql_group : '') . ' ' .
			$sql_category . ' ' .
			$sql_opts . '
			ORDER BY a.category_id, ao.auth_option';

		foreach ($sql_ary as $sql)
		{
			$result = $this->db->sql_query($sql);

			while ($row = $this->db->sql_fetchrow($result))
			{
				$hold_ary[$row['group_id']][$row['category_id']][$row['auth_option']] = $row['auth_setting'];
			}
			$this->db->sql_freeresult($result);
		}

		return $hold_ary;
	}

	/** Fill auth_option statement for later querying based on the supplied options
	 *
	 * @param $key
	 * @param $auth_options
	 * @param $sql_opts
	 * @return void
	 */
	protected function build_auth_option_statement($key, $auth_options, &$sql_opts): void
	{
		if (!is_array($auth_options))
		{
			if (str_contains($auth_options, '%'))
			{
				$sql_opts = 'AND ' . $key . ' ' . $this->db->sql_like_expression(str_replace('%', $this->db->get_any_char(), $auth_options));
			}
			else
			{
				$sql_opts = 'AND ' . $key . " = '" . $this->db->sql_escape($auth_options) . "'";
			}
		}
		else
		{
			$is_like_expression = false;

			foreach ($auth_options as $option)
			{
				if (str_contains($option, '%'))
				{
					$is_like_expression = true;
				}
			}

			if (!$is_like_expression)
			{
				$sql_opts = 'AND ' . $this->db->sql_in_set($key, $auth_options);
			}
			else
			{
				$sql = [];

				foreach ($auth_options as $option)
				{
					if (str_contains($option, '%'))
					{
						$sql[] = $key . ' ' . $this->db->sql_like_expression(str_replace('%', $this->db->get_any_char(), $option));
					}
					else
					{
						$sql[] = $key . " = '" . $this->db->sql_escape($option) . "'";
					}
				}

				$sql_opts = 'AND (' . implode(' OR ', $sql) . ')';
			}
		}
	}

	/**
	 * Get raw user based permission settings
	 */
	protected function kb_acl_user_raw_data($user_id = false, $opts = false, $category_id = false): array
	{
		$sql_user = ($user_id !== false) ? ((!is_array($user_id)) ? 'user_id = ' . (int) $user_id : $this->db->sql_in_set('user_id', array_map('intval', $user_id))) : '';
		$sql_category = ($category_id !== false) ? ((!is_array($category_id)) ? 'AND a.category_id = ' . (int) $category_id : 'AND ' . $this->db->sql_in_set('a.category_id', array_map('intval', $category_id))) : '';

		$sql_opts = '';
		$hold_ary = $sql_ary = [];

		if ($opts !== false)
		{
			$this->build_auth_option_statement('ao.auth_option', $opts, $sql_opts);
		}

		// Grab user settings - non-role specific...
		$sql_ary[] = 'SELECT a.user_id, a.category_id, a.auth_setting, a.auth_option_id, ao.auth_option
			FROM ' . $this->kb_users_table . ' a, ' . $this->options_table . ' ao
			WHERE a.auth_option_id = ao.auth_option_id ' . (($sql_user) ? 'AND a.' . $sql_user : '') . ' ' .
			$sql_category . ' ' . $sql_opts . '
			ORDER BY a.category_id, ao.auth_option';

		foreach ($sql_ary as $sql)
		{
			$result = $this->db->sql_query($sql);

			while ($row = $this->db->sql_fetchrow($result))
			{
				$hold_ary[$row['user_id']][$row['category_id']][$row['auth_option']] = $row['auth_setting'];
			}
			$this->db->sql_freeresult($result);
		}

		return $hold_ary;
	}

	/**
	 * @param $hold_ary
	 * @param $user_mode
	 * @return void
	 */
	protected function apply_all_permissions($hold_ary, $user_mode): void
	{
		$sql = 'SELECT auth_option, auth_option_id
			FROM ' . $this->options_table;
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$auth_option = $row['auth_option'];
			$auth_option_ids[$auth_option] = $row['auth_option_id'];
		}

		$table = ($user_mode == 'user') ? $this->kb_users_table : $this->kb_groups_table;
		$id_field = $user_mode . '_id';
		$group_id = $user_id = $category_id = [];

		foreach ($hold_ary as $cat => $value)
		{
			foreach ($value as $group => $settings)
			{
				$category_id[] = $cat;
				foreach ($settings as $opt_name => $option)
				{
					if ($option == -1)
					{
						$sql = 'DELETE FROM ' . $table . '
							WHERE ' . $id_field . ' = ' . $group . '
								AND category_id = ' . $cat . '
								AND auth_option_id = ' . $auth_option_ids[$opt_name];
					}
					else
					{
						$sql = 'SELECT * FROM ' . $table . '
							WHERE ' . $id_field . ' = ' . $group . '
								AND category_id = ' . $cat . '
								AND auth_option_id = ' . $auth_option_ids[$opt_name];

						$result = $this->db->sql_query($sql);
						$row = $this->db->sql_fetchrow($result);
						if ($row)
						{
							$sql = 'UPDATE ' . $table . ' SET auth_setting = ' . $option . '
								WHERE ' . $id_field . ' = ' . $group . '
									AND category_id = ' . $cat . '
									AND auth_option_id = ' . $auth_option_ids[$opt_name];
						}
						else
						{
							$sql = 'INSERT INTO ' . $table . '(' . $id_field . ', category_id, auth_option_id, auth_setting)
								VALUES (' . $group . ', ' . $cat . ', ' . $auth_option_ids[$opt_name] . ', ' . $option . ')';
						}
					}
					$this->db->sql_query($sql);

					if ($user_mode == 'user')
					{
						$user_id[] = $group;
					}
					else
					{
						$group_id[] = $group;
					}
				}
			}
		}

		$this->add_kb_log($group_id, $user_id, $category_id, 'LOG_LIBRARY_PERMISSION_ADD');
		$url = $this->u_action . '&amp;action=setting_group_local&amp;category_id[]=' . implode('&amp;category_id[]=', $category_id);
		trigger_error($this->language->lang('AUTH_UPDATED') . adm_back_link($url));
	}

	/**
	 * @param $group_id
	 * @param $user_id
	 * @param $category_id
	 * @param $log_type
	 * @return void
	 */
	protected function add_kb_log($group_id, $user_id, $category_id, $log_type): void
	{
		$this->log->set_log_table($this->logs_table);

		$user_mode = (empty($group_id)) ? 'user' : 'group';

		$sql = 'SELECT category_name
			FROM ' . $this->categories_table . '
			WHERE ' . $this->db->sql_in_set('category_id', $category_id) . '
			ORDER BY left_id ASC';
		$result = $this->db->sql_query($sql);

		$category_names = $names = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$category_names[] = $row['category_name'];
		}
		$this->db->sql_freeresult($result);

		if ($user_mode === 'user')
		{
			$gr_name = 'username';
			$tbl = USERS_TABLE;
			$where = $this->db->sql_in_set('user_id', $user_id);
		}
		else
		{
			$gr_name = 'group_name';
			$tbl = GROUPS_TABLE;
			$where = $this->db->sql_in_set('group_id', $group_id);
		}

		$sql = 'SELECT ' . $gr_name . ' FROM ' . $tbl . '
				WHERE ' . $where;
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$names[] = ($user_mode === 'user') ? $row['username'] : $this->group_helper->get_name($row['group_name']);
		}

		$this->db->sql_freeresult($result);

		foreach ($names as $name)
		{
			foreach ($category_names as $category_name)
			{
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], $log_type, time(), [$category_name, $name]);
			}
		}
	}

	/**
	 * @param $group_id
	 * @param $user_id
	 * @param $category_id
	 * @return void
	 */
	public function delete_permissions($group_id, $user_id, $category_id): void
	{
		if (empty($group_id) && empty($user_id))
		{
			return;
		}
//		$phpbb_log->set_log_table($this->logs_table);
		(empty($group_id)) ? $user_mode = 'user' : $user_mode = 'group';
		$table = ($user_mode === 'user') ? $this->kb_users_table : $this->kb_groups_table;
		$id_field = $user_mode . '_id';
		$where = ($user_mode === 'user') ? $user_id : $group_id;

		$sql = 'DELETE FROM ' . $table . '
			WHERE ' . $id_field . ' IN (' . implode(',', $where) . ')
				AND category_id IN (' . implode(',', $category_id) . ')';
		$this->db->sql_query($sql);

		$this->add_kb_log($group_id, $user_id, $category_id, 'LOG_LIBRARY_PERMISSION_DELETED');

		$url = $this->u_action . '&amp;action=setting_group_local&amp;category_id[]=' . implode('&amp;category_id[]=', $category_id);
		trigger_error($this->language->lang('AUTH_UPDATED') . adm_back_link($url));
	}
	/** END - Permission management functions */


	/** Search management functions
	 * Settings page
	 *
	 * @param string $id
	 * @param string $mode
	 */
	public function search_settings(string $id, string $mode): void
	{
		$submit = $this->request->is_set_post('submit');
		if ($submit && !check_form_key('kb_acp_search'))
		{
			trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}

		// Create num_articles
		if (empty($this->config['kb_num_articles']))
		{
			$sql = 'SELECT COUNT(article_id) as article_count
			FROM ' . $this->articles_table . '
			WHERE status <> ' . functions_kb::STATUS_DRAFT;
			$result = $this->db->sql_query($sql);
			$row = $this->db->sql_fetchrow($result);
			$this->config->set('kb_num_articles', $row['article_count']);
			$this->db->sql_freeresult($result);
		}

		$settings = [
			'kb_search'           => 'bool',
			'kb_per_page_search'  => 'integer:1',
			'kb_search_board'     => 'bool',
			'kb_search_board_max' => 'integer:1:50',
		];

		$search_options = '';
		foreach ($this->search_collection as $search)
		{
			// Only show available search backends
			if ($search->is_available())
			{
				$name = $search->get_name();
				$type = $search->get_type();

				$selected = ($this->config['kb_search_type'] === $type) ? ' selected="selected"' : '';
				$identifier = substr($type, strrpos($type, '\\') + 1);
				$search_options .= '<option value="' . $type . '"' . $selected;
				$search_options .= ' data-toggle-setting="#search_' . $identifier . '_settings">' . $name . '</option>';
			}
		}

		$cfg_array = ($this->request->is_set('config')) ? $this->request->variable('config', ['' => ''], true) : [];
		$updated = $this->request->variable('updated', false);

		foreach ($settings as $config_name => $var_type)
		{
			if (!isset($cfg_array[$config_name]))
			{
				continue;
			}

			// e.g. integer:4:12 (min 4, max 12)
			$var_type = explode(':', $var_type);

			$config_value = $cfg_array[$config_name];
			settype($config_value, $var_type[0]);

			if (isset($var_type[1]))
			{
				$config_value = max($var_type[1], $config_value);
			}

			if (isset($var_type[2]))
			{
				$config_value = min($var_type[2], $config_value);
			}

			// only change config if anything was actually changed
			if ($submit && ($this->config[$config_name] != $config_value))
			{
				$this->config->set($config_name, $config_value);
				$updated = true;
			}
		}

		if ($submit)
		{
			$extra_message = '';
			if ($updated)
			{
				$this->log->add('admin', $this->user->data['user_id'], $this->user->data['user_ip'], 'LOG_KB_CONFIG_SEARCH', time());
			}

			if (isset($cfg_array['kb_search_type']) && ($cfg_array['kb_search_type'] != $this->config['kb_search_type']))
			{
				$search = $this->search_factory->get($cfg_array['kb_search_type']);
				if (confirm_box(true))
				{
					// Initialize search backend, if $error is false means that everything is ok
					if (!($error = $search->init()))
					{
						$this->config->set('kb_search_type', $cfg_array['kb_search_type']);

						if (!$updated)
						{
							$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, 'LOG_CONFIG_SEARCH');
						}
						$extra_message = '<br>' . $this->language->lang('SWITCHED_SEARCH_BACKEND');
					}
					else
					{
						trigger_error($error . adm_back_link($this->u_action), E_USER_WARNING);
					}
				}
				else
				{
					// The confirmed request is checked against the form key at the
					// top of this method, so the token it was first submitted with
					// has to travel through the confirm page too.
					confirm_box(false, $this->language->lang('CONFIRM_SEARCH_BACKEND'), build_hidden_fields([
						'i'             => $id,
						'mode'          => $mode,
						'submit'        => true,
						'updated'       => $updated,
						'config'        => ['kb_search_type' => $cfg_array['kb_search_type']],
						'creation_time' => $this->request->variable('creation_time', 0),
						'form_token'    => $this->request->variable('form_token', ''),
					]));
				}
			}

			trigger_error($this->language->lang('CONFIG_UPDATED') . $extra_message . adm_back_link($this->u_action));
		}
		unset($cfg_array);

		$this->template->assign_vars([
			'S_SEARCH_TYPES'     => $search_options,
			'S_YES_SEARCH'       => (bool) $this->config['kb_search'],
			'S_SETTINGS'         => true,
			'PER_PAGE_KB_SEARCH' => ($this->config['kb_per_page_search']) ? $this->config['kb_per_page_search'] : 10,
			'S_YES_SEARCH_BOARD' => (bool) $this->config['kb_search_board'],
			'KB_SEARCH_BOARD_MAX' => ($this->config['kb_search_board_max']) ? (int) $this->config['kb_search_board_max'] : 5,

			'U_ACTION' => $this->u_action . '&amp;hash=' . generate_link_hash('kb_acp_search'),
		]);
	}

	/**
	 * Execute action depending on the action and state
	 *
	 * @param string $id
	 * @param string $mode
	 * @throws Exception
	 */
	public function search_index(string $id, string $mode): void
	{
		$action = $this->request->variable('action', '');
		$state = !empty($this->config['search_indexing_state']) ? explode(',', $this->config['search_indexing_state']) : [];

		if ($action && !$this->request->is_set_post('cancel'))
		{
			switch ($action)
			{
				case 'progress_bar':
					$this->display_progress_bar();
				break;

				case 'create':
				case 'delete':
					if ($this->request->is_set_post('action') || $this->request->is_set_post('continue'))
					{
						$this->require_form_key('kb_acp_search');
					}
					else if (empty($state) || $state[self::STATE_ACTION] !== $action || !check_link_hash($this->request->variable('hash', ''), 'kb_acp_search_' . $action))
					{
						trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
					}
					$this->index_action($id, $mode, $action, $state);
				break;

				default:
					trigger_error($this->language->lang('NO_ACTION') . adm_back_link($this->u_action), E_USER_WARNING);
			}
		}
		else
		{
			// If clicked to cancel the indexing progress (acp_search_index_inprogress form)
			if ($this->request->is_set_post('cancel'))
			{
				$this->require_form_key('kb_acp_search');
				$state = [];
				$this->save_state($state);
			}

			if (!empty($state))
			{
				$this->index_inprogress($state[self::STATE_ACTION]);
			}
			else
			{
				$this->index_overview();
			}
		}
	}

	/**
	 * @throws Exception
	 */
	private function index_overview(): void
	{
		foreach ($this->search_collection as $search)
		{
			$this->template->assign_block_vars('backend', [
				'NAME' => $search->get_name(),
				'TYPE' => $search->get_type(),

				'S_ACTIVE'        => $search->get_type() === $this->config['kb_search_type'],
				'S_HIDDEN_FIELDS' => build_hidden_fields(['kb_search_type' => $search->get_type()]),
				'S_INDEXED'       => $search->index_created(),
				'S_STATS'         => $search->index_stats(),
			]);
		}

		$this->template->assign_vars([
			'U_INDEX_ACTION'  => $this->u_action,
			'UA_PROGRESS_BAR' => addslashes($this->u_action . '&amp;action=progress_bar'),
		]);
	}

	/**
	 * Form to continue or cancel indexing process
	 *
	 * @param string $action Action in progress: 'create' or 'delete'
	 */
	private function index_inprogress(string $action): void
	{
		$this->template->assign_vars([
			'U_CONTINUE_INDEXING' => $this->u_action . '&amp;action=' . $action,
			'UA_PROGRESS_BAR'    => addslashes($this->u_action . '&amp;action=progress_bar'),
			'L_CONTINUE'         => ($action === 'create') ? $this->language->lang('CONTINUE_INDEXING') : $this->language->lang('CONTINUE_DELETING_INDEX'),
			'L_CONTINUE_EXPLAIN' => ($action === 'create') ? $this->language->lang('CONTINUE_INDEXING_EXPLAIN') : $this->language->lang('CONTINUE_DELETING_INDEX_EXPLAIN'),
			'S_ACTION'           => $action,
		]);
	}

	/**
	 * Progress that do the indexing/index removal, updating the page continuously until is finished
	 *
	 * @param string $id
	 * @param string $mode
	 * @param string $action
	 * @param array  $state
	 */
	private function index_action(string $id, string $mode, string $action, array $state): void
	{
		// For some this may be of help...
		ini_set('memory_limit', '128M');

		// Entering here for the first time
		if (empty($state))
		{
			if ($this->request->is_set_post('kb_search_type'))
			{
				$state = [
					self::STATE_SEARCH_TYPE  => $this->request->variable('kb_search_type', ''),
					self::STATE_ACTION       => $action,
					self::STATE_POST_COUNTER => 0,
				];
			}
			else
			{
				trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}

			$this->save_state($state); // Create new state in the database
		}

		$type = $state[self::STATE_SEARCH_TYPE];
		$action = $state[self::STATE_ACTION];
		$post_counter = &$state[self::STATE_POST_COUNTER];

		// Execute create/delete
		$search = $this->search_factory->get($type);

		try
		{
			$status = ($action == 'create') ? $search->create_index($post_counter) : $search->delete_index($post_counter);
			if ($status) // Status is not null, so action is in progress....
			{
				$this->save_state($state); // update $post_counter in $state in the database

				$u_action = append_sid($this->u_action, 'i=' . $id . '&mode=' . $mode . '&action=' . $action . '&hash=' . generate_link_hash('kb_acp_search_' . $action));
				meta_refresh(1, $u_action);

				$message_redirect = $this->language->lang(($action == 'create') ? 'SEARCH_INDEX_CREATE_REDIRECT' : 'SEARCH_INDEX_DELETE_REDIRECT', (int) $status['row_count'], $status['post_counter']);
				$message_rate = $this->language->lang(($action == 'create') ? 'SEARCH_INDEX_CREATE_REDIRECT_RATE' : 'SEARCH_INDEX_DELETE_REDIRECT_RATE', $status['rows_per_second']);
				trigger_error($message_redirect . $message_rate);
			}
		}
		catch (Exception $e)
		{
			$this->save_state([]); // Unexpected error, cancel action
			trigger_error($e->getMessage() . adm_back_link($this->u_action) . $this->close_popup_js(), E_USER_WARNING);
		}

		$search->tidy();

		$this->save_state([]); // finished operation, cancel action

		$log_operation = ($action == 'create') ? 'LOG_SEARCH_INDEX_CREATED' : 'LOG_SEARCH_INDEX_REMOVED';
		$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, $log_operation, false, [$search->get_name()]);

		$message = $this->language->lang(($action == 'create') ? 'SEARCH_INDEX_CREATED' : 'SEARCH_INDEX_REMOVED');
		trigger_error($message . adm_back_link($this->u_action) . $this->close_popup_js());
	}

	/**
	 * Popup window
	 */
	private function display_progress_bar(): void
	{
		$type = $this->request->variable('type', '');
		$l_type = ($type === 'create') ? 'INDEXING_IN_PROGRESS' : 'DELETING_INDEX_IN_PROGRESS';

		adm_page_header($this->language->lang($l_type));

		$this->template->set_filenames([
			'body' => 'progress_bar.html',
		]);

		$this->template->assign_vars([
			'L_PROGRESS'         => $this->language->lang($l_type),
			'L_PROGRESS_EXPLAIN' => $this->language->lang($l_type . '_EXPLAIN'),
		]);

		adm_page_footer();
	}

	/**
	 * Javascript code for closing the waiting screen (is attached to the trigger_errors)
	 *
	 * @return string
	 */
	private function close_popup_js(): string
	{
		return "<script type=\"text/javascript\">\n" .
			"// <![CDATA[\n" .
			"	close_waitscreen = 1;\n" .
			"// ]]>\n" .
			"</script>\n";
	}

	/**
	 * @param array $state
	 */
	private function save_state(array $state = []): void
	{
		ksort($state);

		$this->config->set('search_indexing_state', implode(',', $state), true);
	}
	/**
	 * END - Search management functions
	 */


	/**
	 * Set page url
	 *
	 * @param string $u_action Custom form action
	 * @return void
	 * @access public
	 */
	public function set_page_url(string $u_action): void
	{
		$this->u_action = $u_action;
	}

	/** Reject an invalid POST token before any state changes. */
	private function require_form_key(string $key): void
	{
		if (!check_form_key($key))
		{
			trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}
	}

	/** Accept a token-protected form submission or a hashed batch continuation. */
	private function validate_batch_request(string $key): bool
	{
		add_form_key($key);
		if ($this->request->is_set_post('submit'))
		{
			$this->require_form_key($key);
			return true;
		}
		if ($this->request->variable('submit', false))
		{
			if (!$this->request->variable('continue', false) || !check_link_hash($this->request->variable('hash', ''), $key))
			{
				trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}
			return true;
		}
		return false;
	}
}
