<?php
/**
 * Personal data: export, erasure and the suggested privacy text.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugs Dotance Chat into WordPress's own privacy tools.
 *
 * A conversation carries no name or address of its own — the only link between
 * a person and what they asked is a lead they chose to submit, which carries
 * both their email and the session the conversation was logged under. So every
 * request starts from an email address, finds that person's sessions, and
 * works on those.
 */
class Dotance_Chat_Privacy {

	/**
	 * Exchanges handled per export or erasure page.
	 */
	public const PER_PAGE = 50;

	/**
	 * Hook into the privacy tools.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'suggest_policy_text' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string,mixed> $exporters Registered exporters.
	 * @return array<string,mixed>
	 */
	public static function register_exporter( $exporters ): array {
		$exporters              = (array) $exporters;
		$exporters['dotance-chat']    = array(
			'exporter_friendly_name' => __( 'Dotance Chat chat and leads', 'dotance-chat' ),
			'callback'               => array( __CLASS__, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string,mixed> $erasers Registered erasers.
	 * @return array<string,mixed>
	 */
	public static function register_eraser( $erasers ): array {
		$erasers           = (array) $erasers;
		$erasers['dotance-chat'] = array(
			'eraser_friendly_name' => __( 'Dotance Chat chat and leads', 'dotance-chat' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Everything Dotance Chat holds about an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  1-based page.
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$email = sanitize_email( (string) $email );
		$page  = max( 1, (int) $page );
		$leads = Dotance_Chat_Leads::by_email( $email );

		if ( array() === $leads ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$items = array();

		// The leads themselves, once, on the first page.
		if ( 1 === $page ) {
			foreach ( $leads as $lead ) {
				$items[] = self::lead_item( $lead );
			}
		}

		$found = Dotance_Chat_Conversations::browse(
			array(
				'page'     => $page,
				'per_page' => self::PER_PAGE,
				'days'     => 0,
				'sessions' => wp_list_pluck( $leads, 'session_id' ),
			)
		);

		foreach ( $found['rows'] as $row ) {
			$items[] = self::conversation_item( $row );
		}

		return array(
			'data' => $items,
			'done' => ( $page * self::PER_PAGE ) >= (int) $found['total'],
		);
	}

	/**
	 * Delete everything Dotance Chat holds about an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  1-based page; everything goes in one pass.
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		$email = sanitize_email( (string) $email );
		$leads = 1 === (int) $page ? Dotance_Chat_Leads::by_email( $email ) : array();
		$done  = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);

		if ( array() === $leads ) {
			return $done;
		}

		$removed = Dotance_Chat_Conversations::delete_sessions( wp_list_pluck( $leads, 'session_id' ) );
		$removed += Dotance_Chat_Leads::delete_by_email( $email );

		$done['items_removed'] = $removed > 0;

		return $done;
	}

	/**
	 * One lead, shaped for the export file.
	 *
	 * @param array<string,mixed> $lead Lead row.
	 * @return array<string,mixed>
	 */
	public static function lead_item( array $lead ): array {
		$fields = array(
			'name'     => __( 'Name', 'dotance-chat' ),
			'email'    => __( 'Email', 'dotance-chat' ),
			'phone'    => __( 'Phone', 'dotance-chat' ),
			'message'  => __( 'Message', 'dotance-chat' ),
			'page_url' => __( 'Page', 'dotance-chat' ),
		);

		$data = array();

		foreach ( $fields as $key => $label ) {
			$value = trim( (string) ( $lead[ $key ] ?? '' ) );

			if ( '' !== $value ) {
				$data[] = array(
					'name'  => $label,
					'value' => $value,
				);
			}
		}

		$data[] = array(
			'name'  => __( 'Submitted', 'dotance-chat' ),
			'value' => (string) ( $lead['created_at'] ?? '' ),
		);

		return array(
			'group_id'    => 'dotance-chat-leads',
			'group_label' => __( 'Dotance Chat leads', 'dotance-chat' ),
			'item_id'     => 'dotance-chat-lead-' . (int) ( $lead['id'] ?? 0 ),
			'data'        => $data,
		);
	}

	/**
	 * One logged exchange, shaped for the export file.
	 *
	 * @param array<string,mixed> $row Conversation row.
	 * @return array<string,mixed>
	 */
	public static function conversation_item( array $row ): array {
		return array(
			'group_id'    => 'dotance-chat-conversations',
			'group_label' => __( 'Dotance Chat conversations', 'dotance-chat' ),
			'item_id'     => 'dotance-chat-conversation-' . (int) ( $row['id'] ?? 0 ),
			'data'        => array(
				array(
					'name'  => __( 'Question', 'dotance-chat' ),
					'value' => (string) ( $row['question'] ?? '' ),
				),
				array(
					'name'  => __( 'Answer', 'dotance-chat' ),
					'value' => (string) ( $row['answer'] ?? '' ),
				),
				array(
					'name'  => __( 'Page', 'dotance-chat' ),
					'value' => (string) ( $row['page_url'] ?? '' ),
				),
				array(
					'name'  => __( 'Asked', 'dotance-chat' ),
					'value' => (string) ( $row['created_at'] ?? '' ),
				),
			),
		);
	}

	/**
	 * Offer wording for the site's privacy policy.
	 *
	 * @return void
	 */
	public static function suggest_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$lines = array(
			__( 'When a visitor uses the chat on this site, the question they typed, the answer given, the page they were on and the time are stored in this site\'s own database. No name, email address or IP address is stored with it.', 'dotance-chat' ),
			__( 'The question and the matching passages from this site are sent to the AI provider configured for this site so an answer can be written. That provider is named in the plugin settings.', 'dotance-chat' ),
			__( 'If a visitor fills in the chat\'s contact form, the name, email address, phone number and message they entered are stored as a lead and emailed to the site owner.', 'dotance-chat' ),
			__( 'Chat records can be set to delete themselves automatically after a chosen number of days.', 'dotance-chat' ),
		);

		$content = '';

		foreach ( $lines as $line ) {
			$content .= '<p class="privacy-policy-tutorial">' . esc_html( $line ) . '</p>';
		}

		wp_add_privacy_policy_content( 'Dotance Chat', wp_kses_post( $content ) );
	}
}
