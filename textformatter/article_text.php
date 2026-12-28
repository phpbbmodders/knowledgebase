<?php

/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\knowledgebase\textformatter;

use phpbb\config\config;
use phpbb\textformatter\s9e\utils;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Stores, renders and edits the body of an article in either of its two
 * formats: BBCode (the board's normal post formatting) or Markdown.
 *
 * The format is a per-article flag. BBCode articles go through phpBB's own
 * generate_text_for_*() functions exactly as before; Markdown articles go
 * through a Markdown-enabled formatter that is separate from the one used for
 * forum posts. BBCode, smilies and links still work inside Markdown.
 */
class article_text
{
	/** @var ContainerInterface */
	protected $container;

	/** @var config */
	protected $config;

	/** @var utils */
	protected $utils;

	/**
	 * The parser and renderer are fetched from the container only when a
	 * Markdown article is actually handled, so pages that never touch one do
	 * not pay for building the formatter.
	 *
	 * @param ContainerInterface $container
	 * @param config             $config
	 * @param utils              $utils
	 */
	public function __construct(ContainerInterface $container, config $config, utils $utils)
	{
		$this->container = $container;
		$this->config = $config;
		$this->utils = $utils;
	}

	/**
	 * Prepare submitted text for storage, in place.
	 *
	 * @param string $text     Submitted text; replaced by the stored form
	 * @param bool   $markdown True to parse as Markdown, false for BBCode
	 * @param string $uid      Receives the BBCode uid (always empty in 3.3)
	 * @param string $bitfield Receives the BBCode bitfield (always empty in 3.3)
	 * @param mixed  $options  Receives the BBCode/smilies/links option flags
	 * @return void
	 */
	public function store(string &$text, bool $markdown, &$uid, &$bitfield, &$options): void
	{
		if (!$markdown)
		{
			generate_text_for_storage($text, $uid, $bitfield, $options, true, true, true);
			return;
		}

		$text = $this->parse_markdown($text);
		$uid = $bitfield = '';
		$options = OPTION_FLAG_BBCODE | OPTION_FLAG_SMILIES | OPTION_FLAG_LINKS;
	}

	/**
	 * Turn stored text into HTML for display.
	 *
	 * @param string $stored   Stored article text
	 * @param string $uid      Stored BBCode uid
	 * @param bool   $markdown Whether the article is a Markdown article
	 * @param bool   $censor   Apply the board's word censors
	 * @return string
	 */
	public function display(string $stored, string $uid, bool $markdown, bool $censor = true): string
	{
		// A Markdown flag on text that is not stored XML cannot be rendered
		// by the formatter; show it the ordinary way rather than fail.
		if (!$markdown || !preg_match('#^<[rt][ >]#', $stored))
		{
			return generate_text_for_display($stored, $uid, false, 3, $censor);
		}

		/** @var \phpbb\textformatter\s9e\renderer $renderer */
		$renderer = $this->container->get('phpbbmodders.knowledgebase.text_formatter.renderer');
		$old_censor = $renderer->get_viewcensors();

		if ($old_censor !== $censor)
		{
			$renderer->set_viewcensors($censor);
		}

		try
		{
			return $renderer->render($stored);
		}
		finally
		{
			if ($old_censor !== $censor)
			{
				$renderer->set_viewcensors($old_censor);
			}
		}
	}

	/**
	 * Render a search excerpt without cutting stored XML or HTML tags. The ids
	 * of its headings are left out: several articles share one page there.
	 *
	 * @param string $stored   Stored article text
	 * @param string $uid      Stored BBCode uid
	 * @param int    $length   Characters to keep, or 0 or less for all of them
	 * @param bool   $markdown Whether the article is a Markdown article
	 * @return string
	 */
	public function search_display(string $stored, string $uid, int $length, bool $markdown = true): string
	{
		$html = $this->display($stored, $uid, $markdown, false);
		if ($html === '')
		{
			return '';
		}
		$document = new \DOMDocument('1.0', 'UTF-8');
		$previous_errors = libxml_use_internal_errors(true);
		try
		{
			$document->loadHTML('<?xml encoding="UTF-8"><div id="kb-search-excerpt">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
		}
		finally
		{
			libxml_clear_errors();
			libxml_use_internal_errors($previous_errors);
		}
		$root = $document->getElementById('kb-search-excerpt');
		$remaining = $length > 0 ? $length : PHP_INT_MAX;
		$trim = function (\DOMNode $node) use (&$trim, &$remaining): void
		{
			foreach (iterator_to_array($node->childNodes) as $child)
			{
				if ($remaining <= 0)
				{
					$node->removeChild($child);
				}
				else if ($child instanceof \DOMText)
				{
					$text = $child->nodeValue;
					$size = utf8_strlen($text);
					if ($size > $remaining)
					{
						$child->nodeValue = utf8_substr($text, 0, $remaining) . '…';
					}
					$remaining -= $size;
				}
				else
				{
					if ($child instanceof \DOMElement)
					{
						$child->removeAttribute('id');
					}
					$trim($child);
				}
			}
		};
		$trim($root);
		$result = '';
		foreach ($root->childNodes as $child)
		{
			$result .= $document->saveHTML($child);
		}
		return $result;
	}

	/**
	 * Turn stored Markdown text back into what the author typed, escaped for
	 * use inside a textarea.
	 *
	 * @param string $stored Stored article text of a Markdown article
	 * @return string
	 */
	public function for_edit(string $stored): string
	{
		if (!preg_match('#^<[rt][ >]#', $stored))
		{
			return utf8_htmlspecialchars($stored);
		}

		return utf8_htmlspecialchars($this->utils->unparse($stored));
	}

	/**
	 * @param string $text Submitted text, still escaped by the request layer
	 * @return string Stored XML
	 */
	protected function parse_markdown(string $text): string
	{
		/** @var \phpbb\textformatter\s9e\parser $parser */
		$parser = $this->container->get('phpbbmodders.knowledgebase.text_formatter.parser');

		$parser->enable_bbcodes();
		$parser->enable_magic_url();
		$parser->enable_smilies();
		$parser->enable_bbcode('img');
		$parser->enable_bbcode('flash');
		$parser->enable_bbcode('quote');
		$parser->enable_bbcode('url');
		$parser->set_vars([
			'max_font_size'  => $this->config['max_post_font_size'],
			// phpBB 4.0 removes the two image size limits; no limit then.
			'max_img_height' => (int) ($this->config['max_post_img_height'] ?? 0),
			'max_img_width'  => (int) ($this->config['max_post_img_width'] ?? 0),
			'max_smilies'    => $this->config['max_post_smilies'],
			'max_urls'       => $this->config['max_post_urls'],
		]);

		return $parser->parse(htmlspecialchars_decode($text, ENT_QUOTES));
	}
}
