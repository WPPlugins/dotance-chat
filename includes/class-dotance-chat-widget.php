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
			'i18n'     => array(
				'title'       => '' !== $title ? $title : __( 'Ask us anything', 'dotance-chat' ),
				'welcome'     => trim( (string) Dotance_Chat_Settings::get( 'widget_welcome' ) ),
				'open'        => __( 'Open chat', 'dotance-chat' ),
				'close'       => __( 'Close chat', 'dotance-chat' ),
				'placeholder' => __( 'Type your question…', 'dotance-chat' ),
				'send'        => __( 'Send', 'dotance-chat' ),
				'thinking'    => __( 'Thinking…', 'dotance-chat' ),
				'sources'     => __( 'Read more', 'dotance-chat' ),
				'error'       => __( 'Something went wrong. Please try again.', 'dotance-chat' ),
				'leadIntro'   => __( 'Leave your details and a person will get back to you.', 'dotance-chat' ),
				'name'        => __( 'Name', 'dotance-chat' ),
				'email'       => __( 'Email', 'dotance-chat' ),
				'phone'       => __( 'Phone (optional)', 'dotance-chat' ),
				'message'     => __( 'Anything else? (optional)', 'dotance-chat' ),
				'submit'      => __( 'Send details', 'dotance-chat' ),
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
