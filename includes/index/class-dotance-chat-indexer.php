<?php
/**
 * Builds and maintains the index.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs in admin-side batches, keeps its progress in an option so a closed tab
 * does not lose the run, and logs errors instead of stopping on them.
 */
class Dotance_Chat_Indexer {

	/**
	 * Option holding the run state.
	 */
	public const STATE_OPTION = 'dotance_chat_index_state';

	/**
	 * Option holding post IDs waiting for an incremental re-index.
	 */
	public const QUEUE_OPTION = 'dotance_chat_index_pending';

	/**
	 * Cron hook draining that queue.
	 */
	public const CRON_HOOK = 'dotance_chat_index_pending_event';

	/**
	 * Chunks the admin is warned about; the run is never blocked.
	 */
	public const SOFT_LIMIT = 5000;

	/**
	 * Option holding the batch size Dotance Chat has settled on.
	 */
	public const BATCH_OPTION = 'dotance_chat_embed_batch';

	/**
	 * Smallest batch worth sending.
	 */
	public const MIN_BATCH = 5;

	/**
	 * Most errors kept in the state option.
	 */
	private const MAX_ERRORS = 25;

	/**
	 * Most skipped pages named in the state option. The counts are never capped.
	 */
	public const MAX_SKIPS = 50;

	/**
	 * Register the incremental hooks.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'trashed_post', array( __CLASS__, 'on_post_gone' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_post_gone' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_pending' ) );
	}

	/* ---------------------------------------------------------------------
	 * Run state
	 * ------------------------------------------------------------------ */

	/**
	 * Empty state.
	 *
	 * @return array<string,mixed>
	 */
	public static function empty_state(): array {
		return array(
			'running'     => false,
			'queue'       => array(),
			'total'       => 0,
			'processed'   => 0,
			'written'     => 0,
			'reused'      => 0,
			'skipped'     => 0,
			// Post ID, reason and word count only. Never the text.
			'skips'       => array(),
			'skip_counts' => array(),
			'errors'      => array(),
			'message'     => '',
			'retry_after' => 0,
			'started_at'  => '',
			'finished_at' => '',
		);
	}

	/**
	 * Current run state.
	 *
	 * @return array<string,mixed>
	 */
	public static function state(): array {
		$state = get_option( self::STATE_OPTION, array() );

		return is_array( $state ) ? array_merge( self::empty_state(), $state ) : self::empty_state();
	}

	/**
	 * Persist state.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function save_state( array $state ): array {
		update_option( self::STATE_OPTION, $state, false );

		return $state;
	}

	/**
	 * State plus the numbers the admin screen shows.
	 *
	 * @return array<string,mixed>
	 */
	public static function status(): array {
		$state = self::state();

		$skips = (array) $state['skips'];

		unset( $state['queue'], $state['skips'] );

		$state['remaining'] = max( 0, (int) $state['total'] - (int) $state['processed'] );
		$state['stats']       = Dotance_Chat_Vector_Store::stats();
		$state['lock']        = (array) Dotance_Chat_Settings::get( 'embed_lock', array() );
		$state['embed_batch'] = self::embed_batch();
		$state['batch_ceiling'] = self::batch_ceiling();
		$state['over_soft_limit'] = $state['stats']['chunks'] > self::SOFT_LIMIT;

		// A finished run is not the same as a usable index.
		$state['searchable']         = (int) $state['stats']['posts'];
		$state['nothing_searchable'] = ! $state['running'] && '' !== (string) $state['finished_at'] && 0 === (int) $state['stats']['chunks'];
		$state['skipped_pages']      = array_map( array( __CLASS__, 'describe_skip' ), $skips );
		$state['summary']            = '' === (string) $state['started_at'] && '' === (string) $state['finished_at'] ? '' : self::summary( $state );

		return $state;
	}

