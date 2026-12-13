<?php

namespace ArtificialImageGenerator;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * The generation log: the last attempts to make an image, successful or not.
 *
 * Kept in its own table, pruned to the newest rows on every insert.
 *
 * @since 2.0.0
 * @package ArtificialImageGenerator
 */
class Log {

	/**
	 * Table schema version.
	 *
	 * @var int
	 */
	const DB_VERSION = 1;

	/**
	 * Option holding the installed schema version.
	 *
	 * @var string
	 */
	const DB_OPTION = 'aimg_log_db_version';

	/**
	 * Rows kept by default.
	 *
	 * @var int
	 */
	const KEEP = 500;

	/**
	 * Log constructor.
	 */
	public function __construct() {
		add_action( 'aimg_generated_image', array( __CLASS__, 'log_generated' ), 10, 2 );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'aimg_log';
	}

	/**
	 * Create or update the table when its schema is out of date.
	 *
	 * @return bool Whether the table is ready.
	 */
	public static function install() {
		global $wpdb;

		if ( self::DB_VERSION === (int) get_option( self::DB_OPTION ) ) {
			return true;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				source varchar(20) NOT NULL DEFAULT '',
				provider varchar(40) NOT NULL DEFAULT '',
				model varchar(80) NOT NULL DEFAULT '',
				template_id bigint(20) unsigned NOT NULL DEFAULT 0,
				status varchar(10) NOT NULL DEFAULT '',
				code varchar(80) NOT NULL DEFAULT '',
				message text NOT NULL,
				PRIMARY KEY  (id),
				KEY created (created),
				KEY post_id (post_id)
			) " . $wpdb->get_charset_collate() . ';'
		);

		$suppress = $wpdb->suppress_errors();
		$ready    = false !== $wpdb->query( 'SELECT 1 FROM ' . self::table() . ' LIMIT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->suppress_errors( $suppress );

		if ( $ready ) {
			update_option( self::DB_OPTION, self::DB_VERSION );
		}

		return $ready;
	}

	/**
	 * Drop the table, on uninstall.
	 *
	 * @return void
	 */
	public static function uninstall() {
		global $wpdb;

		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		delete_option( self::DB_OPTION );
	}

	/**
	 * Log an attempt.
	 *
	 * @param array $entry {
	 *     Entry.
	 *
	 *     @type int    $post_id       Post the image was for.
	 *     @type int    $attachment_id Image made, on success.
	 *     @type string $source        template, ai, stock or a method.
	 *     @type string $provider      AI service or stock library ID.
	 *     @type string $model         AI model.
	 *     @type int    $template_id   Template used.
	 *     @type string $status        success or error.
	 *     @type string $code          Error code.
	 *     @type string $message       Error message.
	 * }
	 *
	 * @return int Row ID, or 0 when it was not logged.
	 */
	public static function add( $entry ) {
		global $wpdb;

		/**
		 * Whether to log an attempt to make an image.
		 *
		 * @param bool  $log   Log it.
		 * @param array $entry Entry.
		 *
		 * @since 2.0.0
		 */
		if ( ! apply_filters( 'aimg_log_entry', true, $entry ) || ! self::install() ) {
			return 0;
		}

		$entry = wp_parse_args(
			$entry,
			array(
				'post_id'       => 0,
				'attachment_id' => 0,
				'source'        => '',
				'provider'      => '',
				'model'         => '',
				'template_id'   => 0,
				'status'        => 'success',
				'code'          => '',
				'message'       => '',
			)
		);

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'created'       => current_time( 'mysql', true ),
				'post_id'       => absint( $entry['post_id'] ),
				'attachment_id' => absint( $entry['attachment_id'] ),
				'user_id'       => get_current_user_id(),
				'source'        => substr( sanitize_key( $entry['source'] ), 0, 20 ),
				'provider'      => substr( sanitize_key( $entry['provider'] ), 0, 40 ),
				'model'         => substr( sanitize_text_field( $entry['model'] ), 0, 80 ),
				'template_id'   => absint( $entry['template_id'] ),
				'status'        => 'error' === $entry['status'] ? 'error' : 'success',
				'code'          => substr( sanitize_key( $entry['code'] ), 0, 80 ),
				'message'       => sanitize_text_field( $entry['message'] ),
			),
			array( '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return 0;
		}

