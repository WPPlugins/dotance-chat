<?php
/**
 * Admin menu, screens and the API key form.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens: install status, and the index runner.
 */
class Dotance_Chat_Admin {

	/**
	 * Menu slug.
	 */
	public const PAGE_SLUG = 'dotance-chat';

	/**
	 * Index screen slug.
	 */
	public const INDEX_SLUG = 'dotance-chat-index';

	/**
	 * Setup guide slug.
	 */
	public const HELP_SLUG = 'dotance-chat-help';

	/**
	 * Leads screen slug.
	 */
	public const LEADS_SLUG = 'dotance-chat-leads';

	/**
	 * Questions report slug.
	 */
	public const REPORT_SLUG = 'dotance-chat-report';

	/**
	 * Conversation log slug.
	 */
	public const CONVERSATIONS_SLUG = 'dotance-chat-conversations';

	/**
	 * Pinned answers slug.
	 */
	public const PINS_SLUG = 'dotance-chat-pins';

	/**
	 * Leads shown per page.
	 */
	private const PER_PAGE = 20;

	/**
	 * The settings screen.
	 *
	 * @var Dotance_Chat_Settings_Page
	 */
	private Dotance_Chat_Settings_Page $settings_page;

	/**
	 * Hook the menu and the form handlers.
	 */
	public function __construct() {
		$this->settings_page = new Dotance_Chat_Settings_Page();

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_dotance_chat_lead_status', array( $this, 'handle_lead_status' ) );
		add_action( 'admin_post_dotance_chat_pin', array( $this, 'handle_pin' ) );
		add_action( 'admin_post_dotance_chat_clear_log', array( $this, 'handle_clear_log' ) );
	}