	/**
	 * A skipped page as the admin screen shows it.
	 *
	 * The title is looked up now rather than stored, so a renamed or deleted page
	 * is never shown under its old name.
	 *
	 * @param array{0:int,1:string,2:int} $skip Post ID, reason and word count.
	 * @return array{title:string,why:string,edit_url:string,pin_url:string}
	 */
	private static function describe_skip( array $skip ): array {
		list( $post_id, $reason, $words ) = $skip;

		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return array(
			/* translators: %d: post ID. */
			'title'    => '' !== $title ? $title : sprintf( __( 'Untitled (%d)', 'dotance-chat' ), $post_id ),
			'why'      => self::skip_label( $reason, $words ),
			'edit_url' => (string) get_edit_post_link( $post_id, 'raw' ),
			// The slug is written out because REST requests never load the admin class.
			'pin_url'  => admin_url( 'admin.php?page=dotance-chat-pins&question=' . rawurlencode( $title ) ),
		);
	}

	/**
	 * A skip reason in words.
	 *
	 * @param string $reason Reason code from the extractor.
	 * @param int    $words  Words found.
	 * @return string
	 */
	private static function skip_label( string $reason, int $words ): string {
		switch ( $reason ) {
			case 'too_short':
				return sprintf(
					/* translators: 1: words found, 2: words needed. */
					__( 'Too short: %1$d of the %2$d words needed', 'dotance-chat' ),
					$words,
					Dotance_Chat_Extractor::MIN_WORDS
				);
			case 'empty':
				return __( 'No readable text', 'dotance-chat' );
			case 'not_published':
				return __( 'Not published', 'dotance-chat' );
			case 'protected':
				return __( 'Password protected', 'dotance-chat' );
			case 'noindex':
				return __( 'Set to noindex by your SEO plugin', 'dotance-chat' );
			case 'missing':
				return __( 'Deleted during the run', 'dotance-chat' );
			default:
				return __( 'Excluded by another plugin or your theme', 'dotance-chat' );
		}
	}

	/**
	 * One line that keeps the different counts apart.
	 *
	 * Pages and passages are counted separately: a page can hold several
	 * passages, and "0 new" on an unchanged site is good news, not a failure.
	 *
	 * @param array<string,mixed> $state Status being built.
	 * @return string
	 */
	private static function summary( array $state ): string {
		return implode(
			' · ',
			array(
				/* translators: %s: number of pages. */
				sprintf( _n( '%s page checked', '%s pages checked', (int) $state['processed'], 'dotance-chat' ), number_format_i18n( (int) $state['processed'] ) ),
				/* translators: %s: number of pages. */
				sprintf( __( '%s searchable', 'dotance-chat' ), number_format_i18n( (int) $state['searchable'] ) ),
				/* translators: %s: number of pages. */
				sprintf( __( '%s skipped', 'dotance-chat' ), number_format_i18n( (int) $state['skipped'] ) ),
				/* translators: %s: number of passages. */
				sprintf( _n( '%s new passage', '%s new passages', (int) $state['written'], 'dotance-chat' ), number_format_i18n( (int) $state['written'] ) ),
				/* translators: %s: number of passages. */
				sprintf( __( '%s unchanged', 'dotance-chat' ), number_format_i18n( (int) $state['reused'] ) ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Full run
	 * ------------------------------------------------------------------ */

	/**
	 * Begin a run.
	 *
	 * @param bool $rebuild Wipe the index first.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function start( bool $rebuild = false ) {
		$embedder = Dotance_Chat_Provider_Factory::embedder();

		if ( is_wp_error( $embedder ) ) {
			return $embedder;
		}

		$lock    = (array) Dotance_Chat_Settings::get( 'embed_lock', array() );
		$current = array(
			'provider'   => $embedder->id(),
			'model'      => $embedder->model(),
			'dimensions' => (int) Dotance_Chat_Settings::get( 'embed_dimensions' ),
		);

		if ( array() !== $lock && $lock !== $current && ! $rebuild ) {
			return new WP_Error(
				'dotance_chat_embed_lock',
				sprintf(
					/* translators: 1: locked provider, 2: locked model, 3: locked dimensions. */
					__( 'This index was built with %1$s / %2$s at %3$d dimensions. Vectors from a different model cannot be compared, so changing it needs a full re-index.', 'dotance-chat' ),
					(string) ( $lock['provider'] ?? '' ),
					(string) ( $lock['model'] ?? '' ),
					(int) ( $lock['dimensions'] ?? 0 )
				),
				array( 'needs_rebuild' => true )
			);
		}

		if ( $rebuild ) {
			Dotance_Chat_Vector_Store::truncate();
		}

		Dotance_Chat_Settings::save( array( 'embed_lock' => $current ) );

		$ids   = self::indexable_ids();
		$state = array_merge(
			self::empty_state(),
			array(
				'running'    => true,
				'queue'      => $ids,
				'total'      => count( $ids ),
				'started_at' => current_time( 'mysql', true ),
			)
		);

		return self::save_state( $state );
	}

