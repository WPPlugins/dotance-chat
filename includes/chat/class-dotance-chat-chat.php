<?php
/**
 * Turns a question into an answer.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Retrieval, the completion call, the JSON contract, and the log.
 */
class Dotance_Chat_Chat {

	/**
	 * Longest question accepted, in characters.
	 */
	public const MAX_QUESTION = 500;

	/**
	 * Earlier messages sent back to the model (two exchanges).
	 */
	public const HISTORY_MESSAGES = 4;

	/**
	 * Intents the model may return.
	 */
	public const INTENTS = array( 'info', 'lead', 'handoff', 'unanswered' );

	/**
	 * Answer a question.
	 *
	 * @param string $question   Visitor's question.
	 * @param string $session_id Session ID; a new one is made when empty.
	 * @param string $page_url   Page the question was asked from.
	 * @param bool   $preview    Owner's test mode: explain the answer, log nothing.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function ask( string $question, string $session_id = '', string $page_url = '', bool $preview = false ) {
		$question = trim( wp_strip_all_tags( $question ) );

		if ( '' === $question ) {
			return new WP_Error( 'dotance_chat_empty_question', __( 'Ask a question first.', 'dotance-chat' ) );
		}

		$question   = function_exists( 'mb_substr' ) ? mb_substr( $question, 0, self::MAX_QUESTION ) : substr( $question, 0, self::MAX_QUESTION );
		$session_id = self::clean_session( $session_id );

		// A pinned answer on the exact wording costs nothing at all: one indexed
		// lookup, no embedding, no completion.
		$pinned = Dotance_Chat_Pins::match( $question );

		if ( null !== $pinned ) {
			return self::from_pin( $pinned, $question, $session_id, $page_url, 1.0, $preview );
		}

		if ( Dotance_Chat_Usage::over_budget() ) {
			return new WP_Error(
				'dotance_chat_budget_spent',
				__( 'The assistant is unavailable for the rest of this month.', 'dotance-chat' ),
				array( 'status' => 503 )
			);
		}

		$found = Dotance_Chat_Retriever::search( $question );

		if ( is_wp_error( $found ) ) {
			return $found;
		}

		$chunks    = $found['chunks'];
		$top_score = (float) $found['top_score'];

		// Now that the question is embedded, a pin can be matched by meaning too.
		$pinned = Dotance_Chat_Pins::match( $question, (string) ( $found['query_blob'] ?? '' ) );

		if ( null !== $pinned ) {
			return self::from_pin( $pinned, $question, $session_id, $page_url, $top_score, $preview );
		}

		// Nothing cleared the score floor: answer from the site's own words or not
		// at all. No context means no completion call and no chance to hallucinate.
		if ( array() === $chunks ) {
			$answer = self::fallback_message();

			if ( ! $preview ) {
				self::log(
					array(
						'session_id' => $session_id,
						'question'   => $question,
						'answer'     => $answer,
						'sources'    => array(),
						'top_score'  => $top_score,
						'intent'     => 'unanswered',
						'lang'       => '',
						'page_url'   => $page_url,
						'tokens_in'  => 0,
						'tokens_out' => 0,
					)
				);
			}

			$response = array(
				'answer'     => $answer,
				'sources'    => array(),
				'related'    => array(),
				'intent'     => 'unanswered',
				'lang'       => '',
				'session_id' => $session_id,
				'contact'    => self::contact( 'unanswered', $question ),
			);

			return $preview ? self::with_preview( $response, 'none', $top_score ) : $response;
		}

		$provider = Dotance_Chat_Provider_Factory::chat();

		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		$system = Dotance_Chat_Prompt::system(
			(string) get_bloginfo( 'name' ),
			Dotance_Chat_Prompt::context_block( $chunks ),
			(string) Dotance_Chat_Settings::get( 'system_prompt' )
		);

		$history = self::history( $session_id );
		$turn    = (int) floor( count( $history ) / 2 ) + 1;

		$raw = $provider->complete( $system, Dotance_Chat_Prompt::messages( $history, $question ) );

		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		$parsed = self::parse_answer( $raw );

		// Nothing usable came back; say so in the site's own words.
		if ( '' === $parsed['answer'] ) {
			$parsed['answer'] = self::fallback_message();
			$parsed['intent'] = 'unanswered';
		}

		/*
		 * Three separate things, never mixed: what was retrieved ($chunks), what
		 * the model says it used and really was given ($used), and a page that is
		 * merely close to the subject ($related).
		 */
		$allowed  = array_map( 'intval', wp_list_pluck( $chunks, 'id' ) );
		$used     = self::filter_sources( $parsed['source_ids'], $allowed );
		$withheld = array() === $used && self::needs_source( $question, $parsed['answer'], $parsed['intent'] );

