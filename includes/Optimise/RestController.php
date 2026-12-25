<?php

namespace ArtificialImageGenerator\Optimise;

use ArtificialImageGenerator\Generator;
use ArtificialImageGenerator\Templates\Schema;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * REST routes for changing images, one at a time or as a list of IDs to go through.
 *
 * @since 2.2.0
 * @package ArtificialImageGenerator
 */
class RestController {

	/**
	 * Register the routes.
	 *
	 * @param string $namespace_name REST namespace.
	 *
	 * @since 2.2.0
	 * @return void
	 */
	public static function register_routes( $namespace_name ) {
		register_rest_route(
			$namespace_name,
			'/optimise',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_list' ),
				'permission_callback' => array( __CLASS__, 'can_list' ),
				'args'                => array(
					'task'     => array(
						'type'     => 'string',
						'enum'     => array( 'convert', 'watermark', 'restore' ),
						'required' => true,
					),
					'scope'    => array(
						'type'    => 'string',
						'enum'    => array( 'generated', 'all' ),
						'default' => 'generated',
					),
					'format'   => array(
						'type'    => 'string',
						'enum'    => array( '', 'webp', 'avif' ),
						'default' => 'webp',
					),
					'quality'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => Editor::quality(),
					),
					'after'    => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
				),
			)
		);

		register_rest_route(
			$namespace_name,
			'/optimise/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_get' ),
					'permission_callback' => array( __CLASS__, 'can_edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_apply' ),
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'args'                => array(
						'format'    => array(
							'type' => 'string',
							'enum' => array( '', 'png', 'jpeg', 'webp', 'avif', 'same' ),
						),
						'quality'   => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
						),
						'crop'      => array( 'type' => array( 'object', 'null' ) ),
						'width'     => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'focal'     => array( 'type' => array( 'object', 'null' ) ),
						'watermark' => array( 'type' => 'boolean' ),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'handle_restore' ),
					'permission_callback' => array( __CLASS__, 'can_edit' ),
				),
			)
		);
	}

	/**
	 * Whether the current user may list images to change in bulk.
	 *
	 * @since 2.2.0
	 * @return bool|\WP_Error
	 */
	public static function can_list() {
		/** This filter is documented in includes/Bulk/RestController.php */
		return current_user_can( apply_filters( 'aimg_bulk_capability', 'manage_options' ) ) ? true : self::forbidden();
	}

	/**
	 * Whether the current user may change an image.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.2.0
	 * @return bool|\WP_Error
	 */
	public static function can_edit( $request ) {
		$id = absint( $request['id'] );

		return 'attachment' === get_post_type( $id ) && current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $id ) ? true : self::forbidden();
	}

	/**
	 * Permission error.
	 *
	 * @return \WP_Error
	 */
	private static function forbidden() {
		return new \WP_Error( 'rest_forbidden', __( 'You do not have permission to change this image.', 'artificial-image-generator' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Images a task still has to go through, oldest first.
	 *
	 * @param array $args `task`, `scope`, `format`, `quality`, `after` and `per_page`; see the route.
	 *
	 * @since 2.2.0
	 * @return array `ids` and `total` (all that are left, from `after` on).
	 */
	public static function pending( $args ) {
		$types = Editor::types();
		$meta  = array( 'relation' => 'AND' );

		if ( 'generated' === $args['scope'] ) {
			$meta[] = array( 'key' => Generator::GENERATED_META );
		}

		if ( 'restore' === $args['task'] ) {
			$meta[] = array( 'key' => Editor::ORIGINAL );
		} elseif ( 'watermark' === $args['task'] ) {
			$meta[] = array(
				'relation' => 'OR',
				array(
					'key'     => Watermark::META,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => Watermark::META,
					'value'   => Watermark::hash(),
					'compare' => '!=',
				),
			);
		} else {
			if ( '' === $args['format'] ) {
				unset( $types['image/png'] );
				$meta[] = array(
					'key'     => Editor::ORIGINAL,
					'compare' => 'NOT EXISTS',
				);
			} else {
				$types = array_diff( $types, 'avif' === $args['format'] ? array( 'avif' ) : array( 'avif', 'webp' ) );
			}

			$skipped = array_map(
				function ( $format ) use ( $args ) {
					return $format . ':' . (int) $args['quality'];
				},
				'' === $args['format'] ? array_values( $types ) : array( $args['format'] )
			);

			$meta[] = array(
				'relation' => 'OR',
				array(
					'key'     => Editor::SKIPPED,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => Editor::SKIPPED,
					'value'   => $skipped,
					'compare' => 'NOT IN',
				),
			);
		}

		if ( ! $types ) {
			return array(
				'ids'   => array(),
				'total' => 0,
			);
		}

		$query = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array_keys( $types ),
			'posts_per_page' => max( 1, (int) $args['per_page'] ),
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One query per batch.
		);

		// A mark on the logo itself, or on the watermark, is never wanted.
		if ( 'watermark' === $args['task'] ) {
			$query['post__not_in'] = array_values( array_filter( array( (int) get_theme_mod( 'custom_logo' ), (int) get_option( 'site_icon' ), Watermark::settings()['logo'] ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
		}

		/**
		 * Filter the query for the images of a bulk task.
		 *
		 * @param array $query WP_Query arguments.
		 * @param array $args  Task arguments.
		 *
		 * @since 2.2.0
		 */
		$query = (array) apply_filters( 'aimg_optimise_query_args', $query, $args );
		$after = (int) $args['after'];
		$from  = function ( $where ) use ( $after ) {
			global $wpdb;

			return $where . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after );
		};

		add_filter( 'posts_where', $from );
		$found = new \WP_Query( $query );
		remove_filter( 'posts_where', $from );

		return array(
			'ids'   => array_map( 'intval', $found->posts ),
			'total' => (int) $found->found_posts,
		);
	}

	/**
	 * List the images of a task.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.2.0
	 * @return \WP_REST_Response
	 */
	public static function handle_list( $request ) {
		return rest_ensure_response( self::pending( $request->get_params() ) );
	}

	/**
	 * An image and its edits.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.2.0
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_get( $request ) {
		$id = absint( $request['id'] );

		if ( ! isset( Editor::types()[ get_post_mime_type( $id ) ] ) ) {
			return new \WP_Error( 'aimg_not_editable', __( 'Only JPEG, PNG, WebP and AVIF images can be changed, when the server supports the format.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		return rest_ensure_response( self::state( $id ) );
	}

	/**
	 * Change an image.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.2.0
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_apply( $request ) {
		$id      = absint( $request['id'] );
		$changes = array();

		foreach ( array( 'format', 'quality', 'crop', 'width', 'focal', 'watermark' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$changes[ $key ] = $request[ $key ];
			}
		}

		if ( 'same' === ( $changes['format'] ?? '' ) ) {
			$changes['format'] = Editor::types()[ Editor::original( $id )['mime'] ] ?? '';
		}

		$result = Editor::apply( $id, $changes );

		return is_wp_error( $result ) ? $result : rest_ensure_response( self::state( $id ) );
	}

	/**
	 * Undo the edits of an image.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.2.0
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_restore( $request ) {
		$id     = absint( $request['id'] );
		$result = Editor::restore( $id );

		return is_wp_error( $result ) ? $result : rest_ensure_response( self::state( $id ) );
	}

	/**
	 * What the editor and the bulk page show about an image.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return array
	 */
	private static function state( $id ) {
		$original = Editor::original( $id );
		$file     = Editor::absolute( $original['file'] );
		$current  = (string) get_attached_file( $id );
		$size     = file_exists( $file ) ? wp_getimagesize( $file ) : false;
		$metadata = wp_get_attachment_metadata( $id );

		return array(
			'id'             => $id,
			'title'          => aimg_get_plain_title( $id ),
			'thumb'          => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
			'url'            => (string) wp_get_attachment_url( $id ),
			'width'          => (int) ( $metadata['width'] ?? 0 ),
			'height'         => (int) ( $metadata['height'] ?? 0 ),
			'format'         => strtoupper( str_replace( 'image/', '', (string) get_post_mime_type( $id ) ) ),
			'bytes'          => file_exists( $current ) ? (int) filesize( $current ) : 0,
			'edited'         => Editor::is_edited( $id ),
			'edits'          => Editor::edits( $id ),
			'original'       => array(
				'url'    => aimg_upload_url( $file ),
				'width'  => (int) ( $size[0] ?? 0 ),
				'height' => (int) ( $size[1] ?? 0 ),
				'bytes'  => file_exists( $file ) ? (int) filesize( $file ) : 0,
				'format' => Editor::types()[ $original['mime'] ] ?? '',
			),
			'formats'        => Schema::output_formats(),
			'watermarkReady' => Watermark::is_ready(),
			'settingsUrl'    => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=aimg-settings&tab=optimise' ) : '',
		);
	}
}
