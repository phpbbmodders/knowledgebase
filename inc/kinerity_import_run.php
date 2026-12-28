<?php
/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\knowledgebase\inc;

use phpbb\auth\auth;
use phpbb\cache\driver\driver_interface as cache_interface;
use phpbb\config\config;
use phpbb\config\db_text;
use phpbb\db\driver\driver_interface;
use phpbb\db\tools\tools_interface;
use phpbb\exception\runtime_exception;
use phpbb\lock\flock;

/**
 * Runs the kinerity/knowledgebase import for the ACP's Import page, a few
 * seconds per page load, and keeps track of where it stands in the
 * kinerity_import::STATE_CONFIG setting. The work itself is kinerity_import's.
 *
 * Every step holds a file lock, so two page loads never work at once. The
 * lock ends with its request, even one that is cut off.
 */
class kinerity_import_run
{
	/** Seconds of work per page load; the batch under way is finished first. */
	public const SECONDS_PER_PAGE = 8;

	protected driver_interface $db;
	protected tools_interface $db_tools;
	protected config $config;
	protected db_text $config_text;
	protected cache_interface $cache;
	protected auth $auth;
	protected string $table_prefix;
	protected string $lock_path;

	/**
	 * @param driver_interface $db
	 * @param tools_interface  $db_tools
	 * @param config           $config
	 * @param db_text          $config_text
	 * @param cache_interface  $cache
	 * @param auth             $auth
	 * @param string           $table_prefix The board's table prefix
	 * @param string           $cache_dir    The board's cache folder, for the lock file
	 */
	public function __construct(driver_interface $db, tools_interface $db_tools, config $config, db_text $config_text, cache_interface $cache, auth $auth, string $table_prefix, string $cache_dir)
	{
		$this->db = $db;
		$this->db_tools = $db_tools;
		$this->config = $config;
		$this->config_text = $config_text;
		$this->cache = $cache;
		$this->auth = $auth;
		$this->table_prefix = $table_prefix;
		$this->lock_path = $cache_dir . 'kb_kinerity_import';

		// phpBB 4.0's tools name indexes by the table name without its prefix,
		// which only phpBB's migrator tells them
		if (method_exists($db_tools, 'set_table_prefix'))
		{
			$db_tools->set_table_prefix($table_prefix);
		}
	}

	/**
	 * @return int One of kinerity_import's STATE_* values
	 */
	public function state(): int
	{
		return (int) $this->config[kinerity_import::STATE_CONFIG];
	}

	/**
	 * @return bool Whether an import was started and is not finished
	 */
	public function is_running(): bool
	{
		return $this->state() === kinerity_import::STATE_RUNNING;
	}

	/**
	 * @return bool Whether there is anything to import
	 */
	public function has_data(): bool
	{
		return $this->importer()->has_data();
	}

	/**
	 * @return array See kinerity_import::progress()
	 */
	public function progress(): array
	{
		return $this->importer()->progress();
	}

	/**
	 * Start a waiting import: copy kinerity's tables as they are now to the
	 * working tables. If the copying is cut off, the import still waits, and
	 * starting it again copies everything again.
	 *
	 * @return bool Whether this call started it; false when another one already had
	 * @throws runtime_exception When there is nothing to import or a copy is incomplete
	 */
	public function start(): bool
	{
		return $this->locked(function (): bool
		{
			if ($this->state() !== kinerity_import::STATE_WAITING)
			{
				return false;
			}

			$importer = $this->importer();
			if (!$importer->has_data())
			{
				throw new runtime_exception('KB_IMPORT_NO_DATA');
			}

			$importer->set_aside();
			$importer->reset_import_markers();
			$this->config->set(kinerity_import::STATE_CONFIG, kinerity_import::STATE_RUNNING);

			return true;
		});
	}

