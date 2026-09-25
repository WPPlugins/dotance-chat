<?php
/**
 * Decides when a conversation has turned into a lead.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Three signals, in order of trust: what the model said, what the visitor
 * asked, and how long they have been asking.
 */
class Dotance_Chat_Intent {

	/**
	 * Turn at which a still-chatting visitor is offered the form.
	 */
	public const NUDGE_TURN = 3;

	/**
	 * Resolve the intent for one exchange.
	 *
	 * @param string $model_intent Intent the model returned.
	 * @param string $question     The visitor's question.
	 * @param int    $turn         1 for the first question, 2 for the second, and so on.
	 * @return string One of info, lead, handoff, unanswered.
	 */
	public static function resolve( string $model_intent, string $question, int $turn = 1 ): string {
		// The model is trusted whenever it committed to something other than "info".
		if ( in_array( $model_intent, array( 'lead', 'handoff' ), true ) ) {
			return $model_intent;
		}

		if ( self::looks_like_lead( $question ) ) {
			return 'lead';
		}

		// A visitor still asking on the third turn is worth a gentle offer -- but
		// never override "unanswered", which the widget handles its own way.
		if ( 'info' === $model_intent && $turn >= self::NUDGE_TURN ) {
			return 'lead';
		}

		return $model_intent;
	}

	/**
	 * Whether the wording itself signals buying intent.
	 *
	 * @param string $text Visitor's words.
	 * @return bool
	 */
	public static function looks_like_lead( string $text ): bool {
		$text = strtolower( trim( $text ) );

		if ( '' === $text ) {
			return false;
		}

		/**
		 * Filter the buying-intent keywords.
		 *
		 * Whole words only, so "booking" matches "book" but "notebook" does not.
		 *
		 * @param string[] $keywords Keywords.
		 */
		$keywords = (array) apply_filters(
			'dotance_chat_lead_keywords',
			array(
				'price',
				'pricing',
				'cost',
				'quote',
				'quotation',
				'estimate',
				'buy',
				'purchase',
				'order',
				'book',
				'booking',
				'appointment',
				'schedule',
				'hire',
				'available',
				'availability',
				'demo',
				'trial',
				'consultation',
				'contact',
				'call me',
				'email me',
				'speak to',
				'talk to someone',
				'how much',
			)
		);

		foreach ( $keywords as $keyword ) {
			$keyword = strtolower( trim( (string) $keyword ) );

			if ( '' === $keyword ) {
				continue;
			}

			if ( 1 === preg_match( '/(?<![a-z])' . preg_quote( $keyword, '/' ) . '(?![a-z])/u', $text ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the widget should show the lead form for this intent.
	 *
	 * @param string $intent Resolved intent.
	 * @return bool
	 */
	public static function wants_form( string $intent ): bool {
		return in_array( $intent, array( 'lead', 'handoff' ), true );
	}
}
