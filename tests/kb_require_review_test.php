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
require_once dirname(__DIR__) . '/inc/functions_kb.php';
require_once dirname(__DIR__) . '/controller/approve.php';
require_once dirname(__DIR__) . '/migrations/version_2_0_34.php';

use phpbbmodders\knowledgebase\inc\functions_kb;
use phpbbmodders\knowledgebase\migrations\version_2_0_34;

/** The "Require review before approval" setting: who can be approved when, and what a moderator is told to do first. */
class kb_require_review_test extends \PHPUnit\Framework\TestCase
{
	/** @dataProvider approval_provider */
	public function test_when_an_article_can_be_approved(int $status, bool $review_required, bool $expected)
	{
		$this->assertSame($expected, approve::can_approve($status, $review_required));
	}

	public static function approval_provider(): array
	{
		return [
			'new, review required'          => [functions_kb::STATUS_NEW, true, false],
			'new, review not required'      => [functions_kb::STATUS_NEW, false, true],
			'reviewed, review required'     => [functions_kb::STATUS_REVIEWED, true, true],
			'reviewed, review not required' => [functions_kb::STATUS_REVIEWED, false, true],
			'draft'                         => [functions_kb::STATUS_DRAFT, false, false],
			'already active'                => [functions_kb::STATUS_ACTIVE, false, false],
			'inactive'                      => [functions_kb::STATUS_INACTIVE, false, false],
		];
	}

	/** @dataProvider next_step_provider */
	public function test_the_next_step_a_moderator_is_told(int $status, bool $review_required, int $team_id, bool $has_teams, string $expected)
	{
		$this->assertSame($expected, approve::next_step($status, $review_required, $team_id, $has_teams));
	}

	public static function next_step_provider(): array
	{
		return [
			'no team on the board'       => [functions_kb::STATUS_NEW, true, 0, false, 'KB_NO_TEAM'],
			'not assigned yet'           => [functions_kb::STATUS_NEW, true, 0, true, 'KB_NEXT_STEP_ASSIGN'],
			'assigned or a default team' => [functions_kb::STATUS_NEW, true, 5, true, 'KB_NEXT_STEP_REVIEW'],
			'review not required'        => [functions_kb::STATUS_NEW, false, 0, false, ''],
			'already reviewed'           => [functions_kb::STATUS_REVIEWED, true, 5, true, ''],
			'active'                     => [functions_kb::STATUS_ACTIVE, true, 0, false, ''],
		];
	}

	public function test_every_next_step_has_a_text()
	{
		$lang = [];
		include dirname(__DIR__) . '/language/en/knowledgebase_lng.php';

		foreach (['KB_NO_TEAM', 'KB_NEXT_STEP_ASSIGN', 'KB_NEXT_STEP_REVIEW', 'KB_DISAPPROVE_WARNING'] as $key)
		{
			$this->assertArrayHasKey($key, $lang);
		}
	}

	/** @dataProvider setting_provider */
	public function test_a_board_without_the_setting_still_requires_the_review(array $config, bool $expected)
	{
		$controller = (new \ReflectionClass(approve::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(approve::class, 'config'))->setValue($controller, new \phpbb\config\config($config));

		$this->assertSame($expected, (new \ReflectionMethod(approve::class, 'is_review_required'))->invoke($controller));
	}

	public static function setting_provider(): array
	{
		return [
			'missing' => [[], true],
			'on'      => [['kb_require_review' => '1'], true],
			'off'     => [['kb_require_review' => '0'], false],
		];
	}

	public function test_the_migration_adds_the_setting_switched_on()
	{
		$migration = $this->migration([]);

		$this->assertSame([['config.add', ['kb_require_review', 1]], ['config.update', ['kb_version', '2.0.34']]], $migration->update_data());
		$this->assertSame([['config.update', ['kb_version', '2.0.33']]], $migration->revert_data());
		$this->assertSame(['\phpbbmodders\knowledgebase\migrations\version_2_0_33'], version_2_0_34::depends_on());
		$this->assertFalse($migration->effectively_installed());
		$this->assertTrue($this->migration(['kb_require_review' => 0])->effectively_installed());
	}

	private function migration(array $config): version_2_0_34
	{
		return new version_2_0_34(new \phpbb\config\config($config), $this->createMock(\phpbb\db\driver\driver_interface::class), $this->createMock(\phpbb\db\tools\tools_interface::class), '', 'php', 'phpbb_', []);
	}
}
