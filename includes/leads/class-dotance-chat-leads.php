<?php
/**
 * Lead capture: validate, store, notify.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything that happens after a visitor fills in the inline form.
 */
class Dotance_Chat_Leads {

	/**
	 * Leads accepted from one IP per hour.
	 */
	public const MAX_PER_HOUR = 3;

	/**
	 * Seconds a form must be on screen before it may be submitted.
	 */
	public const MIN_SECONDS = 3;

	/**
	 * Transient prefix recording when a session was issued.
	 */
	public const SESSION_PREFIX = 'dotance_chat_sess_';

	/**
	 * Take a lead from the widget.
	 *
	 * @param array<string,mixed> $input Raw submission.
	 * @return array{id:int}|WP_Error
	 */
	public static function capture( array $input ) {
		if ( ! Dotance_Chat_Settings::get( 'leads_enabled' ) ) {
			return new WP_Error( 'dotance_chat_leads_off', __( 'Lead capture is switched off.', 'dotance-chat' ), array( 'status' => 403 ) );
		}

		// A real visitor never fills a field they cannot see.
		if ( '' !== trim( (string) ( $input['website'] ?? '' ) ) ) {
			return new WP_Error( 'dotance_chat_rejected', __( 'That form could not be submitted.', 'dotance-chat' ), array( 'status' => 400 ) );
		}

		$session_id = Dotance_Chat_Chat::clean_session( (string) ( $input['session_id'] ?? '' ) );

		if ( ! self::old_enough( $session_id ) ) {
			return new WP_Error( 'dotance_chat_too_fast', __( 'That was too quick. Please try again.', 'dotance-chat' ), array( 'status' => 400 ) );
		}

		if ( ! Dotance_Chat_Rate_Limiter::allow( 'lead:' . Dotance_Chat_Rate_Limiter::client_ip(), self::MAX_PER_HOUR ) ) {
			return new WP_Error( 'dotance_chat_rate_limited', __( 'Too many submissions from here. Please try again later.', 'dotance-chat' ), array( 'status' => 429 ) );
		}

		$lead = self::validate( $input );

		if ( is_wp_error( $lead ) ) {
			return $lead;
		}

		$lead['session_id'] = $session_id;
		$id                 = self::save( $lead );

		if ( 0 === $id ) {
			return new WP_Error( 'dotance_chat_lead_failed', __( 'The message could not be saved. Please try again.', 'dotance-chat' ), array( 'status' => 500 ) );
		}

		$lead['id'] = $id;

		self::notify( $lead );

		/**
		 * Fires once a lead has been stored and the notifications have gone out.
		 *
		 * @param array<string,mixed> $lead Stored lead.
		 */
		do_action( 'dotance_chat_lead_captured', $lead );

		return array( 'id' => $id );
	}

