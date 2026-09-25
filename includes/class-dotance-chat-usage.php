<?php
/**
 * Token usage tracking and the monthly spend guard.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "What is this going to cost me?" is the first question every buyer asks
 * about an AI plugin. This answers it, and puts a hard stop behind the answer.
 */
class Dotance_Chat_Usage {

	/**
	 * Option holding the running total.
	 */
	public const OPTION = 'dotance_chat_usage';

	/**
	 * Share of the budget that triggers the warning email.
	 */
	public const WARN_AT = 0.8;

	/**
	 * Empty month.
	 *
	 * @param string $month YYYY-MM.
	 * @return array<string,mixed>
	 */
	public static function blank( string $month = '' ): array {
		return array(
			'month'      => '' !== $month ? $month : gmdate( 'Y-m' ),
			'tokens_in'  => 0,
			'tokens_out' => 0,
			'requests'   => 0,
			'warned'     => false,
		);
	}

	/**
	 * This month's usage, rolling over automatically.
	 *
	 * @return array<string,mixed>
	 */
	public static function current(): array {
		$usage = get_option( self::OPTION, array() );
		$month = gmdate( 'Y-m' );

		if ( ! is_array( $usage ) || ( $usage['month'] ?? '' ) !== $month ) {
			return self::blank( $month );
		}

		return array_merge( self::blank( $month ), $usage );
	}

	/**
	 * Add tokens to this month's total.
	 *
	 * @param int $in  Prompt tokens.
	 * @param int $out Completion tokens.
	 * @return void
	 */
	public static function record( int $in, int $out ): void {
		$usage = self::current();

		$usage['tokens_in']  += max( 0, $in );
		$usage['tokens_out'] += max( 0, $out );
		++$usage['requests'];

		update_option( self::OPTION, $usage, false );

		self::maybe_warn( $usage );
	}

	/**
	 * Tokens used this month.
	 *
	 * @param array<string,mixed>|null $usage Usage row.
	 * @return int
	 */
	public static function total( ?array $usage = null ): int {
		$usage = null === $usage ? self::current() : $usage;

		return (int) $usage['tokens_in'] + (int) $usage['tokens_out'];
	}

	/**
	 * The configured monthly ceiling. 0 means no limit.
	 *
	 * @return int
	 */
	public static function budget(): int {
		return max( 0, (int) Dotance_Chat_Settings::get( 'monthly_token_budget' ) );
	}

	/**
	 * Whether this month's budget is spent.
	 *
	 * @return bool
	 */
	public static function over_budget(): bool {
		$budget = self::budget();

		return $budget > 0 && self::total() >= $budget;
	}

	/**
	 * Share of the budget used, 0-1. Zero when there is no budget.
	 *
	 * @param int $used   Tokens used.
	 * @param int $budget Budget.
	 * @return float
	 */
	public static function fraction( int $used, int $budget ): float {
		if ( $budget < 1 ) {
			return 0.0;
		}

		return round( min( 1.0, $used / $budget ), 4 );
	}

	/**
	 * Rough token count for text the provider does not meter.
	 *
	 * Embedding endpoints mostly report nothing, so the alternative to an
	 * estimate is a budget that silently ignores indexing. Four characters per
	 * token is the usual rule of thumb for English.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function estimate_tokens( string $text ): int {
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		return (int) ceil( $length / 4 );
	}

	/**
	 * Estimate a batch of texts.
	 *
	 * @param string[] $texts Texts.
	 * @return int
	 */
	public static function estimate_batch( array $texts ): int {
		$total = 0;

		foreach ( $texts as $text ) {
			$total += self::estimate_tokens( (string) $text );
		}

		return $total;
	}

	/**
	 * Email the owner once when the budget is nearly gone.
	 *
	 * @param array<string,mixed> $usage Current usage.
	 * @return void
	 */
	private static function maybe_warn( array $usage ): void {
		$budget = self::budget();

		if ( $budget < 1 || ! empty( $usage['warned'] ) ) {
			return;
		}

		if ( self::fraction( self::total( $usage ), $budget ) < self::WARN_AT ) {
			return;
		}

		$usage['warned'] = true;
		update_option( self::OPTION, $usage, false );

		$to = sanitize_email( (string) Dotance_Chat_Settings::get( 'lead_email' ) );

		if ( '' === $to || ! is_email( $to ) ) {
			$to = (string) get_option( 'admin_email' );
		}

		if ( '' === $to ) {
			return;
		}

		wp_mail(
			$to,
			/* translators: %s: site name. */
			sprintf( __( 'Dotance Chat has used most of this month\'s budget on %s', 'dotance-chat' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ),
			sprintf(
				/* translators: 1: tokens used, 2: budget, 3: settings URL. */
				__( "Dotance Chat has used %1\$s of its %2\$s token budget this month.\n\nWhen the budget runs out the assistant stops answering until next month, and indexing pauses. Nothing else on your site is affected.\n\nRaise or remove the limit here:\n%3\$s", 'dotance-chat' ),
				number_format_i18n( self::total( $usage ) ),
				number_format_i18n( $budget ),
				admin_url( 'admin.php?page=dotance-chat-settings' )
			)
		);
	}
}