		// A price or a policy nobody can trace is worse than no answer.
		if ( $withheld ) {
			$parsed['answer'] = self::fallback_message();
			$parsed['intent'] = 'unanswered';
		}

		$answered = ! in_array( $parsed['intent'], array( 'unanswered', 'handoff' ), true );

		// A refusal, or a request for a person, is not a claim about any page.
		if ( ! $answered ) {
			$used = array();
		}

		$sources = self::sources_for( $used, $chunks );
		$related = $answered && array() === $used
			? array_slice( self::sources_for( $allowed, $chunks ), 0, 1 )
			: array();
		$usage   = $provider->last_usage();

		// What the Questions report reads. The visitor may still be offered a
		// contact form below, but that must not hide a question nobody answered.
		$logged = $parsed['intent'];

		// The model's own reading of the intent is only the first of three signals.
		if ( Dotance_Chat_Settings::get( 'leads_enabled' ) ) {
			$parsed['intent'] = Dotance_Chat_Intent::resolve( $parsed['intent'], $question, $turn );
		}

		if ( 'unanswered' !== $logged ) {
			$logged = $parsed['intent'];
		}

		Dotance_Chat_Usage::record( (int) ( $usage['in'] ?? 0 ), (int) ( $usage['out'] ?? 0 ) );

		if ( ! $preview ) {
			self::log(
				array(
					'session_id' => $session_id,
					'question'   => $question,
					'answer'     => $parsed['answer'],
					'sources'    => wp_list_pluck( $sources, 'id' ),
					'top_score'  => $top_score,
					'intent'     => $logged,
					'lang'       => $parsed['lang'],
					'page_url'   => $page_url,
					'tokens_in'  => (int) ( $usage['in'] ?? 0 ),
					'tokens_out' => (int) ( $usage['out'] ?? 0 ),
				)
			);
		}

		$response = array(
			'answer'     => $parsed['answer'],
			'sources'    => self::public_links( $sources ),
			'related'    => self::public_links( $related ),
			'intent'     => $parsed['intent'],
			'lang'       => $parsed['lang'],
			'session_id' => $session_id,
			'contact'    => self::contact( 'unanswered' === $logged ? 'unanswered' : $parsed['intent'], $question ),
		);

