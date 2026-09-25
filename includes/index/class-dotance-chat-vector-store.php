<?php
/**
 * Chunk and embedding storage.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything that reads or writes the chunks table.
 */
class Dotance_Chat_Vector_Store {

	/**
	 * Transient holding every vector for retrieval.
	 */
	public const CACHE_KEY = 'dotance_chat_vectors';

	/**
	 * Cache lifetime in seconds.
	 */
	public const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Do not push more than this into a transient; query fresh instead.
	 */
	public const CACHE_MAX_BYTES = 4194304;

	/**
	 * Per-request copy of the vector set.
	 *
	 * @var array<int,array{id:int,post_id:int,blob:string}>|null
	 */
	private static ?array $memo = null;

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'dotance_chat_chunks';
	}

	/**
	 * Pack a vector into the binary form stored in the blob column.
	 *
	 * @param float[] $vector Vector.
	 * @return string
	 */
	public static function pack_vector( array $vector ): string {
		return pack( 'f*', ...array_map( 'floatval', array_values( $vector ) ) );
	}

	/**
	 * Unpack a stored blob.
	 *
	 * @param string $blob Packed floats.
	 * @return float[]
	 */
	public static function unpack_vector( string $blob ): array {
		if ( '' === $blob || 0 !== strlen( $blob ) % 4 ) {
			return array();
		}

		$values = unpack( 'f*', $blob );

		return false === $values ? array() : array_values( $values );
	}

	/**
	 * Number of dimensions in a stored blob.
	 *
	 * @param string $blob Packed floats.
	 * @return int
	 */
	public static function dimensions_of( string $blob ): int {
		return intdiv( strlen( $blob ), 4 );
	}

	/**
	 * Rows already stored for a post, keyed by chunk index.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array{id:int,hash:string,title:string,url:string}>
	 */
	public static function existing_rows( int $post_id ): array {
		global $wpdb;

		$table = self::table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, prepared value.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, chunk_index, content_hash, title, url FROM `{$table}` WHERE post_id = %d", $post_id ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$out = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['chunk_index'] ] = array(
				'id'    => (int) $row['id'],
				'hash'  => (string) $row['content_hash'],
				'title' => (string) $row['title'],
				'url'   => (string) $row['url'],
			);
		}

		return $out;
	}

	/**
	 * Insert or update one chunk.
	 *
	 * @param array<string,mixed> $row      Chunk data.
	 * @param int                 $existing Row ID to update, or 0 to insert.
	 * @return bool
	 */
	public static function save( array $row, int $existing = 0 ): bool {
		global $wpdb;

		$data = array(
			'post_id'      => (int) $row['post_id'],
			'chunk_index'  => (int) $row['chunk_index'],
			'content'      => (string) $row['content'],
			'content_hash' => (string) $row['content_hash'],
			'embedding'    => (string) $row['embedding'],
			'post_type'    => substr( (string) $row['post_type'], 0, 20 ),
			'url'          => substr( (string) $row['url'], 0, 255 ),
			'title'        => substr( (string) $row['title'], 0, 255 ),
			'updated_at'   => current_time( 'mysql', true ),
		);

		$format = array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

		self::flush_cache();

		if ( $existing > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
			return false !== $wpdb->update( self::table(), $data, array( 'id' => $existing ), $format, array( '%d' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		return false !== $wpdb->insert( self::table(), $data, $format );
	}

	/**
	 * Update the title/URL on a chunk that did not need re-embedding.
	 *
	 * @param int    $id    Row ID.
	 * @param string $title Title.
	 * @param string $url   Permalink.
	 * @return void
	 */
	public static function touch( int $id, string $title, string $url ): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$wpdb->update(
			self::table(),
			array(
				'title' => substr( $title, 0, 255 ),
				'url'   => substr( $url, 0, 255 ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Delete specific rows.
	 *
	 * @param int[] $ids Row IDs.
	 * @return int Rows deleted.
	 */
	public static function delete_ids( array $ids ): int {
		global $wpdb;

		$ids = array_filter( array_map( 'absint', $ids ) );

		if ( array() === $ids ) {
			return 0;
		}

		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		self::flush_cache();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; the %d placeholders are built from an integer count, one per id.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE id IN ({$placeholders})", $ids ) );
	}

	/**
	 * Delete every chunk for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return int Rows deleted.
	 */
	public static function delete_post( int $post_id ): int {
		global $wpdb;

		self::flush_cache();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		return (int) $wpdb->delete( self::table(), array( 'post_id' => $post_id ), array( '%d' ) );
	}

	/**
	 * Delete chunks a post no longer has, because it got shorter.
	 *
	 * @param int $post_id Post ID.
	 * @param int $keep    Number of chunks the post now has.
	 * @return int Rows deleted.
	 */
	public static function trim_post( int $post_id, int $keep ): int {
		global $wpdb;

		$table = self::table();

		self::flush_cache();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, prepared values.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE post_id = %d AND chunk_index >= %d", $post_id, $keep ) );
	}

	/**
	 * Remove every chunk.
	 *
	 * @return void
	 */
	public static function truncate(): void {
		global $wpdb;

		$table = self::table();

		self::flush_cache();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$wpdb->query( "TRUNCATE TABLE `{$table}`" );
	}

	/**
	 * Index size and shape.
	 *
	 * @return array{chunks:int,posts:int,dimensions:int,bytes:int}
	 */
	public static function stats(): array {
		global $wpdb;

		$table = self::table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, no user input.
		$row = $wpdb->get_row(
			"SELECT COUNT(*) AS chunks, COUNT(DISTINCT post_id) AS posts, COALESCE(SUM(LENGTH(embedding)),0) AS bytes, COALESCE(MAX(LENGTH(embedding)),0) AS widest FROM `{$table}`",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array(
			'chunks'     => (int) ( $row['chunks'] ?? 0 ),
			'posts'      => (int) ( $row['posts'] ?? 0 ),
			'dimensions' => intdiv( (int) ( $row['widest'] ?? 0 ), 4 ),
			'bytes'      => (int) ( $row['bytes'] ?? 0 ),
		);
	}

	/**
	 * Every vector, as raw blobs.
	 *
	 * Blobs, not float arrays: 5000 chunks of 768 dimensions is 15MB as strings
	 * and several hundred MB as PHP arrays. Retrieval unpacks one at a time.
	 *
	 * @return array<int,array{id:int,post_id:int,blob:string}>
	 */
	public static function all_vectors(): array {
		if ( is_array( self::$memo ) ) {
			return self::$memo;
		}

		$cached = get_transient( self::CACHE_KEY );

		if ( is_array( $cached ) ) {
			self::$memo = $cached;

			return $cached;
		}

		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; this IS the cache fill.
		$rows = $wpdb->get_results( "SELECT id, post_id, embedding FROM `{$table}` WHERE embedding IS NOT NULL", ARRAY_A );

		$out   = array();
		$bytes = 0;

		foreach ( (array) $rows as $row ) {
			$blob = (string) $row['embedding'];

			if ( '' === $blob ) {
				continue;
			}

			$bytes += strlen( $blob );
			$out[]  = array(
				'id'      => (int) $row['id'],
				'post_id' => (int) $row['post_id'],
				'blob'    => $blob,
			);
		}

		self::$memo = $out;

		// A very large index is cheaper to re-query than to serialise into an option row.
		if ( $bytes <= self::CACHE_MAX_BYTES ) {
			set_transient( self::CACHE_KEY, $out, self::CACHE_TTL );
		}

		return $out;
	}

	/**
	 * Fetch chunk rows by ID, in the order given.
	 *
	 * @param int[] $ids Row IDs.
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_chunks( array $ids ): array {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );

		if ( array() === $ids ) {
			return array();
		}

		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; the %d placeholders are built from an integer count, one per id.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, post_id, chunk_index, content, post_type, url, title FROM `{$table}` WHERE id IN ({$placeholders})", $ids ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$by_id = array();

		foreach ( (array) $rows as $row ) {
			$by_id[ (int) $row['id'] ] = $row;
		}

		$ordered = array();

		foreach ( $ids as $id ) {
			if ( isset( $by_id[ $id ] ) ) {
				$ordered[] = $by_id[ $id ];
			}
		}

		return $ordered;
	}

	/**
	 * Drop the cached vector set.
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$memo = null;
		delete_transient( self::CACHE_KEY );
	}
}
