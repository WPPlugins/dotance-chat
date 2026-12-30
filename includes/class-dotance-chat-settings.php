<?php
/**
 * Settings storage and API key encryption.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything is stored in one serialized option; API keys are encrypted at rest.
 */
class Dotance_Chat_Settings {

	/**
	 * Option name.
	 */
	public const OPTION = 'dotance_chat_settings';

	/**
	 * Cipher used for keys at rest.
	 */
	private const CIPHER = 'aes-256-cbc';

	/**
	 * Marker for an encrypted value.
	 */
	private const ENC_PREFIX = 'dotance-chat:v1:';

	/**
	 * Marker for a value stored unencrypted (no OpenSSL / no salts).
	 */
	private const PLAIN_PREFIX = 'dotance-chat:p0:';

	/**
	 * Runtime cache of the merged settings.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Default settings. Every key the plugin reads must appear here.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			// Providers and models.
			'chat_provider'       => 'gemini',
			/*
			 * A moving alias on purpose. A pinned version is what broke this
			 * before -- gemini-2.5-flash was withdrawn from new API users and
			 * every fresh install stopped answering. An alias cannot go stale.
			 * "lite" because the headline promise is that a free key is enough:
			 * measured 2026-09-10, the full flash model allows 20 requests a day
			 * on the free tier, which no real site survives.
			 */
			'chat_model'          => 'gemini-flash-lite-latest',
			'embed_provider'      => 'gemini',
			'embed_model'         => 'gemini-embedding-001',
			// 768 floats per chunk is ~3KB; the 3072 default would be 12KB and
			// blows the memory budget when every vector is loaded for retrieval.
			'embed_dimensions'    => 768,
			'api_keys'            => array(),

			// Locked after the first index; changing these needs a full re-index.
			'embed_lock'          => array(),

			// Indexing.
			'post_types'          => array( 'post', 'page' ),
			'chunk_words'         => 400,
			'chunk_overlap'       => 50,
			'batch_posts'         => 10,
			'batch_chunks'        => 50,

			// Retrieval.
			'top_k'               => 5,
			'min_score'           => 0.35,
			'max_per_post'        => 2,

			// Answering.
			'system_prompt'       => '',
			'fallback_message'    => '',
			'max_tokens'          => 400,
			'temperature'         => 0.3,
			'log_conversations'   => true,
			// 0 keeps every exchange for ever, which is the default: deleting a
			// site owner's records on their behalf is not ours to decide.
			'log_retention_days'  => 0,

			// Widget.
			'widget_enabled'      => false,
			'widget_title'        => '',
			'widget_welcome'      => '',
			'widget_color'        => '#2563eb',
			'widget_position'     => 'bottom-right',
			'widget_theme'        => 'light',
			// Extra pixels between the launcher and the corner of the screen.
			'widget_offset_bottom' => 0,
			'widget_offset_side'  => 0,
			// A credit shown to visitors must be the owner's choice, and off until
			// they make it: WordPress.org guideline 10.
			'widget_credit'       => false,

			// Leads.
			'leads_enabled'       => true,
			'lead_email'          => '',
			// Linked from the contact form. Empty means WordPress's own privacy page.
			'privacy_url'         => '',

			// Abuse control.
			'rate_limit_per_hour' => 30,