	/**
	 * Process one batch. Safe to call repeatedly until `running` is false.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function step() {
		$state = self::state();

		if ( ! $state['running'] ) {
			return self::status();
		}

		$embedder = Dotance_Chat_Provider_Factory::embedder();

		if ( is_wp_error( $embedder ) ) {
			return self::halt( $state, $embedder->get_error_message() );
		}

		$size  = max( 1, (int) Dotance_Chat_Settings::get( 'batch_posts' ) );
		$batch = array_slice( $state['queue'], 0, $size );

		if ( array() === $batch ) {
			return self::finish( $state );
		}

		$state['queue']       = array_slice( $state['queue'], count( $batch ) );
		$state['retry_after'] = 0;
		$state['message']     = '';

		$result = self::index_posts( $batch, $embedder );

		$state['written'] += $result['written'];
		$state['reused']  += $result['reused'];
		$state['skipped'] += $result['skipped'];

		foreach ( $result['skips'] as $skip ) {
			$state['skip_counts'][ $skip[1] ] = ( $state['skip_counts'][ $skip[1] ] ?? 0 ) + 1;
		}

		$state['skips'] = array_slice( array_merge( $state['skips'], $result['skips'] ), 0, self::MAX_SKIPS );

		$state['errors']   = array_slice( array_merge( $state['errors'], $result['errors'] ), -self::MAX_ERRORS );

		if ( 'fatal' === $result['status'] ) {
			return self::halt( $state, $result['message'] );
		}

		if ( 'pause' === $result['status'] ) {
			// Put the untouched posts back and let the caller come round again.
			$state['queue']        = array_merge( $result['unfinished'], $state['queue'] );
			$state['processed']   += max( 0, count( $batch ) - count( $result['unfinished'] ) );
			$state['retry_after']  = 15;
			$state['message']      = $result['message'];

			self::save_state( $state );

			return self::status();
		}

		$state['processed'] += count( $batch );

		if ( array() === $state['queue'] ) {
			return self::finish( $state );
		}

		self::save_state( $state );

		return self::status();
	}

	/**
	 * Stop a run and keep whatever was indexed.
	 *
	 * @return array<string,mixed>
	 */
	public static function cancel(): array {
		$state = self::state();

		$state['running']     = false;
		$state['queue']       = array();
		$state['finished_at'] = current_time( 'mysql', true );
		$state['message']     = __( 'Indexing cancelled.', 'dotance-chat' );

		self::save_state( $state );

		return self::status();
	}

	/**
	 * Mark a run finished.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function finish( array $state ): array {
		$state['running']     = false;
		$state['queue']       = array();
		$state['finished_at'] = current_time( 'mysql', true );
		$state['message']     = 0 === (int) Dotance_Chat_Vector_Store::stats()['chunks']
			? __( 'Finished, but nothing is searchable yet.', 'dotance-chat' )
			: __( 'Indexing complete.', 'dotance-chat' );

		self::save_state( $state );

		return self::status();
	}

	/**
	 * Stop a run because it cannot succeed.
	 *
	 * @param array<string,mixed> $state   State.
	 * @param string              $message Reason.
	 * @return array<string,mixed>
	 */
	private static function halt( array $state, string $message ): array {
		$state['running']     = false;
		$state['queue']       = array();
		$state['finished_at'] = current_time( 'mysql', true );
		$state['message']     = $message;
		$state['errors']      = array_slice( array_merge( $state['errors'], array( $message ) ), -self::MAX_ERRORS );

		self::save_state( $state );

		return self::status();
	}

