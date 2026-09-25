<?php
/**
 * Shared provider plumbing.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds the key and model, normalises vectors, tracks token usage.
 */
abstract class Dotance_Chat_Provider_Base implements Dotance_Chat_Provider_Interface {

	/**
	 * API key.
	 *
	 * @var string
	 */
	protected string $key;

	/**
	 * Model name, always supplied by settings.
	 *
	 * @var string
	 */
	protected string $model;

	/**
	 * Requested embedding dimensions; 0 means "provider default".
	 *
	 * @var int
	 */
	protected int $dimensions;

	/**
	 * Sampling temperature.
	 *
	 * @var float
	 */
	protected float $temperature;

	/**
	 * Completion length cap.
	 *
	 * @var int
	 */
	protected int $max_tokens;

	/**
	 * Token usage from the last completion.
	 *
	 * @var array{in:int,out:int}
	 */
	protected array $usage = array(
		'in'  => 0,
		'out' => 0,
	);

	/**
	 * Constructor.
	 *
	 * @param string              $key     API key.
	 * @param string              $model   Model name, always supplied by settings.
	 * @param array<string,mixed> $options dimensions, temperature, max_tokens.
	 */
	public function __construct( string $key, string $model, array $options = array() ) {
		$this->key         = trim( $key );
		$this->model       = trim( $model );
		$this->dimensions  = max( 0, (int) ( $options['dimensions'] ?? 0 ) );
		$this->temperature = (float) ( $options['temperature'] ?? 0.3 );
		$this->max_tokens  = max( 1, (int) ( $options['max_tokens'] ?? 400 ) );
	}

	/**
	 * Model this instance was built for.
	 *
	 * @return string
	 */
	public function model(): string {
		return $this->model;
	}

	/**
	 * Token usage from the last completion.
	 *
	 * @return array{in:int,out:int}
	 */
	public function last_usage(): array {
		return $this->usage;
	}

	/**
	 * Whether this provider can produce embeddings.
	 *
	 * @return bool
	 */
	public function supports_embeddings(): bool {
		return true;
	}

	/**
	 * Reject an embed call that cannot succeed.
	 *
	 * @param string[] $texts Texts.
	 * @return WP_Error|null Null when the input is usable.
	 */
	protected function check_texts( array $texts ): ?WP_Error {
		if ( '' === $this->key ) {
			return new WP_Error( 'dotance_chat_no_key', __( 'No API key is set for this provider.', 'dotance-chat' ) );
		}

		if ( array() === $texts ) {
			return new WP_Error( 'dotance_chat_no_input', __( 'Nothing was passed to embed.', 'dotance-chat' ) );
		}

		foreach ( $texts as $text ) {
			if ( ! is_string( $text ) || '' === trim( $text ) ) {
				return new WP_Error( 'dotance_chat_empty_input', __( 'Empty text cannot be embedded.', 'dotance-chat' ) );
			}
		}

		return null;
	}

	/**
	 * Scale a vector to unit length so retrieval can use a plain dot product.
	 *
	 * @param array<int,mixed> $vector Raw vector.
	 * @return float[]
	 */
	protected function normalize( array $vector ): array {
		$vector = array_map( 'floatval', array_values( $vector ) );
		$sum    = 0.0;

		foreach ( $vector as $value ) {
			$sum += $value * $value;
		}

		if ( $sum <= 0.0 ) {
			return $vector;
		}

		$norm = sqrt( $sum );

		foreach ( $vector as $i => $value ) {
			$vector[ $i ] = $value / $norm;
		}

		return $vector;
	}

	/**
	 * Flatten the message list to the {role, content} pairs providers expect.
	 *
	 * @param array<int,mixed> $messages Raw messages.
	 * @return array<int,array{role:string,content:string}>
	 */
	protected function clean_messages( array $messages ): array {
		$clean = array();

		foreach ( $messages as $message ) {
			if ( ! is_array( $message ) || ! isset( $message['content'] ) ) {
				continue;
			}

			$content = trim( (string) $message['content'] );

			if ( '' === $content ) {
				continue;
			}

			$clean[] = array(
				'role'    => 'assistant' === ( $message['role'] ?? '' ) ? 'assistant' : 'user',
				'content' => $content,
			);
		}

		return $clean;
	}
}
