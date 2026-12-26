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

require_once __DIR__ . '/kb_extensions_test.php';
require_once __DIR__ . '/legacy_schema_builder.php';
if (!defined('CONFIG_TABLE')) define('CONFIG_TABLE', 'phpbb_config');

use phpbbmodders\knowledgebase\tests\legacy_schema_builder;

/**
 * The move from the old kb_* table names to pmkb_* (inc/legacy_tables.php,
 * migrations legacy_tables_detect and legacy_tables_moved).
 */
class kb_legacy_tables_test extends \PHPUnit\Framework\TestCase
{
	/** Longest table name after the board prefix (Oracle's 30, less phpBB's 6-character Oracle prefix). */
	private const MAX_NAME = 24;

	/** The same for a table with an auto-increment column, which also gets a {table}_seq sequence. */
	private const MAX_NAME_AUTO_INCREMENT = 20;

	private $db;
	private $tools;
	private $sqlite_fixture;

	protected function tearDown(): void
	{
		if ($this->tools instanceof \phpbb\db\tools\doctrine) $this->tools->get_connection()->close();
		if ($this->db) $this->db->sql_close();
		if ($this->sqlite_fixture) @unlink($this->sqlite_fixture);
	}

	public static function engines()
	{
		return [['sqlite'], ['mysql'], ['postgres']];
	}

	private function connect(string $engine): void
	{
		if ($engine === 'sqlite')
		{
			$this->db = new \phpbb\db\driver\sqlite3();
			if (class_exists(\phpbb\db\tools\doctrine::class))
			{
				$this->sqlite_fixture = tempnam(sys_get_temp_dir(), 'kb-legacy-tables-');
				$this->assertTrue($this->db->sql_connect($this->sqlite_fixture, '', '', ''));
				$this->tools = new \phpbb\db\tools\doctrine(\phpbb\db\doctrine\connection_factory::get_connection_from_params('sqlite3', $this->sqlite_fixture));
				$this->tools->set_table_prefix('phpbb_');
			}
			else
			{
				$this->assertTrue($this->db->sql_connect(':memory:', '', '', ''));
				$this->tools = new \phpbb\db\tools\sqlite3($this->db);
			}
			return;
		}

		$port = getenv('KB_TEST_' . strtoupper($engine) . '_PORT');
		if (!$port) $this->markTestSkipped('Set the fixture database port to run integration tests');
		$this->assertTrue(ctype_digit($port));
		$this->db = $engine === 'mysql' ? new \phpbb\db\driver\mysqli() : new \phpbb\db\driver\postgres();
		$this->assertIsObject($this->db->sql_connect('127.0.0.1', $engine === 'mysql' ? 'root' : 'postgres', '', 'kb_fixture', (int) $port));
		if (class_exists(\phpbb\db\tools\doctrine::class))
		{
			$this->tools = new \phpbb\db\tools\doctrine(\phpbb\db\doctrine\connection_factory::get_connection_from_params(
				$engine === 'mysql' ? 'mysqli' : 'postgres', '127.0.0.1', $engine === 'mysql' ? 'root' : 'postgres', '', 'kb_fixture', $port
			));
			$this->tools->set_table_prefix('phpbb_');
		}
		else
		{
			$this->tools = $engine === 'mysql' ? new \phpbb\db\tools\tools($this->db) : new \phpbb\db\tools\postgres($this->db);
		}

		foreach (array_merge(array_keys(legacy_tables::OLD_NAMES), array_values(legacy_tables::OLD_NAMES)) as $name)
		{
			if ($this->tools->sql_table_exists('phpbb_' . $name)) $this->tools->sql_table_drop('phpbb_' . $name);
			if ($engine === 'postgres') $this->db->sql_query('DROP SEQUENCE IF EXISTS phpbb_' . $name . '_seq');
		}
	}

	public function test_the_frozen_schema_is_what_the_migrations_build()
	{
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$tools = $this->createMock(\phpbb\db\tools\tools_interface::class);
		$built = legacy_schema_builder::build('\phpbbmodders\knowledgebase\migrations\legacy_tables_moved', new \phpbb\config\config([]), $db, $tools, 'phpbb_');

		$expected = [];
		foreach ($built as $table => $schema)
		{
			$expected[substr($table, strlen('phpbb_'))] = $schema;
		}
		ksort($expected);
		$frozen = legacy_tables::SCHEMA;
		ksort($frozen);

		$this->assertSame($expected, $frozen);
	}

