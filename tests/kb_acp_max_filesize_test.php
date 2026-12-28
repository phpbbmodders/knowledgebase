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

/**
 * The maximum file size keeps its unit and its decimals when the settings
 * form is saved. phpBB 4.0's own unit list is an array, which left the
 * form's list empty there and saved 256 KiB as 256 bytes.
 */
class kb_acp_max_filesize_test extends \PHPUnit\Framework\TestCase
{
	/**
	 * Call a protected method of the controller
	 *
	 * @param string $name Method name
	 * @param array $submitted Submitted form values
	 * @param mixed ...$arguments Method arguments
	 * @return mixed
	 */
	private function call(string $name, array $submitted, ...$arguments)
	{
		$request = $this->createMock(\phpbb\request\request_interface::class);
		$request->method('variable')->willReturnCallback(function ($field, $default) use ($submitted) {
			$value = $submitted[$field] ?? $default;
			settype($value, gettype($default));
			return $value;
		});
		$language = $this->getMockBuilder(\phpbb\language\language::class)->disableOriginalConstructor()->getMock();
		$language->method('lang')->willReturnArgument(0);

		$controller = (new \ReflectionClass(acp_controller::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(acp_controller::class, 'request'))->setValue($controller, $request);
		(new \ReflectionProperty(acp_controller::class, 'language'))->setValue($controller, $language);

		return (new \ReflectionMethod(acp_controller::class, $name))->invoke($controller, ...$arguments);
	}

	public function test_the_unit_list_has_every_unit_and_selects_the_current_one()
	{
		$this->assertSame(
			'<option value="b">BYTES</option><option value="kb" selected="selected">KIB</option><option value="mb">MIB</option>',
			$this->call('get_size_unit_options', [], 'kb')
		);
	}

	/** @dataProvider submitted_provider */
	public function test_a_submitted_size_is_stored_in_bytes(array $submitted, int $expected)
	{
		$this->assertSame($expected, $this->call('get_submitted_max_filesize', $submitted));
	}

	public static function submitted_provider(): array
	{
		return [
			'bytes'         => [['max_filesize' => '500', 'size_select' => 'b'], 500],
			'KiB'           => [['max_filesize' => '256', 'size_select' => 'kb'], 262144],
			'MiB, decimals' => [['max_filesize' => '1.5', 'size_select' => 'mb'], 1572864],
			'no limit'      => [['max_filesize' => '0', 'size_select' => 'mb'], 0],
			'negative'      => [['max_filesize' => '-5', 'size_select' => 'kb'], 0],
			'unknown unit'  => [['max_filesize' => '7', 'size_select' => 'gb'], 7],
			'not a number'  => [['max_filesize' => 'abc', 'size_select' => 'kb'], 0],
			'far too large' => [['max_filesize' => '99999999999999999999', 'size_select' => 'mb'], 2 ** 53],
			'nothing sent'  => [[], 0],
		];
	}
}
