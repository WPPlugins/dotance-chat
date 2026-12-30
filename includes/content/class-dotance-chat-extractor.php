<?php
/**
 * Turns a post into clean, indexable plain text.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a post the way a visitor would see it, then strips it back to prose.
 */
class Dotance_Chat_Extractor {

	/**
	 * Posts with fewer body words than this are not worth indexing.
	 */
	public const MIN_WORDS = 50;

	/**
	 * Re-entrancy guard: `the_content` can run our own extraction again.
	 *
	 * @var bool
	 */
	private static bool $busy = false;

	/**
	 * Extract one post.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @return array{post_id:int,post_type:string,title:string,url:string,text:string,word_count:int}|null
	 *         Null when the post should be skipped.
	 */
	public static function extract( $post ): ?array {
		return self::inspect( $post )['data'];
	}

	/**
	 * Extract one post, or say why it cannot be indexed.
	 *
	 * The reason and the word count are all a run keeps about a skipped page;
	 * its text is never handed back.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @return array{data:array<string,mixed>|null,reason:string,words:int} Reason is
	 *         '' when extracted, else missing, not_published, protected, noindex,
	 *         excluded, empty or too_short.
	 */
	public static function inspect( $post ): array {
		$post = get_post( $post );

		if ( ! $post instanceof WP_Post ) {
			return self::skipped( 'missing' );
		}

		if ( ! self::is_indexable( $post ) ) {
			return self::skipped( self::why_not( $post ) );
		}

		$body = self::clean( self::render( $post ) );

		/**
		 * Filter the extracted body text before the length gate.
		 *
		 * @param string  $body Clean plain text.
		 * @param WP_Post $post Source post.
		 */
		$body = (string) apply_filters( 'dotance_chat_extracted_text', $body, $post );

		$words = Dotance_Chat_Chunker::count_words( $body );

		if ( $words < self::MIN_WORDS ) {
			return self::skipped( 0 === $words ? 'empty' : 'too_short', $words );
		}

		$title   = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$excerpt = self::clean( $post->post_excerpt );

		$parts = array_filter( array( $title, $excerpt, $body ), 'strlen' );
		$text  = implode( "\n\n", $parts );

		return array(
			'data'   => array(
				'post_id'    => (int) $post->ID,
				'post_type'  => (string) $post->post_type,
				'title'      => $title,
				'url'        => (string) get_permalink( $post ),
				'text'       => $text,
				'word_count' => Dotance_Chat_Chunker::count_words( $text ),
			),
			'reason' => '',
			'words'  => $words,
		);
	}

	/**
	 * A result with nothing extracted.
	 *
	 * @param string $reason Reason code.
	 * @param int    $words  Words found in the body.
	 * @return array{data:null,reason:string,words:int}
	 */
	private static function skipped( string $reason, int $words = 0 ): array {
		return array(
			'data'   => null,
			'reason' => $reason,
			'words'  => $words,
		);
	}

	/**
	 * Which rule kept a post out. Only asked once is_indexable() has said no.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function why_not( WP_Post $post ): string {
		if ( 'publish' !== $post->post_status ) {
			return 'not_published';
		}

		if ( '' !== $post->post_password ) {
			return 'protected';
		}

		// Left over: the dotance_chat_is_indexable filter said no.
		return self::is_noindex( (int) $post->ID ) ? 'noindex' : 'excluded';
	}

	/**
	 * Whether a post may be indexed at all.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function is_indexable( WP_Post $post ): bool {
		$indexable = 'publish' === $post->post_status
			&& '' === $post->post_password
			&& ! self::is_noindex( (int) $post->ID );

		/**
		 * Filter whether a post may be indexed.
		 *
		 * @param bool    $indexable Current decision.
		 * @param WP_Post $post      Post.
		 */
		return (bool) apply_filters( 'dotance_chat_is_indexable', $indexable, $post );
	}

	/**
	 * Whether a common SEO plugin marks this post noindex.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function is_noindex( int $post_id ): bool {
		if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}

		if ( in_array( 'noindex', (array) get_post_meta( $post_id, 'rank_math_robots', true ), true ) ) {
			return true;
		}

		// SEOPress stores "yes" meaning "yes, noindex this".
		if ( 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Render the post body as HTML, the way the front end would.
	 *
	 * @param WP_Post $post Post.
	 * @return string HTML.
	 */
	public static function render( WP_Post $post ): string {
		if ( self::$busy ) {
			return $post->post_content; // Nested call from within `the_content`.
		}

		self::$busy = true;

		try {
			if ( self::is_elementor_page( (int) $post->ID ) ) {
				return (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( (int) $post->ID );
			}

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter, applied so shortcodes and blocks render as visitors see them.
			return (string) apply_filters( 'the_content', $post->post_content );
		} catch ( \Throwable $e ) {
			return $post->post_content; // A builder or shortcode blew up; raw content is better than nothing.
		} finally {
			self::$busy = false;
		}
	}

	/**
	 * Whether the post is built with Elementor.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function is_elementor_page( int $post_id ): bool {
		return class_exists( '\Elementor\Plugin' )
			&& isset( \Elementor\Plugin::$instance->frontend )
			&& 'builder' === (string) get_post_meta( $post_id, '_elementor_edit_mode', true );
	}

	/**
	 * Strip HTML down to plain prose, keeping paragraph breaks.
	 *
	 * @param string $html Rendered HTML.
	 * @return string
	 */
	public static function clean( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		// Elements whose text content is never prose.
		$html = (string) preg_replace( '#<(script|style|noscript|svg|iframe|form|select|textarea)\b[^>]*>.*?</\1>#is', ' ', $html );
		$html = (string) preg_replace( '#<!--.*?-->#s', ' ', $html );

		// Keep the block structure as blank lines before the tags go.
		$html = (string) preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = (string) preg_replace( '#</(p|div|section|article|h[1-6]|li|tr|blockquote|td|th)\s*>#i', "\n\n", $html );

		$text = wp_strip_all_tags( $html, false );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Shortcodes that never ran, and their closing tags.
		$text = (string) preg_replace( '#\[/?[a-zA-Z][a-zA-Z0-9_\-]*(?:\s[^\]]*)?\]#', ' ', $text );

		// Non-breaking spaces and other unicode blanks.
		$text = (string) preg_replace( '/[\x{00A0}\x{2007}\x{202F}\x{FEFF}]/u', ' ', $text );

		// Base64 blobs, tracking URLs and the like: never prose, always token waste.
		$text = (string) preg_replace( '/\S{100,}/u', ' ', $text );

		// Collapse: spaces within a line, blank runs between paragraphs.
		$text = (string) preg_replace( '/[ \t]+/', ' ', $text );
		$text = (string) preg_replace( '/ *\R */u', "\n", $text );
		$text = (string) preg_replace( '/\n{3,}/', "\n\n", $text );

		return trim( $text );
	}
}