	public function test_every_table_has_a_new_name_an_old_name_and_a_parameter()
	{
		$parameters = [];
		foreach (file(dirname(__DIR__) . '/config/tables.yml') as $line)
		{
			if (preg_match("/%core\\.table_prefix%([a-z_]+)'/", $line, $match)) $parameters[] = $match[1];
		}
		sort($parameters);
		$schema = array_keys(legacy_tables::SCHEMA);
		sort($schema);

		$this->assertSame($schema, $parameters);
		foreach ($schema as $name)
		{
			$this->assertArrayHasKey($name, legacy_tables::OLD_NAMES);
			$this->assertStringStartsWith('pmkb_', $name);
			$this->assertStringStartsWith('kb_', legacy_tables::OLD_NAMES[$name]);
		}
	}

	public function test_table_names_fit_the_shortest_database_name_limit()
	{
		foreach (legacy_tables::SCHEMA as $name => $schema)
		{
			$limit = legacy_tables::auto_increment_column($schema) ? self::MAX_NAME_AUTO_INCREMENT : self::MAX_NAME;
			$this->assertLessThanOrEqual($limit, strlen($name), $name);
		}
	}

	public function test_phpbb_4_short_table_names_are_unique()
	{
		// phpBB 4.0 names indexes after a shortened table name
		// (\phpbb\db\doctrine\table_helper::generate_shortname), so two tables
		// with the same short name would clash on an index name
		$short = [];
		foreach (array_keys(legacy_tables::SCHEMA) as $name)
		{
			$value = preg_replace('/([^aeiou_])([aeiou]+)/i', '$1', $name);
			$value = str_replace('_', '', $value);
			$value = preg_replace('/(.+)\\1+/i', '$1', $value);
			$short[$name] = substr($value, 0, 10);
		}

		$this->assertSame(array_values($short), array_values(array_unique($short)), print_r($short, true));
	}

	public function test_names_follow_the_flag()
	{
		$this->assertSame('phpbb_pmkb_art_revisions', legacy_tables::name(['kb_version' => '2.0.33'], 'phpbb_', 'pmkb_art_revisions'));
		$this->assertSame('phpbb_kb_article_revisions', legacy_tables::name([legacy_tables::LEGACY_FLAG => 1], 'phpbb_', 'pmkb_art_revisions'));
		$this->assertSame('phpbb_kb_config', legacy_tables::name([legacy_tables::LEGACY_FLAG => '1'], 'phpbb_', 'pmkb_config'));
		$this->assertSame('phpbb_pmkb_articles', legacy_tables::name([legacy_tables::LEGACY_FLAG => '0'], 'phpbb_', 'pmkb_articles'));
	}

	public function test_the_migrations_run_in_the_right_order()
	{
		$this->assertSame(['\phpbb\db\migration\data\v310\dev'], \phpbbmodders\knowledgebase\migrations\legacy_tables_detect::depends_on());
		$this->assertContains('\phpbbmodders\knowledgebase\migrations\legacy_tables_detect', \phpbbmodders\knowledgebase\migrations\version_1_0_0::depends_on());
		$this->assertContains('\phpbbmodders\knowledgebase\migrations\legacy_tables_detect', \phpbbmodders\knowledgebase\migrations\legacy_tables_moved::depends_on());

		// legacy_tables_moved comes after every other migration of this extension
		$others = [];
		foreach (glob(dirname(__DIR__) . '/migrations/*.php') as $file)
		{
			$class = basename($file, '.php');
			if ($class !== 'legacy_tables_moved') $others[] = $class;
		}
		$after = [];
		$queue = ['legacy_tables_moved'];
		while ($queue)
		{
			foreach (('\phpbbmodders\knowledgebase\migrations\\' . array_shift($queue))::depends_on() as $dependency)
			{
				if (preg_match('/^\\\\phpbbmodders\\\\knowledgebase\\\\migrations\\\\(\w+)$/', $dependency, $match) && !in_array($match[1], $after, true))
				{
					$after[] = $match[1];
					$queue[] = $match[1];
				}
			}
		}
		sort($others);
		sort($after);
		$this->assertSame($others, $after);
	}

	/**
	 * Drop an old table, and on PostgreSQL the sequence phpBB 3.3 gave it.
	 *
	 * @param string $engine The database engine of the test
	 * @param string $name   The table name without prefix
	 */
	protected function drop_old_table(string $engine, string $name): void
	{
		$this->tools->sql_table_drop('phpbb_' . $name);
		if ($engine === 'postgres')
		{
			$this->db->sql_query('DROP SEQUENCE IF EXISTS phpbb_' . $name . '_seq');
		}
	}

