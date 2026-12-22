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

use phpbb\db\driver\driver_interface;
use phpbb\db\migration\exception as migration_exception;
use phpbb\db\tools\tools_interface;

/**
 * Moves this extension's tables from their old kb_* names to pmkb_* ones.
 *
 * The extension inherited the kb_* names from sheer/knowledgebase, and
 * kinerity/knowledgebase uses kb_articles and kb_categories too, with other
 * columns. Boards that already have this extension's (or Sheer's) kb_*
 * tables are flagged by migration legacy_tables_detect before any other
 * migration runs; on those boards every migration keeps working on the kb_*
 * names (name()), and migration legacy_tables_moved, the last one, copies
 * them to the pmkb_* names with every id kept and drops the old ones. Every
 * other board gets the pmkb_* names from the start.
 */
class legacy_tables
{
	/** Board setting that marks a board whose tables still have their kb_* names. */
	public const LEGACY_FLAG = 'kb_legacy_tables';

	/**
	 * Every table name the migrations use, new name => old name. kb_config
	 * only exists before version_2_0_0, which drops it, so it is never moved.
	 */
	public const OLD_NAMES = [
		'pmkb_articles'         => 'kb_articles',
		'pmkb_categories'       => 'kb_categories',
		'pmkb_log'              => 'kb_log',
		'pmkb_options'          => 'kb_options',
		'pmkb_groups'           => 'kb_groups',
		'pmkb_users'            => 'kb_users',
		'pmkb_attachments'      => 'kb_attachments',
		'pmkb_search_results'   => 'kb_search_results',
		'pmkb_wordmatch'        => 'kb_src_wrdmtch',
		'pmkb_wordlist'         => 'kb_src_wrdlist',
		'pmkb_fields'           => 'kb_fields',
		'pmkb_field_values'     => 'kb_field_values',
		'pmkb_art_revisions'    => 'kb_article_revisions',
		'pmkb_art_categories'   => 'kb_article_categories',
		'pmkb_art_co_authors'   => 'kb_article_co_authors',
		'pmkb_art_draft_edits'  => 'kb_article_draft_edits',
		'pmkb_art_field_values' => 'kb_article_field_values',
		'pmkb_config'           => 'kb_config',
	];

