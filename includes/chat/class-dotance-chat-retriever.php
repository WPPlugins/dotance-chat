<?php
/**
 * Finds the chunks that should answer a question.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One embedding call, then similarity scoring in PHP.
 */
class Dotance_Chat_Retriever {

	/**
	 * Find the best chunks for a question.
	 *
	 * @param string $question Visitor's question.
	 * @return array{chunks:array<int,array<string,mixed>>,top_score:float}|WP_Error
	 */
	public static function search( string $question ) {
		$question = trim( $question );

		if ( '' === $question ) {
			return new WP_Error( 'dotance_chat_empty_question', __( 'Ask a question first.', 'dotance-chat' ) );
		}

		$embedder = Dotance_Chat_Provider_Factory::embedder();

		if ( is_wp_error( $embedder ) ) {
			return $embedder;
		}

		$vectors = $embedder->embed( array( $question ), 'query' );

		if ( is_wp_error( $vectors ) ) {
			return $vectors;
		}

		if ( ! isset( $vectors[0] ) || array() === $vectors[0] ) {
			return new WP_Error( 'dotance_chat_no_query_vector', __( 'The question could not be embedded.', 'dotance-chat' ) );
		}

		// Handed back so the caller can reuse it -- checking a pinned answer must
		// not cost a second embedding call.
		$query_blob = Dotance_Chat_Vector_Store::pack_vector( $vectors[0] );

		Dotance_Chat_Usage::record( Dotance_Chat_Usage::estimate_tokens( $question ), 0 );

		$rows = Dotance_Chat_Vector_Store::all_vectors();

		// Even with nothing indexed, a pinned answer may still cover this.
		if ( array() === $rows ) {
			return self::finish( array(), 0.0, $query_blob );
		}

		$scored = self::score_rows( $query_blob, $rows );

		if ( array() === $scored ) {
			return self::finish( array(), 0.0, $query_blob );
		}

		$top_score = (float) $scored[0]['score'];

		$picked = self::select(
			$scored,
			(int) Dotance_Chat_Settings::get( 'top_k' ),
			(float) Dotance_Chat_Settings::get( 'min_score' ),
			(int) Dotance_Chat_Settings::get( 'max_per_post' )
		);

		if ( array() === $picked ) {
			return self::finish( array(), $top_score, $query_blob );
		}

		$by_score = array();

		foreach ( $picked as $row ) {
			$by_score[ (int) $row['id'] ] = (float) $row['score'];
		}

		$chunks = Dotance_Chat_Vector_Store::get_chunks( array_keys( $by_score ) );

		foreach ( $chunks as $index => $chunk ) {
			$chunks[ $index ]['score'] = $by_score[ (int) $chunk['id'] ] ?? 0.0;
		}

		return self::finish( $chunks, $top_score, $query_blob );
	}

	/**
	 * Fold pinned answers into the context and settle the final result.
	 *
	 * @param array<int,array<string,mixed>> $chunks     Retrieved chunks.
	 * @param float                          $top_score  Best chunk score.
	 * @param string                         $query_blob Packed question vector.
	 * @return array{chunks:array<int,array<string,mixed>>,top_score:float,query_blob:string}
	 */
	private static function finish( array $chunks, float $top_score, string $query_blob ): array {
		$min = (float) Dotance_Chat_Settings::get( 'min_score' );

		$chunks = self::merge_context(
			$chunks,
			Dotance_Chat_Pins::as_context( $query_blob, $min ),
			(int) Dotance_Chat_Settings::get( 'top_k' )
		);

		foreach ( $chunks as $chunk ) {
			$top_score = max( $top_score, (float) ( $chunk['score'] ?? 0 ) );
		}

		return array(
			'chunks'     => $chunks,
			// Counting a pin towards the best match matters: a question the owner
			// has already answered must stop being reported as a content gap.
			'top_score'  => $top_score,
			'query_blob' => $query_blob,
		);
	}

	/**
	 * Combine retrieved chunks with pinned answers, best first.
	 *
	 * @param array<int,array<string,mixed>> $chunks Retrieved chunks.
	 * @param array<int,array<string,mixed>> $pins   Pinned answers as context.
	 * @param int                            $top_k  How many passages to keep.
	 * @return array<int,array<string,mixed>>
	 */
	public static function merge_context( array $chunks, array $pins, int $top_k ): array {
		if ( array() === $pins ) {
			return $chunks;
		}

		$all = array_merge( $chunks, $pins );

		usort(
			$all,
			static function ( $a, $b ) {
				return ( (float) ( $b['score'] ?? 0 ) ) <=> ( (float) ( $a['score'] ?? 0 ) );
			}
		);

		return array_slice( $all, 0, max( 1, $top_k ) );
	}

	/**
	 * Score every stored vector against the question, best first.
	 *
	 * Both sides are unit length, so the dot product is the cosine similarity.
	 * Blobs are unpacked one at a time — turning the whole index into PHP float
	 * arrays would not fit in a shared host's memory limit.
	 *
	 * @param string                                          $query_blob Packed query vector.
	 * @param array<int,array{id:int,post_id:int,blob:string}> $rows       Stored vectors.
	 * @return array<int,array{id:int,post_id:int,score:float}>
	 */
	public static function score_rows( string $query_blob, array $rows ): array {
		$query = unpack( 'f*', $query_blob );

		if ( false === $query || array() === $query ) {
			return array();
		}

		$length = count( $query );
		$scored = array();

		foreach ( $rows as $row ) {
			$blob = (string) ( $row['blob'] ?? '' );

			// A vector from a different model cannot be compared. Skip, never guess.
			if ( strlen( $blob ) !== $length * 4 ) {
				continue;
			}

			$values = unpack( 'f*', $blob );

			if ( false === $values ) {
				continue;
			}

			$sum = 0.0;

			foreach ( $values as $i => $value ) {
				$sum += $value * $query[ $i ];
			}

			$scored[] = array(
				'id'      => (int) $row['id'],
				'post_id' => (int) $row['post_id'],
				'score'   => $sum,
			);
		}

		usort(
			$scored,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		return $scored;
	}

	/**
	 * Take the best chunks, subject to the score floor and the per-post cap.
	 *
	 * @param array<int,array{id:int,post_id:int,score:float}> $scored   Scored rows, best first.
	 * @param int                                              $top_k    How many to keep.
	 * @param float                                            $min      Score floor.
	 * @param int                                              $per_post Most chunks from one post.
	 * @return array<int,array{id:int,post_id:int,score:float}>
	 */
	public static function select( array $scored, int $top_k, float $min, int $per_post ): array {
		$top_k    = max( 1, $top_k );
		$per_post = max( 1, $per_post );
		$seen     = array();
		$picked   = array();

		foreach ( $scored as $row ) {
			if ( $row['score'] < $min ) {
				break; // Sorted, so everything after this is worse too.
			}

			$post_id = (int) $row['post_id'];

			if ( ( $seen[ $post_id ] ?? 0 ) >= $per_post ) {
				continue;
			}

			$seen[ $post_id ] = ( $seen[ $post_id ] ?? 0 ) + 1;
			$picked[]         = $row;

			if ( count( $picked ) >= $top_k ) {
				break;
			}
		}

		return $picked;
	}
}
