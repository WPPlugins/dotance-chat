<?php
/**
 * Builds the system prompt and the context block.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the model is told, in one place.
 */
class Dotance_Chat_Prompt {

	/**
	 * Build the system prompt.
	 *
	 * @param string $site_name Site name.
	 * @param string $context   Context block from the retriever.
	 * @param string $extra     Site owner's own instructions.
	 * @return string
	 */
	public static function system( string $site_name, string $context, string $extra = '' ): string {
		$lines = array(
			sprintf( 'You are the assistant on the website "%s". You answer visitors using only the CONTEXT below.', $site_name ),
			'',
			'Rules:',
			'- Use only the CONTEXT. Never invent facts, prices, dates or contact details.',
			'- If the CONTEXT does not answer the question, say so plainly and set intent to "unanswered".',
			'- Reply in the same language the visitor wrote in.',
			'- Be brief: at most about 80 words, plain text, no markdown and no links in the answer text.',
			'- List the id of every context passage you actually used in source_ids. An answer about a price, a refund or any policy without an id is thrown away.',
			'- Set intent to "lead" when the visitor asks about buying, pricing, booking, a quote, availability or contact.',
			'- Set intent to "handoff" when they ask to speak to a person.',
			'- Otherwise set intent to "info".',
		);

		if ( '' !== trim( $extra ) ) {
			$lines[] = '';
			$lines[] = 'Additional instructions from the site owner:';
			$lines[] = trim( $extra );
		}

		$lines[] = '';
		$lines[] = 'Reply with a single JSON object and nothing else:';
		$lines[] = '{"answer": string, "source_ids": number[], "intent": "info" | "lead" | "handoff" | "unanswered", "lang": string}';
		$lines[] = '';
		$lines[] = 'CONTEXT:';
		$lines[] = '' !== trim( $context ) ? $context : '(no matching content)';

		return implode( "\n", $lines );
	}

	/**
	 * Format retrieved chunks for the prompt.
	 *
	 * @param array<int,array<string,mixed>> $chunks Retrieved chunks.
	 * @return string
	 */
	public static function context_block( array $chunks ): string {
		$parts = array();

		foreach ( $chunks as $chunk ) {
			$parts[] = sprintf(
				"[id: %d] %s\n%s",
				(int) ( $chunk['id'] ?? 0 ),
				(string) ( $chunk['title'] ?? '' ),
				trim( (string) ( $chunk['content'] ?? '' ) )
			);
		}

		return implode( "\n\n---\n\n", $parts );
	}

	/**
	 * Build the message list: prior turns, then the new question.
	 *
	 * @param array<int,array{role:string,content:string}> $history  Earlier messages, oldest first.
	 * @param string                                       $question The new question.
	 * @return array<int,array{role:string,content:string}>
	 */
	public static function messages( array $history, string $question ): array {
		$messages = array();

		foreach ( $history as $message ) {
			$content = trim( (string) ( $message['content'] ?? '' ) );

			if ( '' === $content ) {
				continue;
			}

			$messages[] = array(
				'role'    => 'assistant' === ( $message['role'] ?? '' ) ? 'assistant' : 'user',
				'content' => $content,
			);
		}

		$messages[] = array(
			'role'    => 'user',
			'content' => trim( $question ),
		);

		return $messages;
	}
}
