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
 * Enable kinerity/knowledgebase on a disposable test board as its founder.
 *
 * kinerity cannot be enabled from phpBB's command line: its first migration
 * stores the current user's id and name with its sample article, and the CLI
 * has no user. This runs the same enable as the ACP does, with the board's
 * first founder as the current user.
 *
 * Input:  the board root as the first argument; kinerity must already be in
 *         ext/kinerity/knowledgebase.
 * Output: one line saying what was done. Exit status 0 on success, 1 when
 *         the enable failed, 2 on bad input.
 *
 * Run it with the board's own PHP, for example through seed-forum:
 *   python3 bin/board-php.py BOARD tests/board/enable_kinerity.php BOARD
 */

if (PHP_SAPI !== 'cli')
{
	exit(2);
}

$phpbb_root_path = rtrim($argv[1] ?? '', '/') . '/';
if (!is_file($phpbb_root_path . 'config.php') || !is_file($phpbb_root_path . 'ext/kinerity/knowledgebase/composer.json'))
{
	fwrite(STDERR, "Usage: php enable_kinerity.php BOARD_ROOT (with kinerity in ext/kinerity/knowledgebase)\n");
	exit(2);
}

define('IN_PHPBB', true);
$phpEx = 'php';
chdir($phpbb_root_path);
require $phpbb_root_path . 'common.php';
require $phpbb_root_path . 'includes/functions_user.php';

$user->session_begin(false);
$auth->acl($user->data);
$user->setup();

// The founder becomes the current user, as when an admin enables it in the ACP
$result = $db->sql_query_limit('SELECT * FROM ' . USERS_TABLE . ' WHERE user_type = ' . USER_FOUNDER . ' ORDER BY user_id', 1);
$founder = $db->sql_fetchrow($result);
$db->sql_freeresult($result);
if (!$founder)
{
	fwrite(STDERR, "No founder on this board.\n");
	exit(1);
}
$user->data = array_merge($user->data, $founder);

try
{
	if ($phpbb_extension_manager->is_enabled('kinerity/knowledgebase'))
	{
		echo "kinerity/knowledgebase is already enabled.\n";
		exit(0);
	}
	$phpbb_extension_manager->enable('kinerity/knowledgebase');
}
catch (\Exception $e)
{
	fwrite(STDERR, 'Enable failed: ' . $e->getMessage() . "\n");
	exit(1);
}

if (!$phpbb_extension_manager->is_enabled('kinerity/knowledgebase'))
{
	fwrite(STDERR, "Enable did not finish.\n");
	exit(1);
}
echo 'Enabled kinerity/knowledgebase as ' . $founder['username'] . ".\n";