	/**
	 * Schema of every table legacy_tables_moved creates, as the migrations up
	 * to version_2_0_33 leave it. Frozen on purpose: later migrations change
	 * the pmkb_* tables after the move, like on any other board.
	 * tests/kb_legacy_tables_test.php checks it against the migrations.
	 */
	public const SCHEMA = [
		'pmkb_art_categories' => [
			'COLUMNS' => [
				'article_id'  => ['UINT', 0],
				'category_id' => ['UINT', 0],
			],
			'PRIMARY_KEY' => ['article_id', 'category_id'],
		],
		'pmkb_art_co_authors' => [
			'COLUMNS' => [
				'article_id'    => ['UINT', 0],
				'author_type'   => ['BOOL', 0],
				'author_ref_id' => ['UINT', 0],
			],
			'PRIMARY_KEY' => ['article_id', 'author_type', 'author_ref_id'],
		],
		'pmkb_art_draft_edits' => [
			'COLUMNS' => [
				'article_id'          => ['UINT', 0],
				'article_title'       => ['VCHAR:255', ''],
				'article_description' => ['VCHAR:255', ''],
				'article_body'        => ['MTEXT_UNI', ''],
				'bbcode_uid'          => ['VCHAR:10', ''],
				'bbcode_bitfield'     => ['VCHAR:32', ''],
				'redirect_url'        => ['VCHAR:255', ''],
				'edited_by'           => ['UINT', 0],
				'edited_date'         => ['UINT:11', 0],
				'article_markdown'    => ['BOOL', 0],
			],
			'PRIMARY_KEY' => 'article_id',
		],
		'pmkb_art_field_values' => [
			'COLUMNS' => [
				'article_id' => ['UINT', 0],
				'value_id'   => ['UINT', 0],
			],
			'PRIMARY_KEY' => ['article_id', 'value_id'],
		],
		'pmkb_art_revisions' => [
			'COLUMNS' => [
				'article_id'          => ['UINT', 0],
				'article_title'       => ['VCHAR:255', ''],
				'article_description' => ['VCHAR:255', ''],
				'article_body'        => ['MTEXT_UNI', ''],
				'bbcode_uid'          => ['VCHAR:10', ''],
				'bbcode_bitfield'     => ['VCHAR:32', ''],
				'submitted_by'        => ['UINT', 0],
				'submitted_date'      => ['UINT:11', 0],
				'redirect_url'        => ['VCHAR:255', ''],
				'article_markdown'    => ['BOOL', 0],
			],
			'PRIMARY_KEY' => 'article_id',
		],
		'pmkb_articles' => [
			'COLUMNS' => [
				'article_id'          => ['UINT', null, 'auto_increment'],
				'article_category_id' => ['UINT', 0],
				'approved'            => ['BOOL', 0],
				'article_title'       => ['VCHAR:255', ''],
				'article_description' => ['VCHAR:255', ''],
				'article_date'        => ['UINT:11', 0],
				'edit_date'           => ['UINT:11', 0],
				'author_id'           => ['UINT', 0],
				'author'              => ['VCHAR:255', ''],
				'bbcode_uid'          => ['VCHAR:10', ''],
				'article_body'        => ['MTEXT_UNI', ''],
				'topic_id'            => ['UINT', 0],
				'views'               => ['BINT', 0],
				'display_order'       => ['UINT', 0],
				'status'              => ['TINT:2', 0],
				'author_type'         => ['BOOL', 0],
				'assigned_team_id'    => ['UINT', 0],
				'is_redirect'         => ['BOOL', 0],
				'redirect_url'        => ['VCHAR:255', ''],
				'changelog_topic_id'  => ['UINT', 0],
				'article_markdown'    => ['BOOL', 0],
			],
			'PRIMARY_KEY' => 'article_id',
			'KEYS' => [
				'topic_id'  => ['INDEX', 'topic_id'],
				'author_id' => ['INDEX', 'author_id'],
				'author'    => ['INDEX', 'author'],
			],
		],
		'pmkb_attachments' => [
			'COLUMNS' => [
				'attach_id'         => ['UINT', null, 'auto_increment'],
				'article_id'        => ['UINT', 0],
				'poster_id'         => ['UINT', 0],
				'is_orphan'         => ['BOOL', 1],
				'physical_filename' => ['VCHAR:255', ''],
				'real_filename'     => ['VCHAR:255', ''],
				'download_count'    => ['UINT', 0],
				'attach_comment'    => ['MTEXT_UNI', ''],
				'extension'         => ['VCHAR:100', ''],
				'mimetype'          => ['VCHAR:100', ''],
				'filesize'          => ['UINT:20', 0],
				'filetime'          => ['UINT:11', 0],
				'thumbnail'         => ['BOOL', 0],
			],
			'PRIMARY_KEY' => 'attach_id',
			'KEYS' => [
				'filetime'  => ['INDEX', 'filetime'],
				'poster_id' => ['INDEX', 'poster_id'],
				'is_orphan' => ['INDEX', 'is_orphan'],
			],
		],
		'pmkb_categories' => [
			'COLUMNS' => [
				'category_id'      => ['UINT', null, 'auto_increment'],
				'parent_id'        => ['UINT', 0],
				'left_id'          => ['UINT', 0],
				'right_id'         => ['UINT', 0],
				'category_parents' => ['MTEXT_UNI', ''],
				'category_name'    => ['VCHAR:255', ''],
				'category_details' => ['VCHAR:255', ''],
				'number_articles'  => ['USINT', 0],
				'default_team_id'  => ['UINT', 0],
			],
			'PRIMARY_KEY' => 'category_id',
			'KEYS' => [
				'left_id'  => ['INDEX', 'left_id'],
				'right_id' => ['INDEX', 'right_id'],
			],
		],
		'pmkb_field_values' => [
			'COLUMNS' => [
				'value_id'      => ['UINT', null, 'auto_increment'],
				'field_id'      => ['UINT', 0],
				'value_label'   => ['VCHAR:255', ''],
				'enabled'       => ['BOOL', 1],
				'display_order' => ['UINT', 0],
			],
			'PRIMARY_KEY' => 'value_id',
			'KEYS' => [
				'field_id' => ['INDEX', 'field_id'],
			],
		],
		'pmkb_fields' => [
			'COLUMNS' => [
				'field_id'       => ['UINT', null, 'auto_increment'],
				'field_key'      => ['VCHAR:100', ''],
				'field_name'     => ['VCHAR:255', ''],
				'field_type'     => ['VCHAR:255', ''],
				'enabled'        => ['BOOL', 1],
				'field_required' => ['BOOL', 0],
			],
			'PRIMARY_KEY' => 'field_id',
			'KEYS' => [
				'field_key' => ['UNIQUE', 'field_key'],
			],
		],
		'pmkb_groups' => [
			'COLUMNS' => [
				'group_id'       => ['UINT', 0],
				'category_id'    => ['UINT', 0],
				'auth_option_id' => ['UINT', 0],
				'auth_setting'   => ['TINT:2', 0],
			],
			'KEYS' => [
				'group_id'       => ['INDEX', 'group_id'],
				'auth_option_id' => ['INDEX', 'auth_option_id'],
			],
		],
		'pmkb_log' => [
			'COLUMNS' => [
				'log_id'        => ['UINT', null, 'auto_increment'],
				'log_type'      => ['TINT:4', 0],
				'user_id'       => ['UINT', 0],
				'forum_id'      => ['UINT', 0],
				'reportee_id'   => ['UINT', 0],
				'topic_id'      => ['UINT', 0],
				'log_ip'        => ['VCHAR:40', ''],
				'log_time'      => ['UINT:11', 0],
				'log_operation' => ['TEXT', ''],
				'log_data'      => ['MTEXT_UNI', ''],
				'post_id'       => ['UINT', 0],
			],
			'PRIMARY_KEY' => 'log_id',
			'KEYS' => [
				'log_type'    => ['INDEX', 'log_type'],
				'forum_id'    => ['INDEX', 'forum_id'],
				'topic_id'    => ['INDEX', 'topic_id'],
				'reportee_id' => ['INDEX', 'reportee_id'],
				'user_id'     => ['INDEX', 'user_id'],
			],
		],
		'pmkb_options' => [
			'COLUMNS' => [
				'auth_option_id' => ['UINT', null, 'auto_increment'],
				'auth_option'    => ['VCHAR:50', ''],
				'is_global'      => ['BOOL', 0],
				'is_local'       => ['BOOL', 1],
			],
			'PRIMARY_KEY' => 'auth_option_id',
			'KEYS' => [
				'auth_option' => ['UNIQUE', 'auth_option'],
			],
		],
		'pmkb_search_results' => [
			'COLUMNS' => [
				'search_key'      => ['VCHAR:32', 0],
				'search_time'     => ['UINT:11', 0],
				'search_keywords' => ['MTEXT_UNI', ''],
				'search_authors'  => ['MTEXT_UNI', ''],
			],
			'PRIMARY_KEY' => 'search_key',
		],
		'pmkb_wordlist' => [
			'COLUMNS' => [
				'word_id'     => ['UINT', null, 'auto_increment'],
				'word_text'   => ['VCHAR_UNI', ''],
				'word_common' => ['BOOL', 0],
				'word_count'  => ['UINT', 0],
			],
			'PRIMARY_KEY' => 'word_id',
			'KEYS' => [
				'word_text'  => ['UNIQUE', 'word_text'],
				'word_count' => ['INDEX', 'word_count'],
			],
		],
		'pmkb_wordmatch' => [
			'COLUMNS' => [
				'article_id'  => ['UINT', 0],
				'word_id'     => ['UINT', 0],
				'title_match' => ['BOOL', 0],
				'descr_match' => ['BOOL', 0],
			],
			'KEYS' => [
				'word_id'    => ['INDEX', 'word_id'],
				'article_id' => ['INDEX', 'article_id'],
				'un_mtch'    => ['UNIQUE', ['article_id', 'word_id', 'title_match', 'descr_match']],
			],
		],
		'pmkb_users' => [
			'COLUMNS' => [
				'user_id'        => ['UINT', 0],
				'category_id'    => ['UINT', 0],
				'auth_option_id' => ['UINT', 0],
				'auth_setting'   => ['TINT:2', 0],
			],
			'KEYS' => [
				'user_id'        => ['INDEX', 'user_id'],
				'auth_option_id' => ['INDEX', 'auth_option_id'],
			],
		],
	];

