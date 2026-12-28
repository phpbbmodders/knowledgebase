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
require_once dirname(__DIR__) . '/inc/functions_kb.php';
if (!defined('ACL_NEVER')) define('ACL_NEVER', 0);
if (!defined('ACL_YES')) define('ACL_YES', 1);
if (!defined('ACL_NO')) define('ACL_NO', -1);
if (!defined('USER_NORMAL')) define('USER_NORMAL', 0);
if (!defined('USER_FOUNDER')) define('USER_FOUNDER', 3);
if (!defined('GROUPS_TABLE')) define('GROUPS_TABLE', 'phpbb_groups');
if (!defined('USER_GROUP_TABLE')) define('USER_GROUP_TABLE', 'phpbb_user_group');

/** Counts the queries sent to the database. */
class kb_counting_sqlite3 extends \phpbb\db\driver\sqlite3
{
	public int $queries = 0;

	public function sql_query($query = '', $cache_ttl = 0)
	{
		$this->queries++;
		return parent::sql_query($query, $cache_ttl);
	}
}

/** Category permissions: what a visitor may do, and how many queries finding out takes. */
class kb_permission_queries_test extends \PHPUnit\Framework\TestCase
{
	private const USER = 2;
	private const OTHER_USER = 3;
	private const OPTIONS = ['kb_u_add' => 1, 'kb_m_approve' => 2, 'kb_m_edit' => 3];

	private $db;
	private $user;

	protected function setUp(): void
	{
		$this->db = new kb_counting_sqlite3();
		$this->assertTrue($this->db->sql_connect(':memory:', '', '', ''));
		$this->db->sql_query('CREATE TABLE ' . GROUPS_TABLE . ' (group_id INTEGER PRIMARY KEY, group_name TEXT, group_type INTEGER, group_skip_auth INTEGER)');
		$this->db->sql_query('CREATE TABLE ' . USER_GROUP_TABLE . ' (group_id INTEGER, user_id INTEGER, group_leader INTEGER, user_pending INTEGER)');
		$this->db->sql_query('CREATE TABLE phpbb_pmkb_categories (category_id INTEGER PRIMARY KEY, left_id INTEGER)');
		$this->db->sql_query('CREATE TABLE phpbb_pmkb_options (auth_option_id INTEGER PRIMARY KEY, auth_option TEXT)');
		$this->db->sql_query('CREATE TABLE phpbb_pmkb_groups (group_id INTEGER, category_id INTEGER, auth_option_id INTEGER, auth_setting INTEGER)');
		$this->db->sql_query('CREATE TABLE phpbb_pmkb_users (user_id INTEGER, category_id INTEGER, auth_option_id INTEGER, auth_setting INTEGER)');
		foreach (self::OPTIONS as $option => $id)
		{
			$this->db->sql_query("INSERT INTO phpbb_pmkb_options VALUES ($id, '$option')");
		}
	}

	protected function tearDown(): void
	{
		$this->db->sql_close();
	}

	private function kb(bool $manages_kb = false, int $user_type = USER_NORMAL): functions_kb
	{
		$this->user = $this->getMockBuilder(\phpbb\user::class)->disableOriginalConstructor()->getMock();
		$this->user->data = ['user_id' => self::USER, 'user_type' => $user_type];
		$auth = $this->getMockBuilder(\phpbb\auth\auth::class)->disableOriginalConstructor()->getMock();
		$auth->method('acl_get')->willReturn($manages_kb);

		$kb = (new \ReflectionClass(functions_kb::class))->newInstanceWithoutConstructor();
		foreach ([
			'db'               => $this->db,
			'user'             => $this->user,
			'auth'             => $auth,
			'categories_table' => 'phpbb_pmkb_categories',
			'options_table'    => 'phpbb_pmkb_options',
			'kb_groups_table'  => 'phpbb_pmkb_groups',
			'kb_users_table'   => 'phpbb_pmkb_users',
		] as $name => $value)
		{
			$property = new \ReflectionProperty(functions_kb::class, $name);
			$property->setValue($kb, $value);
		}

		return $kb;
	}

	private function add_group(int $group_id, int $user_id = self::USER, int $leader = 0, int $pending = 0, int $skip_auth = 0): void
	{
		$this->db->sql_query('INSERT OR IGNORE INTO ' . GROUPS_TABLE . " VALUES ($group_id, 'Group $group_id', 0, $skip_auth)");
		$this->db->sql_query('INSERT INTO ' . USER_GROUP_TABLE . " VALUES ($group_id, $user_id, $leader, $pending)");
	}

	private function set_permission(string $table, int $holder_id, int $category_id, string $option, int $setting): void
	{
		$this->db->sql_query("INSERT INTO phpbb_pmkb_$table VALUES ($holder_id, $category_id, " . self::OPTIONS[$option] . ", $setting)");
	}

	/** Group settings, user setting (null for no row) and whether the permission is held. */
	public static function settings(): array
	{
		return [
			'nothing set'                         => [[], null, false],
			'group without a row'                 => [[null], null, false],
			'group No'                            => [[ACL_NO], null, false],
			'group Yes'                           => [[ACL_YES], null, true],
			'group Never'                         => [[ACL_NEVER], null, false],
			'user No'                             => [[], ACL_NO, false],
			'user Yes'                            => [[], ACL_YES, true],
			'user Never'                          => [[], ACL_NEVER, false],
			'group Yes, user No'                  => [[ACL_YES], ACL_NO, true],
			'group Yes, user Yes'                 => [[ACL_YES], ACL_YES, true],
			'group Yes, user Never'               => [[ACL_YES], ACL_NEVER, false],
			'group No, user Yes'                  => [[ACL_NO], ACL_YES, true],
			'group Never, user Yes'               => [[ACL_NEVER], ACL_YES, false],
			'groups Yes and No'                   => [[ACL_YES, ACL_NO], null, true],
			'groups No and Yes'                   => [[ACL_NO, ACL_YES], null, true],
			'groups Yes and Never'                => [[ACL_YES, ACL_NEVER], null, false],
			'groups Never and Yes'                => [[ACL_NEVER, ACL_YES], null, false],
			'groups Never and Yes, user Yes'      => [[ACL_NEVER, ACL_YES], ACL_YES, false],
			'groups No and without a row'         => [[ACL_NO, null], null, false],
			'groups Yes, No and without a row'    => [[ACL_YES, ACL_NO, null], null, true],
		];
	}