	/** @dataProvider engines */
	public function test_only_this_extensions_old_tables_count($engine)
	{
		$this->connect($engine);
		$tables = new legacy_tables($this->db, $this->tools, 'phpbb_');
		$this->assertFalse($tables->present());

		// kinerity's tables are not this extension's
		$this->tools->sql_create_table('phpbb_kb_articles', ['COLUMNS' => ['article_id' => ['UINT', null, 'auto_increment'], 'article_poster_id' => ['UINT', 0], 'category_id' => ['UINT', 0]], 'PRIMARY_KEY' => 'article_id']);
		$this->tools->sql_create_table('phpbb_kb_categories', ['COLUMNS' => ['category_id' => ['UINT', null, 'auto_increment'], 'category_description' => ['MTEXT_UNI', '']], 'PRIMARY_KEY' => 'category_id']);
		$this->assertFalse($tables->present());
		$this->drop_old_table($engine, 'kb_articles');
		$this->drop_old_table($engine, 'kb_categories');

		// Nor is another kb_articles that only lacks article_poster_id
		$this->tools->sql_create_table('phpbb_kb_articles', ['COLUMNS' => ['article_id' => ['UINT', null, 'auto_increment'], 'article_title' => ['VCHAR:255', '']], 'PRIMARY_KEY' => 'article_id']);
		$this->assertFalse($tables->present());
		$this->drop_old_table($engine, 'kb_articles');

		// This extension's kb_articles without its kb_categories is not enough
		$this->tools->sql_create_table('phpbb_kb_articles', legacy_tables::SCHEMA['pmkb_articles']);
		$this->assertFalse($tables->present());

		$this->tools->sql_create_table('phpbb_kb_categories', legacy_tables::SCHEMA['pmkb_categories']);
		$this->assertTrue($tables->present());
	}

	/** @dataProvider engines */
	public function test_old_tables_are_moved_with_their_ids_and_search_indexes($engine)
	{
		$this->connect($engine);
		foreach (legacy_tables::SCHEMA as $name => $schema)
		{
			$this->tools->sql_create_table('phpbb_' . legacy_tables::OLD_NAMES[$name], $schema);
		}

		// Rows with gaps in their ids, as on a board where some were deleted
		foreach ([3 => 'Three', 7 => 'Seven'] as $id => $title)
		{
			$this->insert('pmkb_articles', 'phpbb_kb_articles', ['article_id' => $id, 'article_category_id' => 5, 'article_title' => $title, 'article_body' => 'Body ' . $id, 'approved' => 1]);
		}
		$this->insert('pmkb_categories', 'phpbb_kb_categories', ['category_id' => 5, 'category_name' => 'Five', 'left_id' => 1, 'right_id' => 2]);
		$this->insert('pmkb_art_categories', 'phpbb_kb_article_categories', ['article_id' => 7, 'category_id' => 5]);

		// A full-text index the search backends add (not part of the schema)
		if ($engine === 'mysql')
		{
			$this->db->sql_query('ALTER TABLE phpbb_kb_articles ADD FULLTEXT article_content (article_body, article_title, article_description)');
		}
		else if ($engine === 'postgres')
		{
			$this->db->sql_query("CREATE INDEX phpbb_kb_articles_english_article_title ON phpbb_kb_articles USING gin (to_tsvector ('english', article_title))");
		}

		$tables = new legacy_tables($this->db, $this->tools, 'phpbb_');
		$this->assertTrue($tables->present());
		$state = 0;
		$calls = 0;
		do
		{
			$state = $tables->move($state);
			$this->assertLessThan(100, ++$calls);
		}
		while ($state !== true);
		$this->assertSame(count(legacy_tables::SCHEMA) + 1, $calls);

		foreach (legacy_tables::SCHEMA as $name => $unused)
		{
			$this->assertFalse($this->tools->sql_table_exists('phpbb_' . legacy_tables::OLD_NAMES[$name]), legacy_tables::OLD_NAMES[$name] . ' should be gone');
			$this->assertTrue($this->tools->sql_table_exists('phpbb_' . $name), $name);
		}
		$this->assertFalse($tables->present());

		$articles = $this->rows('SELECT article_id, article_title FROM phpbb_pmkb_articles ORDER BY article_id');
		$this->assertSame([[3, 'Three'], [7, 'Seven']], array_map(fn($row) => [(int) $row['article_id'], $row['article_title']], $articles));
		$this->assertSame([[7, 5]], array_map(fn($row) => [(int) $row['article_id'], (int) $row['category_id']], $this->rows('SELECT article_id, category_id FROM phpbb_pmkb_art_categories')));

		// The next new article gets an id after the copied ones
		$this->insert('pmkb_articles', 'phpbb_pmkb_articles', ['article_title' => 'New']);
		$this->assertSame(8, (int) $this->db->sql_nextid());

		if ($engine === 'mysql')
		{
			$fulltext = array_unique(array_column(array_filter($this->rows('SHOW INDEX FROM phpbb_pmkb_articles'), fn($row) => $row['Index_type'] === 'FULLTEXT'), 'Key_name'));
			$this->assertSame(['article_content'], array_values($fulltext));
		}
		else if ($engine === 'postgres')
		{
			$this->assertSame(['phpbb_pmkb_articles_english_article_title'], array_column($this->rows("SELECT indexname FROM pg_indexes WHERE tablename = 'phpbb_pmkb_articles' AND indexdef LIKE '%to_tsvector%'"), 'indexname'));
		}
	}

