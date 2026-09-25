<?php
/**
 * The one HTTP path every provider goes through.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * JSON requests with retries and exponential backoff.
 *
 * Free API tiers rate-limit hard, so a 429 is an expected part of normal
 * operation, not an error to hand straight back to the user.
 */
class Dotance_Chat_Http {

	/**
	 * Waits between attempts, in seconds. Length also sets the retry count.
	 */
	public const BACKOFF = array( 5, 10, 20 );

	/**
	 * Default request timeout in seconds.
	 */
	public const TIMEOUT = 60;

	/**
	 * POST a JSON body and decode the JSON response.
	 *
	 * @param string               $url     Endpoint.
	 * @param array<string,mixed>  $body    Request body, encoded as JSON.
	 * @param array<string,string> $headers Extra headers.
	 * @param int                  $timeout Seconds.
	 * @return array<string,mixed>|WP_Error Decoded response.
	 */
	public static function post_json( string $url, array $body, array $headers = array(), int $timeout = self::TIMEOUT ) {
		return self::request(
			'POST',
			$url,
			array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
			(string) wp_json_encode( $body ),
			$timeout
		);
	}

	/**
	 * GET a JSON response.
	 *
	 * @param string               $url     Endpoint.
	 * @param array<string,string> $headers Extra headers.
	 * @param int                  $timeout Seconds.
	 * @return array<string,mixed>|WP_Error Decoded response.
	 */
	public static function get_json( string $url, array $headers = array(), int $timeout = 20 ) {
		return self::request( 'GET', $url, $headers, null, $timeout );
	}

	/**
	 * Perform the request, retrying transient failures.
	 *
	 * @param string               $method  HTTP method.
	 * @param string               $url     Endpoint.
	 * @param array<string,string> $headers Headers.
	 * @param string|null          $body    Encoded body.
	 * @param int                  $timeout Seconds.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function request( string $method, string $url, array $headers, ?string $body, int $timeout ) {
		/**
		 * Filter the backoff schedule. An empty array disables retries.
		 *
		 * @param int[] $backoff Seconds to wait before each retry.
		 */
		$backoff  = (array) apply_filters( 'dotance_chat_http_backoff', self::BACKOFF );
		$attempts = count( $backoff ) + 1;
		$args     = array(
			'method'  => $method,
			'headers' => $headers,
			'timeout' => $timeout,
		);

		if ( null !== $body ) {
			$args['body'] = $body;
		}

		$last = null;

		for ( $attempt = 0; $attempt < $attempts; $attempt++ ) {
			$response = wp_remote_request( $url, $args );

			if ( is_wp_error( $response ) ) {
				$last = new WP_Error( 'dotance_chat_http_failed', $response->get_error_message() );
				$wait = $backoff[ $attempt ] ?? 0;
			} else {
				$status = (int) wp_remote_retrieve_response_code( $response );
				$raw    = (string) wp_remote_retrieve_body( $response );

				if ( $status >= 200 && $status < 300 ) {
					return self::decode( $raw );
				}

				$last = self::http_error( $status, $raw );

				if ( ! self::should_retry( $status ) ) {
					return $last;
				}

				$wait = self::backoff_delay(
					$attempt,
					wp_remote_retrieve_header( $response, 'retry-after' ),
					$backoff
				);
			}

			if ( $attempt + 1 >= $attempts || $wait < 1 || ! self::can_wait( $wait ) ) {
				break;
			}

			sleep( $wait );
		}

		return $last instanceof WP_Error ? $last : new WP_Error( 'dotance_chat_http_failed', __( 'The request could not be completed.', 'dotance-chat' ) );
	}

	/**
	 * Whether a status code is worth retrying.
	 *
	 * @param int $status HTTP status.
	 * @return bool
	 */
	public static function should_retry( int $status ): bool {
		return 429 === $status || 408 === $status || $status >= 500;
	}

	/**
	 * Seconds to wait before the next attempt.
	 *
	 * A server-supplied Retry-After wins, as long as it is not absurd.
	 *
	 * @param int         $attempt     Zero-based attempt that just failed.
	 * @param string|null $retry_after Retry-After header value.
	 * @param int[]       $backoff     Backoff schedule.
	 * @return int
	 */
	public static function backoff_delay( int $attempt, $retry_after = null, array $backoff = self::BACKOFF ): int {
		$default = (int) ( $backoff[ $attempt ] ?? 0 );

		if ( is_string( $retry_after ) && '' !== trim( $retry_after ) && ctype_digit( trim( $retry_after ) ) ) {
			$seconds = (int) trim( $retry_after );

			if ( $seconds > 0 && $seconds <= 60 ) {
				return max( $seconds, $default );
			}
		}

		return $default;
	}

	/**
	 * Whether there is enough execution time left to sleep this long.
	 *
	 * Better to hand back the rate-limit error than to be killed mid-sleep and
	 * lose the batch that was in progress.
	 *
	 * @param int $seconds Intended sleep.
	 * @return bool
	 */
	public static function can_wait( int $seconds ): bool {
		$limit = (int) ini_get( 'max_execution_time' );

		if ( $limit < 1 ) {
			return true; // No limit (CLI, or explicitly unlimited).
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- set by PHP itself, not the request, and cast to a float.
		$spent = microtime( true ) - (float) ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime( true ) );

		return ( $spent + $seconds + 5 ) < $limit;
	}

	/**
	 * Decode a JSON payload.
	 *
	 * @param string $raw Response body.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function decode( string $raw ) {
		$data = json_decode( $raw, true );

		if ( ! is_array( $data ) ) {
			return new WP_Error(
				'dotance_chat_bad_json',
				__( 'The AI provider returned a response that could not be read.', 'dotance-chat' ),
				array( 'body' => substr( $raw, 0, 500 ) )
			);
		}

		return $data;
	}

	/**
	 * Turn an error response into a WP_Error carrying the provider message.
	 *
	 * @param int    $status HTTP status.
	 * @param string $raw    Response body.
	 * @return WP_Error
	 */
	private static function http_error( int $status, string $raw ): WP_Error {
		$data    = json_decode( $raw, true );
		$message = '';

		if ( is_array( $data ) ) {
			// Gemini and OpenAI nest it under error.message; Anthropic under error.message too.
			$message = (string) ( $data['error']['message'] ?? $data['message'] ?? '' );
		}

		if ( '' === $message ) {
			$message = trim( substr( wp_strip_all_tags( $raw ), 0, 300 ) );
		}

		if ( 429 === $status ) {
			$message = '' !== $message ? $message : __( 'Rate limit reached.', 'dotance-chat' );
		} elseif ( 401 === $status || 403 === $status ) {
			$message = '' !== $message ? $message : __( 'The API key was rejected.', 'dotance-chat' );
		} elseif ( '' === $message ) {
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'The AI provider returned HTTP %d.', 'dotance-chat' ), $status );
		}

		return new WP_Error( 'dotance_chat_http_' . $status, $message, array( 'status' => $status ) );
	}
}