	/** @dataProvider settings */
	public function test_group_and_user_settings_combine(array $group_settings, ?int $user_setting, bool $expected)
	{
		foreach ($group_settings as $index => $setting)
		{
			$this->add_group($index + 1);
			if ($setting !== null)
			{
				$this->set_permission('groups', $index + 1, 5, 'kb_u_add', $setting);
			}
		}
		if ($user_setting !== null)
		{
			$this->set_permission('users', self::USER, 5, 'kb_u_add', $user_setting);
		}

		$kb = $this->kb();
		$this->assertSame($expected, $kb->acl_kb_get(5, 'kb_u_add'));
		// The category id also arrives as the string a database row holds
		$this->assertSame($expected, $kb->acl_kb_get('5', 'kb_u_add'));
		$this->assertFalse($kb->acl_kb_get(5, 'kb_m_edit'), 'another permission');
		$this->assertFalse($kb->acl_kb_get(6, 'kb_u_add'), 'another category');
		$this->assertTrue($this->kb(true)->acl_kb_get(5, 'kb_u_add'), 'Knowledge Base administrator');
		$this->assertTrue($this->kb(false, USER_FOUNDER)->acl_kb_get(5, 'kb_u_add'), 'founder');
	}

	public function test_each_category_and_permission_keeps_its_own_setting()
	{
		$this->add_group(1);
		$this->set_permission('groups', 1, 5, 'kb_u_add', ACL_YES);
		$this->set_permission('groups', 1, 6, 'kb_m_edit', ACL_YES);
		$this->set_permission('users', self::USER, 7, 'kb_m_approve', ACL_YES);
		$this->set_permission('users', self::USER, 5, 'kb_m_edit', ACL_NEVER);

		$kb = $this->kb();
		$held = [];
		foreach ([5, 6, 7] as $category_id)
		{
			foreach (array_keys(self::OPTIONS) as $option)
			{
				if ($kb->acl_kb_get($category_id, $option))
				{
					$held[] = $category_id . ' ' . $option;
				}
			}
		}

		$this->assertSame(['5 kb_u_add', '6 kb_m_edit', '7 kb_m_approve'], $held);
	}

	public function test_only_the_groups_that_count_for_the_visitor_are_used()
	{
		$this->add_group(1, self::USER, 0, 1);          // membership not approved yet
		$this->add_group(2, self::USER, 1, 0, 1);       // leader of a group that skips its leaders
		$this->add_group(3, self::USER, 0, 0, 1);       // ordinary member of such a group
		$this->add_group(4, self::OTHER_USER);          // someone else's group
		foreach ([1, 2, 3, 4] as $group_id)
		{
			$this->set_permission('groups', $group_id, $group_id, 'kb_u_add', ACL_YES);
		}
		$this->set_permission('users', self::OTHER_USER, 5, 'kb_u_add', ACL_YES);

		$kb = $this->kb();
		$held = array_values(array_filter([1, 2, 3, 4, 5], fn ($category_id) => $kb->acl_kb_get($category_id, 'kb_u_add')));

		$this->assertSame([3], $held);
	}

	public function test_another_user_in_the_same_request_gets_their_own_permissions()
	{
		$this->add_group(1);
		$this->add_group(2, self::OTHER_USER);
		$this->set_permission('groups', 1, 5, 'kb_u_add', ACL_YES);
		$this->set_permission('groups', 2, 6, 'kb_u_add', ACL_YES);

		$kb = $this->kb();
		$this->assertSame([true, false], [$kb->acl_kb_get(5, 'kb_u_add'), $kb->acl_kb_get(6, 'kb_u_add')]);

		$this->user->data['user_id'] = self::OTHER_USER;
		$this->assertSame([false, true], [$kb->acl_kb_get(5, 'kb_u_add'), $kb->acl_kb_get(6, 'kb_u_add')]);
	}

	/** The permission checks of the list of all categories, for a visitor who holds none of them. */
	private function queries_for_the_list_of_all_categories(int $categories): int
	{
		$this->add_group(1);
		$this->add_group(2);
		for ($category_id = 1; $category_id <= $categories; $category_id++)
		{
			$this->db->sql_query("INSERT INTO phpbb_pmkb_categories VALUES ($category_id, $category_id)");
			$this->set_permission('groups', 1, $category_id, 'kb_u_add', ACL_NO);
		}

		$kb = $this->kb();
		$this->db->queries = 0;
		$this->assertSame([], $kb->get_moderatable_categories());
		$this->assertSame(0, $kb->get_postable_category_id('kb_u_add'));
		$this->assertSame(0, $kb->get_postable_category_id('kb_m_approve'));

		return $this->db->queries;
	}

	public static function category_counts(): array
	{
		return [[1], [200]];
	}

	/** @dataProvider category_counts */
	public function test_the_number_of_queries_does_not_grow_with_the_categories(int $categories)
	{
		// Three lists of categories, and the visitor's groups, group settings and user settings once
		$this->assertSame(6, $this->queries_for_the_list_of_all_categories($categories));
	}
}
