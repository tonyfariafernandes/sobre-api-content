<?php
/**
 * Markdown converter for the texts of the APIs (Airtable long texts and the like): headings (# to ######), lists
 * (- * + or 1.), paragraphs and line breaks, bold, italics, inline code and links.
 * The result always goes through wp_kses_post(): an API cannot add a script or an event attribute.
 * text() gives the plain text, without any sign of Markdown nor tag, for an excerpt.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Markdown {

	public static function html(string $text): string {
		$text = str_replace(["\r\n", "\r"], "\n", trim($text));
		if ($text === '') {
			return '';
		}
		$blocks = [];
		$paragraph = [];
		$list = null;
		$items = [];
		$close_paragraph = function () use (&$paragraph, &$blocks) {
			if ($paragraph) {
				$blocks[] = '<p>' . implode('<br>', array_map([self::class, 'inline'], $paragraph)) . '</p>';
				$paragraph = [];
			}
		};
		$close_list = function () use (&$list, &$items, &$blocks) {
			if ($list) {
				$blocks[] = '<' . $list . '><li>' . implode('</li><li>', array_map([self::class, 'inline'], $items)) . '</li></' . $list . '>';
				$list = null;
				$items = [];
			}
		};
		foreach (explode("\n", $text) as $line) {
			if (trim($line) === '') {
				$close_paragraph();
				$close_list();
			} elseif (preg_match('/^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $m)) {
				$close_paragraph();
				$close_list();
				$level = strlen($m[1]);
				$blocks[] = '<h' . $level . '>' . self::inline($m[2]) . '</h' . $level . '>';
			} elseif (preg_match('/^\s*([-*+]|\d+[.)])\s+(.+)$/', $line, $m)) {
				$close_paragraph();
				$type = ctype_digit($m[1][0]) ? 'ol' : 'ul';
				if ($list !== $type) {
					$close_list();
					$list = $type;
				}
				$items[] = $m[2];
			} else {
				$close_list();
				$paragraph[] = trim($line);
			}
		}
		$close_paragraph();
		$close_list();

		return wp_kses_post(implode("\n", $blocks));
	}

	/** Bold, italics, inline code and links of a line. */
	public static function inline(string $text): string {
		// Escaped signs stay as they are
		$text = str_replace(['\\*', '\\_', '\\#'], ['&#42;', '&#95;', '&#35;'], $text);
		$text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
		$text = preg_replace('/(\*\*|__)(?=\S)(.+?)(?<=\S)\1/', '<strong>$2</strong>', $text);
		$text = preg_replace('/(?<![*\w])\*(?![*\s])(.+?)(?<![*\s])\*(?![*\w])/', '<em>$1</em>', $text);
		// Underscores inside words (snake_case) are not italics
		$text = preg_replace('/(?<![\w])_(?![_\s])(.+?)(?<![_\s])_(?![\w])/', '<em>$1</em>', $text);

		return (string) preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
			return '<a href="' . esc_url($m[2]) . '">' . $m[1] . '</a>';
		}, $text);
	}

	/** Plain text of a Markdown or HTML text: no sign, no tag, one space between blocks. */
	public static function text(string $text): string {
		$html = self::html($text);
		$html = preg_replace('#<(br|/p|/h[1-6]|/li)[^>]*>#', ' ', $html);

		return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8')));
	}
}
