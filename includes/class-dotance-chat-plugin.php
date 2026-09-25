<?php
/**
 * Plugin loader.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton bootstrap: loads dependencies and registers hooks. Keep this thin.
 */
final class Dotance_Chat_Plugin {

	/**
	 * Sole instance.
	 *
	 * @var Dotance_Chat_Plugin|null
	 */
	private static ?self $instance = null;

	/**
	 * Get the sole instance.
	 *
	 * @return Dotance_Chat_Plugin
	 */
	public static function instance(): self {
		return self::$instance ??= new self();
	}

	/**
	 * Wire up hooks.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Boot the plugin once WordPress is ready.
	 */
	public function init(): void {
		$this->load_dependencies();

		// Catches the case where the plugin files were updated without a re-activation.
		Dotance_Chat_Activator::maybe_upgrade();

		new Dotance_Chat_Rest();
		Dotance_Chat_Indexer::hooks();
		Dotance_Chat_Conversations::hooks();
		Dotance_Chat_Privacy::hooks();

		if ( ! is_admin() ) {
			new Dotance_Chat_Widget();
		}

		if ( is_admin() ) {
			new Dotance_Chat_Admin();
		}

		/**
		 * Fires once Dotance Chat has loaded, so add-ons can hook in knowing every class exists.
		 */
		do_action( 'dotance_chat_loaded' );
	}

	/**
	 * Require the class files this build ships.
	 */
	private function load_dependencies(): void {
		require_once DOTANCE_CHAT_PATH . 'includes/class-dotance-chat-settings.php';
		require_once DOTANCE_CHAT_PATH . 'includes/class-dotance-chat-usage.php';
		require_once DOTANCE_CHAT_PATH . 'includes/content/class-dotance-chat-chunker.php';
		require_once DOTANCE_CHAT_PATH . 'includes/content/class-dotance-chat-extractor.php';

		require_once DOTANCE_CHAT_PATH . 'includes/ai/class-dotance-chat-http.php';
		require_once DOTANCE_CHAT_PATH . 'includes/ai/class-dotance-chat-provider-interface.php';
		require_once DOTANCE_CHAT_PATH . 'includes/ai/class-dotance-chat-provider-base.php';
		require_once DOTANCE_CHAT_PATH . 'includes/ai/class-dotance-chat-provider-gemini.php';
		require_once DOTANCE_CHAT_PATH . 'includes/ai/class-dotance-chat-provider-openai.php';
		require_once DOTANCE_CHAT_PATH . 'includes/ai/class-dotance-chat-provider-anthropic.php';
		require_once DOTANCE_CHAT_PATH . 'includes/ai/class-dotance-chat-provider-factory.php';
		require_once DOTANCE_CHAT_PATH . 'includes/ai/class-dotance-chat-prompt.php';

		require_once DOTANCE_CHAT_PATH . 'includes/index/class-dotance-chat-vector-store.php';
		require_once DOTANCE_CHAT_PATH . 'includes/index/class-dotance-chat-indexer.php';

		require_once DOTANCE_CHAT_PATH . 'includes/chat/class-dotance-chat-rate-limiter.php';
		require_once DOTANCE_CHAT_PATH . 'includes/chat/class-dotance-chat-retriever.php';
		require_once DOTANCE_CHAT_PATH . 'includes/chat/class-dotance-chat-chat.php';
		require_once DOTANCE_CHAT_PATH . 'includes/chat/class-dotance-chat-conversations.php';
		require_once DOTANCE_CHAT_PATH . 'includes/chat/class-dotance-chat-pins.php';

		require_once DOTANCE_CHAT_PATH . 'includes/leads/class-dotance-chat-intent.php';
		require_once DOTANCE_CHAT_PATH . 'includes/leads/class-dotance-chat-leads.php';

		require_once DOTANCE_CHAT_PATH . 'includes/class-dotance-chat-privacy.php';
		require_once DOTANCE_CHAT_PATH . 'includes/class-dotance-chat-rest.php';
		require_once DOTANCE_CHAT_PATH . 'includes/class-dotance-chat-widget.php';

		if ( is_admin() ) {
			require_once DOTANCE_CHAT_PATH . 'includes/admin/class-dotance-chat-settings-page.php';
			require_once DOTANCE_CHAT_PATH . 'includes/admin/class-dotance-chat-admin.php';
		}
	}

	/**
	 * No cloning.
	 */
	private function __clone() {}

	/**
	 * No unserializing.
	 *
	 * @throws \RuntimeException Always.
	 */
	public function __wakeup() {
		throw new \RuntimeException( 'Dotance_Chat_Plugin cannot be unserialized.' );
	}
}
