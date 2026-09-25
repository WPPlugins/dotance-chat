<?php
/**
 * Anthropic provider: chat only.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Claude implementation. Anthropic has no embeddings API, so this provider can
 * only ever be the chat half of the pair.
 */
class Dotance_Chat_Provider_Anthropic extends Dotance_Chat_Provider_Base {

	/**
	 * API root.
	 */
	// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- the WordPress AI Client has no embeddings API, and answering from the site's own content depends on embeddings. Calls go only to the provider the site owner picks, with their own key.
	public const ENDPOINT = 'https://api.anthropic.com/v1';

	/**
	 * Pinned API version.
	 */
	public const API_VERSION = '2023-06-01';

	/**
	 * Provider slug.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'anthropic';
	}

	/**
	 * Provider name.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Anthropic Claude', 'dotance-chat' );
	}

	/**
	 * No embeddings here.
	 *
	 * @return bool
	 */
	public function supports_embeddings(): bool {
		return false;
	}

	/**
	 * Always an error: use Gemini or OpenAI for embeddings.
	 *
	 * @param string[] $texts Texts.
	 * @param string   $task  Unused.
	 * @return WP_Error
	 */
	public function embed( array $texts, string $task = 'document' ) {
		return new WP_Error(
			'dotance_chat_no_embeddings',
			__( 'Anthropic does not provide embeddings. Choose Gemini or OpenAI for indexing.', 'dotance-chat' )
		);
	}

	/**
	 * Ask for a completion.
	 *
	 * @param string           $system   System prompt.
	 * @param array<int,mixed> $messages Conversation.
	 * @return string|WP_Error
	 */
	public function complete( string $system, array $messages ) {
		if ( '' === $this->key ) {
			return new WP_Error( 'dotance_chat_no_key', __( 'No API key is set for this provider.', 'dotance-chat' ) );
		}

		$response = Dotance_Chat_Http::post_json(
			self::ENDPOINT . '/messages',
			$this->chat_payload( $system, $this->clean_messages( $messages ) ),
			$this->headers()
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return $this->parse_chat_response( $response );
	}

	/**
	 * Check the key with a free metadata call.
	 *
	 * @return bool|WP_Error
	 */
	public function test_key() {
		if ( '' === $this->key ) {
			return new WP_Error( 'dotance_chat_no_key', __( 'No API key is set for this provider.', 'dotance-chat' ) );
		}

		$response = Dotance_Chat_Http::get_json( self::ENDPOINT . '/models?limit=1', $this->headers() );

		return is_wp_error( $response ) ? $response : true;
	}

	/**
	 * Request headers.
	 *
	 * @return array<string,string>
	 */
	private function headers(): array {
		return array(
			'x-api-key'         => $this->key,
			'anthropic-version' => self::API_VERSION,
		);
	}

	/**
	 * Build the messages request body.
	 *
	 * Anthropic has no JSON response mode, so the system prompt is what keeps
	 * the reply parseable.
	 *
	 * @param string                                       $system   System prompt.
	 * @param array<int,array{role:string,content:string}> $messages Conversation.
	 * @return array<string,mixed>
	 */
	public function chat_payload( string $system, array $messages ): array {
		$payload = array(
			'model'       => $this->model,
			'max_tokens'  => $this->max_tokens,
			'temperature' => $this->temperature,
			'messages'    => array_values( $messages ),
		);

		if ( '' !== trim( $system ) ) {
			$payload['system'] = $system;
		}

		return $payload;
	}

	/**
	 * Read the answer text out of a response.
	 *
	 * @param array<string,mixed> $response Decoded response.
	 * @return string|WP_Error
	 */
	public function parse_chat_response( array $response ) {
		$this->usage = array(
			'in'  => (int) ( $response['usage']['input_tokens'] ?? 0 ),
			'out' => (int) ( $response['usage']['output_tokens'] ?? 0 ),
		);

		$text = '';

		foreach ( (array) ( $response['content'] ?? array() ) as $block ) {
			if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) ) {
				$text .= (string) ( $block['text'] ?? '' );
			}
		}

		if ( '' === trim( $text ) ) {
			$reason = (string) ( $response['stop_reason'] ?? '' );

			return new WP_Error(
				'dotance_chat_empty_answer',
				'max_tokens' === $reason
					? __( 'The answer was cut off before any text was produced. Raise the answer length limit.', 'dotance-chat' )
					: __( 'The provider returned an empty answer.', 'dotance-chat' )
			);
		}

		return trim( $text );
	}
}
