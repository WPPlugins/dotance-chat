<?php
/**
 * OpenAI provider: embeddings and chat.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAI implementation.
 */
class Dotance_Chat_Provider_OpenAI extends Dotance_Chat_Provider_Base {

	/**
	 * API root.
	 */
	// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- the WordPress AI Client has no embeddings API, and answering from the site's own content depends on embeddings. Calls go only to the provider the site owner picks, with their own key.
	public const ENDPOINT = 'https://api.openai.com/v1';

	/**
	 * Texts per embeddings call.
	 */
	public const MAX_BATCH = 256;

	/**
	 * Extra tokens allowed on top of the answer length so a model that thinks
	 * out loud first still has budget left to write the answer.
	 *
	 * Reasoning tokens are billed and counted against the same cap as the reply,
	 * so a 400-token cap on a thinking model returns finish_reason "length" with
	 * an empty message. Routers such as OpenRouter serve mostly thinking models.
	 */
	public const THINKING_HEADROOM = 2048;

	/**
	 * Where requests actually go.
	 *
	 * @var string
	 */
	private string $base;

	/**
	 * Constructor.
	 *
	 * @param string              $key     API key.
	 * @param string              $model   Model name.
	 * @param array<string,mixed> $options dimensions, temperature, max_tokens, base_url.
	 */
	public function __construct( string $key, string $model, array $options = array() ) {
		parent::__construct( $key, $model, $options );

		$base = trim( (string) ( $options['base_url'] ?? '' ) );
		$base = '' !== $base ? rtrim( $base, '/' ) : self::ENDPOINT;

		// Anything speaking OpenAI's protocol will do: OpenRouter, Groq, Together,
		// or a model running on the customer's own machine.
		$this->base = 0 === strpos( $base, 'http' ) ? $base : self::ENDPOINT;
	}

	/**
	 * Whether requests go somewhere other than OpenAI itself.
	 *
	 * @return bool
	 */
	private function is_custom(): bool {
		return self::ENDPOINT !== $this->base;
	}