	/**
	 * Clean and check the submitted fields.
	 *
	 * @param array<string,mixed> $input Raw submission.
	 * @return array<string,string>|WP_Error
	 */
	public static function validate( array $input ) {
		$name    = trim( sanitize_text_field( (string) ( $input['name'] ?? '' ) ) );
		$email   = sanitize_email( trim( (string) ( $input['email'] ?? '' ) ) );
		$phone   = trim( sanitize_text_field( (string) ( $input['phone'] ?? '' ) ) );
		$message = trim( sanitize_textarea_field( (string) ( $input['message'] ?? '' ) ) );

		if ( '' === $name ) {
			return new WP_Error( 'dotance_chat_lead_name', __( 'Please add your name.', 'dotance-chat' ), array( 'status' => 400 ) );
		}

		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'dotance_chat_lead_email', __( 'Please add a valid email address.', 'dotance-chat' ), array( 'status' => 400 ) );
		}

		return array(
			'name'     => self::cut( $name, 120 ),
			'email'    => self::cut( $email, 190 ),
			'phone'    => self::cut( $phone, 40 ),
			'message'  => self::cut( $message, 2000 ),
			'page_url' => self::cut( esc_url_raw( (string) ( $input['page_url'] ?? '' ) ), 255 ),
		);
	}

	/**
	 * Store the lead.
	 *
	 * @param array<string,string> $lead Clean lead.
	 * @return int Row ID, or 0 on failure.
	 */
	public static function save( array $lead ): int {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$ok = $wpdb->insert(
			$wpdb->prefix . 'dotance_chat_leads',
			array(
				'session_id' => (string) ( $lead['session_id'] ?? '' ),
				'name'       => $lead['name'],
				'email'      => $lead['email'],
				'phone'      => $lead['phone'],
				'message'    => $lead['message'],
				'page_url'   => $lead['page_url'],
				'status'     => 'new',
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * A page of leads, newest first.
	 *
	 * @param int $page     1-based page number.
	 * @param int $per_page Rows per page.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( int $page = 1, int $per_page = 20 ): array {
		global $wpdb;

		$table    = $wpdb->prefix . 'dotance_chat_leads';
		$per_page = max( 1, min( 100, $per_page ) );
		$offset   = max( 0, ( max( 1, $page ) - 1 ) * $per_page );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, prepared values.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, no user input.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );

		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Every lead submitted with one email address.
	 *
	 * The privacy tools work from an email address, and a lead is the only
	 * record that ties a person to the sessions they chatted in.
	 *
	 * @param string $email Email address.
	 * @return array<int,array<string,mixed>>
	 */
	public static function by_email( string $email ): array {
		global $wpdb;

		$email = sanitize_email( trim( $email ) );

		if ( '' === $email || ! is_email( $email ) ) {
			return array();
		}

		$table = $wpdb->prefix . 'dotance_chat_leads';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, prepared value.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE email = %s ORDER BY id DESC", $email ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return (array) $rows;
	}

	/**
	 * Delete every lead submitted with one email address.
	 *
	 * @param string $email Email address.
	 * @return int Rows removed.
	 */
	public static function delete_by_email( string $email ): int {
		global $wpdb;

		$email = sanitize_email( trim( $email ) );

		if ( '' === $email || ! is_email( $email ) ) {
			return 0;
		}

		$table = $wpdb->prefix . 'dotance_chat_leads';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, prepared value.
		$removed = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE email = %s", $email ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return (int) $removed;
	}

	/**
	 * Set a lead's status.
	 *
	 * @param int    $id     Lead ID.
	 * @param string $status 'new' or 'handled'.
	 * @return bool
	 */
	public static function set_status( int $id, string $status ): bool {
		global $wpdb;

		$status = 'handled' === $status ? 'handled' : 'new';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		return false !== $wpdb->update(
			$wpdb->prefix . 'dotance_chat_leads',
			array( 'status' => $status ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Email the site owner.
	 *
	 * @param array<string,mixed> $lead Stored lead.
	 * @return void
	 */
	public static function notify( array $lead ): void {
		$to = sanitize_email( (string) Dotance_Chat_Settings::get( 'lead_email' ) );

		if ( '' === $to || ! is_email( $to ) ) {
			$to = (string) get_option( 'admin_email' );
		}

		if ( '' === $to ) {
			return;
		}

		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: %s: site name. */
		$subject = sprintf( __( 'New lead from %s', 'dotance-chat' ), $site );

		$lines = array(
			sprintf( '%s: %s', __( 'Name', 'dotance-chat' ), $lead['name'] ),
			sprintf( '%s: %s', __( 'Email', 'dotance-chat' ), $lead['email'] ),
			sprintf( '%s: %s', __( 'Phone', 'dotance-chat' ), '' !== $lead['phone'] ? $lead['phone'] : '—' ),
			'',
			__( 'Message', 'dotance-chat' ) . ':',
			'' !== $lead['message'] ? $lead['message'] : '—',
			'',
			sprintf( '%s: %s', __( 'Page', 'dotance-chat' ), '' !== $lead['page_url'] ? $lead['page_url'] : '—' ),
			sprintf( '%s: %s', __( 'Conversation', 'dotance-chat' ), (string) ( $lead['session_id'] ?? '' ) ),
		);

		/**
		 * Filter the lead notification email.
		 *
		 * @param array{to:string,subject:string,message:string,headers:string[]} $email Email parts.
		 * @param array<string,mixed>                                             $lead  Stored lead.
		 */
		$email = (array) apply_filters(
			'dotance_chat_lead_email',
			array(
				'to'      => $to,
				'subject' => $subject,
				'message' => implode( "\n", $lines ),
				'headers' => array( 'Reply-To: ' . $lead['name'] . ' <' . $lead['email'] . '>' ),
			),
			$lead
		);

		wp_mail( $email['to'], $email['subject'], $email['message'], $email['headers'] );
	}

	/**
	 * Record when a session was handed out, for the minimum-time check.
	 *
	 * @param string $session_id Session ID.
	 * @return void
	 */
	public static function remember_session( string $session_id ): void {
		set_transient( self::SESSION_PREFIX . $session_id, time(), DAY_IN_SECONDS );
	}

	/**
	 * Whether the session has existed long enough for a human to have typed.
	 *
	 * Fails open: a missing record means the transient expired or the object
	 * cache dropped it, and losing a real lead is worse than letting one bot
	 * past the honeypot and the rate limit.
	 *
	 * @param string $session_id Session ID.
	 * @return bool
	 */
	public static function old_enough( string $session_id ): bool {
		$issued = get_transient( self::SESSION_PREFIX . $session_id );

		if ( ! is_numeric( $issued ) ) {
			return true;
		}

		return ( time() - (int) $issued ) >= self::MIN_SECONDS;
	}

	/**
	 * Trim a value to the column width.
	 *
	 * @param string $value  Value.
	 * @param int    $length Maximum characters.
	 * @return string
	 */
	private static function cut( string $value, int $length ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : substr( $value, 0, $length );
	}
}
