<?php
/**
 * Abuse control for the public endpoints.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts requests per bucket in a rolling window of transients.
 */
class Dotance_Chat_Rate_Limiter {

	/**
	 * Transient prefix.
	 */
	private const PREFIX = 'dotance_chat_rl_';

	/**
	 * Count one request and say whether it is allowed.
	 *
	 * @param string $bucket Bucket name, e.g. "chat:1.2.3.4".
	 * @param int    $limit  Requests allowed per window.
	 * @param int    $window Window length in seconds.
	 * @return bool True when the request may proceed.
	 */
	public static function allow( string $bucket, int $limit, int $window = HOUR_IN_SECONDS ): bool {
		if ( $limit < 1 ) {
			return true; // Limiting switched off.
		}

		$key   = self::key( $bucket );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, $window );

		return true;
	}

	/**
	 * Requests already counted in this window.
	 *
	 * @param string $bucket Bucket name.
	 * @return int
	 */
	public static function count( string $bucket ): int {
		return (int) get_transient( self::key( $bucket ) );
	}

	/**
	 * Forget a bucket.
	 *
	 * @param string $bucket Bucket name.
	 * @return void
	 */
	public static function reset( string $bucket ): void {
		delete_transient( self::key( $bucket ) );
	}

	/**
	 * The visitor's IP address.
	 *
	 * Only REMOTE_ADDR is trusted by default: forwarded headers can be spoofed
	 * unless the site really is behind a proxy, which only the owner knows.
	 *
	 * @return string
	 */
	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filter the client IP, for sites behind a trusted proxy or CDN.
		 *
		 * @param string $ip Address from REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'dotance_chat_client_ip', $ip );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/**
	 * Transient key for a bucket.
	 *
	 * @param string $bucket Bucket name.
	 * @return string
	 */
	private static function key( string $bucket ): string {
		return self::PREFIX . md5( $bucket );
	}
}
