<?php
/**
 * Google Gemini provider: embeddings and chat.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The default provider — one free key covers both embeddings and chat.
 */
class Dotance_Chat_Provider_Gemini extends Dotance_Chat_Provider_Base {

	/**
	 * API root.
	 */
	// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- the WordPress AI Client has no embeddings API, and answering from the site's own content depends on embeddings. Calls go only to the provider the site owner picks, with their own key.
	public const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta';

	/**
	 * Texts per batchEmbedContents call.
	 */
	public const MAX_BATCH = 100;

	/**
	 * Tokens allowed for reasoning on top of the requested answer length.
	 */
	public const THINKING_HEADROOM = 2048;

	/**
	 * Provider slug.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'gemini';
	}

	/**
	 * Provider name.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Google Gemini', 'dotance-chat' );
	}

	/**
	 * Embed texts.
	 *
	 * @param string[] $texts Texts.
	 * @param string   $task  'document' or 'query'.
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
				self::ENDPOINT . '/models/' . rawurlencode( $this->model ) . ':batchEmbedContents',
				$this->embed_payload( $batch, $task ),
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
			self::ENDPOINT . '/models/' . rawurlencode( $this->model ) . ':generateContent',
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

		$response = Dotance_Chat_Http::get_json( self::ENDPOINT . '/models?pageSize=1', $this->headers() );

		return is_wp_error( $response ) ? $response : true;
	}

	/**
	 * Request headers.
	 *
	 * @return array<string,string>
	 */
	private function headers(): array {
		// Header rather than ?key=, so the key never lands in a server access log.
		return array( 'x-goog-api-key' => $this->key );
	}

	/**
	 * Build the embeddings request body.
	 *
	 * @param string[] $texts Texts.
	 * @param string   $task  'document' or 'query'.
	 * @return array<string,mixed>
	 */
	public function embed_payload( array $texts, string $task = 'document' ): array {
		$requests = array();

		foreach ( $texts as $text ) {
			$request = array(
				'model'    => 'models/' . $this->model,
				'content'  => array( 'parts' => array( array( 'text' => $text ) ) ),
				'taskType' => 'query' === $task ? 'RETRIEVAL_QUERY' : 'RETRIEVAL_DOCUMENT',
			);

			if ( $this->dimensions > 0 ) {
				$request['outputDimensionality'] = $this->dimensions;
			}

			$requests[] = $request;
		}

		return array( 'requests' => $requests );
	}

	/**
	 * Read vectors out of an embeddings response.
	 *
	 * @param array<string,mixed> $response Decoded response.
	 * @param int                 $expected Number of vectors expected.
	 * @return array<int,float[]>|WP_Error
	 */
	public function parse_embed_response( array $response, int $expected ) {
		$embeddings = $response['embeddings'] ?? null;

		if ( ! is_array( $embeddings ) || count( $embeddings ) !== $expected ) {
			return new WP_Error(
				'dotance_chat_bad_embeddings',
				__( 'The embeddings response did not match the request.', 'dotance-chat' )
			);
		}

		$vectors = array();

		foreach ( $embeddings as $embedding ) {
			$values = $embedding['values'] ?? null;

			if ( ! is_array( $values ) || array() === $values ) {
				return new WP_Error( 'dotance_chat_bad_embeddings', __( 'The provider returned an empty embedding.', 'dotance-chat' ) );
			}

			$vectors[] = $this->normalize( $values );
		}

		return $vectors;
	}

	/**
	 * Build the chat request body.
	 *
	 * @param string                                       $system   System prompt.
	 * @param array<int,array{role:string,content:string}> $messages Conversation.
	 * @return array<string,mixed>
	 */
	public function chat_payload( string $system, array $messages ): array {
		$contents = array();

		foreach ( $messages as $message ) {
			$contents[] = array(
				'role'  => 'assistant' === $message['role'] ? 'model' : 'user',
				'parts' => array( array( 'text' => $message['content'] ) ),
			);
		}

		$config = array(
			'temperature'      => $this->temperature,
			'maxOutputTokens'  => $this->max_tokens,
			'responseMimeType' => 'application/json',
		);

		/*
		 * Thinking tokens are charged against maxOutputTokens, so a budget sized
		 * for the answer alone gets eaten by the reasoning and the reply comes
		 * back truncated mid-JSON. Measured live on 2026-09-10: a 400 budget left
		 * 11 tokens for the answer after 385 went on thinking.
		 *
		 * 2.5 accepts thinkingBudget 0 and can simply be told not to think.
		 * 3.x rejects both thinkingBudget and thinkingLevel on v1beta, so the
		 * only lever is to leave the thinking room it is going to take anyway.
		 * This costs nothing extra: capping the budget never reduced the
		 * thinking, it only threw away the answer.
		 */
		if ( false !== strpos( $this->model, '2.5' ) ) {
			$config['thinkingConfig'] = array( 'thinkingBudget' => 0 );
		} else {
			$config['maxOutputTokens'] = $this->max_tokens + self::THINKING_HEADROOM;
		}

		$payload = array(
			'contents'         => $contents,
			'generationConfig' => $config,
		);

		if ( '' !== trim( $system ) ) {
			$payload['system_instruction'] = array( 'parts' => array( array( 'text' => $system ) ) );
		}

		return $payload;
	}

	/**
	 * Read the answer text out of a chat response.
	 *
	 * @param array<string,mixed> $response Decoded response.
	 * @return string|WP_Error
	 */
	public function parse_chat_response( array $response ) {
		$blocked = $response['promptFeedback']['blockReason'] ?? '';

		if ( '' !== (string) $blocked ) {
			return new WP_Error(
				'dotance_chat_blocked',
				/* translators: %s: provider block reason. */
				sprintf( __( 'The provider refused to answer (%s).', 'dotance-chat' ), (string) $blocked )
			);
		}

		$this->usage = array(
			'in'  => (int) ( $response['usageMetadata']['promptTokenCount'] ?? 0 ),
			'out' => (int) ( $response['usageMetadata']['candidatesTokenCount'] ?? 0 ),
		);

		$parts = $response['candidates'][0]['content']['parts'] ?? array();
		$text  = '';

		foreach ( (array) $parts as $part ) {
			$text .= (string) ( $part['text'] ?? '' );
		}

		if ( '' === trim( $text ) ) {
			$reason = (string) ( $response['candidates'][0]['finishReason'] ?? '' );

			return new WP_Error(
				'dotance_chat_empty_answer',
				'MAX_TOKENS' === $reason
					? __( 'The answer was cut off before any text was produced. Raise the answer length limit.', 'dotance-chat' )
					: __( 'The provider returned an empty answer.', 'dotance-chat' )
			);
		}

		return trim( $text );
	}
}
