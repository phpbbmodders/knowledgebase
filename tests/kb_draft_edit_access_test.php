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

/**
 * A draft of an edit is private to whoever saved it, and to the article's
 * authors when one of them did: being allowed to edit the article is not enough.
 */
class kb_draft_edit_access_test extends \PHPUnit\Framework\TestCase
{
	private const AUTHOR = 2;
	private const CO_AUTHOR = 3;
	private const MODERATOR = 4;
	private const OTHER_MODERATOR = 5;

	/** @dataProvider readers */
	public function test_who_may_use_a_draft_of_an_edit(int $saved_by, int $current_user, bool $expected): void
	{
		$kb = $this->getMockBuilder(functions_kb::class)->disableOriginalConstructor()->onlyMethods(['is_article_author'])->getMock();
		$user = $this->getMockBuilder(\phpbb\user::class)->disableOriginalConstructor()->getMock();
		$user->data = ['user_id' => $current_user];
		(new \ReflectionProperty(functions_kb::class, 'user'))->setValue($kb, $user);
		$kb->method('is_article_author')->willReturnCallback(function ($article_id, $author_id, $author_type, $user_id = null) use ($current_user)
		{
			$this->assertSame([7, self::AUTHOR, functions_kb::AUTHOR_TYPE_USER], [$article_id, $author_id, $author_type]);
			return in_array($user_id ?? $current_user, [self::AUTHOR, self::CO_AUTHOR], true);
		});

		$this->assertSame($expected, $kb->can_use_draft_edit(['article_id' => '7', 'edited_by' => (string) $saved_by], self::AUTHOR, functions_kb::AUTHOR_TYPE_USER));
	}

	public static function readers(): array
	{
		return [
			'the author, own draft'                => [self::AUTHOR, self::AUTHOR, true],
			'a co-author, the author\'s draft'     => [self::AUTHOR, self::CO_AUTHOR, true],
			'a moderator, the author\'s draft'     => [self::AUTHOR, self::MODERATOR, false],
			'a moderator, own draft'               => [self::MODERATOR, self::MODERATOR, true],
			'the author, a moderator\'s draft'     => [self::MODERATOR, self::AUTHOR, false],
			'a moderator, another one\'s draft'    => [self::MODERATOR, self::OTHER_MODERATOR, false],
		];
	}
}