	/* ---------------------------------------------------------------------
	 * The actual work
	 * ------------------------------------------------------------------ */

	/**
	 * Index a set of posts with one embedding call per slice of chunks.
	 *
	 * @param int[]                      $ids      Post IDs.
	 * @param Dotance_Chat_Provider_Interface  $embedder Embedding provider.
	 * @return array{status:string,message:string,written:int,reused:int,skipped:int,skips:array<int,array{0:int,1:string,2:int}>,errors:string[],unfinished:int[]}
	 */
	public static function index_posts( array $ids, Dotance_Chat_Provider_Interface $embedder ): array {
		$result = array(
			'status'     => 'ok',
			'message'    => '',
			'written'    => 0,
			'reused'     => 0,
			'skipped'    => 0,
			'skips'      => array(),
			'errors'     => array(),
			'unfinished' => array(),
		);

		$words   = (int) Dotance_Chat_Settings::get( 'chunk_words' );
		$overlap = (int) Dotance_Chat_Settings::get( 'chunk_overlap' );
		$pending = array();

		foreach ( $ids as $post_id ) {
			$post_id = (int) $post_id;
			$found   = Dotance_Chat_Extractor::inspect( $post_id );
			$data    = $found['data'];

			if ( null === $data ) {
				// No longer indexable: drop anything stored for it.
				Dotance_Chat_Vector_Store::delete_post( $post_id );
				++$result['skipped'];
				$result['skips'][] = array( $post_id, $found['reason'], $found['words'] );
				continue;
			}

			$chunks = Dotance_Chat_Chunker::chunk( $data['text'], $data['title'], $words, $overlap );

			if ( array() === $chunks ) {
				Dotance_Chat_Vector_Store::delete_post( $post_id );
				++$result['skipped'];
				$result['skips'][] = array( $post_id, 'empty', 0 );
				continue;
			}

			$hashes   = array_map( 'md5', $chunks );
			$existing = Dotance_Chat_Vector_Store::existing_rows( $post_id );
			$diff     = self::diff_chunks( $hashes, $existing );

			foreach ( $diff['reuse'] as $index => $row_id ) {
				if ( $existing[ $index ]['title'] !== $data['title'] || $existing[ $index ]['url'] !== $data['url'] ) {
					Dotance_Chat_Vector_Store::touch( $row_id, $data['title'], $data['url'] );
				}

				++$result['reused'];
			}

			foreach ( $diff['pending'] as $index ) {
				$pending[] = array(
					'post_id'      => $post_id,
					'chunk_index'  => $index,
					'content'      => $chunks[ $index ],
					'content_hash' => $hashes[ $index ],
					'post_type'    => $data['post_type'],
					'title'        => $data['title'],
					'url'          => $data['url'],
					'row_id'       => (int) ( $existing[ $index ]['id'] ?? 0 ),
				);
			}

			Dotance_Chat_Vector_Store::trim_post( $post_id, count( $chunks ) );
		}

		if ( array() === $pending ) {
			return $result;
		}

		$ceiling    = self::batch_ceiling();
		$slice_size = self::embed_batch();

		foreach ( array_chunk( $pending, $slice_size ) as $position => $slice ) {
			if ( Dotance_Chat_Usage::over_budget() ) {
				$result['status']   = 'fatal';
				$result['message']  = __( 'This month\'s token budget is spent, so indexing has stopped. Raise the limit in Settings, or wait for the new month.', 'dotance-chat' );
				$result['errors'][] = $result['message'];

				return $result;
			}

			$texts   = wp_list_pluck( $slice, 'content' );
			$vectors = $embedder->embed( $texts, 'document' );

			// Embedding endpoints report no usage of their own, so this is an
			// estimate -- without it the budget would ignore indexing entirely.
			Dotance_Chat_Usage::record( Dotance_Chat_Usage::estimate_batch( $texts ), 0 );

			if ( is_wp_error( $vectors ) ) {
				$class              = self::classify_error( $vectors->get_error_code() );
				$result['message']  = $vectors->get_error_message();
				$result['errors'][] = $result['message'];

				// Too much for this plan in one request: send less next time.
				if ( 'dotance_chat_http_429' === $vectors->get_error_code() ) {
					self::set_embed_batch( self::next_batch_size( $slice_size, $ceiling, true ) );
				}

				if ( 'skip' === $class ) {
					continue; // Log it, lose this slice, carry on with the rest.
				}

				$result['status'] = 'fatal' === $class ? 'fatal' : 'pause';

				// Everything from this slice onwards still needs doing.
				$remaining = array_slice( $pending, $position * $slice_size );

				$result['unfinished'] = array_values( array_unique( array_map( 'intval', wp_list_pluck( $remaining, 'post_id' ) ) ) );

				return $result;
			}

			foreach ( $slice as $offset => $row ) {
				if ( ! isset( $vectors[ $offset ] ) ) {
					continue;
				}

				$row['embedding'] = Dotance_Chat_Vector_Store::pack_vector( $vectors[ $offset ] );

				if ( Dotance_Chat_Vector_Store::save( $row, (int) $row['row_id'] ) ) {
					++$result['written'];
				} else {
					$result['errors'][] = sprintf(
						/* translators: %d: post ID. */
						__( 'A chunk could not be saved for post %d.', 'dotance-chat' ),
						(int) $row['post_id']
					);
				}
			}
		}

		// The whole batch went through, so try a slightly larger one next time.
		if ( $slice_size < $ceiling ) {
			self::set_embed_batch( self::next_batch_size( $slice_size, $ceiling, false ) );
		}

		return $result;
	}