	/**
	 * Register the menu and its screens.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'Dotance Chat', 'dotance-chat' ),
			__( 'Dotance Chat', 'dotance-chat' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' ),
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PGcgZmlsbD0iYmxhY2siPjxwYXRoIGZpbGwtb3BhY2l0eT0iLjU1IiBkPSJNNS41IDIuMmg2QTMgMyAwIDAgMSAxNC41IDUuMnYyLjZhMyAzIDAgMCAxLTMgM0g4bC0zLjQgMi4yLjktMi40QTMgMyAwIDAgMSAyLjUgNy44VjUuMmEzIDMgMCAwIDEgMy0zWiIvPjxwYXRoIGQ9Ik05LjUgOC42aDVhMyAzIDAgMCAxIDMgM3YyLjRhMyAzIDAgMCAxLTMgM2gtLjhsMS4yIDIuMy0zLjQtMi4zaC0yYTMgMyAwIDAgMS0zLTN2LTIuNGEzIDMgMCAwIDEgMy0zWiIvPjwvZz48L3N2Zz4=',
			58
		);

		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Status', 'dotance-chat' ),
			__( 'Status', 'dotance-chat' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);

		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Setup guide', 'dotance-chat' ),
			__( 'Setup guide', 'dotance-chat' ),
			'manage_options',
			self::HELP_SLUG,
			array( $this, 'render_help_page' )
		);

		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Index', 'dotance-chat' ),
			__( 'Index', 'dotance-chat' ),
			'manage_options',
			self::INDEX_SLUG,
			array( $this, 'render_index_page' )
		);

		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Questions', 'dotance-chat' ),
			__( 'Questions', 'dotance-chat' ),
			'manage_options',
			self::REPORT_SLUG,
			array( $this, 'render_report_page' )
		);

		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Conversations', 'dotance-chat' ),
			__( 'Conversations', 'dotance-chat' ),
			'manage_options',
			self::CONVERSATIONS_SLUG,
			array( $this, 'render_conversations_page' )
		);

		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Pinned answers', 'dotance-chat' ),
			__( 'Pinned answers', 'dotance-chat' ),
			'manage_options',
			self::PINS_SLUG,
			array( $this, 'render_pins_page' )
		);

		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Leads', 'dotance-chat' ),
			__( 'Leads', 'dotance-chat' ),
			'manage_options',
			self::LEADS_SLUG,
			array( $this, 'render_leads_page' )
		);

		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Settings', 'dotance-chat' ),
			__( 'Settings', 'dotance-chat' ),
			'manage_options',
			Dotance_Chat_Settings_Page::SLUG,
			array( $this->settings_page, 'render' )
		);

		/**
		 * Fires after Dotance Chat's own screens are registered, so add-ons can place
		 * theirs under the same menu.
		 *
		 * @param string $parent Parent menu slug.
		 */
		do_action( 'dotance_chat_admin_menu', self::PAGE_SLUG );
	}

	/**
	 * Load the admin assets.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( string $hook ): void {
		// One test for every Dotance Chat screen, add-on screens included. Listing the
		// slugs individually is how three screens once ended up unstyled.
		if ( false === strpos( $hook, self::PAGE_SLUG ) ) {
			return;
		}

		$css = DOTANCE_CHAT_PATH . 'assets/admin/admin.css';
		$js  = DOTANCE_CHAT_PATH . 'assets/admin/admin.js';

		wp_enqueue_style(
			'dotance-chat-admin',
			DOTANCE_CHAT_URL . 'assets/admin/admin.css',
			array(),
			file_exists( $css ) ? (string) filemtime( $css ) : DOTANCE_CHAT_VERSION
		);

		// The script goes on every Dotance Chat screen, for the same reason as the CSS:
		// it was once limited to the Index screen, which left the Settings screen's
		// "Test keys" button dead. Every handler is bound by id and skips silently
		// when that id is not on the page.
		wp_enqueue_script(
			'dotance-chat-admin',
			DOTANCE_CHAT_URL . 'assets/admin/admin.js',
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : DOTANCE_CHAT_VERSION,
			true
		);

		wp_localize_script(
			'dotance-chat-admin',
			'dotanceChatAdmin',
			array(
				'root'  => esc_url_raw( rest_url( Dotance_Chat_Rest::NAMESPACE ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'starting'  => __( 'Starting…', 'dotance-chat' ),
					'working'   => __( 'Indexing…', 'dotance-chat' ),
					'waiting'   => __( 'Rate limited — waiting before the next batch…', 'dotance-chat' ),
					'cancelled' => __( 'Cancelled.', 'dotance-chat' ),
					'failed'    => __( 'The request failed.', 'dotance-chat' ),
					'testing'   => __( 'Testing…', 'dotance-chat' ),
					'asking'    => __( 'Asking…', 'dotance-chat' ),
					'embedder'  => __( 'Find pages', 'dotance-chat' ),
					'chat'      => __( 'Write answers', 'dotance-chat' ),
					/* translators: %s: the provider's own message. */
					'testBad'   => __( 'failed. %s', 'dotance-chat' ),
					/* translators: %s: number of pages. */
					'skipped'   => __( 'Skipped pages (%s)', 'dotance-chat' ),
					/* translators: %s: number of pages. */
					'skipMore'  => __( 'And %s more.', 'dotance-chat' ),
					'edit'      => __( 'Edit', 'dotance-chat' ),
					'pin'       => __( 'Pin an answer', 'dotance-chat' ),
					'whyShort'  => __( 'Every page that was checked was skipped. The list below says why.', 'dotance-chat' ),
					'whyNone'   => __( 'No published content was found in the content types chosen in Settings.', 'dotance-chat' ),
					'whyOther'  => __( 'The run did not store anything. Any errors are listed below.', 'dotance-chat' ),
					'visitor'   => __( 'What a visitor sees', 'dotance-chat' ),
					'why'       => __( 'Why', 'dotance-chat' ),
					'source'    => __( 'Shown as the source:', 'dotance-chat' ),
					'related'   => __( 'Shown as a related page, not as a source:', 'dotance-chat' ),
					'noLinks'   => __( 'No page is linked.', 'dotance-chat' ),
					'contact'   => __( 'A contact button is offered under this answer.', 'dotance-chat' ),
					'byPin'     => __( 'One of your pinned answers matched, so it was given word for word and no AI wrote anything.', 'dotance-chat' ),
					'byNone'    => __( 'Nothing in the index was close enough, so the AI was not asked. Pin an answer, or write a page about it.', 'dotance-chat' ),
					'withheld'  => __( 'The AI wrote an answer about a price or a policy but named no page for it, so visitors get your fallback message instead. Pin the exact wording to be sure of it.', 'dotance-chat' ),
					'declined'  => __( 'These passages were found, but the AI said they do not answer the question. The page exists and is missing this detail.', 'dotance-chat' ),
					'uncited'   => __( 'The AI answered without naming the passage it used, so no page is claimed as the source.', 'dotance-chat' ),
					'cited'     => __( 'The AI answered from the passages marked as used. Check that the wording really says so.', 'dotance-chat' ),
					'used'      => __( 'Used', 'dotance-chat' ),
					'unused'    => __( 'Sent, not used', 'dotance-chat' ),
					/* translators: %s: similarity score. */
					'match'     => __( 'match %s', 'dotance-chat' ),
					/* translators: 1: posts done, 2: posts total. */
					'progress'  => __( '%1$d of %2$d posts', 'dotance-chat' ),
				),
			)
		);
	}

	/**
	 * Render the status screen.
	 *
	 * @return void
	 */
	public function render_page(): void {
		$this->guard();

		$tables = array();

		foreach ( Dotance_Chat_Activator::tables() as $name => $table ) {
			$tables[ $name ] = array(
				'table'  => $table,
				'exists' => Dotance_Chat_Activator::table_exists( $table ),
				'rows'   => self::row_count( $table ),
			);
		}

		require DOTANCE_CHAT_PATH . 'includes/admin/views/dashboard.php';
	}

	/**
	 * Render the setup guide.
	 *
	 * @return void
	 */
	public function render_help_page(): void {
		$this->guard();

		$jobs    = Dotance_Chat_Provider_Factory::readiness();
		$has_key = $jobs['embedder']['ready'] && $jobs['chat']['ready'];
		$chunks  = (int) Dotance_Chat_Vector_Store::stats()['chunks'];
		$live    = (bool) Dotance_Chat_Settings::get( 'widget_enabled' );
		$has_pro = (bool) did_action( 'dotance_chat_pro_loaded' );

		require DOTANCE_CHAT_PATH . 'includes/admin/views/help-page.php';
	}

	/**
	 * Render the index screen.
	 *
	 * @return void
	 */
	public function render_index_page(): void {
		$this->guard();

		$status = Dotance_Chat_Indexer::status();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only pre-fills a text box; nothing is asked until the button is pressed.
		$ask    = sanitize_text_field( wp_unslash( $_GET['ask'] ?? '' ) );
		$ready  = Dotance_Chat_Settings::has_key( (string) Dotance_Chat_Settings::get( 'embed_provider' ) );

		require DOTANCE_CHAT_PATH . 'includes/admin/views/index-page.php';
	}

	/**
	 * Render the questions report.
	 *
	 * @return void
	 */
	public function render_report_page(): void {
		$this->guard();

		$days   = self::report_days();
		$floor  = (float) Dotance_Chat_Settings::get( 'min_score' );
		$stats  = Dotance_Chat_Conversations::stats( $days, $floor );
		$groups = Dotance_Chat_Conversations::unanswered( $days, $floor );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$page    = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );
		$pages   = max( 1, (int) ceil( count( $groups ) / self::PER_PAGE ) );
		$page    = min( $page, $pages );
		$visible = array_slice( $groups, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$logging = (bool) Dotance_Chat_Settings::get( 'log_conversations' );

		require DOTANCE_CHAT_PATH . 'includes/admin/views/report-page.php';
	}

	/**
	 * The period the report is looking at.
	 *
	 * @return int Days, or 0 for all time.
	 */
	public static function report_days(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$days = isset( $_GET['days'] ) ? (int) $_GET['days'] : 30;

		return in_array( $days, array( 0, 7, 30, 90 ), true ) ? $days : 30;
	}

	/**
	 * Render the conversations screen.
	 *
	 * @return void
	 */
	public function render_conversations_page(): void {
		$this->guard();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters on a screen the capability check above already guards.
		$found = Dotance_Chat_Conversations::browse(
			array(
				'page'     => absint( wp_unslash( $_GET['paged'] ?? 1 ) ),
				'per_page' => self::PER_PAGE,
				'days'     => isset( $_GET['days'] ) ? (int) $_GET['days'] : 30,
				'intent'   => sanitize_key( wp_unslash( $_GET['intent'] ?? '' ) ),
				'search'   => sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ),
				'session'  => sanitize_key( wp_unslash( $_GET['session'] ?? '' ) ),
			)
		);

		$notice = sanitize_text_field( wp_unslash( $_GET['dotance-chat-message'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$args      = $found['args'];
		$pages     = max( 1, (int) ceil( $found['total'] / self::PER_PAGE ) );
		$logging   = (bool) Dotance_Chat_Settings::get( 'log_conversations' );
		$retention = (int) Dotance_Chat_Settings::get( 'log_retention_days' );

		require DOTANCE_CHAT_PATH . 'includes/admin/views/conversations-page.php';
	}

	/**
	 * Empty the conversation log.
	 *
	 * @return void
	 */
	public function handle_clear_log(): void {
		$this->guard();

		check_admin_referer( 'dotance_chat_clear_log' );

		Dotance_Chat_Conversations::delete_all();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::CONVERSATIONS_SLUG,
					'dotance-chat-message' => rawurlencode( __( 'The conversation log is empty. Leads and pinned answers were not touched.', 'dotance-chat' ) ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the pinned answers screen.
	 *
	 * @return void
	 */
	public function render_pins_page(): void {
		$this->guard();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only form state.
		$editing = isset( $_GET['pin'] ) ? Dotance_Chat_Pins::get( (int) $_GET['pin'] ) : null;
		$prefill = isset( $_GET['question'] ) ? sanitize_text_field( wp_unslash( $_GET['question'] ) ) : '';
		$notice  = isset( $_GET['dotance-chat-message'] ) ? sanitize_text_field( wp_unslash( $_GET['dotance-chat-message'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$pins  = Dotance_Chat_Pins::all();
		$ready = Dotance_Chat_Settings::has_key( (string) Dotance_Chat_Settings::get( 'embed_provider' ) );

		require DOTANCE_CHAT_PATH . 'includes/admin/views/pins-page.php';
	}

	/**
	 * Save or delete a pinned answer.
	 *
	 * @return void
	 */
	public function handle_pin(): void {
		$this->guard();

		check_admin_referer( 'dotance_chat_pin' );

		$id      = absint( wp_unslash( $_POST['dotance_chat_pin_id'] ?? 0 ) );
		$message = '';

		if ( 'delete' === sanitize_key( wp_unslash( $_POST['dotance_chat_task'] ?? '' ) ) ) {
			Dotance_Chat_Pins::delete( $id );
			$message = __( 'Pinned answer removed.', 'dotance-chat' );
		} else {
			$result = Dotance_Chat_Pins::save(
				sanitize_text_field( wp_unslash( $_POST['dotance_chat_question'] ?? '' ) ),
				wp_kses_post( wp_unslash( $_POST['dotance_chat_answer'] ?? '' ) ),
				$id
			);

			$message = is_wp_error( $result )
				? $result->get_error_message()
				: __( 'Pinned answer saved. It will be used before the AI is asked.', 'dotance-chat' );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::PINS_SLUG,
					'dotance-chat-message' => rawurlencode( $message ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the leads screen.
	 *
	 * @return void
	 */
	public function render_leads_page(): void {
		$this->guard();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$page  = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );
		$leads = Dotance_Chat_Leads::query( $page, self::PER_PAGE );
		$pages = (int) ceil( $leads['total'] / self::PER_PAGE );

		require DOTANCE_CHAT_PATH . 'includes/admin/views/leads-page.php';
	}

	/**
	 * Mark a lead handled or new again.
	 *
	 * @return void
	 */
	public function handle_lead_status(): void {
		$this->guard();

		$id = absint( wp_unslash( $_GET['lead'] ?? 0 ) );

		check_admin_referer( 'dotance_chat_lead_' . $id );

		Dotance_Chat_Leads::set_status( $id, sanitize_key( wp_unslash( $_GET['status'] ?? '' ) ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => self::LEADS_SLUG,
					'paged' => max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Stop anyone without the capability.
	 *
	 * @return void
	 */
	private function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'dotance-chat' ) );
		}
	}

	/**
	 * Row count for a table, or null when the table is missing.
	 *
	 * @param string $table Full table name.
	 * @return int|null
	 */
	private static function row_count( string $table ): ?int {
		global $wpdb;

		if ( ! Dotance_Chat_Activator::table_exists( $table ) ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name comes from Dotance_Chat_Activator::tables(), not user input.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
	}
}
