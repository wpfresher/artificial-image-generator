<?php

namespace ArtificialImageGenerator\Admin;

use ArtificialImageGenerator\Generator;
use ArtificialImageGenerator\Optimise\Usage;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Finds generated images nothing on the site uses. They are only deleted when a person picked them
 * from the list and confirmed it, and each one is checked again right before.
 *
 * @since 2.2.0
 * @package ArtificialImageGenerator\Admin
 */
class Cleanup {

	/**
	 * Images checked per request; each check searches content, meta and options.
	 *
	 * @var int
	 */
	const BATCH = 10;

	/**
	 * Register the REST routes.
	 *
	 * @param string $namespace_name REST namespace.
	 *
	 * @since 2.2.0
	 * @return void
	 */
	public static function register_routes( $namespace_name ) {
		register_rest_route(
			$namespace_name,
			'/cleanup',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_scan' ),
				'permission_callback' => array( __CLASS__, 'can_clean' ),
				'args'                => array(
					'after' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);

		register_rest_route(
			$namespace_name,
			'/cleanup/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'handle_delete' ),
				'permission_callback' => array( __CLASS__, 'can_clean' ),
			)
		);
	}

	/**
	 * Whether the current user may clean up images.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.2.0
	 * @return bool
	 */
	public static function can_clean( $request ) {
		return current_user_can( 'manage_options' ) && ( ! $request['id'] || current_user_can( 'delete_post', absint( $request['id'] ) ) );
	}

	/**
	 * Check the next generated images. Images made in the last day are left out: they may be about to be used.
	 *
	 * @param int $after Only images with a higher ID.
	 *
	 * @since 2.2.0
	 * @return array `unused` IDs, `next` (ID to go on from, 0 at the end) and `left` (images still to check).
	 */
	public static function scan( $after ) {
		$from = function ( $where ) use ( $after ) {
			global $wpdb;

			return $where . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after );
		};

		add_filter( 'posts_where', $from );

		$query = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'meta_key'       => Generator::GENERATED_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'date_query'     => array(
					array(
						'column' => 'post_date_gmt',
						'before' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
					),
				),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'posts_per_page' => self::BATCH,
				'fields'         => 'ids',
			)
		);

		remove_filter( 'posts_where', $from );

		$ids = array_map( 'intval', $query->posts );

		return array(
			'unused' => array_values(
				array_filter(
					$ids,
					function ( $id ) {
						return ! Usage::is_used( $id );
					}
				)
			),
			'next'   => count( $ids ) === self::BATCH ? end( $ids ) : 0,
			'left'   => max( 0, (int) $query->found_posts - count( $ids ) ),
		);
	}

	/**
	 * Check the next images.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.2.0
	 * @return \WP_REST_Response
	 */
	public static function handle_scan( $request ) {
		$result           = self::scan( (int) $request['after'] );
		$result['unused'] = array_map( array( __CLASS__, 'item' ), $result['unused'] );
		$result['trash']  = defined( 'MEDIA_TRASH' ) && MEDIA_TRASH && EMPTY_TRASH_DAYS;

		return rest_ensure_response( $result );
	}

	/**
	 * Delete one unused generated image.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.2.0
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_delete( $request ) {
		$id = absint( $request['id'] );

		if ( 'attachment' !== get_post_type( $id ) || ! get_post_meta( $id, Generator::GENERATED_META, true ) ) {
			return new \WP_Error( 'aimg_not_generated', __( 'Only images made by Image Generator can be deleted here.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		if ( Usage::is_used( $id ) ) {
			return new \WP_Error( 'aimg_image_used', __( 'This image is in use now, so it was not deleted.', 'artificial-image-generator' ), array( 'status' => 409 ) );
		}

		if ( ! wp_delete_attachment( $id ) ) {
			return new \WP_Error( 'aimg_not_deleted', __( 'The image could not be deleted.', 'artificial-image-generator' ), array( 'status' => 500 ) );
		}

		delete_transient( 'aimg_sidebar_counts' );

		return rest_ensure_response( array( 'id' => $id ) );
	}

	/**
	 * An image for the list.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return array
	 */
	private static function item( $id ) {
		$parent = (int) wp_get_post_parent_id( $id );
		$file   = (string) get_attached_file( $id );

		return array(
			'id'     => $id,
			'title'  => aimg_get_plain_title( $id ),
			'thumb'  => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
			'url'    => (string) wp_get_attachment_url( $id ),
			'date'   => get_the_date( '', $id ),
			'source' => PostList::source_label( $id ),
			'parent' => $parent ? aimg_get_plain_title( $parent ) : '',
			'bytes'  => file_exists( $file ) ? (int) filesize( $file ) : 0,
		);
	}
}
