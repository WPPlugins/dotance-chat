<?php
/**
 * Reads the conversation log.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The questions your content could not answer, grouped and counted.
 */
class Dotance_Chat_Conversations {

	/**
	 * Most rows pulled into memory for one report.
	 *
	 * Grouping happens in PHP so near-identical wordings collapse together;
	 * this cap is what keeps that affordable on a busy site.
	 */
	public const MAX_WINDOW = 2000;

	/**
	 * Daily cron event that applies the retention setting.
	 */
	public const PRUNE_HOOK = 'dotance_chat_prune_log_event';

	/**
	 * Intents a logged exchange can carry.
	 */
	public const INTENTS = array( 'info', 'lead', 'handoff', 'unanswered' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'dotance_chat_conversations';
	}

	/**
	 * Headline numbers for a period.
	 *
	 * @param int   $days  Days back; 0 for all time.
	 * @param float $floor Score below which nothing useful was found.
	 * @return array{total:int,unanswered:int,rate:float,avg_score:float,leads:int}
	 */
	public static function stats( int $days, float $floor ): array {
		global $wpdb;

		$table = self::table();
		$where = self::period_sql( $days );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; the only interpolation is a date clause built from an integer.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total,
					SUM( CASE WHEN intent = 'unanswered' OR top_score < %f THEN 1 ELSE 0 END ) AS unanswered,
					COALESCE( AVG( top_score ), 0 ) AS avg_score
				FROM `{$table}` {$where}",
				$floor
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$total      = (int) ( $row['total'] ?? 0 );
		$unanswered = (int) ( $row['unanswered'] ?? 0 );

		return array(
			'total'      => $total,
			'unanswered' => $unanswered,
			'rate'       => $total > 0 ? round( ( $unanswered / $total ) * 100, 1 ) : 0.0,
			'avg_score'  => round( (float) ( $row['avg_score'] ?? 0 ), 3 ),
			'leads'      => self::lead_count( $days ),
		);
	}

	/**
	 * The unanswered questions, grouped by wording.
	 *
	 * @param int   $days  Days back; 0 for all time.
	 * @param float $floor Score below which nothing useful was found.
	 * @return array<int,array<string,mixed>>
	 */
	public static function unanswered( int $days, float $floor ): array {
		global $wpdb;

		$table = self::table();
		$where = self::period_sql( $days );
		$and   = '' === $where ? 'WHERE' : 'AND';

		// Every row, not only the failures: whether a question is *still* a gap
		// depends on how it went the last time somebody asked it.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; interpolation is a date clause built from an integer.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT question, answer, top_score, intent, page_url, created_at
				FROM `{$table}`
				{$where}
				ORDER BY id DESC
				LIMIT %d",
				self::MAX_WINDOW
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		unset( $and );

		return self::group( (array) $rows, $floor );
	}

	/**
	 * Collapse rows into one entry per distinct question.
	 *
	 * @param array<int,array<string,mixed>> $rows  Log rows, newest first.
	 * @param float                          $floor Score floor.
	 * @return array<int,array<string,mixed>> Most-asked first.
	 */
	public static function group( array $rows, float $floor ): array {
		$groups = array();

		foreach ( $rows as $row ) {
			$question = trim( (string) ( $row['question'] ?? '' ) );

			if ( '' === $question ) {
				continue;
			}

			$key   = self::normalize( $question );
			$score = (float) ( $row['top_score'] ?? 0 );
			$when  = (string) ( $row['created_at'] ?? '' );
			$gap   = self::is_gap( $row, $floor );

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'question'   => $question, // Rows arrive newest first, so this is the latest wording.
					'count'      => 0,
					'best_score' => 0.0,
					'last_asked' => '',
					'page_url'   => (string) ( $row['page_url'] ?? '' ),
					// Also the newest row, so this records how it went last time.
					'still_open' => $gap,
				);
			}

			if ( ! $gap ) {
				continue;
			}

			++$groups[ $key ]['count'];
			$groups[ $key ]['best_score'] = max( $groups[ $key ]['best_score'], $score );