		return $preview
			? self::with_preview( $response, 'pages', $top_score, $chunks, $used, $withheld, 'unanswered' === $logged )
			: $response;
	}

	/**
	 * Whether this answer may only be given with a page behind it.
	 *
	 * An amount of money in the answer always needs one, in any language. So does
	 * a question about prices or terms, unless the model already declined it.
	 *
	 * @param string $question Visitor's question.
	 * @param string $answer   The model's answer.
	 * @param string $intent   The model's intent.
	 * @return bool
	 */
	public static function needs_source( string $question, string $answer, string $intent ): bool {
		if ( preg_match( '/\p{Sc}\s?\d|\d\s?\p{Sc}|\b(?:usd|eur|gbp|pkr|inr|aed|sar|cad|aud|rs\.?)\s?\d|\d\s?(?:usd|eur|gbp|pkr|inr|aed|sar|cad|aud|dollars?|euros?|rupees?)\b/iu', $answer ) ) {
			return true;
		}

		if ( in_array( $intent, array( 'unanswered', 'handoff' ), true ) ) {
			return false;
		}

		/**
		 * Filter the words that mark a question as being about terms or policy.
		 *
		 * An answer to such a question is withheld when the AI names no page for it.
		 *
		 * @param string[] $keywords Whole words or phrases.
		 */
		$policy = (array) apply_filters(
			'dotance_chat_policy_keywords',
			array( 'refund', 'refunds', 'return policy', 'returns policy', 'money back', 'warranty', 'guarantee', 'cancel', 'cancellation', 'policy', 'terms' )
		);

		return Dotance_Chat_Intent::asks_price( $question ) || Dotance_Chat_Intent::has_word( $question, $policy );
	}

	/**
	 * Which contact action suits this exchange, if any.
	 *
	 * The widget words its button from this. An empty string means no button.
	 *
	 * @param string $intent   Intent, with "unanswered" taking precedence.
	 * @param string $question Visitor's question.
	 * @return string '', 'quote', 'person', 'question' or 'reply'.
	 */
	private static function contact( string $intent, string $question ): string {
		if ( ! Dotance_Chat_Settings::get( 'leads_enabled' ) || 'info' === $intent ) {
			return '';
		}

		// Asking for a person rarely matches any page, so the AI may never have been
		// asked. The words are enough.
		if ( 'handoff' === $intent || Dotance_Chat_Intent::asks_person( $question ) ) {
			return 'person';
		}

		if ( Dotance_Chat_Intent::asks_price( $question ) ) {
			return 'quote';
		}

		return 'unanswered' === $intent ? 'question' : 'reply';
	}

	/**
	 * Links as a visitor may see them: a title and an address, no internal ids.
	 *
	 * @param array<int,array{id:int,title:string,url:string}> $links Links.
	 * @return array<int,array{title:string,url:string}>
	 */
	private static function public_links( array $links ): array {
		return array_map(
			static function ( $link ) {
				unset( $link['id'] );

				return $link;
			},
			$links
		);
	}

	/**
	 * Add the owner's explanation to a response. Never sent to a visitor.
	 *
	 * @param array<string,mixed>            $response  Visitor's response.
	 * @param string                         $match     'pin', 'pages' or 'none'.
	 * @param float                          $top_score Best similarity found.
	 * @param array<int,array<string,mixed>> $chunks    Passages sent to the model.
	 * @param int[]                          $used      Validated citations.
	 * @param bool                           $withheld  Whether an unsourced answer was replaced.
	 * @param bool                           $declined  Whether the question went unanswered.
	 * @return array<string,mixed>
	 */
	private static function with_preview( array $response, string $match, float $top_score, array $chunks = array(), array $used = array(), bool $withheld = false, bool $declined = false ): array {
		$passages = array();

		foreach ( $chunks as $chunk ) {
			$text = (string) ( $chunk['content'] ?? '' );

			$passages[] = array(
				'title'   => (string) ( $chunk['title'] ?? '' ),
				'url'     => (string) ( $chunk['url'] ?? '' ),
				'post_id' => (int) ( $chunk['post_id'] ?? 0 ),
				'score'   => round( (float) ( $chunk['score'] ?? 0 ), 3 ),
				'cited'   => in_array( (int) $chunk['id'], $used, true ),
				'excerpt' => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 280 ) : substr( $text, 0, 280 ),
			);
		}

		$response['preview'] = array(
			'match'     => $match,
			'top_score' => round( $top_score, 3 ),
			'withheld'  => $withheld,
			'declined'  => $declined,
			'passages'  => $passages,
		);

		return $response;
	}

	/**
	 * Return a pinned answer, logged like any other exchange.
	 *
	 * @param array<string,mixed> $pin        Matched pin.
	 * @param string              $question   Question asked.
	 * @param string              $session_id Session ID.
	 * @param string              $page_url   Page.
	 * @param float               $top_score  Retrieval score, when one was computed.
	 * @param bool                $preview    Owner's test mode.
	 * @return array<string,mixed>
	 */
	private static function from_pin( array $pin, string $question, string $session_id, string $page_url, float $top_score = 1.0, bool $preview = false ): array {

		$intent = Dotance_Chat_Settings::get( 'leads_enabled' )
			? Dotance_Chat_Intent::resolve( 'info', $question, 1 )
			: 'info';

		if ( ! $preview ) {
			Dotance_Chat_Pins::count_hit( (int) $pin['id'] );

			self::log(
				array(
					'session_id' => $session_id,
					'question'   => $question,
					'answer'     => $pin['answer'],
					'sources'    => array(),
					'top_score'  => $top_score,
					'intent'     => $intent,
					'lang'       => '',
					'page_url'   => $page_url,
					'tokens_in'  => 0,
					'tokens_out' => 0,
				)
			);
		}

		$response = array(
			'answer'     => $pin['answer'],
			'sources'    => array(),
			'related'    => array(),
			'intent'     => $intent,
			'lang'       => '',
			'session_id' => $session_id,
			'pinned'     => true,
			'contact'    => self::contact( $intent, $question ),
		);

		return $preview ? self::with_preview( $response, 'pin', $top_score ) : $response;
	}

	/**
	 * Read the model's JSON contract, tolerating a model that ignores it.
	 *
	 * @param string $raw Raw completion text.
	 * @return array{answer:string,source_ids:int[],intent:string,lang:string}
	 */
	public static function parse_answer( string $raw ): array {
		// The prose fallback has to use the stripped text too, or a model's
		// private thinking comes straight back out of the salvage path.
		$raw   = self::strip_reasoning( trim( $raw ) );
		$clean = $raw;

		// Some models wrap JSON in a fenced code block however firmly you ask them not to.
		if ( preg_match( '/```(?:json)?\s*(.+?)\s*```/s', $clean, $match ) ) {
			$clean = $match[1];
		}

		$clean = self::first_json_object( $clean );

		$data = json_decode( $clean, true );

		if ( ! is_array( $data ) || ! isset( $data['answer'] ) || ! is_scalar( $data['answer'] ) ) {
			return array(
				// Prose is its own answer; a broken JSON object never is.
				'answer'     => self::strip_meta_tail( self::salvage( $clean, $raw ) ),
				'source_ids' => array(),
				'intent'     => 'info',
				'lang'       => '',
			);
		}

		$intent = is_string( $data['intent'] ?? null ) ? strtolower( trim( $data['intent'] ) ) : '';
		$lang   = is_string( $data['lang'] ?? null ) ? strtolower( trim( $data['lang'] ) ) : '';

		return array(
			'answer'     => self::strip_meta_tail( (string) $data['answer'] ),
			'source_ids' => array_map( 'intval', array_filter( (array) ( $data['source_ids'] ?? array() ), 'is_numeric' ) ),
			'intent'     => in_array( $intent, self::INTENTS, true ) ? $intent : 'info',
			'lang'       => (bool) preg_match( '/^[a-z]{2}(-[a-z0-9]{2,8})?$/', $lang ) ? $lang : '',
		);
	}

	/**
	 * Drop the contract's own field names when a model repeats them as prose.
	 *
	 * A smaller model often fills in the JSON correctly and then writes the same
	 * fields again in plain text at the end of the answer, so the visitor reads
	 * "source_ids: [88, 89] / intent: info / lang: en" under a perfectly good
	 * reply. Found live on a free OpenRouter model, 2026-09-11.
	 *
	 * Only a trailing run of those lines is removed: the same words in the middle
	 * of a sentence are the visitor's business, not ours.
	 *
	 * @param string $answer Answer text.
	 * @return string
	 */
	public static function strip_meta_tail( string $answer ): string {
		$answer = trim( $answer );
		$lines  = preg_split( '/\R/', $answer );

		if ( ! is_array( $lines ) ) {
			return $answer;
		}

		$keys = '(?:answer|source_ids|sources|intent|lang|language|confidence)';

		while ( array() !== $lines ) {
			$last = trim( (string) end( $lines ) );

			if ( '' !== $last && ! preg_match( '/^["\']?' . $keys . '["\']?\s*[:=]/i', $last ) ) {
				break;
			}

			array_pop( $lines );
		}

		return trim( implode( "\n", $lines ) );
	}

	/**
	 * Remove a model's private thinking from its reply.
	 *
	 * Reasoning models emit their working before the answer, and a visitor must
	 * never see it. Found live on a free OpenRouter model, 2026-09-11.
	 *
	 * @param string $text Raw reply.
	 * @return string
	 */
	public static function strip_reasoning( string $text ): string {
		$text = (string) preg_replace( '#<(think|thinking|reasoning|scratchpad)\b[^>]*>.*?</\1>#is', ' ', $text );

		// An unclosed opening tag means the reply was cut off mid-thought.
		$text = (string) preg_replace( '#<(think|thinking|reasoning|scratchpad)\b[^>]*>.*$#is', ' ', $text );

		return trim( $text );
	}

	/**
	 * Pull the first complete JSON object out of a longer reply.
	 *
	 * Models that reason aloud often narrate first and produce the object at
	 * the end. Reading only the start of the reply throws that answer away.
	 *
	 * @param string $text Reply.
	 * @return string The object, or the text unchanged.
	 */
	public static function first_json_object( string $text ): string {
		$text = trim( $text );

		if ( 0 === strpos( $text, '{' ) ) {
			return $text;
		}

		// Balanced braces, so a nested object does not truncate the match.
		if ( preg_match( '/\{(?:[^{}]++|(?R))*\}/s', $text, $match ) ) {
			return $match[0];
		}

		return $text;
	}

	/**
	 * Rescue something readable from a reply that is not the contract.
	 *
	 * A completion cut off mid-JSON is the realistic failure here: the model
	 * spends its budget thinking and stops halfway through the object. Handing
	 * the visitor a half-written brace is worse than saying nothing, so the
	 * partial answer string is pulled out, and an unusable one becomes '' for
	 * the caller to replace with the fallback message.
	 *
	 * @param string $clean Reply with any code fence removed.
	 * @param string $raw   Original reply.
	 * @return string
	 */
	private static function salvage( string $clean, string $raw ): string {
		$looks_like_json = 0 === strpos( $clean, '{' ) || 0 === strpos( $clean, '[' );

		if ( ! $looks_like_json ) {
			return $raw; // Plain prose: the reply itself is the answer.
		}

		if ( preg_match( '/"answer"\s*:\s*"((?:[^"\\\\]|\\\\.)*)/', $clean, $match ) ) {
			$partial = json_decode( '"' . $match[1] . '"' );

			if ( ! is_string( $partial ) ) {
				$partial = stripcslashes( $match[1] );
			}

			$partial = trim( $partial );

			// A couple of words is a fragment, not an answer.
			if ( Dotance_Chat_Chunker::count_words( $partial ) >= 4 ) {
				return $partial;
			}
		}

		return '';
	}

	/**
	 * Keep only the chunk ids that were actually in the context.
	 *
	 * @param int[] $ids     Ids the model claims it used.
	 * @param int[] $allowed Ids that were sent.
	 * @return int[]
	 */
	public static function filter_sources( array $ids, array $allowed ): array {
		$out = array();

		foreach ( $ids as $id ) {
			$id = (int) $id;

			if ( in_array( $id, $allowed, true ) && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}

		return $out;
	}

	/**
	 * Turn chunk ids into one link per source page.
	 *
	 * @param int[]                          $ids    Chunk ids.
	 * @param array<int,array<string,mixed>> $chunks Retrieved chunks.
	 * @return array<int,array{id:int,title:string,url:string}>
	 */
	public static function sources_for( array $ids, array $chunks ): array {
		$by_id = array();

		foreach ( $chunks as $chunk ) {
			$by_id[ (int) $chunk['id'] ] = $chunk;
		}

		$sources = array();
		$urls    = array();

		foreach ( $ids as $id ) {
			$chunk = $by_id[ (int) $id ] ?? null;

			if ( null === $chunk ) {
				continue;
			}

			$url = (string) ( $chunk['url'] ?? '' );

			if ( '' === $url || in_array( $url, $urls, true ) ) {
				continue;
			}

			$urls[]    = $url;
			$sources[] = array(
				'id'    => (int) $id,
				'title' => (string) ( $chunk['title'] ?? '' ),
				'url'   => $url,
			);
		}

		return $sources;
	}

	/**
	 * Recent messages from this session, oldest first.
	 *
	 * @param string $session_id Session ID.
	 * @param int    $messages   How many messages to return.
	 * @return array<int,array{role:string,content:string}>
	 */
	public static function history( string $session_id, int $messages = self::HISTORY_MESSAGES ): array {
		global $wpdb;

		$session_id = self::clean_session( $session_id );
		$rows_back  = max( 1, (int) ceil( $messages / 2 ) );
		$table      = $wpdb->prefix . 'dotance_chat_conversations';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, prepared values.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT question, answer FROM `{$table}` WHERE session_id = %s ORDER BY id DESC LIMIT %d", $session_id, $rows_back ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$out = array();

		foreach ( array_reverse( (array) $rows ) as $row ) {
			$out[] = array(
				'role'    => 'user',
				'content' => (string) $row['question'],
			);
			$out[] = array(
				'role'    => 'assistant',
				'content' => (string) $row['answer'],
			);
		}

		return array_slice( $out, -$messages );
	}

	/**
	 * Write one exchange to the log.
	 *
	 * @param array<string,mixed> $row Conversation row.
	 * @return void
	 */
	public static function log( array $row ): void {
		if ( ! Dotance_Chat_Settings::get( 'log_conversations' ) ) {
			return;
		}

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$wpdb->insert(
			$wpdb->prefix . 'dotance_chat_conversations',
			array(
				'session_id' => (string) $row['session_id'],
				'question'   => (string) $row['question'],
				'answer'     => (string) $row['answer'],
				'sources'    => (string) wp_json_encode( array_map( 'intval', (array) $row['sources'] ) ),
				'top_score'  => (float) $row['top_score'],
				'intent'     => substr( (string) $row['intent'], 0, 20 ),
				'lang'       => substr( (string) $row['lang'], 0, 10 ),
				'page_url'   => substr( (string) $row['page_url'], 0, 255 ),
				'tokens_in'  => (int) $row['tokens_in'],
				'tokens_out' => (int) $row['tokens_out'],
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%d', '%d', '%s' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * A fresh session id.
	 *
	 * @return string 32 hex characters.
	 */
	public static function new_session(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Validate a session id, or issue a new one.
	 *
	 * @param string $session_id Candidate.
	 * @return string
	 */
	public static function clean_session( string $session_id ): string {
		$session_id = strtolower( trim( $session_id ) );

		return (bool) preg_match( '/^[a-f0-9]{32}$/', $session_id ) ? $session_id : self::new_session();
	}

	/**
	 * What to say when nothing in the index matched.
	 *
	 * @return string
	 */
	public static function fallback_message(): string {
		$message = trim( (string) Dotance_Chat_Settings::get( 'fallback_message' ) );

		return '' !== $message
			? $message
			: __( "I could not find that on this site. Try asking in different words, or get in touch and a person will help.", 'dotance-chat' );
	}
}
