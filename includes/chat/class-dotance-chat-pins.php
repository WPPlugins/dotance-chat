<?php
/**
 * Pinned answers: questions the owner answers themselves.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Some answers must not be re-worded on every visit -- prices, refund terms,
 * opening hours. A pin is checked before the model is ever asked, so the reply
 * is exact, instant and free.
 */
class Dotance_Chat_Pins {

	/**
	 * Similarity a paraphrase must reach to count as the same question.
	 *
	 * Deliberately far above the retrieval floor: answering the wrong pinned
	 * question with total confidence is worse than not pinning at all.
	 */
	public const MATCH_SCORE = 0.82;

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'dotance_chat_pins';
	}

	/**
	 * Reduce a question to its comparable form.
	 *
	 * @param string $question Question.
	 * @return string
	 */
	public static function normalize( string $question ): string {
		return Dotance_Chat_Conversations::normalize( $question );
	}

	/**
	 * Find a pin for this question.
	 *
	 * Exact wording first, because it costs one indexed lookup and no API call.
	 * The vector comparison only runs when the caller already had to embed the
	 * question anyway for retrieval.
	 *
	 * @param string $question   Visitor's question.
	 * @param string $query_blob Packed question vector, when one exists.
	 * @return array<string,mixed>|null
	 */
	public static function match( string $question, string $query_blob = '' ): ?array {
		global $wpdb;

		$key   = self::normalize( $question );
		$table = self::table();

		if ( '' !== $key ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, prepared value.
			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT id, question, answer FROM `{$table}` WHERE question_key = %s LIMIT 1", $key ),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

			if ( $row ) {
				$row['match'] = 'exact';
				$row['score'] = 1.0;

				return $row;
			}
		}

		if ( '' === $query_blob ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, no user input.
		$rows = $wpdb->get_results( "SELECT id, question, answer, embedding FROM `{$table}` WHERE embedding IS NOT NULL", ARRAY_A );

		if ( ! $rows ) {
			return null;
		}

		$scored = Dotance_Chat_Retriever::score_rows(
			$query_blob,
			array_map(
				static function ( $row ) {
					return array(
						'id'      => (int) $row['id'],
						'post_id' => 0,
						'blob'    => (string) $row['embedding'],
					);
				},
				$rows
			)
		);

		if ( array() === $scored || $scored[0]['score'] < self::MATCH_SCORE ) {
			return null;
		}

		foreach ( $rows as $row ) {
			if ( (int) $row['id'] === $scored[0]['id'] ) {
				return array(
					'id'       => (int) $row['id'],
					'question' => (string) $row['question'],
					'answer'   => (string) $row['answer'],
					'match'    => 'similar',
					'score'    => (float) $scored[0]['score'],
				);
			}
		}

		return null;
	}

	/**
	 * Pins that are relevant enough to hand the model as context.
	 *
	 * A pin only replaces the answer outright at MATCH_SCORE. Below that it is
	 * still the best thing the site has to say on the subject, so it joins the
	 * retrieved passages: a loosely worded question then gets answered *from*
	 * the pinned text instead of "I could not find that", which is the whole
	 * point of having written the answer.
	 *
	 * @param string $query_blob Packed question vector.
	 * @param float  $floor      Ordinary retrieval floor.
	 * @param int    $limit      Most pins to include.
	 * @return array<int,array<string,mixed>> Rows shaped like retrieved chunks.
	 */
	public static function as_context( string $query_blob, float $floor, int $limit = 2 ): array {
		global $wpdb;

		if ( '' === $query_blob ) {
			return array();
		}

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, no user input.
		$rows = $wpdb->get_results( "SELECT id, question, answer, embedding FROM `{$table}` WHERE embedding IS NOT NULL", ARRAY_A );

		if ( ! $rows ) {
			return array();
		}

		$scored = Dotance_Chat_Retriever::score_rows(
			$query_blob,
			array_map(
				static function ( $row ) {
					return array(
						'id'      => (int) $row['id'],
						'post_id' => 0,
						'blob'    => (string) $row['embedding'],
					);
				},
				$rows
			)
		);

		$by_id = array();

		foreach ( $rows as $row ) {
			$by_id[ (int) $row['id'] ] = $row;
		}

		$context = array();

		foreach ( $scored as $hit ) {
			if ( $hit['score'] < $floor || count( $context ) >= max( 1, $limit ) ) {
				break;
			}

			$pin = $by_id[ $hit['id'] ] ?? null;

			if ( null === $pin ) {
				continue;
			}

			$context[] = array(
				// Negative so a pin can never be mistaken for a chunk id.
				'id'          => -$hit['id'],
				'post_id'     => 0,
				'chunk_index' => 0,
				'content'     => sprintf( "[Answer written by the site owner]\nQuestion: %s\n%s", $pin['question'], $pin['answer'] ),
				'post_type'   => '',
				// No URL: a pinned answer is not a page, so it contributes no source link.
				'url'         => '',
				'title'       => (string) $pin['question'],
				'score'       => (float) $hit['score'],
			);
		}

		return $context;
	}

	/**
	 * Create or update a pin, embedding its question when a key is available.
	 *
	 * @param string $question Question to pin.
	 * @param string $answer   Answer to always give.
	 * @param int    $id       Existing pin to update, or 0.
	 * @return int|WP_Error Pin ID.
	 */
	public static function save( string $question, string $answer, int $id = 0 ) {
		global $wpdb;

		$question = trim( wp_strip_all_tags( $question ) );
		$answer   = trim( wp_kses_post( $answer ) );

		if ( '' === $question || '' === $answer ) {
			return new WP_Error( 'dotance_chat_pin_empty', __( 'A pinned answer needs both a question and an answer.', 'dotance-chat' ) );
		}

		$data = array(
			'question_key' => substr( self::normalize( $question ), 0, 191 ),
			'question'     => $question,
			'answer'       => $answer,
			'embedding'    => self::embed( $question ),
			'updated_at'   => current_time( 'mysql', true ),
		);

		$format = array( '%s', '%s', '%s', '%s', '%s' );

		if ( $id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
			$wpdb->update( self::table(), $data, array( 'id' => $id ), $format, array( '%d' ) );

			return $id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$wpdb->insert( self::table(), $data, $format );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Embed a pinned question so paraphrases match too.
	 *
	 * A pin without a vector still works on exact wording, so a missing key or
	 * a rate limit never blocks saving one.
	 *
	 * @param string $question Question.
	 * @return string|null Packed vector.
	 */
	private static function embed( string $question ): ?string {
		$embedder = Dotance_Chat_Provider_Factory::embedder();

		if ( is_wp_error( $embedder ) || Dotance_Chat_Usage::over_budget() ) {
			return null;
		}

		$vectors = $embedder->embed( array( $question ), 'query' );

		if ( is_wp_error( $vectors ) || ! isset( $vectors[0] ) ) {
			return null;
		}

		Dotance_Chat_Usage::record( Dotance_Chat_Usage::estimate_tokens( $question ), 0 );

		return Dotance_Chat_Vector_Store::pack_vector( $vectors[0] );
	}

	/**
	 * Count a pin as used.
	 *
	 * @param int $id Pin ID.
	 * @return void
	 */
	public static function count_hit( int $id ): void {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, prepared value.
		$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET hits = hits + 1 WHERE id = %d", $id ) );
	}

	/**
	 * Delete a pin.
	 *
	 * @param int $id Pin ID.
	 * @return void
	 */
	public static function delete( int $id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * One pin.
	 *
	 * @param int $id Pin ID.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, prepared value.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, question, answer, hits FROM `{$table}` WHERE id = %d", $id ), ARRAY_A );

		return $row ?: null;
	}

	/**
	 * Every pin, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, no user input.
		return (array) $wpdb->get_results( "SELECT id, question, answer, hits, updated_at, embedding IS NOT NULL AS embedded FROM `{$table}` ORDER BY hits DESC, id DESC", ARRAY_A );
	}
}