	protected driver_interface $db;
	protected tools_interface $db_tools;
	protected string $table_prefix;

	/**
	 * @param driver_interface $db
	 * @param tools_interface  $db_tools
	 * @param string           $table_prefix The board's table prefix, such as phpbb_
	 */
	public function __construct(driver_interface $db, tools_interface $db_tools, string $table_prefix)
	{
		$this->db = $db;
		$this->db_tools = $db_tools;
		$this->table_prefix = $table_prefix;
	}

	/**
	 * The full name to use for one of this extension's tables on this board.
	 *
	 * @param \ArrayAccess|array $config       The board's settings
	 * @param string             $table_prefix The board's table prefix
	 * @param string             $name         The table's pmkb_* name, without the prefix
	 * @return string
	 */
	public static function name($config, string $table_prefix, string $name): string
	{
		if (!empty($config[self::LEGACY_FLAG]) && isset(self::OLD_NAMES[$name]))
		{
			return $table_prefix . self::OLD_NAMES[$name];
		}

		return $table_prefix . $name;
	}

	/**
	 * Whether this board has this extension's (or Sheer's) tables under the
	 * old names. kinerity/knowledgebase uses kb_articles and kb_categories too,
	 * so the tables must show this extension's own columns, which every
	 * version of it has had since Sheer's first migration and kinerity's never
	 * had: article_category_id in kb_articles and category_details in
	 * kb_categories. kinerity's kb_articles has article_poster_id, which this
	 * extension's never had, so its tables never count.
	 *
	 * @return bool
	 */
	public function present(): bool
	{
		$articles = $this->table_prefix . self::OLD_NAMES['pmkb_articles'];
		$categories = $this->table_prefix . self::OLD_NAMES['pmkb_categories'];

		return $this->db_tools->sql_table_exists($articles)
			&& $this->db_tools->sql_table_exists($categories)
			&& $this->db_tools->sql_column_exists($articles, 'article_category_id')
			&& $this->db_tools->sql_column_exists($categories, 'category_details')
			&& !$this->db_tools->sql_column_exists($articles, 'article_poster_id');
	}

