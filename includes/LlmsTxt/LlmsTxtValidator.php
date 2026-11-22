<?php
/**
 * Checks generated output against the llmstxt.org structure before it is
 * served: an H1 title first, a summary blockquote, then H2 sections that
 * hold Markdown link lists. Pure string logic (no WordPress calls) so it can
 * be unit-tested.
 *
 * @package Scvx\LlmsTxt
 */

namespace Scvx\LlmsTxt;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LlmsTxtValidator {

	/**
	 * @param string $content Candidate file body.
	 * @param bool   $full    True for llms-full.txt, where H3 entries (page
	 *                        bodies) are allowed under each H2 section.
	 *
	 * @return string[] Human-readable problems; empty when the output is valid.
	 */
	public static function validate( string $content, bool $full = false ): array {
		$errors = array();

		if ( '' === trim( $content ) ) {
			return array( 'Output is empty.' );
		}

		if ( ! preg_match( '//u', $content ) ) {
			return array( 'Output is not valid UTF-8.' );
		}

		if ( 0 === strpos( $content, "\xEF\xBB\xBF" ) ) {
			$errors[] = 'Output starts with a byte-order mark; the H1 must be the first thing in the file.';
		}

		$lines = preg_split( '/\r\n|\n|\r/', $content );

		// 1. H1 must be the very first line, and the only H1.
		if ( ! isset( $lines[0] ) || ! preg_match( '/^# \S/', $lines[0] ) ) {
			$errors[] = 'The first line must be an H1 title ("# Title").';
		}

		$state      = 'after_h1'; // after_h1 | after_summary | section.
		$seen_quote = false;
		$h2_count   = 0;
		$in_section = false;
		$items      = 0;
		$h1_count   = 0;
		$section    = '';

		foreach ( $lines as $i => $line ) {
			$n = $i + 1;

			if ( preg_match( '/^# /', $line ) ) {
				++$h1_count;
				continue;
			}

			if ( preg_match( '/^## \S/', $line ) ) {
				if ( $in_section && 0 === $items ) {
					$errors[] = "Section \"{$section}\" has no entries.";
				}
				++$h2_count;
				$in_section = true;
				$items      = 0;
				$section    = trim( substr( $line, 3 ) );
				$state      = 'section';
				continue;
			}

			if ( preg_match( '/^#{2,6}(\s|$)/', $line ) ) {
				// H3+ only valid in the full file, inside a section; "##" with no text is never valid.
				if ( ! ( $full && $in_section && preg_match( '/^###(\s|$)/', $line ) ) ) {
					$errors[] = "Line {$n}: unexpected heading level or empty heading.";
				} elseif ( preg_match( '/^###\s*$/', $line ) ) {
					$errors[] = "Line {$n}: empty heading.";
				}
				if ( $full && $in_section && preg_match( '/^### \S/', $line ) ) {
					++$items;
				}
				continue;
			}

			if ( '' === trim( $line ) ) {
				continue;
			}

			if ( 'after_h1' === $state ) {
				if ( preg_match( '/^> \S/', $line ) ) {
					$seen_quote = true;
					$state      = 'after_summary';
				} else {
					$errors[] = "Line {$n}: expected the summary blockquote (\"> ...\") directly after the H1.";
					$state    = 'after_summary';
				}
				continue;
			}

			if ( 'after_summary' === $state ) {
				if ( preg_match( '/^>/', $line ) ) {
					continue; // Multi-line summary.
				}
				continue; // Free-form detail paragraphs are allowed before the first H2.
			}

			// Inside a section.
			if ( $full ) {
				continue; // Page bodies: free text.
			}

			if ( ! preg_match( '/^- \[[^\]\n]+\]\((https?:\/\/[^\s)]+)\)(: .+)?$/', $line, $m ) ) {
				$errors[] = "Line {$n}: section entries must be Markdown links in the form \"- [Name](https://url): notes\".";
				continue;
			}

			if ( false === filter_var( $m[1], FILTER_VALIDATE_URL ) ) {
				$errors[] = "Line {$n}: invalid URL \"{$m[1]}\".";
			}
			++$items;
		}

		if ( 1 !== $h1_count ) {
			$errors[] = "Expected exactly one H1, found {$h1_count}.";
		}

		if ( ! $seen_quote ) {
			$errors[] = 'Missing summary blockquote after the H1.';
		}

		if ( 0 === $h2_count ) {
			$errors[] = 'No H2 sections with link lists.';
		} elseif ( $in_section && 0 === $items ) {
			$errors[] = "Section \"{$section}\" has no entries.";
		}

		return array_values( array_unique( $errors ) );
	}
}
