<?php
/**
 * Front-end widget loader.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Puts the chat launcher on the site and hands it its settings.
 */
class Dotance_Chat_Widget {

	/**
	 * Script and style handle.
	 */
	public const HANDLE = 'dotance-chat-widget';

	/**
	 * Hook the front end.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'mount' ) );
	}

	/**
	 * Whether the widget belongs on this request.
	 *
	 * @return bool
	 */
	public function should_render(): bool {
		$show = (bool) Dotance_Chat_Settings::get( 'widget_enabled' ) && ! is_admin() && ! is_feed() && ! is_embed();

		/**
		 * Filter whether the chat widget is shown on this request.
		 *
		 * @param bool $show Current decision.
		 */
		return (bool) apply_filters( 'dotance_chat_show_widget', $show );
	}

	/**
	 * Enqueue the widget script.
	 *
	 * The stylesheet is deliberately not enqueued: it is loaded inside the
	 * shadow root instead, so nothing leaks either way between the widget and
	 * the theme.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! $this->should_render() ) {
			return;
		}

		$js  = DOTANCE_CHAT_PATH . 'assets/widget/widget.js';
		$css = DOTANCE_CHAT_PATH . 'assets/widget/widget.css';

		wp_enqueue_script(
			self::HANDLE,
			DOTANCE_CHAT_URL . 'assets/widget/widget.js',
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : DOTANCE_CHAT_VERSION,
			true
		);

		wp_localize_script( self::HANDLE, 'dotanceChatWidget', $this->config( $css ) );
	}

	/**
	 * Settings and strings the widget needs.
	 *
	 * @param string $css_path Absolute path to the stylesheet.
	 * @return array<string,mixed>
	 */
	private function config( string $css_path ): array {
		$title = trim( (string) Dotance_Chat_Settings::get( 'widget_title' ) );

		$config = array(
			'root'     => esc_url_raw( rest_url( Dotance_Chat_Rest::NAMESPACE ) ),
			'css'      => add_query_arg(
				'ver',
				file_exists( $css_path ) ? (string) filemtime( $css_path ) : DOTANCE_CHAT_VERSION,
				DOTANCE_CHAT_URL . 'assets/widget/widget.css'
			),
			'color'    => (string) Dotance_Chat_Settings::get( 'widget_color' ),
			'position' => 'bottom-left' === Dotance_Chat_Settings::get( 'widget_position' ) ? 'bottom-left' : 'bottom-right',
			'theme'    => (string) Dotance_Chat_Settings::get( 'widget_theme' ),
			// Extra design tokens, each becoming a --ask-<name> custom property.
			// Empty here; filled through the dotance_chat_widget_config filter.
			'style'    => array(),
			'leads'    => (bool) Dotance_Chat_Settings::get( 'leads_enabled' ),
			// Extra clearance in pixels, on top of the widget's own margin.
			'offsetBottom' => (int) Dotance_Chat_Settings::get( 'widget_offset_bottom' ),
			'offsetSide'   => (int) Dotance_Chat_Settings::get( 'widget_offset_side' ),
			'privacy'  => self::privacy_url(),
			'i18n'     => array(
				'title'       => '' !== $title ? $title : __( 'Ask us anything', 'dotance-chat' ),
				'welcome'     => trim( (string) Dotance_Chat_Settings::get( 'widget_welcome' ) ),
				'open'        => __( 'Open chat', 'dotance-chat' ),
				'close'       => __( 'Close chat', 'dotance-chat' ),
				'placeholder' => __( 'Type your question…', 'dotance-chat' ),
				'send'        => __( 'Send', 'dotance-chat' ),
				'thinking'    => __( 'Thinking…', 'dotance-chat' ),
				'sources'     => __( 'From this site', 'dotance-chat' ),
				'related'     => __( 'Related page', 'dotance-chat' ),
				'disclosure'  => __( 'AI assistant. Please avoid sharing sensitive details.', 'dotance-chat' ),
				'error'       => __( 'Something went wrong. Please try again.', 'dotance-chat' ),
				'leadIntro'   => __( 'Leave your details and a person will get back to you.', 'dotance-chat' ),
				'name'        => __( 'Name', 'dotance-chat' ),
				'email'       => __( 'Email', 'dotance-chat' ),
				'more'        => __( 'More details (optional)', 'dotance-chat' ),
				'phone'       => __( 'Phone (optional)', 'dotance-chat' ),
				'message'     => __( 'Anything else? (optional)', 'dotance-chat' ),
				'submit'      => __( 'Send details', 'dotance-chat' ),
				'sending'     => __( 'Sending…', 'dotance-chat' ),
				'back'        => __( 'Back to chat', 'dotance-chat' ),
				'leadUse'     => __( 'Your details are saved on this site and emailed to its owner so they can reply.', 'dotance-chat' ),
				'privacy'     => __( 'Privacy policy', 'dotance-chat' ),
				'ctaQuote'    => __( 'Request a quote', 'dotance-chat' ),
				'ctaPerson'   => __( 'Contact the team', 'dotance-chat' ),
				'ctaQuestion' => __( 'Ask the team by email', 'dotance-chat' ),
				'ctaReply'    => __( 'Get a reply by email', 'dotance-chat' ),
				'leadThanks'  => __( 'Thank you — we will be in touch shortly.', 'dotance-chat' ),
				'dismiss'     => __( 'No thanks', 'dotance-chat' ),
				// Empty unless the owner switched the credit on, and the widget
				// prints nothing at all when it is empty.
				'poweredBy'   => Dotance_Chat_Settings::get( 'widget_credit' ) ? __( 'Dotance Chat by Dotance', 'dotance-chat' ) : '',
				'poweredByUrl' => Dotance_Chat_Settings::get( 'widget_credit' ) ? 'https://dotance.com/plugins/dotance-chat/' : '',
			),
		);

		/**
		 * Filter the configuration handed to the widget.
		 *
		 * @param array<string,mixed> $config Widget config.
		 */
		return (array) apply_filters( 'dotance_chat_widget_config', $config );
	}

	/**
	 * Where the contact form's privacy link goes.
	 *
	 * @return string The owner's address, else WordPress's own privacy page, else ''.
	 */
	public static function privacy_url(): string {
		$url = trim( (string) Dotance_Chat_Settings::get( 'privacy_url' ) );

		return esc_url_raw( '' !== $url ? $url : (string) get_privacy_policy_url() );
	}

	/**
	 * Print the element the widget mounts into.
	 *
	 * @return void
	 */
	public function mount(): void {
		if ( ! $this->should_render() ) {
			return;
		}

		echo '<div id="dotance-chat-widget-root"></div>';
	}
}