	/* ---------------------------------------------------------------------
	 * Adaptive batch size
	 * ------------------------------------------------------------------ */

	/**
	 * The largest batch the settings allow.
	 *
	 * @return int
	 */
	public static function batch_ceiling(): int {
		return min( 100, max( 1, (int) Dotance_Chat_Settings::get( 'batch_chunks' ) ) );
	}

	/**
	 * How many chunks to embed per request right now.
	 *
	 * Free API tiers meter tokens per minute, not per day, so the setting is a
	 * ceiling rather than an instruction: a batch that is too large for the
	 * customer's plan is what turns a first index into a wall of rate-limit
	 * errors. Dotance Chat backs off until it finds a size that works and then
	 * creeps back up, so nobody has to know what a token-per-minute limit is.
	 *
	 * @return int
	 */
	public static function embed_batch(): int {
		$ceiling = self::batch_ceiling();
		$current = (int) get_option( self::BATCH_OPTION, 0 );

		if ( $current < 1 ) {
			return $ceiling;
		}

		return max( min( self::MIN_BATCH, $ceiling ), min( $ceiling, $current ) );
	}

	/**
	 * Remember the size in use.
	 *
	 * @param int $size Batch size.
	 * @return void
	 */
	public static function set_embed_batch( int $size ): void {
		update_option( self::BATCH_OPTION, max( 1, $size ), false );
	}

	/**
	 * The size to try next.
	 *
	 * Halve on a rate limit, and recover in quarters so a single busy minute
	 * does not leave the site crawling for the rest of the run.
	 *
	 * @param int  $current      Size just used.
	 * @param int  $ceiling      Largest size the settings allow.
	 * @param bool $rate_limited Whether the provider just refused it.
	 * @return int
	 */
	public static function next_batch_size( int $current, int $ceiling, bool $rate_limited ): int {
		$ceiling = max( 1, min( 100, $ceiling ) );
		$floor   = min( self::MIN_BATCH, $ceiling );
		$current = max( 1, min( $ceiling, $current ) );

		if ( $rate_limited ) {
			return max( $floor, (int) floor( $current / 2 ) );
		}

		return min( $ceiling, $current + max( 1, (int) ceil( $current / 4 ) ) );
	}