	/**
	 * Provider slug.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'openai';
	}

	/**
	 * Provider name.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'OpenAI', 'dotance-chat' );
	}

	/**
	 * Embed texts.
	 *
	 * @param string[] $texts Texts.
	 * @param string   $task  Ignored; OpenAI has no task types.
	 * @return array<int,float[]>|WP_Error
	 */
	public function embed( array $texts, string $task = 'document' ) {
		$invalid = $this->check_texts( $texts );

		if ( $invalid instanceof WP_Error ) {
			return $invalid;
		}

		$vectors = array();

		foreach ( array_chunk( array_values( $texts ), self::MAX_BATCH ) as $batch ) {
			$response = Dotance_Chat_Http::post_json(
				$this->base . '/embeddings',
				$this->embed_payload( $batch ),
				$this->headers()
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$parsed = $this->parse_embed_response( $response, count( $batch ) );

			if ( is_wp_error( $parsed ) ) {
				return $parsed;
			}

			foreach ( $parsed as $vector ) {
				$vectors[] = $vector;
			}
		}

		return $vectors;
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
			$this->base . '/chat/completions',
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

		$response = Dotance_Chat_Http::get_json( $this->base . '/models', $this->headers() );

		return is_wp_error( $response ) ? $response : true;
	}

	/**
	 * Request headers.
	 *
	 * @return array<string,string>
	 */
	private function headers(): array {
		$headers = array( 'Authorization' => 'Bearer ' . $this->key );

		// Routers such as OpenRouter ask callers to identify themselves, and
		// attribute usage to the site in their dashboard when they do.
		if ( $this->is_custom() && function_exists( 'home_url' ) ) {
			$headers['HTTP-Referer'] = home_url();
			$headers['X-Title']      = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		}

		return $headers;
	}

	/**
	 * Build the embeddings request body.
	 *
	 * @param string[] $texts Texts.
	 * @return array<string,mixed>
	 */
	public function embed_payload( array $texts ): array {
		$payload = array(
			'model' => $this->model,
			'input' => array_values( $texts ),
		);

		// Only the v3 embedding models accept a shortened output.
		if ( $this->dimensions > 0 && false !== strpos( $this->model, 'embedding-3' ) ) {
			$payload['dimensions'] = $this->dimensions;
		}

		return $payload;
	}

	/**
	 * Read vectors out of an embeddings response.
	 *
	 * @param array<string,mixed> $response Decoded response.
	 * @param int                 $expected Number of vectors expected.
	 * @return array<int,float[]>|WP_Error
	 */
	public function parse_embed_response( array $response, int $expected ) {
		$data = $response['data'] ?? null;

		if ( ! is_array( $data ) || count( $data ) !== $expected ) {
			return new WP_Error(
				'dotance_chat_bad_embeddings',
				__( 'The embeddings response did not match the request.', 'dotance-chat' )
			);
		}

		$vectors = array();

		foreach ( $data as $position => $row ) {
			$values = $row['embedding'] ?? null;

			if ( ! is_array( $values ) || array() === $values ) {
				return new WP_Error( 'dotance_chat_bad_embeddings', __( 'The provider returned an empty embedding.', 'dotance-chat' ) );
			}

			// The API documents an index per row; trust it over array order.
			$index             = isset( $row['index'] ) ? (int) $row['index'] : (int) $position;
			$vectors[ $index ] = $this->normalize( $values );
		}

		ksort( $vectors );

		return array_values( $vectors );
	}

	/**
	 * Build the chat request body.
	 *
	 * @param string                                       $system   System prompt.
	 * @param array<int,array{role:string,content:string}> $messages Conversation.
	 * @return array<string,mixed>
	 */
	public function chat_payload( string $system, array $messages ): array {
		$list = array();

		if ( '' !== trim( $system ) ) {
			$list[] = array(
				'role'    => 'system',
				'content' => $system,
			);
		}

		foreach ( $messages as $message ) {
			$list[] = array(
				'role'    => $message['role'],
				'content' => $message['content'],
			);
		}

		$payload = array(
			'model'    => $this->model,
			'messages' => $list,
		);

		// JSON mode is an OpenAI feature. Plenty of models behind a compatible
		// endpoint reject the parameter outright, and the prompt asks for JSON
		// anyway -- with the answer parser salvaging whatever comes back.
		if ( ! $this->is_custom() ) {
			$payload['response_format'] = array( 'type' => 'json_object' );
		}

		if ( $this->is_reasoning_model() ) {
			// The reasoning models renamed the length cap and only accept the default temperature.
			$payload['max_completion_tokens'] = $this->budget();
		} else {
			$payload['max_tokens']  = $this->budget();
			$payload['temperature'] = $this->temperature;
		}

		return $payload;
	}

	/**
	 * The length cap actually sent, with headroom where the model may think first.
	 *
	 * @return int
	 */
	private function budget(): int {
		return $this->may_think() ? $this->max_tokens + self::THINKING_HEADROOM : $this->max_tokens;
	}

	/**
	 * Whether this model might spend the length cap on reasoning before answering.
	 *
	 * OpenAI's own reasoning families do; so does most of what sits behind a
	 * compatible endpoint, where the model is whatever the customer picked.
	 *
	 * @return bool
	 */
	private function may_think(): bool {
		return $this->is_reasoning_model() || $this->is_custom();
	}

	/**
	 * Whether the model is one of the reasoning families.
	 *
	 * @return bool
	 */
	private function is_reasoning_model(): bool {
		return (bool) preg_match( '/^(o\d|gpt-5)/i', $this->model );
	}

	/**
	 * Read the answer text out of a chat response.
	 *
	 * @param array<string,mixed> $response Decoded response.
	 * @return string|WP_Error
	 */
	public function parse_chat_response( array $response ) {
		$this->usage = array(
			'in'  => (int) ( $response['usage']['prompt_tokens'] ?? 0 ),
			'out' => (int) ( $response['usage']['completion_tokens'] ?? 0 ),
		);

		$text = (string) ( $response['choices'][0]['message']['content'] ?? '' );

		if ( '' === trim( $text ) ) {
			$reason = (string) ( $response['choices'][0]['finish_reason'] ?? '' );

			return new WP_Error(
				'dotance_chat_empty_answer',
				'length' === $reason
					? __( 'The answer was cut off before any text was produced. Raise the answer length limit.', 'dotance-chat' )
					: __( 'The provider returned an empty answer.', 'dotance-chat' )
			);
		}

		return trim( $text );
	}
}
