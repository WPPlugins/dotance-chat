<?php
/**
 * Contract every AI provider implements.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provider contract.
 */
interface Dotance_Chat_Provider_Interface {

	/**
	 * Embed a list of texts.
	 *
	 * Implementations split the list into as many API calls as their own batch
	 * limit requires, and return vectors in the same order as the input.
	 *
	 * @param string[] $texts Texts to embed.
	 * @param string   $task  'document' when indexing, 'query' when searching.
	 *                        Providers that have no such distinction ignore it.
	 * @return array<int,float[]>|WP_Error One unit-length vector per input text.
	 */
	public function embed( array $texts, string $task = 'document' );

	/**
	 * Ask for a completion.
	 *
	 * @param string                                   $system   System prompt.
	 * @param array<int,array{role:string,content:string}> $messages Conversation, oldest first.
	 * @return string|WP_Error The assistant's reply text.
	 */
	public function complete( string $system, array $messages );

	/**
	 * Check that the stored API key works.
	 *
	 * @return bool|WP_Error True when the key is accepted.
	 */
	public function test_key();

	/**
	 * Whether this provider can produce embeddings.
	 *
	 * @return bool
	 */
	public function supports_embeddings(): bool;

	/**
	 * Provider slug, matching the key stored in settings.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Human-readable provider name.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Model this instance was built for.
	 *
	 * @return string
	 */
	public function model(): string;

	/**
	 * Token usage from the last completion.
	 *
	 * @return array{in:int,out:int}
	 */
	public function last_usage(): array;
}