	/**
	 * Work out which chunks can be kept and which need embedding.
	 *
	 * @param string[]                                                 $hashes   Hash per chunk index.
	 * @param array<int,array{id:int,hash:string,title:string,url:string}> $existing Stored rows.
	 * @return array{reuse:array<int,int>,pending:int[]}
	 */
	public static function diff_chunks( array $hashes, array $existing ): array {
		$reuse   = array();
		$pending = array();

		foreach ( $hashes as $index => $hash ) {
			if ( isset( $existing[ $index ] ) && $existing[ $index ]['hash'] === $hash ) {
				$reuse[ $index ] = (int) $existing[ $index ]['id'];
				continue;
			}

			$pending[] = (int) $index;
		}

		return array(
			'reuse'   => $reuse,
			'pending' => $pending,
		);
	}

	/**
	 * How the run should react to an error code.
	 *
	 * @param string $code WP_Error code.
	 * @return string 'fatal' (stop), 'pause' (retry shortly) or 'skip' (log and continue).
	 */
	public static function classify_error( string $code ): string {
		$fatal = array( 'dotance_chat_no_key', 'dotance_chat_no_embeddings', 'dotance_chat_unknown_provider', 'dotance_chat_no_model', 'dotance_chat_http_401', 'dotance_chat_http_403', 'dotance_chat_http_404' );

		if ( in_array( $code, $fatal, true ) ) {
			return 'fatal';
		}

		if ( 'dotance_chat_http_429' === $code || 'dotance_chat_http_408' === $code || 'dotance_chat_http_failed' === $code ) {
			return 'pause';
		}

		if ( preg_match( '/^dotance_chat_http_5\d\d$/', $code ) ) {
			return 'pause';
		}

		return 'skip';
	}

	/**
	 * Every post ID the settings say should be indexed.
	 *
	 * @return int[]
	 */
	public static function indexable_ids(): array {
		$types = (array) Dotance_Chat_Settings::get( 'post_types', array( 'post', 'page' ) );
		$types = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );

		if ( array() === $types ) {
			return array();
		}

		$ids = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'has_password'     => false,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				// get_posts() already suppresses filters, so other plugins cannot
				// narrow what gets indexed; saying so explicitly is flagged.
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/* ---------------------------------------------------------------------
	 * Incremental updates
	 * ------------------------------------------------------------------ */

	/**
	 * Queue a saved post for re-indexing.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function on_save_post( $post_id, $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$types = (array) Dotance_Chat_Settings::get( 'post_types', array() );

		if ( ! in_array( $post->post_type, $types, true ) ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			Dotance_Chat_Vector_Store::delete_post( (int) $post_id );

			return;
		}

		self::queue_post( (int) $post_id );
	}

	/**
	 * Drop a trashed or deleted post from the index.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_post_gone( $post_id ): void {
		Dotance_Chat_Vector_Store::delete_post( (int) $post_id );
	}

	/**
	 * Add a post to the pending queue and make sure cron will drain it.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function queue_post( int $post_id ): void {
		$queue = (array) get_option( self::QUEUE_OPTION, array() );
		$queue = array_values( array_unique( array_map( 'intval', array_merge( $queue, array( $post_id ) ) ) ) );

		update_option( self::QUEUE_OPTION, $queue, false );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 120, self::CRON_HOOK );
		}
	}

	/**
	 * Cron: re-index a few queued posts.
	 *
	 * @return void
	 */
	public static function run_pending(): void {
		$queue = array_values( array_filter( array_map( 'intval', (array) get_option( self::QUEUE_OPTION, array() ) ) ) );

		if ( array() === $queue ) {
			return;
		}

		$embedder = Dotance_Chat_Provider_Factory::embedder();

		if ( is_wp_error( $embedder ) ) {
			return; // No usable key; leave the queue for when there is one.
		}

		$batch     = array_slice( $queue, 0, max( 1, (int) Dotance_Chat_Settings::get( 'batch_posts' ) ) );
		$remaining = array_slice( $queue, count( $batch ) );
		$result    = self::index_posts( $batch, $embedder );

		if ( 'ok' !== $result['status'] ) {
			// Rate limited or worse: keep the batch for the next run.
			$remaining = array_values( array_unique( array_merge( $result['unfinished'], $remaining ) ) );
		}

		update_option( self::QUEUE_OPTION, $remaining, false );

		if ( array() !== $remaining ) {
			wp_schedule_single_event( time() + 300, self::CRON_HOOK );
		}
	}
}