	/** @dataProvider engines */
	public function test_phpbbs_migrator_carries_the_move_through_every_table($engine)
	{
		// Each step through phpBB's own migrator, with the state it saves between
		// steps, as enabling the extension runs it (a step wrapped in an 'if'
		// is handed no state back, and started over on every step)
		$this->connect($engine);
		foreach (legacy_tables::SCHEMA as $name => $schema)
		{
			$this->tools->sql_create_table('phpbb_' . legacy_tables::OLD_NAMES[$name], $schema);
		}
		$config = new \phpbb\config\config([legacy_tables::LEGACY_FLAG => '1']);
		$migration = new \phpbbmodders\knowledgebase\migrations\legacy_tables_moved($config, $this->db, $this->tools, '', 'php', 'phpbb_', []);
		$migrator = (new \ReflectionClass(\phpbb\db\migrator::class))->newInstanceWithoutConstructor();
		$run_step = new \ReflectionMethod(\phpbb\db\migrator::class, 'run_step');
		$run_step->setAccessible(true);

		$steps = $migration->update_data();
		$last_result = 0;
		$calls = 0;
		do
		{
			$last_result = $run_step->invoke($migrator, $steps[0], $last_result, false);
			$this->assertLessThan(100, ++$calls, 'the move never finishes');
		}
		while ($last_result !== null && $last_result !== true);

		$this->assertSame(count(legacy_tables::SCHEMA) + 1, $calls);
		foreach (legacy_tables::SCHEMA as $name => $unused)
		{
			$this->assertTrue($this->tools->sql_table_exists('phpbb_' . $name), $name);
			$this->assertFalse($this->tools->sql_table_exists('phpbb_' . legacy_tables::OLD_NAMES[$name]), legacy_tables::OLD_NAMES[$name]);
		}

		// A board that was never marked: the step is done at once and changes nothing
		$unmarked = new \phpbbmodders\knowledgebase\migrations\legacy_tables_moved(new \phpbb\config\config([]), $this->db, $this->tools, '', 'php', 'phpbb_', []);
		$this->assertNull($run_step->invoke($migrator, $unmarked->update_data()[0], 0, false));
	}

	/** @dataProvider engines */
	public function test_a_move_cut_off_part_way_is_finished_without_losing_or_doubling_rows($engine)
	{
		$this->connect($engine);
		$this->tools->sql_create_table('phpbb_kb_log', legacy_tables::SCHEMA['pmkb_log']);
		foreach ([1, 2, 3] as $id)
		{
			$this->insert('pmkb_log', 'phpbb_kb_log', ['log_id' => $id, 'log_operation' => 'op' . $id]);
		}

		// An earlier attempt made the new table and copied one row, then stopped
		$this->tools->sql_create_table('phpbb_pmkb_log', legacy_tables::SCHEMA['pmkb_log']);
		$this->insert('pmkb_log', 'phpbb_pmkb_log', ['log_id' => 1, 'log_operation' => 'op1']);

		$state = 0;
		while (($state = (new legacy_tables($this->db, $this->tools, 'phpbb_'))->move($state)) !== true);

		$this->assertFalse($this->tools->sql_table_exists('phpbb_kb_log'));
		$this->assertSame([1, 2, 3], array_map('intval', array_column($this->rows('SELECT log_id FROM phpbb_pmkb_log ORDER BY log_id'), 'log_id')));
	}

	/**
	 * Insert a row, every column not given set to its schema default (MySQL's
	 * strict mode refuses a text column left out).
	 */
	private function insert(string $name, string $table, array $values): void
	{
		$row = [];
		foreach (legacy_tables::SCHEMA[$name]['COLUMNS'] as $column => $definition)
		{
			if (array_key_exists($column, $values))
			{
				$row[$column] = $values[$column];
			}
			else if (($definition[2] ?? '') !== 'auto_increment')
			{
				$row[$column] = $definition[1] ?? '';
			}
		}
		$this->db->sql_query('INSERT INTO ' . $table . ' ' . $this->db->sql_build_array('INSERT', $row));
	}

	private function rows(string $sql): array
	{
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		return $rows;
	}
}