	/**
	 * Carry on with a running import for a few seconds.
	 *
	 * @return bool Whether this call finished the import
	 */
	public function work(): bool
	{
		return $this->locked(function (): bool
		{
			if (!$this->is_running())
			{
				return false;
			}

			$importer = $this->importer();
			$stop_at = microtime(true) + static::SECONDS_PER_PAGE;
			foreach (['import_categories', 'import_articles'] as $step)
			{
				$state = null;
				while (($state = $importer->$step($state)) !== true)
				{
					if (microtime(true) >= $stop_at)
					{
						$this->clear_caches();
						return false;
					}
				}
			}

			$importer->finish();
			$this->update_article_total();
			$this->show_intro();
			$this->auth->acl_clear_prefetch();
			$this->config->set(kinerity_import::STATE_CONFIG, kinerity_import::STATE_FINISHED);
			$this->clear_caches();

			return true;
		});
	}

	/**
	 * Stop offering or running the import. Nothing is deleted: what was
	 * imported stays, and so do kinerity's tables and the working tables.
	 *
	 * @return void
	 */
	public function hide(): void
	{
		$this->locked(function (): bool
		{
			if ($this->is_running())
			{
				// The last step, which counts the articles, never comes
				$this->importer()->update_article_counts();
				$this->update_article_total();
			}
			$this->config->set(kinerity_import::STATE_CONFIG, kinerity_import::STATE_NONE);
			return true;
		});
	}

	/**
	 * Run a step while no other request runs one, on the state as it is once
	 * the other one is done.
	 *
	 * @param callable $step
	 * @return bool What the step returned
	 * @throws runtime_exception When the lock file cannot be used
	 */
	protected function locked(callable $step): bool
	{
		$lock = new flock($this->lock_path);
		if (!$lock->acquire())
		{
			throw new runtime_exception('KB_IMPORT_NO_LOCK');
		}

		try
		{
			$sql = 'SELECT config_value
				FROM ' . $this->table_prefix . "config
				WHERE config_name = '" . $this->db->sql_escape(kinerity_import::STATE_CONFIG) . "'";
			$result = $this->db->sql_query($sql);
			$this->config[kinerity_import::STATE_CONFIG] = (int) $this->db->sql_fetchfield('config_value');
			$this->db->sql_freeresult($result);

			return $step();
		}
		finally
		{
			$lock->release();
		}
	}

	/**
	 * @return kinerity_import
	 */
	protected function importer(): kinerity_import
	{
		return new kinerity_import($this->db, $this->db_tools, $this->table_prefix, (string) $this->config['default_lang'], $this->config);
	}

	/**
	 * Set the board-wide article total the search uses, drafts left out as
	 * on the ACP's search page.
	 *
	 * @return void
	 */
	protected function update_article_total(): void
	{
		$sql = 'SELECT COUNT(article_id) AS total
			FROM ' . $this->table('pmkb_articles') . '
			WHERE status <> ' . functions_kb::STATUS_DRAFT;
		$result = $this->db->sql_query($sql);
		$total = (int) $this->db->sql_fetchfield('total');
		$this->db->sql_freeresult($result);

		$this->config->set('kb_num_articles', $total, false);
	}

	/**
	 * Switch the introduction on, as kinerity always showed it. It starts
	 * with kinerity's text; one the admin has written is left as it is.
	 *
	 * @return void
	 */
	protected function show_intro(): void
	{
		$default = intro::stored_plain_text(default_content::lang((string) $this->config['default_lang'], 'KB_INTRO_DEFAULT_TEXT'));
		if ((string) $this->config_text->get('kb_intro_text') === $default)
		{
			$this->config->set('kb_intro_enabled', 1);
		}
	}

	/**
	 * Forget the cached lists of categories and articles.
	 *
	 * @return void
	 */
	protected function clear_caches(): void
	{
		$this->cache->destroy('sql', $this->table('pmkb_categories'));
		$this->cache->destroy('sql', $this->table('pmkb_articles'));
	}

	/**
	 * @param string $name One of this extension's tables, by its pmkb_* name
	 * @return string The full table name on this board
	 */
	protected function table(string $name): string
	{
		return legacy_tables::name($this->config, $this->table_prefix, $name);
	}
}
