<?php
/**
 * Activation, database schema and upgrade routine.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the tables, seeds defaults, tracks the schema version.
 */
class Dotance_Chat_Activator {

	/**
	 * Schema version. Bump when a table definition changes.
	 */
	public const DB_VERSION = '2';

	/**
	 * Option holding the installed schema version.
	 */
	public const DB_VERSION_OPTION = 'dotance_chat_db_version';

	/**
	 * Run on activation.
	 */
	public static function activate(): void {
		self::install();
	}

	/**
	 * Run on deactivation. Data is kept; only caches are dropped.
	 */
	public static function deactivate(): void {
		require_once DOTANCE_CHAT_PATH . 'includes/index/class-dotance-chat-indexer.php';
		require_once DOTANCE_CHAT_PATH . 'includes/chat/class-dotance-chat-conversations.php';

		wp_clear_scheduled_hook( Dotance_Chat_Indexer::CRON_HOOK );
		wp_clear_scheduled_hook( Dotance_Chat_Conversations::PRUNE_HOOK );

		// Scheduled by builds before 3.0.0, which carried their own licensing.
		wp_clear_scheduled_hook( 'askora_license_check' );
		self::flush_caches();
	}

	/**
	 * Re-run the installer when the shipped schema is newer than the installed one.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}

		self::install();
	}

	/**
	 * Create/upgrade tables and seed defaults. Safe to run repeatedly.
	 */
	public static function install(): void {
		require_once DOTANCE_CHAT_PATH . 'includes/class-dotance-chat-settings.php';

		self::migrate_legacy();
		self::create_tables();

		// Merge in any defaults added since the last version without clobbering saved values.
		Dotance_Chat_Settings::save( Dotance_Chat_Settings::all() );

		/*
		 * Only claim the schema is installed once every table is really there.
		 * Recording it regardless is how a failed CREATE TABLE became permanent:
		 * maybe_upgrade() saw the version, returned early, and never tried again.
		 */
		if ( self::tables_ready() ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		} else {
			delete_option( self::DB_VERSION_OPTION );
		}

		add_option( 'dotance_chat_installed_at', current_time( 'mysql', true ), '', false );
	}

	/**
	 * Whether every table this version needs exists.
	 *
	 * @return bool
	 */
	public static function tables_ready(): bool {
		foreach ( self::tables() as $table ) {
			if ( ! self::table_exists( $table ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Every prefix this plugin has used, oldest first.
	 *
	 * It was Askora until 3.2.0 and Sitereply until 3.3.0, so a site can be
	 * carrying either one.
	 */
	public const LEGACY_PREFIXES = array( 'askora_', 'sitereply_' );

	/**
	 * Carry over anything left by the plugin's former names.
	 *
	 * A site that ran an earlier name keeps its index, conversations, leads and
	 * settings: the tables are renamed and the options copied, once, and only
	 * when the new names are not already in use.
	 *
	 * @return void
	 */
	private static function migrate_legacy(): void {
		global $wpdb;

		foreach ( self::LEGACY_PREFIXES as $prefix ) {
			foreach ( array_keys( self::tables() ) as $name ) {
				$old = $wpdb->prefix . $prefix . $name;
				$new = $wpdb->prefix . 'dotance_chat_' . $name;

				if ( ! self::table_exists( $old ) || self::table_exists( $new ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own tables, renamed after the plugin itself was; both names are built from the WP prefix.
				$wpdb->query( "RENAME TABLE `{$old}` TO `{$new}`" );
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- reading our own option names; no core API lists options by prefix.
			$names = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( $prefix ) . '%'
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

			foreach ( $names as $old_name ) {
				$new_name = 'dotance_chat_' . substr( (string) $old_name, strlen( $prefix ) );
				$value    = get_option( $old_name );

				if ( false !== $value && false === get_option( $new_name, false ) ) {
					add_option( $new_name, $value, '', false );
				}

				delete_option( $old_name );
			}

			// Events scheduled under the old hook names would never fire again.
			foreach ( array( 'index_pending_event', 'prune_log_event', 'license_check' ) as $hook ) {
				wp_clear_scheduled_hook( $prefix . $hook );
			}
		}
	}

	/**
	 * Table names, keyed by short name.
	 *
	 * @return array<string,string>
	 */
	public static function tables(): array {
		global $wpdb;

		return array(
			'chunks'        => $wpdb->prefix . 'dotance_chat_chunks',
			'conversations' => $wpdb->prefix . 'dotance_chat_conversations',
			'leads'         => $wpdb->prefix . 'dotance_chat_leads',
			'pins'          => $wpdb->prefix . 'dotance_chat_pins',
		);
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	public static function table_exists( string $table ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- schema check, not cacheable data.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

		return $found === $table;
	}

	/**
	 * Create the three tables with dbDelta.
	 */
	private static function create_tables(): void {
		global $wpdb;

		// The embedding columns are declared without an explicit DEFAULT: MySQL
		// before 8.0.13 refuses one on a BLOB, and the CREATE then fails outright.
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$tables          = self::tables();

		$chunks = "CREATE TABLE {$tables['chunks']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			chunk_index smallint(5) unsigned NOT NULL DEFAULT 0,
			content text NOT NULL,
			content_hash char(32) NOT NULL DEFAULT '',
			embedding mediumblob,
			post_type varchar(20) NOT NULL DEFAULT '',
			url varchar(255) NOT NULL DEFAULT '',
			title varchar(255) NOT NULL DEFAULT '',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY content_hash (content_hash),
			KEY post_chunk (post_id,chunk_index)
		) $charset_collate;";

		$conversations = "CREATE TABLE {$tables['conversations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_id char(32) NOT NULL DEFAULT '',
			question text NOT NULL,
			answer text NOT NULL,
			sources text NOT NULL,
			top_score float NOT NULL DEFAULT 0,
			intent varchar(20) NOT NULL DEFAULT '',
			lang varchar(10) NOT NULL DEFAULT '',
			page_url varchar(255) NOT NULL DEFAULT '',
			tokens_in int(10) unsigned NOT NULL DEFAULT 0,
			tokens_out int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY session_id (session_id),
			KEY created_at (created_at),
			KEY top_score (top_score)
		) $charset_collate;";

		$leads = "CREATE TABLE {$tables['leads']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_id char(32) NOT NULL DEFAULT '',
			name varchar(120) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(40) NOT NULL DEFAULT '',
			message text NOT NULL,
			page_url varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'new',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY session_id (session_id),
			KEY created_at (created_at),
			KEY status (status)
		) $charset_collate;";

		// question_key is the normalised wording, indexed so an exact hit costs
		// one indexed lookup and no API call at all.
		$pins = "CREATE TABLE {$tables['pins']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			question_key varchar(191) NOT NULL DEFAULT '',
			question text NOT NULL,
			answer text NOT NULL,
			embedding mediumblob,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY question_key (question_key)
		) $charset_collate;";

		dbDelta( $chunks );
		dbDelta( $conversations );
		dbDelta( $leads );
		dbDelta( $pins );
	}

	/**
	 * Delete every transient this plugin owns.
	 */
	public static function flush_caches(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- deleting the cache itself; no core API for prefix deletes.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_dotance_chat_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_dotance_chat_' ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

		foreach ( $names as $name ) {
			delete_transient( preg_replace( '/^_transient_(timeout_)?/', '', $name ) );
		}
	}
}
