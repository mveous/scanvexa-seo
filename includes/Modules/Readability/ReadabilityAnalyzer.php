<?php
/**
 * Readability analysis that does not touch files or the database. Takes
 * HTML/block markup/plain text and returns per-check results plus an overall
 * 0-100 score.
 *
 * @package Scvx\Modules\Readability
 */

namespace Scvx\Modules\Readability;

use Scvx\Content\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReadabilityAnalyzer {

	public const MAX_CHARS = 200000;

	private const LONG_SENTENCE_WORDS = 20;
	private const MIN_WORDS           = 300;
	private const MAX_PARAGRAPH_WORDS = 150;
	private const HEADING_GAP_WORDS   = 300;

	private const WEIGHTS = array(
		'reading_ease'       => 3,
		'sentence_length'    => 3,
		'long_sentences'     => 2,
		'paragraph_length'   => 2,
		'subheadings'        => 2,
		'passive_voice'      => 2,
		'transition_words'   => 2,
		'consecutive_starts' => 1,
		'word_count'         => 2,
		'keyphrase_intro'    => 1,
		'keyphrase_density'  => 1,
	);

	private const TRANSITIONS = array(
		'above all', 'accordingly', 'additionally', 'after all', 'afterward', 'afterwards', 'also', 'although',
		'as a result', 'because', 'before', 'besides', 'but', 'consequently', 'conversely', 'despite', 'eventually',
		'finally', 'first', 'firstly', 'for example', 'for instance', 'furthermore', 'hence', 'however', 'in addition',
		'in conclusion', 'in contrast', 'in fact', 'in other words', 'in short', 'indeed', 'instead', 'lastly', 'later',
		'likewise', 'meanwhile', 'moreover', 'nevertheless', 'next', 'nonetheless', 'on the other hand', 'otherwise',
		'overall', 'rather', 'second', 'secondly', 'similarly', 'since', 'so', 'specifically', 'still', 'subsequently',
		'then', 'therefore', 'thus', 'third', 'though', 'to begin with', 'unless', 'until', 'whereas', 'while', 'yet',
	);

	private const IRREGULAR_PARTICIPLES = array(
		'built', 'bought', 'brought', 'caught', 'chosen', 'done', 'drawn', 'driven', 'eaten', 'fallen', 'felt', 'found',
		'given', 'gone', 'held', 'hidden', 'kept', 'known', 'led', 'left', 'lost', 'made', 'met', 'paid', 'read',
		'run', 'said', 'seen', 'sent', 'set', 'shown', 'sold', 'spoken', 'taken', 'taught', 'told', 'thought', 'written',
		'won', 'worn', 'put', 'cut', 'hit', 'begun', 'broken', 'grown', 'thrown', 'understood',
	);

	/**
	 * @param string $content Raw HTML / block markup / plain text.
	 * @param string $keyword Focus keyphrase (optional).
	 * @param string $locale  e.g. en_US. Non-English skips English-only checks.
	 *
	 * @return array<string,mixed>
	 */
	public function analyze( string $content, string $keyword = '', string $locale = 'en_US' ): array {
		$english = '' === $locale || 0 === strpos( strtolower( $locale ), 'en' );
		$keyword = trim( (string) preg_replace( '/\s+/u', ' ', $keyword ) );

		$blocks = $this->parse_blocks( $content );
		$paras  = array();
		$words  = 0;
		$sent   = array();
		$gap    = 0;
		$maxgap = 0;
		$long_p = 0;
		$heads  = 0;

		foreach ( $blocks as $block ) {
			$n = $this->count_words( $block['text'] );
			if ( 'heading' === $block['type'] ) {
				++$heads;
				$maxgap = max( $maxgap, $gap );
				$gap    = 0;
				continue;
			}
			$paras[] = $block['text'];
			$words  += $n;
			$gap    += $n;
			if ( $n > self::MAX_PARAGRAPH_WORDS ) {
				++$long_p;
			}
			foreach ( $this->split_sentences( $block['text'] ) as $s ) {
				$sent[] = $s;
			}
		}
		$maxgap = max( $maxgap, $gap );

		$sentence_count = count( $sent );
		$sentence_words = array_map( array( $this, 'count_words' ), $sent );
		$stats          = array(
			'words'      => $words,
			'sentences'  => $sentence_count,
			'paragraphs' => count( $paras ),
			'headings'   => $heads,
		);

		if ( 0 === $words ) {
			return array(
				'score'              => 0,
				'summary'            => self::t( 'There is no text to analyse yet. Start writing to see readability feedback.' ),
				'status'             => 'poor',
				'language_supported' => $english,
				'stats'              => $stats,
				'checks'             => array(
					$this->check( 'word_count', self::t( 'Text length' ), 'poor', self::t( 'There is no text yet.' ) ),
				),
			);
		}

		$checks = array();

		// Word count.
		if ( $words >= self::MIN_WORDS ) {
			$checks[] = $this->check( 'word_count', self::t( 'Text length' ), 'good', sprintf( self::t( 'The text has %d words, which is enough.' ), $words ) );
		} elseif ( $words >= self::MIN_WORDS / 2 ) {
			$checks[] = $this->check( 'word_count', self::t( 'Text length' ), 'ok', sprintf( self::t( 'The text has %1$d words. Aim for at least %2$d.' ), $words, self::MIN_WORDS ) );
		} else {
			$checks[] = $this->check(
				'word_count',
				self::t( 'Text length' ),
				'poor',
				/* translators: 1: number of words, 2: recommended number of words */
				sprintf( _n( 'The text has only %1$d word. Aim for at least %2$d.', 'The text has only %1$d words. Aim for at least %2$d.', $words, 'scanvexa-seo' ), $words, self::MIN_WORDS )
			);
		}

		// Reading ease (English only).
		if ( $english && $sentence_count > 0 ) {
			$syll  = 0;
			$wlist = 0;
			foreach ( $sent as $s ) {
				foreach ( $this->words( $s ) as $w ) {
					$syll += $this->syllables( $w );
					++$wlist;
				}
			}
			$asl             = $wlist / $sentence_count;
			$asw             = $wlist > 0 ? $syll / $wlist : 0;
			$ease            = max( 0, min( 100, 206.835 - 1.015 * $asl - 84.6 * $asw ) );
			$stats['flesch'] = round( $ease, 1 );
			$st              = $ease >= 60 ? 'good' : ( $ease >= 50 ? 'ok' : 'poor' );
			$msg             = 'good' === $st ? self::t( 'The text is easy to read.' ) : ( 'ok' === $st ? self::t( 'The text is fairly difficult to read. Try shorter sentences and simpler words.' ) : self::t( 'The text is hard to read. Use shorter sentences and simpler words.' ) );
			$checks[]        = $this->check( 'reading_ease', self::t( 'Reading ease' ), $st, $msg, sprintf( self::t( 'Flesch score: %s' ), round( $ease ) ) );
		} else {
			$checks[] = $this->check( 'reading_ease', self::t( 'Reading ease' ), 'skipped', self::t( 'Reading ease is only calculated for English text.' ) );
		}

		// Sentence length.
		if ( $sentence_count > 0 ) {
			$avg                         = array_sum( $sentence_words ) / $sentence_count;
			$stats['avg_sentence_words'] = round( $avg, 1 );
			$st                          = $avg <= 18 ? 'good' : ( $avg <= 22 ? 'ok' : 'poor' );
			$checks[]                    = $this->check(
				'sentence_length',
				self::t( 'Average sentence length' ),
				$st,
				'good' === $st ? sprintf( self::t( 'Sentences average %s words, which reads well.' ), round( $avg, 1 ) ) : sprintf( self::t( 'Sentences average %s words. Try to keep them under 18.' ), round( $avg, 1 ) )
			);

			$long     = count( array_filter( $sentence_words, static fn( $n ) => $n > self::LONG_SENTENCE_WORDS ) );
			$pct      = $long / $sentence_count * 100;
			$st       = $pct <= 25 ? 'good' : ( $pct <= 30 ? 'ok' : 'poor' );
			$checks[] = $this->check(
				'long_sentences',
				self::t( 'Long sentences' ),
				$st,
				'good' === $st ? sprintf( self::t( '%s%% of sentences are longer than 20 words.' ), round( $pct ) ) : sprintf( self::t( '%s%% of sentences are longer than 20 words. Split some of them.' ), round( $pct ) ),
				sprintf( self::t( '%1$d of %2$d sentences' ), $long, $sentence_count )
			);
		}

		// Paragraph length.
		$st       = 0 === $long_p ? 'good' : ( 1 === $long_p ? 'ok' : 'poor' );
		$checks[] = $this->check(
			'paragraph_length',
			self::t( 'Paragraph length' ),
			$st,
			/* translators: 1: number of paragraphs, 2: maximum number of words */
			0 === $long_p ? self::t( 'No paragraphs are too long.' ) : sprintf( _n( '%1$d paragraph is longer than %2$d words. Break it up.', '%1$d paragraphs are longer than %2$d words. Break them up.', $long_p, 'scanvexa-seo' ), $long_p, self::MAX_PARAGRAPH_WORDS )
		);

		// Subheadings.
		if ( $words <= self::HEADING_GAP_WORDS ) {
			$checks[] = $this->check( 'subheadings', self::t( 'Subheading distribution' ), 'good', self::t( 'The text is short enough that subheadings are optional.' ) );
		} else {
			$st = $maxgap <= self::HEADING_GAP_WORDS ? 'good' : ( $maxgap <= self::HEADING_GAP_WORDS + 100 ? 'ok' : 'poor' );
			if ( 0 === $heads ) {
				$msg = self::t( 'The text has no subheadings. Add some to break it up.' );
				$st  = 'poor';
			} elseif ( 'good' === $st ) {
				$msg = self::t( 'Subheadings are spread out well.' );
			} else {
				$msg = sprintf( self::t( 'One section runs %d words without a subheading. Add one at least every 300 words.' ), $maxgap );
			}
			$checks[] = $this->check( 'subheadings', self::t( 'Subheading distribution' ), $st, $msg );
		}

		// English-only checks.
		if ( $english && $sentence_count > 0 ) {
			$passive = 0;
			$trans   = 0;
			foreach ( $sent as $s ) {
				if ( $this->is_passive( $s ) ) {
					++$passive;
				}
				if ( $this->has_transition( $s ) ) {
					++$trans;
				}
			}
			$pp       = $passive / $sentence_count * 100;
			$st       = $pp <= 10 ? 'good' : ( $pp <= 15 ? 'ok' : 'poor' );
			$checks[] = $this->check(
				'passive_voice',
				self::t( 'Passive voice' ),
				$st,
				'good' === $st ? sprintf( self::t( '%s%% of sentences look passive, which is fine.' ), round( $pp ) ) : sprintf( self::t( '%s%% of sentences look passive. Use active voice where you can.' ), round( $pp ) )
			);

			$tp       = $trans / $sentence_count * 100;
			$st       = $tp >= 30 ? 'good' : ( $tp >= 20 ? 'ok' : 'poor' );
			$checks[] = $this->check(
				'transition_words',
				self::t( 'Transition words' ),
				$st,
				'good' === $st ? sprintf( self::t( '%s%% of sentences use a transition word.' ), round( $tp ) ) : sprintf( self::t( 'Only %s%% of sentences use a transition word. Add some to connect ideas.' ), round( $tp ) )
			);
		} else {
			$checks[] = $this->check( 'passive_voice', self::t( 'Passive voice' ), 'skipped', self::t( 'Passive voice is only checked for English text.' ) );
			$checks[] = $this->check( 'transition_words', self::t( 'Transition words' ), 'skipped', self::t( 'Transition words are only checked for English text.' ) );
		}

		// Consecutive sentence starts.
		$run  = 1;
		$max  = $sentence_count > 0 ? 1 : 0;
		$prev = null;
		foreach ( $sent as $i => $s ) {
			$w     = $this->words( $s );
			$first = $w ? $this->lower( $w[0] ) : '';
			if ( 0 < $i && '' !== $first && $first === $prev ) {
				++$run;
			} else {
				$run = 1;
			}
			$max  = max( $max, $run );
			$prev = $first;
		}
		$st       = $max <= 2 ? 'good' : ( 3 === $max ? 'ok' : 'poor' );
		$checks[] = $this->check(
			'consecutive_starts',
			self::t( 'Sentence beginnings' ),
			$st,
			'good' === $st ? self::t( 'Sentence beginnings are varied.' ) : sprintf( self::t( '%d sentences in a row start with the same word. Vary the wording.' ), $max )
		);

		// Keyphrase checks.
		if ( '' !== $keyword ) {
			$in_intro = $this->count_phrase( $paras[0] ?? '', $keyword ) > 0;
			$checks[] = $this->check(
				'keyphrase_intro',
				self::t( 'Keyphrase in introduction' ),
				$in_intro ? 'good' : 'poor',
				$in_intro ? self::t( 'The focus keyphrase appears in the first paragraph.' ) : self::t( 'The focus keyphrase is missing from the first paragraph.' )
			);

			$count                      = $this->count_phrase( implode( "\n", $paras ), $keyword );
			$kw_len                     = max( 1, $this->count_words( $keyword ) );
			$density                    = $count * $kw_len / $words * 100;
			$stats['keyphrase_count']   = $count;
			$stats['keyphrase_density'] = round( $density, 2 );
			if ( $density >= 0.5 && $density <= 2.5 ) {
				$st = 'good';
			} elseif ( ( $density >= 0.1 && $density < 0.5 ) || ( $density > 2.5 && $density <= 3.5 ) ) {
				$st = 'ok';
			} else {
				$st = 'poor';
			}
			if ( 0 === $count ) {
				$msg = self::t( 'The focus keyphrase does not appear in the text.' );
			} elseif ( $density > 2.5 ) {
				/* translators: 1: how often the keyphrase is used, 2: share of the text in percent */
				$msg = sprintf( _n( 'The keyphrase is used %1$d time (%2$s%%), which may look like stuffing.', 'The keyphrase is used %1$d times (%2$s%%), which may look like stuffing.', $count, 'scanvexa-seo' ), $count, round( $density, 1 ) );
			} elseif ( $density < 0.5 ) {
				/* translators: 1: how often the keyphrase is used, 2: share of the text in percent */
				$msg = sprintf( _n( 'The keyphrase is used only %1$d time (%2$s%%). Use it a little more.', 'The keyphrase is used only %1$d times (%2$s%%). Use it a little more.', $count, 'scanvexa-seo' ), $count, round( $density, 1 ) );
			} else {
				/* translators: 1: how often the keyphrase is used, 2: share of the text in percent */
				$msg = sprintf( _n( 'The keyphrase is used %1$d time (%2$s%%), which is a good balance.', 'The keyphrase is used %1$d times (%2$s%%), which is a good balance.', $count, 'scanvexa-seo' ), $count, round( $density, 1 ) );
			}
			$checks[] = $this->check( 'keyphrase_density', self::t( 'Keyphrase density' ), $st, $msg );
		}

		$score = $this->score( $checks );
		if ( $score >= 75 ) {
			$overall = 'good';
			$summary = self::t( 'Readability looks good.' );
		} elseif ( $score >= 50 ) {
			$overall = 'ok';
			$summary = self::t( 'Readability is decent, with a few things to improve.' );
		} else {
			$overall = 'poor';
			$summary = self::t( 'Readability needs work. See the checks below.' );
		}

		return array(
			'score'              => $score,
			'summary'            => $summary,
			'status'             => $overall,
			'language_supported' => $english,
			'stats'              => $stats,
			'checks'             => $checks,
		);
	}

	/**
	 * Reduce HTML/block markup/shortcodes to plain text (paragraphs separated by blank lines).
	 */
	public function to_text( string $content ): string {
		$out = array();
		foreach ( $this->parse_blocks( $content ) as $b ) {
			$out[] = $b['text'];
		}
		return implode( "\n\n", $out );
	}

	/**
	 * @return array<int,array{type:string,text:string}>
	 */
	private function parse_blocks( string $content ): array {
		if ( function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $content, 'UTF-8' ) > self::MAX_CHARS ) {
				$content = mb_substr( $content, 0, self::MAX_CHARS, 'UTF-8' );
			}
		} elseif ( strlen( $content ) > self::MAX_CHARS * 4 ) {
			$content = substr( $content, 0, self::MAX_CHARS * 4 );
		}
		if ( '' === trim( $content ) ) {
			return array();
		}

		$c = (string) preg_replace( '/<!--.*?-->/s', ' ', $content );
		$c = (string) preg_replace( '#<(script|style|noscript|template|svg)\b.*?</\1\s*>#is', ' ', $c );
		// Shortcode tags only; text between enclosing tags is kept.
		$c = (string) preg_replace( '/\[\/?[A-Za-z][\w-]*(?:\s[^\[\]]*)?\]/u', ' ', $c );
		$c = (string) preg_replace_callback(
			'#<h([1-6])\b[^>]*>(.*?)</h\1\s*>#is',
			static fn( $m ) => "\n\n\x01" . $m[2] . "\n\n",
			$c
		);
		$c = (string) preg_replace( '#<br\s*/?>|</(p|div|li|ul|ol|blockquote|tr|table|section|article|pre|figcaption)\s*>#i', "\n\n", $c );
		$c = strip_tags( $c );
		$c = html_entity_decode( $c, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$c = str_replace( "\xC2\xA0", ' ', $c );
		$c = (string) preg_replace( '/[^\S\n]+/u', ' ', $c );

		$blocks = array();
		foreach ( preg_split( '/\n\s*\n/', $c ) ?: array() as $chunk ) {
			$chunk = trim( (string) $chunk );
			if ( '' === $chunk ) {
				continue;
			}
			$heading = "\x01" === $chunk[0];
			$text    = trim( (string) preg_replace( '/\s+/u', ' ', str_replace( "\x01", '', $chunk ) ) );
			if ( '' === $text || ! preg_match( '/[\p{L}\p{N}]/u', $text ) ) {
				continue;
			}
			$blocks[] = array(
				'type' => $heading ? 'heading' : 'paragraph',
				'text' => $text,
			);
		}

		return $blocks;
	}

	/**
	 * @return string[]
	 */
	private function split_sentences( string $text ): array {
		// Also the full stops of Hindi (।॥), Urdu (۔), Arabic (؟), Chinese and Japanese (。！？). Letters without case can start a sentence.
		$parts = preg_split( '/(?<=[.!?\x{2026}\x{061F}\x{06D4}])["\')\]]*\s+(?=[\p{Lu}\p{Lo}\p{N}"\'(\[])|(?<=[\x{0964}\x{0965}\x{3002}\x{FF01}\x{FF1F}])/u', $text );
		if ( ! is_array( $parts ) ) {
			$parts = array( $text );
		}
		$out = array();
		foreach ( $parts as $p ) {
			$p = trim( $p );
			if ( '' !== $p && $this->count_words( $p ) > 0 ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/**
	 * @return string[]
	 */
	private function words( string $text ): array {
		preg_match_all( '/[\p{L}\p{N}][\p{L}\p{M}\p{N}\'\x{2019}-]*/u', $text, $m );
		return $m[0] ?? array();
	}

	private function count_words( string $text ): int {
		return Text::count_words( $text );
	}

	private function lower( string $s ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}

	private function syllables( string $word ): int {
		$w = strtolower( (string) preg_replace( '/[^A-Za-z]/', '', $word ) );
		if ( strlen( $w ) <= 3 ) {
			return 1;
		}
		$w = (string) preg_replace( '/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '', $w );
		$w = (string) preg_replace( '/^y/', '', $w );
		preg_match_all( '/[aeiouy]{1,2}/', $w, $m );
		return max( 1, count( $m[0] ) );
	}

	private function is_passive( string $sentence ): bool {
		static $pattern = null;
		if ( null === $pattern ) {
			$pattern = '/\b(?:am|is|are|was|were|be|been|being)\s+(?:(?:not|also|often|usually|always|never|already|just)\s+)*(?:\w+ly\s+)?(?:\w{2,}ed|' . implode( '|', self::IRREGULAR_PARTICIPLES ) . ')\b/iu';
		}
		return 1 === preg_match( $pattern, $sentence );
	}

	private function has_transition( string $sentence ): bool {
		static $pattern = null;
		if ( null === $pattern ) {
			$pattern = '/(?<![\p{L}])(?:' . implode( '|', array_map( static fn( $t ) => preg_quote( $t, '/' ), self::TRANSITIONS ) ) . ')(?![\p{L}])/iu';
		}
		return 1 === preg_match( $pattern, $sentence );
	}

	private function count_phrase( string $text, string $phrase ): int {
		$phrase = trim( $phrase );
		if ( '' === $phrase ) {
			return 0;
		}
		// Scripts written without spaces have no word boundaries to look for.
		$spaced = ! preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $phrase );
		$re     = ( $spaced ? '/(?<![\p{L}\p{M}\p{N}])' : '/' ) . preg_replace( '/(?:\\\\? )+/', '\s+', preg_quote( $this->lower( $phrase ), '/' ) ) . ( $spaced ? '(?![\p{L}\p{M}\p{N}])/u' : '/u' );
		$n  = preg_match_all( $re, $this->lower( $text ) );
		return false === $n ? 0 : $n;
	}

	/**
	 * @return array<string,string>
	 */
	private function check( string $id, string $label, string $status, string $message, string $detail = '' ): array {
		return array(
			'id'      => $id,
			'label'   => $label,
			'status'  => $status,
			'message' => $message,
			'detail'  => $detail,
		);
	}

	/**
	 * @param array<int,array<string,string>> $checks
	 */
	private function score( array $checks ): int {
		$total = 0.0;
		$got   = 0.0;
		foreach ( $checks as $c ) {
			if ( 'skipped' === $c['status'] ) {
				continue;
			}
			$w      = self::WEIGHTS[ $c['id'] ] ?? 1;
			$total += $w;
			$got   += $w * ( 'good' === $c['status'] ? 1 : ( 'ok' === $c['status'] ? 0.5 : 0 ) );
		}
		return $total > 0 ? (int) round( $got / $total * 100 ) : 0;
	}

	private static function t( string $s ): string {
		return __( $s, 'scanvexa-seo' ); // phpcs:ignore WordPress.WP.I18n
	}
}
