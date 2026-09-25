<?php
/**
 * The settings screen.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the option with the Settings API and renders the form.
 */
class Dotance_Chat_Settings_Page {

	/**
	 * Screen slug.
	 */
	public const SLUG = 'dotance-chat-settings';

	/**
	 * Settings API group.
	 */
	public const GROUP = 'dotance_chat_settings_group';

	/**
	 * Hook registration.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	/**
	 * Register the option.
	 *
	 * @return void
	 */
	public function register(): void {
		register_setting(
			self::GROUP,
			Dotance_Chat_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_option' ),
				'default'           => Dotance_Chat_Settings::defaults(),
			)
		);
	}

	/**
	 * Clean the submitted settings and fold in the API keys.
	 *
	 * Runs from `options.php`, which has already checked the nonce and the
	 * capability -- that is why the key fields can be read from $_POST here.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize_option( $input ): array {
		$merged = array_merge( Dotance_Chat_Settings::all(), Dotance_Chat_Settings::sanitize( (array) $input ) );
		$keys   = isset( $merged['api_keys'] ) && is_array( $merged['api_keys'] ) ? $merged['api_keys'] : array();

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- options.php verified the nonce and capability; API keys are opaque and are trimmed and checked per provider below, where sanitize_text_field would corrupt them.
		$posted  = isset( $_POST['dotance_chat_keys'] ) && is_array( $_POST['dotance_chat_keys'] ) ? wp_unslash( $_POST['dotance_chat_keys'] ) : array();
		$removed = isset( $_POST['dotance_chat_keys_remove'] ) && is_array( $_POST['dotance_chat_keys_remove'] ) ? wp_unslash( $_POST['dotance_chat_keys_remove'] ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		foreach ( array_keys( Dotance_Chat_Provider_Factory::catalog() ) as $provider ) {
			if ( isset( $removed[ $provider ] ) ) {
				unset( $keys[ $provider ] );
				continue;
			}

			// Never sanitize_text_field an API key: it is opaque and must survive byte for byte.
			$value = isset( $posted[ $provider ] ) ? trim( (string) $posted[ $provider ] ) : '';

			// Empty means "leave it alone"; a value with asterisks is the masked
			// placeholder being submitted back, which must never overwrite a good key.
			if ( '' === $value || false !== strpos( $value, '*' ) ) {
				continue;
			}

			$keys[ $provider ] = Dotance_Chat_Settings::encrypt( $value );

			self::report_key( $provider, $value, $merged );
		}

		$merged['api_keys'] = $keys;

		Dotance_Chat_Settings::flush();
		Dotance_Chat_Provider_Factory::flush();

		return $merged;
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'dotance-chat' ) );
		}

		$settings   = Dotance_Chat_Settings::all();
		$catalog    = Dotance_Chat_Provider_Factory::catalog();
		$lock       = (array) Dotance_Chat_Settings::get( 'embed_lock', array() );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );

		unset( $post_types['attachment'] );

		require DOTANCE_CHAT_PATH . 'includes/admin/views/settings-page.php';
	}

	/**
	 * Check a freshly entered key with the provider and say so on screen.
	 *
	 * A key that is silently wrong is the worst outcome: indexing fails hours
	 * later with an error nobody connects to the field they typed in. One free
	 * metadata call at save time turns that into an answer straight away --
	 * which is how a browser autofilling a site password into this box gets
	 * caught in the second it happens, rather than a week later.
	 *
	 * @param string              $provider Provider slug.
	 * @param string              $key      Key as entered.
	 * @param array<string,mixed> $settings Settings being saved.
	 * @return void
	 */
	private static function report_key( string $provider, string $key, array $settings ): void {
		$catalog = Dotance_Chat_Provider_Factory::catalog();

		if ( ! isset( $catalog[ $provider ] ) ) {
			return;
		}

		$class  = $catalog[ $provider ]['class'];
		$model  = (string) ( $settings['chat_model'] ?? '' );
		$probe  = new $class(
			$key,
			'' !== $model ? $model : 'probe',
			// Same filter the factory uses, so a key for a custom endpoint is
			// checked against that endpoint rather than against OpenAI.
			(array) apply_filters( 'dotance_chat_provider_options', array(), $provider, 'probe' )
		);
		$result = $probe->test_key();

		if ( true === $result ) {
			add_settings_error(
				Dotance_Chat_Settings::OPTION,
				'dotance_chat_key_' . $provider,
				sprintf(
					/* translators: %s: provider name. */
					__( 'Your %s key works.', 'dotance-chat' ),
					$catalog[ $provider ]['label']
				),
				'success'
			);

			return;
		}

		add_settings_error(
			Dotance_Chat_Settings::OPTION,
			'dotance_chat_key_' . $provider,
			sprintf(
				/* translators: 1: provider name, 2: the provider's own message. */
				__( 'The %1$s key was saved but the provider rejected it: %2$s If your browser filled that box in for you, clear it and paste the key again.', 'dotance-chat' ),
				$catalog[ $provider ]['label'],
				is_wp_error( $result ) ? $result->get_error_message() : ''
			),
			'error'
		);
	}

	/**
	 * The form field name for one setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function field( string $key ): string {
		return Dotance_Chat_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * Whether the current embedding settings differ from what the index was built with.
	 *
	 * @param array<string,mixed> $lock     Stored lock.
	 * @param array<string,mixed> $settings Current settings.
	 * @return bool
	 */
	public static function lock_broken( array $lock, array $settings ): bool {
		if ( array() === $lock ) {
			return false;
		}

		return (string) ( $lock['provider'] ?? '' ) !== (string) ( $settings['embed_provider'] ?? '' )
			|| (string) ( $lock['model'] ?? '' ) !== (string) ( $settings['embed_model'] ?? '' )
			|| (int) ( $lock['dimensions'] ?? 0 ) !== (int) ( $settings['embed_dimensions'] ?? 0 );
	}
}