		$id = (int) $wpdb->insert_id;
		self::prune( $id );

		return $id;
	}

	/**
	 * Log a failed attempt.
	 *
	 * @param \WP_Error $error   Error.
	 * @param array     $context Entry fields: post_id, source, provider, model, template_id.
	 *
	 * @return int Row ID, or 0.
	 */
	public static function add_error( $error, $context = array() ) {
		if ( ! is_wp_error( $error ) ) {
			return 0;
		}

		return self::add(
			array_merge(
				$context,
				array(
					'status'  => 'error',
					'code'    => $error->get_error_code(),
					'message' => $error->get_error_message(),
				)
			)
		);
	}

	/**
	 * Log an image the plugin made.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $provenance    Provenance.
	 *
	 * @return void
	 */
	public static function log_generated( $attachment_id, $provenance ) {
		self::add(
			array(
				'post_id'       => (int) wp_get_post_parent_id( $attachment_id ),
				'attachment_id' => $attachment_id,
				'source'        => isset( $provenance['source'] ) ? $provenance['source'] : '',
				'provider'      => isset( $provenance['provider'] ) ? $provenance['provider'] : '',
				'model'         => isset( $provenance['model'] ) ? $provenance['model'] : '',
				'template_id'   => isset( $provenance['template_id'] ) ? $provenance['template_id'] : 0,
			)
		);
	}

	/**
	 * Newest entries first.
	 *
	 * @param array $args { status: '' | success | error, per_page, page }.
	 *
	 * @return array { items: array[], total: int }
	 */
	public static function query( $args = array() ) {
		global $wpdb;

		$args     = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'per_page' => 50,
				'page'     => 1,
			)
		);
		$per_page = max( 1, min( 100, absint( $args['per_page'] ) ) );
		$offset   = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;

		if ( ! self::install() ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}

		$table = self::table();
		$where = in_array( $args['status'], array( 'success', 'error' ), true ) ? $wpdb->prepare( 'WHERE status = %s', $args['status'] ) : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
		// phpcs:enable

		return array(
			'items' => array_map( array( __CLASS__, 'format' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Delete every entry.
	 *
	 * @return void
	 */
	public static function clear() {
		global $wpdb;

		if ( self::install() ) {
			$wpdb->query( 'DELETE FROM ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * Keep only the newest rows.
	 *
	 * @param int $last_id ID just inserted.
	 *
	 * @return void
	 */
	private static function prune( $last_id ) {
		global $wpdb;

		/**
		 * How many log entries to keep.
		 *
		 * @param int $keep Entries.
		 *
		 * @since 2.0.0
		 */
		$keep = max( 1, (int) apply_filters( 'aimg_log_keep', self::KEEP ) );

		if ( $last_id > $keep ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE id <= %d', $last_id - $keep ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * A row for the REST API.
	 *
	 * @param array $row Row.
	 *
	 * @return array
	 */
	private static function format( $row ) {
		$post_id = (int) $row['post_id'];
		$user    = (int) $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : false;

		return array(
			'id'          => (int) $row['id'],
			'date'        => gmdate( 'c', (int) strtotime( $row['created'] . ' UTC' ) ),
			'post'        => $post_id ? array(
				'id'    => $post_id,
				'title' => aimg_get_plain_title( $post_id ),
				'link'  => (string) get_edit_post_link( $post_id, 'raw' ),
			) : null,
			'image'       => (int) $row['attachment_id'] ? (string) wp_get_attachment_image_url( (int) $row['attachment_id'], 'thumbnail' ) : '',
			'user'        => $user ? $user->display_name : '',
			'source'      => $row['source'],
			'provider'    => $row['provider'],
			'model'       => $row['model'],
			'template_id' => (int) $row['template_id'],
			'status'      => $row['status'],
			'code'        => $row['code'],
			'message'     => $row['message'],
		);
	}
}