	/**
	 * Move the next table that still has its old name. A table whose copy
	 * stopped part way (a time-out) is copied again from the start, since the
	 * old table is only dropped once the copy holds every row.
	 *
	 * @param mixed $state What the previous call returned (anything else on the first call)
	 * @return array|true State for the next call, or true when every table is moved
	 * @throws migration_exception When a copy does not hold every row; the old table is kept
	 */
	public function move($state)
	{
		$done = is_array($state) ? ($state['done'] ?? []) : [];

		foreach (array_keys(self::SCHEMA) as $name)
		{
			if (in_array($name, $done, true))
			{
				continue;
			}

			$this->move_table($name);
			$done[] = $name;

			return ['done' => $done];
		}

		return true;
	}

	/**
	 * Copy one old table to its new name, every row with its id, then drop it.
	 *
	 * @param string $name The table's pmkb_* name
	 * @return void
	 * @throws migration_exception When the copy does not hold every row
	 */
	protected function move_table(string $name): void
	{
		$old = $this->table_prefix . self::OLD_NAMES[$name];
		$new = $this->table_prefix . $name;

		if (!$this->db_tools->sql_table_exists($old))
		{
			return;
		}

		// What an earlier attempt left; the old table still has everything
		if ($this->db_tools->sql_table_exists($new))
		{
			$this->db_tools->sql_table_drop($new);
			$this->drop_leftover_sequence($new);
		}

		$schema = self::SCHEMA[$name];
		$this->db_tools->sql_create_table($new, $schema);

		$old_columns = array_map('strtolower', array_keys($this->db_tools->sql_list_columns($old)));
		$columns = array_values(array_filter(array_keys($schema['COLUMNS']), static function ($column) use ($old_columns) {
			return in_array(strtolower($column), $old_columns, true);
		}));
		$id_column = self::auto_increment_column($schema);
		$mssql = strpos($this->db->get_sql_layer(), 'mssql') === 0;

		if ($id_column && $mssql)
		{
			$this->execute('SET IDENTITY_INSERT ' . $new . ' ON');
		}

		$this->execute('INSERT INTO ' . $new . ' (' . implode(', ', $columns) . ')
			SELECT ' . implode(', ', $columns) . '
			FROM ' . $old);

		if ($id_column && $mssql)
		{
			$this->execute('SET IDENTITY_INSERT ' . $new . ' OFF');
		}

		if ($id_column)
		{
			$this->continue_ids_after_copy($new, $id_column);
		}

		$this->copy_search_indexes($old, $new);

		$old_rows = $this->count_rows($old);
		$new_rows = $this->count_rows($new);
		if ($old_rows !== $new_rows)
		{
			throw new migration_exception('The Knowledge Base copied ' . $new_rows . ' of the ' . $old_rows . ' rows of ' . $old . ' into ' . $new . '. Nothing was removed; enable the extension again to retry.');
		}

		$this->db_tools->sql_table_drop($old);
		$this->drop_leftover_sequence($old);
	}

	/**
	 * @param array $schema A table schema as in SCHEMA
	 * @return string The auto-increment column, or '' when there is none
	 */
	public static function auto_increment_column(array $schema): string
	{
		foreach ($schema['COLUMNS'] as $column => $definition)
		{
			if (isset($definition[2]) && $definition[2] === 'auto_increment')
			{
				return $column;
			}
		}

		return '';
	}

	/**
	 * Make the next new row's id follow the highest copied one. MySQL,
	 * MariaDB, SQLite and MSSQL do this themselves when rows are inserted
	 * with their ids; a PostgreSQL sequence has to be moved on by hand.
	 *
	 * @param string $table
	 * @param string $column The auto-increment column
	 * @return void
	 */
	protected function continue_ids_after_copy(string $table, string $column): void
	{
		if ($this->db->get_sql_layer() !== 'postgres')
		{
			return;
		}

		// phpBB 3.3 names the sequence {table}_seq; phpBB 4.0 lets the
		// database name it, which pg_get_serial_sequence() finds
		$sequence = (string) $this->value("SELECT pg_get_serial_sequence('" . $this->db->sql_escape($table) . "', '" . $this->db->sql_escape($column) . "') AS sequence_name");
		if ($sequence === '')
		{
			$sequence = $table . '_seq';
		}

		$max = $this->max_value($table, $column);
		if ($max > 0)
		{
			$this->value("SELECT setval('" . $this->db->sql_escape($sequence) . "', " . $max . ', true)');
		}
	}

	/**
	 * Re-create on the new table the full-text indexes the MySQL and
	 * PostgreSQL search backends added to the old one (search/backend), so
	 * search keeps working without the admin re-creating the index. They are
	 * not in SCHEMA because the backends add them only when the admin creates
	 * the search index.
	 *
	 * @param string $old The old table, still there
	 * @param string $new Its copy
	 * @return void
	 */
	protected function copy_search_indexes(string $old, string $new): void
	{
		$layer = $this->db->get_sql_layer();

		if (strpos($layer, 'mysql') === 0)
		{
			$indexes = [];
			foreach ($this->rows('SHOW INDEX FROM ' . $old) as $row)
			{
				if (strtoupper((string) $row['Index_type']) === 'FULLTEXT')
				{
					$indexes[(string) $row['Key_name']][(int) $row['Seq_in_index']] = (string) $row['Column_name'];
				}
			}

			foreach ($indexes as $key => $columns)
			{
				ksort($columns);
				$this->execute('ALTER TABLE ' . $new . ' ADD FULLTEXT ' . $key . ' (' . implode(', ', $columns) . ')');
			}
		}
		else if ($layer === 'postgres')
		{
			// The backend names them {articles table}_{text search config}_{column}
			$indexes = $this->rows("SELECT indexname, indexdef
				FROM pg_indexes
				WHERE tablename = '" . $this->db->sql_escape($old) . "'
					AND indexdef LIKE '%to_tsvector%'");

			foreach ($indexes as $row)
			{
				$name = (string) $row['indexname'];
				$new_name = strpos($name, $old . '_') === 0 ? $new . substr($name, strlen($old)) : $new . '_' . $name;
				$definition = preg_replace(
					'/^CREATE INDEX \S+ ON (\S+\.)?' . preg_quote($old, '/') . ' /',
					'CREATE INDEX ' . $new_name . ' ON $1' . $new . ' ',
					(string) $row['indexdef']
				);
				$this->execute($definition);
			}
		}
	}

	/**
	 * On PostgreSQL, phpBB 3.3 gives an auto-increment column a sequence
	 * named after its table that dropping the table does not always remove.
	 *
	 * @param string $table A table that has just been dropped
	 * @return void
	 */
	protected function drop_leftover_sequence(string $table): void
	{
		if ($this->db->get_sql_layer() === 'postgres')
		{
			$this->execute('DROP SEQUENCE IF EXISTS ' . $table . '_seq');
		}
	}

	/**
	 * @param string $table
	 * @return int
	 */
	protected function count_rows(string $table): int
	{
		return (int) $this->value('SELECT COUNT(*) AS total FROM ' . $table);
	}

	/**
	 * @param string $table
	 * @param string $column
	 * @return int
	 */
	protected function max_value(string $table, string $column): int
	{
		return (int) $this->value('SELECT MAX(' . $column . ') AS max_value FROM ' . $table);
	}

	/**
	 * The connection the move's own queries go through: the database tools'
	 * connection on phpBB 4.0, phpBB's own on 3.3.
	 *
	 * phpBB 4.0's database tools (Doctrine) open a second connection to the
	 * database. On SQLite a read on phpBB's connection can keep the file
	 * locked after its result is freed, and the tools' next DROP TABLE then
	 * fails with "database is locked". Running every query of the move on the
	 * tools' connection keeps it to one connection. On phpBB 3.3 the tools
	 * use phpBB's connection already.
	 *
	 * @return \Doctrine\DBAL\Connection|null The Doctrine connection, or null to use phpBB's
	 */
	protected function doctrine_connection()
	{
		return $this->db_tools instanceof \phpbb\db\tools\doctrine ? $this->db_tools->get_connection() : null;
	}

	/**
	 * Run a statement that returns no rows.
	 *
	 * @param string $sql
	 * @return void
	 */
	protected function execute(string $sql): void
	{
		$connection = $this->doctrine_connection();
		if ($connection)
		{
			$connection->executeStatement($sql);
			return;
		}

		$this->db->sql_query($sql);
	}

	/**
	 * All rows of a query, as arrays keyed by column name.
	 *
	 * @param string $sql
	 * @return array
	 */
	protected function rows(string $sql): array
	{
		$connection = $this->doctrine_connection();
		if ($connection)
		{
			return $connection->fetchAllAssociative($sql);
		}

		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		return $rows;
	}

	/**
	 * The first column of a query's first row.
	 *
	 * @param string $sql
	 * @return mixed The value, or false when there is no row
	 */
	protected function value(string $sql)
	{
		$connection = $this->doctrine_connection();
		if ($connection)
		{
			return $connection->fetchOne($sql);
		}

		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $row ? reset($row) : false;
	}
}
