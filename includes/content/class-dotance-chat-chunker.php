<?php
/**
 * Splits extracted text into overlapping chunks.
 *
 * Pure PHP: no WordPress functions, so it can be unit tested directly.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Word-based chunker that prefers paragraph boundaries.
 */
class Dotance_Chat_Chunker {

	/**
	 * Default chunk size in words.
	 */
	public const DEFAULT_SIZE = 400;

	/**
	 * Default overlap in words.
	 */
	public const DEFAULT_OVERLAP = 50;

	/**
	 * Characters counted as one word each (CJK has no spaces).
	 */
	private const CJK = '\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}';

	/**
	 * Split text into chunks, each prefixed with the post title.
	 *
	 * Paragraphs are kept whole where they fit. A paragraph longer than one
	 * chunk is cut into slices; the tail of every emitted chunk is carried into
	 * the next one so context spans the seam.
	 *
	 * @param string $text    Clean plain text, paragraphs separated by blank lines.
	 * @param string $title   Post title, prefixed to every chunk. Optional.
	 * @param int    $size    Target words per chunk.
	 * @param int    $overlap Words carried from the previous chunk.
	 * @return string[] Chunk texts, in order. Empty when there is nothing to chunk.
	 */
	public static function chunk( string $text, string $title = '', int $size = self::DEFAULT_SIZE, int $overlap = self::DEFAULT_OVERLAP ): array {
		$text = trim( $text );

		if ( '' === $text ) {
			return array();
		}

		$size    = max( 50, $size );
		$overlap = max( 0, min( $overlap, intdiv( $size, 2 ) ) );

		$chunks = array();
		$buffer = array();
		$count  = 0;

		foreach ( self::units( $text, $size, $size - $overlap ) as $unit ) {
			list( $unit_text, $unit_words ) = $unit;

			if ( array() !== $buffer && $count + $unit_words > $size ) {
				$chunks[] = implode( "\n\n", $buffer );

				// Seed the next chunk with the tail of the one just emitted.
				$carry       = self::tail_words( end( $chunks ), $overlap );
				$carry_words = '' === $carry ? 0 : self::count_words( $carry );

				if ( '' !== $carry && $carry_words + $unit_words <= $size ) {
					$buffer = array( $carry );
					$count  = $carry_words;
				} else {
					$buffer = array();
					$count  = 0;
				}
			}

			$buffer[] = $unit_text;
			$count   += $unit_words;
		}

		if ( array() !== $buffer ) {
			$chunks[] = implode( "\n\n", $buffer );
		}

		if ( '' === trim( $title ) ) {
			return $chunks;
		}

		$prefix = '[Title: ' . trim( $title ) . "]\n";

		return array_map(
			static function ( $chunk ) use ( $prefix ) {
				return $prefix . $chunk;
			},
			$chunks
		);
	}

	/**
	 * Number of words in a string. CJK characters count as one word each.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function count_words( string $text ): int {
		return count( self::words( $text ) );
	}

	/**
	 * Break text into paragraph units, each no longer than $max words.
	 *
	 * @param string $text  Text.
	 * @param int    $max   Longest paragraph kept whole.
	 * @param int    $slice Slice width used when a paragraph is longer than that.
	 * @return array<int,array{0:string,1:int}> Text and word count per unit.
	 */
	private static function units( string $text, int $max, int $slice ): array {
		$max        = max( 1, $max );
		$slice      = max( 1, $slice );
		$paragraphs = preg_split( '/\n{2,}/', $text );
		$units      = array();

		foreach ( (array) $paragraphs as $paragraph ) {
			$paragraph = trim( (string) $paragraph );

			if ( '' === $paragraph ) {
				continue;
			}

			$words = self::words( $paragraph );
			$total = count( $words );

			if ( $total <= $max ) {
				$units[] = array( $paragraph, $total );
				continue;
			}

			// Oversized paragraph: cut it into slices that still leave room for the overlap.
			foreach ( array_chunk( $words, $slice ) as $piece ) {
				$units[] = array( implode( ' ', $piece ), count( $piece ) );
			}
		}

		return $units;
	}

	/**
	 * Last N words of a string.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Word count.
	 * @return string
	 */
	private static function tail_words( string $text, int $limit ): string {
		if ( $limit < 1 ) {
			return '';
		}

		$words = self::words( $text );

		if ( count( $words ) <= $limit ) {
			return trim( $text );
		}

		return implode( ' ', array_slice( $words, -$limit ) );
	}

	/**
	 * Split text into words.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function words( string $text ): array {
		$text = trim( $text );

		if ( '' === $text ) {
			return array();
		}

		// Space out CJK characters so they are counted and split individually.
		$spaced = preg_replace( '/([' . self::CJK . '])/u', ' $1 ', $text );

		if ( null === $spaced ) {
			$spaced = $text; // Invalid UTF-8; fall back to plain whitespace splitting.
		}

		$words = preg_split( '/\s+/u', trim( $spaced ), -1, PREG_SPLIT_NO_EMPTY );

		if ( false === $words || null === $words ) {
			$words = preg_split( '/\s+/', trim( $spaced ), -1, PREG_SPLIT_NO_EMPTY );
		}

		return false === $words ? array() : $words;
	}
}
