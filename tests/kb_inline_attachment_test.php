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

class kb_inline_attachment_test extends \PHPUnit\Framework\TestCase
{
	private function parse(string $text, array $attachments): string
	{
		$kb = $this->getMockBuilder(functions_kb::class)->disableOriginalConstructor()->onlyMethods(['check_is_img'])->getMock();
		$kb->method('check_is_img')->willReturn(false);
		$language = $this->createMock(\phpbb\language\language::class);
		$language->method('lang')->willReturnCallback(fn($key) => $key === 'MISSING_INLINE_ATTACHMENT' ? 'MISSING %s' : $key);
		$helper = $this->createMock(\phpbb\controller\helper::class);
		$helper->method('route')->willReturnCallback(fn($route, $params = []) => '/file?id=' . ($params['id'] ?? 0));
		foreach (['language' => $language, 'helper' => $helper] as $name => $value)
		{
			$property = new \ReflectionProperty(functions_kb::class, $name);
			$property->setValue($kb, $value);
		}
		$kb->parse_att($text, $attachments);
		return $text;
	}

	private function attachment(int $id): array
	{
		return ['attach_id' => $id, 'real_filename' => "file$id.txt", 'extension' => 'txt', 'attach_comment' => '', 'thumbnail' => 0];
	}

	public function test_a_deleted_inline_attachment_is_named_instead_of_failing()
	{
		$text = $this->parse('A <!-- ia3 -->gone.txt<!-- ia3 --> B', [$this->attachment(10)]);
		$this->assertStringContainsString('MISSING gone.txt', $text);
		$this->assertStringContainsString('/file?id=10', $text, 'The other file is still listed');
	}

	public function test_only_files_not_placed_in_the_text_are_listed_below_it()
	{
		$text = $this->parse('A <!-- ia1 -->file11.txt<!-- ia1 --> B', [$this->attachment(10), $this->attachment(11), $this->attachment(12)]);
		foreach ([10, 11, 12] as $id)
		{
			$this->assertSame(1, substr_count($text, '/file?id=' . $id), "file $id is shown once");
		}
	}
}
