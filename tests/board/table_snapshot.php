<?php
/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

/**
 * Print a fingerprint of every Knowledge Base table on a board, to compare a
 * board before and after an upgrade (tests/board/legacy_tables_upgrade.sh).
 *
 * Tables are found through the extension's own table parameters
 * (config/tables.yml), so the same parameter names give the old kb_* tables
 * of an older build and the pmkb_* tables of this one.
 *
 * Input:  the board root as the first argument.
 * Output: JSON on stdout: {"tables": {parameter: {"table", "rows", "hash"}},
 *         "flag": the kb_legacy_tables setting or null, "old_tables": the
 *         board's tables still named kb_* (kinerity's working copies
 *         kb_kinerity_* left out)}. "hash" covers every column of every row,
 *         in no particular row order.
 *         Exit status 0, or 2 on bad input.
 *
 * Run it with the board's own PHP, for example through seed-forum:
 *   python3 bin/board-php.py BOARD tests/board/table_snapshot.php BOARD
 */

if (PHP_SAPI !== 'cli')
{
	exit(2);
}

$phpbb_root_path = rtrim($argv[1] ?? '', '/') . '/';
if (!is_file($phpbb_root_path . 'config.php'))
{
	fwrite(STDERR, "Usage: php table_snapshot.php BOARD_ROOT\n");
	exit(2);
}

define('IN_PHPBB', true);
$phpEx = 'php';
chdir($phpbb_root_path);
require $phpbb_root_path . 'common.php';

/** @var \phpbb\db\driver\driver_interface $db */
$db = $phpbb_container->get('dbal.conn');

$parameters = [
	'articles_table', 'categories_table', 'logs_table', 'kb_options_table', 'kb_groups_table',
	'kb_users_table', 'kb_attachments_table', 'search_result_table', 'wordmatch_table',
	'wordlist_table', 'kb_revisions_table', 'kb_article_categories_table', 'kb_fields_table',
	'kb_field_values_table', 'kb_article_field_values_table', 'kb_article_co_authors_table',
	'kb_draft_edits_table',
];

$snapshot = ['tables' => [], 'flag' => $config['kb_legacy_tables'] ?? null];
foreach ($parameters as $parameter)
{
	$table = $phpbb_container->getParameter('tables.' . $parameter);
	$lines = [];
	$result = $db->sql_query('SELECT * FROM ' . $table);
	while ($row = $db->sql_fetchrow($result))
	{
		// Same values whatever type the driver hands back, and whatever column order
		$row = array_map(fn($value) => $value === null ? null : (string) $value, array_change_key_case($row));
		ksort($row);
		$lines[] = json_encode($row);
	}
	$db->sql_freeresult($result);
	sort($lines);

	$snapshot['tables'][$parameter] = [
		'table' => $table,
		'rows'  => count($lines),
		'hash'  => sha1(implode("\n", $lines)),
	];
}

$snapshot['old_tables'] = array_values(array_filter(array_map('strtolower', array_values($phpbb_container->get('dbal.tools')->sql_list_tables())),
	fn($name) => strpos($name, $table_prefix . 'kb_') === 0 && strpos($name, $table_prefix . 'kb_kinerity_') !== 0));
sort($snapshot['old_tables']);

echo json_encode($snapshot, JSON_PRETTY_PRINT) . "\n";