			// 0 means no ceiling; the usage panel still reports what was spent.
			'monthly_token_budget' => 0,
		);
	}

	/**
	 * All settings, saved values merged over defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		if ( is_array( self::$cache ) ) {
			return self::$cache;
		}

		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		self::$cache = array_merge( self::defaults(), $saved );

		return self::$cache;
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Value when the key is unknown.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Write one setting.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value.
	 */
	public static function set( string $key, $value ): void {
		self::save( array( $key => $value ) );
	}

	/**
	 * Merge values into the stored option.
	 *
	 * @param array<string,mixed> $values Partial or full settings array.
	 */
	public static function save( array $values ): void {
		$merged = array_merge( self::all(), self::sanitize( $values ) );

		self::$cache = $merged;
		update_option( self::OPTION, $merged, false );
	}

	/**
	 * Reset the runtime cache (after an option write that bypassed this class).
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Coerce incoming values to the type of their default; drop unknown keys.
	 *
	 * @param array<string,mixed> $values Raw values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $values ): array {
		$defaults = self::defaults();
		$ranges   = self::ranges();
		$enums    = self::enums();
		$clean    = array();

		foreach ( $values as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}

			// These maps are written through their own helpers and are already encoded.
			if ( 'api_keys' === $key || 'embed_lock' === $key ) {
				$clean[ $key ] = is_array( $value ) ? $value : array();
				continue;
			}

			// Fields with rules of their own.
			switch ( $key ) {
				case 'lead_email':
					$email         = sanitize_email( (string) $value );
					$clean[ $key ] = is_email( $email ) ? $email : '';
					continue 2;

				case 'privacy_url':
					$clean[ $key ] = esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
					continue 2;

				case 'widget_color':
					$color         = sanitize_hex_color( trim( (string) $value ) );
					$clean[ $key ] = null === $color || '' === $color ? $defaults[ $key ] : $color;
					continue 2;

				case 'post_types':
					$clean[ $key ] = self::clean_post_types( (array) $value );
					continue 2;
			}

			if ( isset( $enums[ $key ] ) ) {
				$candidate     = sanitize_key( (string) $value );
				$clean[ $key ] = in_array( $candidate, $enums[ $key ], true ) ? $candidate : $defaults[ $key ];
				continue;
			}

			switch ( gettype( $defaults[ $key ] ) ) {
				case 'boolean':
					$clean[ $key ] = (bool) $value;
					break;
				case 'integer':
					$clean[ $key ] = (int) $value;
					break;
				case 'double':
					$clean[ $key ] = (float) $value;
					break;
				case 'array':
					$clean[ $key ] = array_values( array_map( 'sanitize_text_field', (array) $value ) );
					break;
				default:
					// Prompts and messages are multi-line; sanitize_text_field would flatten them.
					$clean[ $key ] = in_array( $key, self::textarea_keys(), true )
						? sanitize_textarea_field( (string) $value )
						: sanitize_text_field( (string) $value );
			}

			if ( isset( $ranges[ $key ] ) && is_numeric( $clean[ $key ] ) ) {
				$clean[ $key ] = min( $ranges[ $key ][1], max( $ranges[ $key ][0], $clean[ $key ] ) );
			}
		}

		return $clean;
	}

	/**
	 * Settings that hold more than one line.
	 *
	 * @return string[]
	 */
	private static function textarea_keys(): array {
		return array( 'system_prompt', 'fallback_message', 'widget_welcome' );
	}

	/**
	 * Allowed values for the settings that only accept a fixed set.
	 *
	 * @return array<string,string[]>
	 */
	private static function enums(): array {
		return array(
			'chat_provider'   => array( 'gemini', 'openai', 'anthropic' ),
			'embed_provider'  => array( 'gemini', 'openai' ),
			'widget_position' => array( 'bottom-right', 'bottom-left' ),
			'widget_theme'    => array( 'light', 'dark', 'auto' ),
		);
	}

	/**
	 * Sane bounds for the numeric settings.
	 *
	 * These are not cosmetic: a chunk size of 20000 words or a score floor of 7
	 * would break indexing or silence every answer.
	 *
	 * @return array<string,array{0:int|float,1:int|float}>
	 */
	private static function ranges(): array {
		return array(
			'chunk_words'         => array( 100, 1000 ),
			'chunk_overlap'       => array( 0, 200 ),
			'batch_posts'         => array( 1, 50 ),
			'batch_chunks'        => array( 1, 100 ),
			'top_k'               => array( 1, 20 ),
			'min_score'           => array( 0.0, 1.0 ),
			'max_per_post'        => array( 1, 10 ),
			'max_tokens'          => array( 50, 2000 ),
			'temperature'         => array( 0.0, 2.0 ),
			'rate_limit_per_hour' => array( 0, 1000 ),
			'log_retention_days'  => array( 0, 3650 ),
			'monthly_token_budget' => array( 0, 100000000 ),
			'embed_dimensions'    => array( 0, 3072 ),
			'widget_offset_bottom' => array( 0, 400 ),
			'widget_offset_side'  => array( 0, 200 ),
		);
	}

	/**
	 * Keep only post types that exist.
	 *
	 * @param array<int,mixed> $types Submitted types.
	 * @return string[]
	 */
	private static function clean_post_types( array $types ): array {
		$clean = array();

		foreach ( $types as $type ) {
			$type = sanitize_key( (string) $type );

			if ( '' === $type || in_array( $type, $clean, true ) ) {
				continue;
			}

			if ( function_exists( 'post_type_exists' ) && ! post_type_exists( $type ) ) {
				continue;
			}

			$clean[] = $type;
		}

		return $clean;
	}

	/* ---------------------------------------------------------------------
	 * API keys
	 * ------------------------------------------------------------------ */

	/**
	 * Get a provider API key in the clear.
	 *
	 * @param string $provider Provider slug, e.g. "gemini".
	 * @return string Empty string when unset or undecryptable.
	 */
	public static function get_key( string $provider ): string {
		$keys   = (array) self::get( 'api_keys', array() );
		$stored = $keys[ $provider ] ?? '';

		return is_string( $stored ) ? self::decrypt( $stored ) : '';
	}

	/**
	 * Store a provider API key, encrypted.
	 *
	 * @param string $provider Provider slug.
	 * @param string $value    Plain key; an empty value removes it.
	 */
	public static function set_key( string $provider, string $value ): void {
		$keys  = (array) self::get( 'api_keys', array() );
		$value = trim( $value );

		if ( '' === $value ) {
			unset( $keys[ $provider ] );
		} else {
			$keys[ $provider ] = self::encrypt( $value );
		}

		self::save( array( 'api_keys' => $keys ) );
	}

	/**
	 * Whether a usable key is stored for a provider.
	 *
	 * @param string $provider Provider slug.
	 * @return bool
	 */
	public static function has_key( string $provider ): bool {
		return '' !== self::get_key( $provider );
	}

	/**
	 * Masked form of a key, for display.
	 *
	 * @param string $key Plain key.
	 * @return string
	 */
	public static function mask_key( string $key ): string {
		if ( '' === $key ) {
			return '';
		}

		if ( strlen( $key ) <= 8 ) {
			return str_repeat( '*', 8 );
		}

		return substr( $key, 0, 4 ) . str_repeat( '*', 8 ) . substr( $key, -4 );
	}

	/**
	 * Encrypt a value for storage.
	 *
	 * @param string $plain Plain text.
	 * @return string Prefixed base64 payload.
	 */
	public static function encrypt( string $plain ): string {
		$key = self::encryption_key();

		if ( '' === $key || ! function_exists( 'openssl_encrypt' ) ) {
			return self::PLAIN_PREFIX . base64_encode( $plain );
		}

		$iv         = random_bytes( 16 );
		$ciphertext = openssl_encrypt( $plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $ciphertext ) {
			return self::PLAIN_PREFIX . base64_encode( $plain );
		}

		$mac = hash_hmac( 'sha256', $iv . $ciphertext, $key, true );

		return self::ENC_PREFIX . base64_encode( $iv . $mac . $ciphertext );
	}

	/**
	 * Decrypt a stored value.
	 *
	 * Returns an empty string when the salts changed or the payload is corrupt --
	 * never a fatal, never garbage.
	 *
	 * @param string $stored Stored value.
	 * @return string
	 */
	public static function decrypt( string $stored ): string {
		if ( '' === $stored ) {
			return '';
		}

		/*
		 * Values stored before a rename carry the plugin's name of the day in
		 * their prefix — askora up to 3.2.0, sitereply up to 3.3.0. Treating one
		 * as an unencrypted key would hand the raw ciphertext to the provider as
		 * if it were the API key.
		 */
		foreach ( array( self::PLAIN_PREFIX, 'askora:p0:', 'sitereply:p0:' ) as $prefix ) {
			if ( 0 === strpos( $stored, $prefix ) ) {
				$decoded = base64_decode( substr( $stored, strlen( $prefix ) ), true );

				return false === $decoded ? '' : $decoded;
			}
		}

		$body = '';

		foreach ( array( self::ENC_PREFIX, 'askora:v1:', 'sitereply:v1:' ) as $prefix ) {
			if ( 0 === strpos( $stored, $prefix ) ) {
				$body = substr( $stored, strlen( $prefix ) );
				break;
			}
		}

		if ( '' === $body ) {
			return $stored; // Written before encryption existed.
		}

		$raw = base64_decode( $body, true );

		if ( false === $raw || strlen( $raw ) <= 48 || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$iv         = substr( $raw, 0, 16 );
		$mac        = substr( $raw, 16, 32 );
		$ciphertext = substr( $raw, 48 );

		/*
		 * The plugin's own name is part of the derived key, so every rename
		 * changed it. A key stored under either old name still has to open, or
		 * the site silently loses its API key on update.
		 */
		foreach ( array( self::encryption_key(), self::encryption_key( 'askora' ), self::encryption_key( 'sitereply' ) ) as $key ) {
			if ( '' === $key || ! hash_equals( hash_hmac( 'sha256', $iv . $ciphertext, $key, true ), $mac ) ) {
				continue;
			}

			$plain = openssl_decrypt( $ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );

			return false === $plain ? '' : $plain;
		}

		return ''; // Salts rotated, or the row was tampered with.
	}

	/**
	 * Whether keys are actually being encrypted on this host.
	 *
	 * @return bool
	 */
	public static function encryption_available(): bool {
		return '' !== self::encryption_key() && function_exists( 'openssl_encrypt' );
	}

	/**
	 * 256-bit key derived from the site salts.
	 *
	 * @return string Raw binary, or empty when no salts are defined.
	 */
	private static function encryption_key( string $namespace = 'dotance-chat' ): string {
		$auth   = defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '';
		$secure = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '';

		if ( '' === $auth && '' === $secure ) {
			return '';
		}

		return hash( 'sha256', $auth . '|' . $secure . '|' . $namespace, true );
	}
}
