<?php
/**
 * Builds providers from settings.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The only place that decides which provider handles what.
 */
class Dotance_Chat_Provider_Factory {

	/**
	 * Built instances, keyed by id + model + options.
	 *
	 * @var array<string,Dotance_Chat_Provider_Interface>
	 */
	private static array $cache = array();

	/**
	 * Known providers.
	 *
	 * @return array<string,array{label:string,class:string,embeddings:bool}>
	 */
	public static function catalog(): array {
		return array(
			'gemini'    => array(
				'label'      => __( 'Google Gemini', 'dotance-chat' ),
				'class'      => 'Dotance_Chat_Provider_Gemini',
				'embeddings' => true,
			),
			'openai'    => array(
				'label'      => __( 'OpenAI', 'dotance-chat' ),
				'class'      => 'Dotance_Chat_Provider_OpenAI',
				'embeddings' => true,
			),
			'anthropic' => array(
				'label'      => __( 'Anthropic Claude', 'dotance-chat' ),
				'class'      => 'Dotance_Chat_Provider_Anthropic',
				'embeddings' => false,
			),
		);
	}

	/**
	 * Build one provider.
	 *
	 * @param string              $id      Provider slug.
	 * @param string              $model   Model name; falls back to the settings default.
	 * @param array<string,mixed> $options dimensions, temperature, max_tokens.
	 * @return Dotance_Chat_Provider_Interface|WP_Error
	 */
	public static function make( string $id, string $model = '', array $options = array() ) {
		$catalog = self::catalog();

		if ( ! isset( $catalog[ $id ] ) ) {
			return new WP_Error(
				'dotance_chat_unknown_provider',
				/* translators: %s: provider slug. */
				sprintf( __( 'Unknown AI provider: %s', 'dotance-chat' ), $id )
			);
		}

		$model = trim( $model );

		if ( '' === $model ) {
			return new WP_Error( 'dotance_chat_no_model', __( 'No model is configured for this provider.', 'dotance-chat' ) );
		}

		$signature = $id . '|' . $model . '|' . wp_json_encode( $options );

		if ( ! isset( self::$cache[ $signature ] ) ) {
			$class = $catalog[ $id ]['class'];

			self::$cache[ $signature ] = new $class( Dotance_Chat_Settings::get_key( $id ), $model, $options );
		}

		return self::$cache[ $signature ];
	}

	/**
	 * The provider that answers questions.
	 *
	 * @return Dotance_Chat_Provider_Interface|WP_Error
	 */
	public static function chat() {
		$id = (string) Dotance_Chat_Settings::get( 'chat_provider' );

		if ( ! Dotance_Chat_Settings::has_key( $id ) ) {
			return self::missing_key( $id );
		}

		return self::make(
			$id,
			self::model( 'chat_model' ),
			self::options(
				$id,
				'chat',
				array(
					'temperature' => (float) Dotance_Chat_Settings::get( 'temperature' ),
					'max_tokens'  => (int) Dotance_Chat_Settings::get( 'max_tokens' ),
				)
			)
		);
	}

	/**
	 * The provider that produces embeddings.
	 *
	 * @return Dotance_Chat_Provider_Interface|WP_Error
	 */
	public static function embedder() {
		$id      = (string) Dotance_Chat_Settings::get( 'embed_provider' );
		$catalog = self::catalog();

		if ( isset( $catalog[ $id ] ) && ! $catalog[ $id ]['embeddings'] ) {
			return new WP_Error(
				'dotance_chat_no_embeddings',
				/* translators: %s: provider name. */
				sprintf( __( '%s cannot produce embeddings. Choose a different provider for indexing.', 'dotance-chat' ), $catalog[ $id ]['label'] )
			);
		}

		if ( ! Dotance_Chat_Settings::has_key( $id ) ) {
			return self::missing_key( $id );
		}

		return self::make(
			$id,
			self::model( 'embed_model' ),
			self::options(
				$id,
				'embeddings',
				array(
					'dimensions' => (int) Dotance_Chat_Settings::get( 'embed_dimensions' ),
				)
			)
		);
	}

	/**
	 * Whether each of the two jobs has what it needs, separately.
	 *
	 * Finding pages and writing answers can use different providers, so one
	 * working key says nothing about the other. This only reports what is
	 * configured; "Test keys" is what asks the provider.
	 *
	 * @return array<string,array{label:string,provider:string,model:string,ready:bool,message:string}>
	 */
	public static function readiness(): array {
		$catalog = self::catalog();
		$out     = array();

		foreach ( array( 'embedder' => 'embed', 'chat' => 'chat' ) as $role => $prefix ) {
			$provider = 'chat' === $role ? self::chat() : self::embedder();
			$id       = (string) Dotance_Chat_Settings::get( $prefix . '_provider' );

			$out[ $role ] = array(
				'label'    => 'chat' === $role ? __( 'Write answers', 'dotance-chat' ) : __( 'Find pages', 'dotance-chat' ),
				'provider' => (string) ( $catalog[ $id ]['label'] ?? $id ),
				'model'    => self::model( $prefix . '_model' ),
				'ready'    => ! is_wp_error( $provider ),
				'message'  => is_wp_error( $provider ) ? $provider->get_error_message() : __( 'Key saved', 'dotance-chat' ),
			);
		}

		return $out;
	}

	/**
	 * The options a provider is built with, open to filtering.
	 *
	 * @param string              $id      Provider slug.
	 * @param string              $role    'chat' or 'embeddings'.
	 * @param array<string,mixed> $options Options from settings.
	 * @return array<string,mixed>
	 */
	private static function options( string $id, string $role, array $options ): array {
		/**
		 * Filter the options a provider is constructed with.
		 *
		 * The OpenAI provider accepts a 'base_url', which points it at any
		 * service that speaks the OpenAI protocol (a self-hosted model, for
		 * example) instead of api.openai.com.
		 *
		 * @param array<string,mixed> $options Provider options.
		 * @param string              $id      Provider slug.
		 * @param string              $role    'chat' or 'embeddings'.
		 */
		return (array) apply_filters( 'dotance_chat_provider_options', $options, $id, $role );
	}

	/**
	 * Drop cached instances (after a settings change).
	 */
	public static function flush(): void {
		self::$cache = array();
	}

	/**
	 * Read a model name from settings, falling back to the shipped default.
	 *
	 * @param string $key Settings key.
	 * @return string
	 */
	private static function model( string $key ): string {
		$model = trim( (string) Dotance_Chat_Settings::get( $key ) );

		return '' !== $model ? $model : (string) ( Dotance_Chat_Settings::defaults()[ $key ] ?? '' );
	}

	/**
	 * Error for a provider with no key stored.
	 *
	 * @param string $id Provider slug.
	 * @return WP_Error
	 */
	private static function missing_key( string $id ): WP_Error {
		$catalog = self::catalog();
		$label   = $catalog[ $id ]['label'] ?? $id;

		return new WP_Error(
			'dotance_chat_no_key',
			/* translators: %s: provider name. */
			sprintf( __( 'No API key is saved for %s.', 'dotance-chat' ), $label )
		);
	}
}
