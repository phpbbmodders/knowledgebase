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

require_once __DIR__ . '/kb_extensions_test.php';

if (!defined('GROUPS_TABLE')) define('GROUPS_TABLE', 'phpbb_groups');

/**
 * The permission form lists each permission once, under its own tab, and
 * selects "No" for one that is not set: "Never" would be stored on saving.
 */
class kb_acp_permission_form_test extends \PHPUnit\Framework\TestCase
{
	/**
	 * Run get_mask() for one group and one category
	 *
	 * @param string $mode 'setting' for the form, 'mask' for the read-only view
	 * @return array The rows given to the template, by permission type
	 */
	private function rows(string $mode): array
	{
		$pdo = new \PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE options (auth_option_id INTEGER, auth_option TEXT)');
		$pdo->exec("INSERT INTO options VALUES (1, 'kb_u_add'), (2, 'kb_u_edit'), (3, 'kb_m_approve'), (4, 'kb_m_change_author')");
		$pdo->exec('CREATE TABLE categories (category_id INTEGER, category_name TEXT)');
		$pdo->exec("INSERT INTO categories VALUES (1, 'Guides')");
		$pdo->exec('CREATE TABLE ' . GROUPS_TABLE . ' (group_id INTEGER, group_name TEXT)');
		$pdo->exec('INSERT INTO ' . GROUPS_TABLE . " VALUES (5, 'Writers')");
		$pdo->exec('CREATE TABLE kb_groups (group_id INTEGER, auth_option_id INTEGER, category_id INTEGER, auth_setting INTEGER)');
		$pdo->exec('INSERT INTO kb_groups VALUES (5, 1, 1, 1), (5, 3, 1, 0)');

		// The LIKE building of phpBB's SQLite driver
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_query')->willReturnCallback(fn($sql) => $pdo->query($sql));
		$db->method('sql_fetchrow')->willReturnCallback(fn($result) => $result->fetch(\PDO::FETCH_ASSOC));
		$db->method('sql_in_set')->willReturnCallback(fn($field, $values) => $field . ' IN (' . implode(', ', array_map('intval', $values)) . ')');
		$db->method('get_any_char')->willReturn(chr(0) . '%');
		$db->method('sql_like_expression')->willReturnCallback(function ($expression) {
			$expression = str_replace(['_', '%'], ["\\_", "\\%"], $expression);
			$expression = str_replace([chr(0) . "\\_", chr(0) . "\\%"], ['_', '%'], $expression);
			return "LIKE '" . $expression . "' ESCAPE '\\'";
		});
		$request = $this->createMock(\phpbb\request\request_interface::class);
		$request->method('variable')->willReturnCallback(fn($name, $default) => $name === 'submit' || $name === 'inherit' || $name === 'setting' ? [] : $default);
		$request->method('is_set_post')->willReturn(false);
		$language = $this->getMockBuilder(\phpbb\language\language::class)->disableOriginalConstructor()->getMock();
		$language->method('lang')->willReturnArgument(0);

		$rows = [];
		$type = '';
		$template = $this->createMock(\phpbb\template\template::class);
		$template->method('assign_block_vars')->willReturnCallback(function ($block, $vars) use (&$rows, &$type) {
			if ($block === 'p_mask.g_mask.category')
			{
				$type = $vars['PERMISSION_TYPE'];
			}
			else if ($block === 'p_mask.g_mask.category.mask')
			{
				$rows[$type][$vars['S_FIELD_NAME']] = array_keys(array_filter(['yes' => $vars['S_YES'], 'no' => $vars['S_NO'], 'never' => $vars['S_NEVER']]));
			}
		});

		$controller = (new \ReflectionClass(acp_controller::class))->newInstanceWithoutConstructor();
		foreach (['db' => $db, 'request' => $request, 'language' => $language, 'template' => $template, 'options_table' => 'options', 'categories_table' => 'categories', 'kb_groups_table' => 'kb_groups', 'kb_users_table' => 'kb_users', 'u_action' => 'action'] as $name => $value)
		{
			(new \ReflectionProperty(acp_controller::class, $name))->setValue($controller, $value);
		}
		$controller->get_mask($mode, 'group', [5], [1], []);
		return $rows;
	}

	public function test_each_permission_is_listed_once_and_an_unset_one_is_no(): void
	{
		$this->assertSame([
			'ACL_TYPE_U_' => ['kb_u_add' => ['yes'], 'kb_u_edit' => ['no']],
			'ACL_TYPE_M_' => ['kb_m_approve' => ['never'], 'kb_m_change_author' => ['no']],
		], $this->rows('setting'));
	}

	public function test_the_read_only_view_shows_an_unset_permission_as_never(): void
	{
		$rows = $this->rows('mask');
		$this->assertContains('never', $rows['ACL_TYPE_U_']['kb_u_edit']);
		$this->assertNotContains('never', $rows['ACL_TYPE_U_']['kb_u_add']);
	}
}