			if ( $when > $groups[ $key ]['last_asked'] ) {
				$groups[ $key ]['last_asked'] = $when;
			}
		}

		foreach ( $groups as $key => $group ) {
			// Answered the last time it was asked: the gap is closed, so it drops
			// off the list. That is what makes the report a to-do list rather
			// than a permanent record of every question ever fumbled.
			if ( empty( $group['still_open'] ) || 0 === $group['count'] ) {
				unset( $groups[ $key ] );
				continue;
			}

			$groups[ $key ]['reason'] = self::reason( (float) $group['best_score'], $floor );
		}

		$groups = array_values( $groups );

		usort(
			$groups,
			static function ( $a, $b ) {
				if ( $a['count'] === $b['count'] ) {
					return strcmp( (string) $b['last_asked'], (string) $a['last_asked'] );
				}

				return $b['count'] <=> $a['count'];
			}
		);

		return $groups;
	}

	/**
	 * Reduce a question to a comparable key.
	 *
	 * Case, punctuation and spacing differ constantly between visitors asking
	 * the same thing; without this the report would be a list of near-duplicates.
	 *
	 * @param string $question Question.
	 * @return string
	 */
	public static function normalize( string $question ): string {
		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $question, 'UTF-8' ) : strtolower( $question );
		$key = (string) preg_replace( '/[\p{P}\p{S}]+/u', ' ', $key );
		$key = (string) preg_replace( '/\s+/u', ' ', $key );

		return trim( $key );
	}

	/**
	 * Whether one logged exchange counts as a gap.
	 *
	 * @param array<string,mixed> $row   Log row.
	 * @param float               $floor Score floor.
	 * @return bool
	 */
	public static function is_gap( array $row, float $floor ): bool {
		return 'unanswered' === (string) ( $row['intent'] ?? '' )
			|| (float) ( $row['top_score'] ?? 0 ) < $floor;
	}

	/**
	 * Why a question went unanswered.
	 *
	 * @param float $best_score Best similarity seen for it.
	 * @param float $floor      Score floor.
	 * @return string 'no_match' or 'thin'.
	 */
	public static function reason( float $best_score, float $floor ): string {
		return $best_score < $floor ? 'no_match' : 'thin';
	}

	/**
	 * Register the daily tidy-up.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_action( self::PRUNE_HOOK, array( __CLASS__, 'prune' ) );

		if ( ! wp_next_scheduled( self::PRUNE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK );
		}
	}

	/**
	 * Browse the log itself, newest first.
	 *
	 * @param array<string,mixed> $args page, per_page, days, intent, search, session, sessions.
	 * @return array{rows:array<int,array<string,mixed>>,total:int,args:array<string,mixed>}
	 */
	public static function browse( array $args ): array {
		global $wpdb;

		$args   = self::clean_args( $args );
		$table  = self::table();
		$where  = array();
		$values = array();

		if ( $args['days'] > 0 ) {
			$where[]  = 'created_at >= DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d DAY )';
			$values[] = $args['days'];
		}

		if ( '' !== $args['intent'] ) {
			$where[]  = 'intent = %s';
			$values[] = $args['intent'];
		}

		if ( '' !== $args['session'] ) {
			$where[]  = 'session_id = %s';
			$values[] = $args['session'];
		}

		if ( array() !== $args['sessions'] ) {
			$where[] = 'session_id IN ( ' . implode( ',', array_fill( 0, count( $args['sessions'] ), '%s' ) ) . ' )';
			$values  = array_merge( $values, $args['sessions'] );
		}

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '( question LIKE %s OR answer LIKE %s )';
			$values[] = $like;
			$values[] = $like;
		}

		$clause = array() === $where ? '' : 'WHERE ' . implode( ' AND ', $where );
		$offset = ( $args['page'] - 1 ) * $args['per_page'];

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; the WHERE clause is assembled from placeholder strings written above, and prepare() receives exactly one value per placeholder, so the sniff cannot count them.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` {$clause} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $values, array( $args['per_page'], $offset ) )
			),
			ARRAY_A
		);

		$total = array() === $values
			? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` {$clause}" )
			: (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` {$clause}", $values ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array(
			'rows'  => (array) $rows,
			'total' => $total,
			'args'  => $args,
		);
	}

	/**
	 * Bound every browse argument, whatever the query string said.
	 *
	 * @param array<string,mixed> $args Raw arguments.
	 * @return array{page:int,per_page:int,days:int,intent:string,search:string,session:string,sessions:string[]}
	 */
	public static function clean_args( array $args ): array {
		$days   = isset( $args['days'] ) ? (int) $args['days'] : 30;
		$intent = strtolower( trim( (string) ( $args['intent'] ?? '' ) ) );
		$search = trim( (string) ( $args['search'] ?? '' ) );
		$search = function_exists( 'mb_substr' ) ? mb_substr( $search, 0, 200 ) : substr( $search, 0, 200 );

		return array(
			'page'     => max( 1, (int) ( $args['page'] ?? 1 ) ),
			'per_page' => max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) ),
			'days'     => in_array( $days, array( 0, 7, 30, 90 ), true ) ? $days : 30,
			'intent'   => in_array( $intent, self::INTENTS, true ) ? $intent : '',
			'search'   => $search,
			// Sessions are 32 hex characters; anything else is not one of ours.
			'session'  => self::clean_session( (string) ( $args['session'] ?? '' ) ),
			'sessions' => array_values( array_filter( array_map( array( __CLASS__, 'clean_session' ), array_map( 'strval', (array) ( $args['sessions'] ?? array() ) ) ), 'strlen' ) ),
		);
	}

	/**
	 * A session id, or an empty string when it is not one of ours.
	 *
	 * @param string $id Candidate.
	 * @return string
	 */
	public static function clean_session( string $id ): string {
		return (bool) preg_match( '/^[a-f0-9]{32}$/', $id ) ? $id : '';
	}

	/**
	 * Delete logged exchanges older than a number of days.
	 *
	 * @param int $days Age in days; anything under 1 deletes nothing.
	 * @return int Rows removed.
	 */
	public static function delete_older_than( int $days ): int {
		global $wpdb;

		if ( $days < 1 ) {
			return 0;
		}

		$table = self::table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; the age is a prepared integer.
		$removed = $wpdb->query(
			$wpdb->prepare( "DELETE FROM `{$table}` WHERE created_at < DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d DAY )", $days )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return (int) $removed;
	}

	/**
	 * Empty the log.
	 *
	 * @return void
	 */
	public static function delete_all(): void {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, emptied on the owner's explicit request.
		$wpdb->query( "TRUNCATE TABLE `{$table}`" );
	}

	/**
	 * Apply the retention setting. Runs daily from cron.
	 *
	 * @return void
	 */
	public static function prune(): void {
		$days = (int) Dotance_Chat_Settings::get( 'log_retention_days' );

		if ( $days < 1 ) {
			return; // 0 means keep everything, which is the default.
		}

		self::delete_older_than( $days );
	}

	/**
	 * Delete every exchange belonging to a set of sessions.
	 *
	 * Used by the personal-data eraser, which works from a lead's sessions.
	 *
	 * @param string[] $sessions Session IDs.
	 * @return int Rows removed.
	 */
	public static function delete_sessions( array $sessions ): int {
		global $wpdb;

		$sessions = array_values( array_filter( array_map( array( __CLASS__, 'clean_session' ), array_map( 'strval', $sessions ) ), 'strlen' ) );

		if ( array() === $sessions ) {
			return 0;
		}

		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $sessions ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; one %s placeholder is generated per checked session id, which the sniff cannot see.
		$removed = $wpdb->query(
			$wpdb->prepare( "DELETE FROM `{$table}` WHERE session_id IN ({$placeholders})", $sessions )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return (int) $removed;
	}

	/**
	 * Leads captured in the same period.
	 *
	 * @param int $days Days back; 0 for all time.
	 * @return int
	 */
	private static function lead_count( int $days ): int {
		global $wpdb;

		$table = $wpdb->prefix . 'dotance_chat_leads';
		$where = self::period_sql( $days );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; interpolation is a date clause built from an integer.
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` {$where}" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return $count;
	}

	/**
	 * WHERE clause limiting rows to a period.
	 *
	 * @param int $days Days back; 0 for all time.
	 * @return string
	 */
	private static function period_sql( int $days ): string {
		$days = max( 0, $days );

		return 0 === $days ? '' : sprintf( 'WHERE created_at >= DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d DAY )', $days );
	}
}
